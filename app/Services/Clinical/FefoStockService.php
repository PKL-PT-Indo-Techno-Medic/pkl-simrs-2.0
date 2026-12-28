<?php

namespace App\Services\Clinical;

use App\Services\AuditTrailService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DomainException;

class FefoStockService
{
    private BaseConnection $db;
    private EpisodeService $episodeService;
    private BillingStagingService $billingService;
    private ClinicalOutboxService $outboxService;
    private AuditTrailService $auditTrail;

    public function __construct()
    {
        $this->db             = Database::connect();
        $this->episodeService = new EpisodeService();
        $this->billingService = new BillingStagingService();
        $this->outboxService  = new ClinicalOutboxService();
        $this->auditTrail     = new AuditTrailService();
    }

    /**
     * Apoteker mulai telaah 3 aspek -> DITELAAH + Enqueue BPJS Task 6.
     */
    public function startReview(int $resepId, array $telaahChecklist, array $actorUser): array
    {
        $order = $this->db->table('resep_order')->where('resep_id', $resepId)->get()->getRowArray();
        if (! $order || $order['status_order'] !== 'DIKIRIM') {
            throw new DomainException('Hanya resep berstatus DIKIRIM yang dapat ditelaah (versi DIREVISI/BATAL ditolak).');
        }
        $ep = $this->episodeService->getEpisodeOrFail((int) $order['episode_id']);

        $this->db->transBegin();
        $existing = $this->db->table('farmasi_dispensing')->where('resep_id', $resepId)->get()->getRowArray();
        if (! $existing) {
            $this->db->table('farmasi_dispensing')->insert([
                'resep_id'           => $resepId,
                'depo_id'            => 1,
                'apoteker_id'        => (int) $actorUser['id'],
                'status_dispensing'  => 'DITELAAH',
                'telaah_jsonb'       => json_encode($telaahChecklist),
                'waktu_mulai_telaah' => date('Y-m-d H:i:sP'),
            ]);
            $dispId = (int) $this->db->insertID();
        } else {
            $dispId = (int) $existing['dispensing_id'];
        }

        $this->episodeService->recordStatusHistory('DISPENSING', $dispId, null, 'DITELAAH', $actorUser, 'Mulai telaah 3 aspek');
        $this->outboxService->enqueue(
            (int) $ep['registrasi_id'],
            $ep['kode_booking'],
            'BPJS_ANTROL',
            'TASK_6',
            ['kodebooking' => $ep['kode_booking'], 'taskid' => 6, 'waktu' => (int) round(microtime(true) * 1000)],
            "BPJS_TASK6_{$ep['kode_booking']}_{$dispId}"
        );
        $this->db->transCommit();

        return ['dispensing_id' => $dispId, 'status_dispensing' => 'DITELAAH'];
    }

    /**
     * Apoteker mengirim permintaan KLARIFIKASI ke Dokter.
     */
    public function requestClarification(int $resepId, string $kategori, string $pesan, array $actorUser): array
    {
        $order = $this->db->table('resep_order')->where('resep_id', $resepId)->get()->getRowArray();
        if (! $order || $order['status_order'] !== 'DIKIRIM') {
            throw new DomainException('Klarifikasi hanya dapat diajukan untuk resep berstatus DIKIRIM.');
        }

        $this->db->transBegin();
        $this->db->table('resep_order')->where('resep_id', $resepId)->update(['status_order' => 'KLARIFIKASI']);
        $this->db->table('farmasi_dispensing')->where('resep_id', $resepId)->update(['status_dispensing' => 'KLARIFIKASI']);
        $this->db->table('resep_klarifikasi')->insert([
            'resep_id'      => $resepId,
            'pengirim_id'   => (int) $actorUser['id'],
            'pengirim_role' => 'APOTEKER',
            'kategori'      => strtoupper($kategori),
            'pesan'         => trim($pesan),
        ]);
        $klarId = (int) $this->db->insertID();
        $this->episodeService->recordStatusHistory('RESEP', $resepId, 'DIKIRIM', 'KLARIFIKASI', $actorUser, $pesan);
        $this->db->transCommit();

        return ['klarifikasi_id' => $klarId, 'status_order' => 'KLARIFIKASI'];
    }

    /**
     * Algoritma FEFO Deterministik:
     * - Urut obat_id ASC (anti-deadlock)
     * - SET LOCAL lock_timeout = '2s' + ORDER BY tgl_kadaluarsa ASC, batch_id ASC FOR UPDATE (tanpa SKIP LOCKED)
     * - Retry maks 3x pada SQLSTATE 55P03 + catat mutasi_stok (RESERVE) + TTL 4 jam.
     */
    public function allocateFefo(int $dispensingId, bool $allowPartial, array $actorUser): array
    {
        $disp = $this->db->table('farmasi_dispensing')->where('dispensing_id', $dispensingId)->get()->getRowArray();
        if (! $disp || $disp['status_dispensing'] !== 'DITELAAH') {
            throw new DomainException('Alokasi FEFO hanya sah untuk dispensing berstatus DITELAAH.');
        }

        // Urutkan item by obat_id ASC untuk mencegah deadlock lintas transaksi
        $items = $this->db->table('resep_order_item')
            ->where('resep_id', (int) $disp['resep_id'])
            ->orderBy('obat_id', 'ASC')
            ->orderBy('item_id', 'ASC')
            ->get()->getResultArray();

        $maxRetries = 3;
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            $this->db->resetTransStatus();
            $this->db->transBegin();
            try {
                $this->db->query("SET LOCAL lock_timeout = '2s'");
                $allocatedSummary = [];

                foreach ($items as $item) {
                    $obatId = (int) $item['obat_id'];
                    $sisa   = (float) $item['qty_diminta'];
                    $obat   = $this->db->table('master_obat')->where('obat_id', $obatId)->get()->getRowArray();
                    $harga  = (float) ($obat['harga_jual'] ?? 0);

                    $batchQuery = $this->db->query("
                        SELECT batch_id, stok_fisik, stok_terkunci, (stok_fisik - stok_terkunci) AS tersedia, no_batch, tgl_kadaluarsa
                        FROM obat_stok_batch
                        WHERE obat_id = ? AND depo_id = ?
                          AND tgl_kadaluarsa > CURRENT_DATE + INTERVAL '30 days'
                          AND stok_fisik > stok_terkunci
                        ORDER BY tgl_kadaluarsa ASC, batch_id ASC
                        FOR UPDATE
                    ", [$obatId, (int) $disp['depo_id']]);

                    if ($batchQuery === false) {
                        $err = $this->db->error();
                        throw new \RuntimeException((string) ($err['message'] ?? 'Query FEFO FOR UPDATE gagal.'));
                    }

                    $batches = $batchQuery->getResultArray();

                    foreach ($batches as $b) {
                        if ($sisa <= 0) {
                            break;
                        }
                        $tersedia = (float) $b['tersedia'];
                        $ambil    = min($sisa, $tersedia);
                        $newLock  = (float) $b['stok_terkunci'] + $ambil;

                        $updOk = $this->db->query("UPDATE obat_stok_batch SET stok_terkunci = ?, updated_at = CURRENT_TIMESTAMP WHERE batch_id = ?", [$newLock, (int) $b['batch_id']]);
                        if ($updOk === false) {
                            $err = $this->db->error();
                            throw new \RuntimeException((string) ($err['message'] ?? 'Gagal mengunci stok_terkunci batch FEFO.'));
                        }

                        $this->db->table('farmasi_dispensing_detail')->insert([
                            'dispensing_id'  => $dispensingId,
                            'resep_item_id'  => (int) $item['item_id'],
                            'batch_id'       => (int) $b['batch_id'],
                            'qty_terkunci'   => $ambil,
                            'qty_diserahkan' => 0,
                            'qty_beli_luar'  => 0,
                            'qty_retur'      => 0,
                            'harga_snapshot' => $harga,
                        ]);

                        $this->db->table('mutasi_stok')->insert([
                            'batch_id'              => (int) $b['batch_id'],
                            'obat_id'               => $obatId,
                            'depo_id'               => (int) $disp['depo_id'],
                            'jenis_mutasi'          => 'RESERVE',
                            'qty_delta'             => $ambil,
                            'stok_fisik_sesudah'    => (float) $b['stok_fisik'],
                            'stok_terkunci_sesudah' => $newLock,
                            'ref_type'              => 'DISPENSING',
                            'ref_id'                => $dispensingId,
                            'actor_id'              => (int) $actorUser['id'],
                        ]);

                        $allocatedSummary[] = ['obat_id' => $obatId, 'batch_id' => (int) $b['batch_id'], 'no_batch' => $b['no_batch'], 'qty' => $ambil];
                        $sisa -= $ambil;
                    }

                    if ($sisa > 0) {
                        if (! $allowPartial) {
                            $this->db->transRollback();
                            return ['success' => false, 'http_status' => 409, 'message' => "Stok obat #{$obatId} tidak mencukupi (kurang {$sisa}). Gunakan KLARIFIKASI atau persetujuan parsial."];
                        }
                        // Catat sisa sebagai BELI_LUAR
                        $this->db->table('farmasi_dispensing_detail')->insert([
                            'dispensing_id'  => $dispensingId,
                            'resep_item_id'  => (int) $item['item_id'],
                            'batch_id'       => null,
                            'qty_terkunci'   => 0,
                            'qty_diserahkan' => 0,
                            'qty_beli_luar'  => $sisa,
                            'qty_retur'      => 0,
                            'harga_snapshot' => $harga,
                        ]);
                    }
                }

                $this->db->query("
                    UPDATE farmasi_dispensing
                    SET status_dispensing = 'DISIAPKAN',
                        lock_expires_at = CURRENT_TIMESTAMP + INTERVAL '4 hours'
                    WHERE dispensing_id = ?
                ", [$dispensingId]);
                $this->episodeService->recordStatusHistory('DISPENSING', $dispensingId, 'DITELAAH', 'DISIAPKAN', $actorUser, 'FEFO soft-lock 4 jam');

                if ($this->db->transStatus() === false) {
                    $err = $this->db->error();
                    throw new \RuntimeException((string) ($err['message'] ?? 'Transaksi FEFO gagal sebelum commit.'));
                }
                $this->db->transCommit();
                return ['success' => true, 'http_status' => 200, 'status_dispensing' => 'DISIAPKAN', 'alokasi' => $allocatedSummary];
            } catch (\Throwable $e) {
                $this->db->transRollback();
                $isLockTimeout = str_contains($e->getMessage(), '55P03') || str_contains(strtolower($e->getMessage()), 'lock timeout');
                if ($isLockTimeout) {
                    if ($attempt < $maxRetries) {
                        usleep(random_int(50000, 150000));
                        continue;
                    }
                    break;
                }
                throw $e;
            }
        }

        return ['success' => false, 'http_status' => 409, 'message' => 'Gagal memperoleh kunci batch FEFO setelah 3 percobaan.'];
    }

    /**
     * Obat selesai dikemas & etiket tercetak -> catat obat_siap_at -> SIAP_SERAH -> Enqueue BPJS Task 7.
     */
    public function markMedicineReady(int $dispensingId, array $actorUser): array
    {
        $disp = $this->db->table('farmasi_dispensing')->where('dispensing_id', $dispensingId)->get()->getRowArray();
        if (! $disp || $disp['status_dispensing'] !== 'DISIAPKAN') {
            throw new DomainException('Status dispensing harus DISIAPKAN sebelum ditandai SIAP_SERAH.');
        }

        $order = $this->db->table('resep_order')->where('resep_id', (int) $disp['resep_id'])->get()->getRowArray();
        $ep    = $this->episodeService->getEpisodeOrFail((int) $order['episode_id']);

        $this->db->transBegin();
        $now = date('Y-m-d H:i:sP');
        $this->db->table('farmasi_dispensing')->where('dispensing_id', $dispensingId)->update([
            'status_dispensing' => 'SIAP_SERAH',
            'obat_siap_at'      => $now,
        ]);
        $this->episodeService->recordStatusHistory('DISPENSING', $dispensingId, 'DISIAPKAN', 'SIAP_SERAH', $actorUser, 'Obat siap & etiket dicetak (Task 7)');

        $this->outboxService->enqueue(
            (int) $ep['registrasi_id'],
            $ep['kode_booking'],
            'BPJS_ANTROL',
            'TASK_7',
            ['kodebooking' => $ep['kode_booking'], 'taskid' => 7, 'waktu' => (int) round(microtime(true) * 1000)],
            "BPJS_TASK7_{$ep['kode_booking']}_{$dispensingId}"
        );
        $this->db->transCommit();

        return ['dispensing_id' => $dispensingId, 'status_dispensing' => 'SIAP_SERAH', 'obat_siap_at' => $now];
    }

    /**
     * Serahkan obat + KIE -> diserahkan_at, hard-deduct stok (DISPENSE_OUT), posting OBAT_FARMASI ke billing.
     */
    public function dispenseToPatient(int $dispensingId, string $catatanKie, array $actorUser, string $ipAddress): array
    {
        $disp = $this->db->table('farmasi_dispensing')->where('dispensing_id', $dispensingId)->get()->getRowArray();
        if (! $disp || $disp['status_dispensing'] !== 'SIAP_SERAH') {
            throw new DomainException('Obat harus berstatus SIAP_SERAH sebelum diserahkan.');
        }

        $order        = $this->db->table('resep_order')->where('resep_id', (int) $disp['resep_id'])->get()->getRowArray();
        $ep           = $this->episodeService->getEpisodeOrFail((int) $order['episode_id']);
        $penjaminType = stripos((string) $ep['kode_penjamin'], 'BPJS') !== false ? 'BPJS' : 'UMUM';
        $details      = $this->db->table('farmasi_dispensing_detail')->where('dispensing_id', $dispensingId)->get()->getResultArray();

        $hasBeliLuar = false;

        $this->db->transBegin();
        try {
            foreach ($details as $det) {
                if ((float) $det['qty_beli_luar'] > 0) {
                    $hasBeliLuar = true;
                }
                $qtyLock = (float) $det['qty_terkunci'];
                if ($qtyLock <= 0 || empty($det['batch_id'])) {
                    continue;
                }

                $batch = $this->db->query("SELECT * FROM obat_stok_batch WHERE batch_id = ? FOR UPDATE", [(int) $det['batch_id']])->getRowArray();
                $newFisik = (float) $batch['stok_fisik'] - $qtyLock;
                $newLock  = (float) $batch['stok_terkunci'] - $qtyLock;

                $this->db->query("UPDATE obat_stok_batch SET stok_fisik = ?, stok_terkunci = ?, updated_at = CURRENT_TIMESTAMP WHERE batch_id = ?", [$newFisik, $newLock, (int) $det['batch_id']]);
                $this->db->table('farmasi_dispensing_detail')->where('disp_detail_id', (int) $det['disp_detail_id'])->update([
                    'qty_terkunci'   => 0,
                    'qty_diserahkan' => $qtyLock,
                ]);
                $this->db->table('mutasi_stok')->insert([
                    'batch_id'              => (int) $det['batch_id'],
                    'obat_id'               => (int) $batch['obat_id'],
                    'depo_id'               => (int) $disp['depo_id'],
                    'jenis_mutasi'          => 'DISPENSE_OUT',
                    'qty_delta'             => -$qtyLock,
                    'stok_fisik_sesudah'    => $newFisik,
                    'stok_terkunci_sesudah' => $newLock,
                    'ref_type'              => 'DISPENSING',
                    'ref_id'                => $dispensingId,
                    'actor_id'              => (int) $actorUser['id'],
                ]);

                $obat = $this->db->table('master_obat')->where('obat_id', (int) $batch['obat_id'])->get()->getRowArray();
                $this->billingService->postCharge(
                    (int) $ep['registrasi_id'],
                    (int) $ep['episode_id'],
                    'OBAT_FARMASI',
                    (int) $det['disp_detail_id'],
                    null,
                    $penjaminType,
                    $obat['nama_generik'] ?? 'Obat Farmasi',
                    $qtyLock,
                    (float) $det['harga_snapshot']
                );
            }

            $finalStatus = $hasBeliLuar ? 'DISERAHKAN_SEBAGIAN' : 'DISERAHKAN';
            $now = date('Y-m-d H:i:sP');
            $this->db->table('farmasi_dispensing')->where('dispensing_id', $dispensingId)->update([
                'status_dispensing' => $finalStatus,
                'diserahkan_at'     => $now,
                'catatan_kie'       => $catatanKie,
            ]);
            $this->episodeService->recordStatusHistory('DISPENSING', $dispensingId, 'SIAP_SERAH', $finalStatus, $actorUser, 'Penyerahan obat & KIE');
            $this->billingService->markReadyForCashierIfEligible((int) $order['episode_id']);

            $this->outboxService->enqueue(
                (int) $ep['registrasi_id'],
                $ep['kode_booking'],
                'SATUSEHAT',
                'FHIR_MEDICATION_DISPENSE',
                ['dispensing_id' => $dispensingId, 'status' => $finalStatus, 'no_rm' => $ep['no_rm']],
                "FHIR_DISP_{$ep['kode_booking']}_{$dispensingId}"
            );

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->auditTrail->record((int) $actorUser['id'], 'DISPENSE_OBAT', 'farmasi_dispensing', $dispensingId, null, ['status' => $finalStatus], $ipAddress);

        return ['dispensing_id' => $dispensingId, 'status_dispensing' => $finalStatus, 'diserahkan_at' => $now];
    }

    /**
     * Retur obat sah -> mutasi_stok (RETUR_IN) + baris VOID di billing_charges_draft.
     */
    public function processReturn(int $dispDetailId, float $qtyRetur, string $alasan, array $actorUser, string $ipAddress): array
    {
        $det = $this->db->table('farmasi_dispensing_detail')->where('disp_detail_id', $dispDetailId)->get()->getRowArray();
        if (! $det || $qtyRetur <= 0 || $qtyRetur > ((float) $det['qty_diserahkan'] - (float) $det['qty_retur'])) {
            throw new DomainException('Kuantitas retur tidak valid atau melebihi jumlah yang diserahkan.');
        }

        $disp = $this->db->table('farmasi_dispensing')->where('dispensing_id', (int) $det['dispensing_id'])->get()->getRowArray();

        $this->db->transBegin();
        try {
            $batch    = $this->db->query("SELECT * FROM obat_stok_batch WHERE batch_id = ? FOR UPDATE", [(int) $det['batch_id']])->getRowArray();
            $newFisik = (float) $batch['stok_fisik'] + $qtyRetur;

            $this->db->query("UPDATE obat_stok_batch SET stok_fisik = ?, updated_at = CURRENT_TIMESTAMP WHERE batch_id = ?", [$newFisik, (int) $det['batch_id']]);
            $this->db->table('farmasi_dispensing_detail')->where('disp_detail_id', $dispDetailId)->update(['qty_retur' => (float) $det['qty_retur'] + $qtyRetur]);
            $this->db->table('farmasi_dispensing')->where('dispensing_id', (int) $disp['dispensing_id'])->update(['status_dispensing' => 'RETUR']);

            $this->db->table('mutasi_stok')->insert([
                'batch_id'              => (int) $det['batch_id'],
                'obat_id'               => (int) $batch['obat_id'],
                'depo_id'               => (int) $disp['depo_id'],
                'jenis_mutasi'          => 'RETUR_IN',
                'qty_delta'             => $qtyRetur,
                'stok_fisik_sesudah'    => $newFisik,
                'stok_terkunci_sesudah' => (float) $batch['stok_terkunci'],
                'ref_type'              => 'RETUR',
                'ref_id'                => $dispDetailId,
                'actor_id'              => (int) $actorUser['id'],
            ]);

            $origCharge = $this->db->table('billing_charges_draft')->where('sumber_modul', 'OBAT_FARMASI')->where('ref_id', $dispDetailId)->get()->getRowArray();
            if ($origCharge) {
                $this->billingService->postVoidCompensation((int) $origCharge['charge_id'], $qtyRetur, $alasan);
            }
            $this->episodeService->recordStatusHistory('DISPENSING', (int) $disp['dispensing_id'], $disp['status_dispensing'], 'RETUR', $actorUser, $alasan);

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->auditTrail->record((int) $actorUser['id'], 'RETUR_OBAT', 'farmasi_dispensing', (int) $disp['dispensing_id'], null, ['qty_retur' => $qtyRetur, 'alasan' => $alasan], $ipAddress);

        return ['disp_detail_id' => $dispDetailId, 'status_dispensing' => 'RETUR', 'qty_retur' => $qtyRetur];
    }

    /**
     * Rilis otomatis kunci stok FEFO yang melewati TTL 4 jam (dipanggil Cron 10 menit).
     */
    public function releaseExpiredLocks(int $systemActorId = 1): int
    {
        $expired = $this->db->query("
            SELECT dispensing_id, depo_id
            FROM farmasi_dispensing
            WHERE status_dispensing = 'DISIAPKAN' AND lock_expires_at < CURRENT_TIMESTAMP
        ")->getResultArray();

        $releasedCount = 0;
        foreach ($expired as $disp) {
            $this->db->transBegin();
            try {
                $details = $this->db->table('farmasi_dispensing_detail')->where('dispensing_id', (int) $disp['dispensing_id'])->where('qty_terkunci >', 0)->get()->getResultArray();
                foreach ($details as $det) {
                    $qty   = (float) $det['qty_terkunci'];
                    $batch = $this->db->query("SELECT * FROM obat_stok_batch WHERE batch_id = ? FOR UPDATE", [(int) $det['batch_id']])->getRowArray();
                    $newLock = max(0.0, (float) $batch['stok_terkunci'] - $qty);

                    $this->db->query("UPDATE obat_stok_batch SET stok_terkunci = ?, updated_at = CURRENT_TIMESTAMP WHERE batch_id = ?", [$newLock, (int) $det['batch_id']]);
                    $this->db->table('farmasi_dispensing_detail')->where('disp_detail_id', (int) $det['disp_detail_id'])->update(['qty_terkunci' => 0]);
                    $this->db->table('mutasi_stok')->insert([
                        'batch_id'              => (int) $det['batch_id'],
                        'obat_id'               => (int) $batch['obat_id'],
                        'depo_id'               => (int) $disp['depo_id'],
                        'jenis_mutasi'          => 'RELEASE_EXPIRED',
                        'qty_delta'             => -$qty,
                        'stok_fisik_sesudah'    => (float) $batch['stok_fisik'],
                        'stok_terkunci_sesudah' => $newLock,
                        'ref_type'              => 'CRON_TTL',
                        'ref_id'                => (int) $disp['dispensing_id'],
                        'actor_id'              => $systemActorId,
                    ]);
                }

                $this->db->table('farmasi_dispensing')->where('dispensing_id', (int) $disp['dispensing_id'])->update(['status_dispensing' => 'KEDALUWARSA']);
                $this->episodeService->recordStatusHistory('DISPENSING', (int) $disp['dispensing_id'], 'DISIAPKAN', 'KEDALUWARSA', ['id' => $systemActorId, 'kode_role' => 'SYSTEM_CRON'], 'TTL kunci stok 4 jam berakhir');
                $this->db->transCommit();
                $releasedCount++;
            } catch (\Throwable $e) {
                $this->db->transRollback();
            }
        }
        return $releasedCount;
    }
}

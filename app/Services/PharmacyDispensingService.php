<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

class PharmacyDispensingService
{
    private BaseConnection $db;
    private AuditTrailService $audit;
    private BridgingOutboxService $outbox;
    private DateTimeZone $tz;

    public function __construct()
    {
        $this->db     = Database::connect();
        $this->audit  = new AuditTrailService();
        $this->outbox = new BridgingOutboxService();
        $this->tz     = new DateTimeZone('Asia/Jakarta');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getQueue(?string $status = null): array
    {
        $builder = $this->db->table('farmasi_dispensing fd')
            ->select(
                'fd.*, ro.no_resep, ro.versi_ke, ro.status_order, ro.no_antrean_farmasi, ro.episode_id, ro.tipe_antrean_bpjs, ro.is_kronis_prb, '
                . 'r.kode_booking, r.no_rawat, ps.no_rm, ps.nama_lengkap, pl.nama_poli, d.nama_dokter'
            )
            ->join('resep_order ro', 'ro.resep_id = fd.resep_id', 'inner')
            ->join('episode_poli ep', 'ep.episode_id = ro.episode_id', 'inner')
            ->join('registrasi_antrean r', 'r.id = ep.kunjungan_id', 'inner')
            ->join('pasien ps', 'ps.id = r.pasien_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep.poli_id', 'inner')
            ->join('dokter d', 'd.id = ro.dokter_id', 'inner');

        if ($status !== null && $status !== '') {
            $builder->where('fd.status_dispensing', strtoupper(trim($status)));
        }

        return $builder->orderBy('fd.dispensing_id', 'DESC')->limit(50)->get()->getResultArray();
    }

    /**
     * @return array<string, mixed>
     */
    public function getDetail(int $resepId): array
    {
        $disp = $this->db->table('farmasi_dispensing fd')
            ->select(
                'fd.*, ro.no_resep, ro.versi_ke, ro.status_order, ro.no_antrean_farmasi, ro.episode_id, ro.tipe_antrean_bpjs, ro.is_kronis_prb, '
                . 'r.id AS kunjungan_id, r.kode_booking, r.no_rawat, ps.no_rm, ps.nama_lengkap, ps.tgl_lahir, '
                . 'pl.nama_poli, d.nama_dokter, pj.tipe_penjamin'
            )
            ->join('resep_order ro', 'ro.resep_id = fd.resep_id', 'inner')
            ->join('episode_poli ep', 'ep.episode_id = ro.episode_id', 'inner')
            ->join('registrasi_antrean r', 'r.id = ep.kunjungan_id', 'inner')
            ->join('pasien ps', 'ps.id = r.pasien_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep.poli_id', 'inner')
            ->join('dokter d', 'd.id = ro.dokter_id', 'inner')
            ->join('penjamin pj', 'pj.id = r.penjamin_id', 'inner')
            ->where('fd.resep_id', $resepId)
            ->get()
            ->getRowArray();

        if (! $disp) {
            return ['ok' => false, 'http_status' => 404, 'message' => 'Data dispensing resep tidak ditemukan.'];
        }

        $items = $this->db->table('resep_order_item roi')
            ->select('roi.*, mo.nama_dagang, mo.nama_generik, mo.satuan, mo.harga_jual')
            ->join('master_obat mo', 'mo.obat_id = roi.obat_id', 'inner')
            ->where('roi.resep_id', $resepId)
            ->get()
            ->getResultArray();

        foreach ($items as &$it) {
            if ($this->db->tableExists('resep_racikan_komposisi') && ($it['jenis_item'] ?? '') === 'RACIKAN') {
                $it['komposisi'] = $this->db->table('resep_racikan_komposisi rrk')
                    ->select('rrk.*, mo.nama_dagang, mo.satuan, mo.harga_jual')
                    ->join('master_obat mo', 'mo.obat_id = rrk.obat_id', 'inner')
                    ->where('rrk.item_id', (int) $it['item_id'])
                    ->orderBy('rrk.obat_id', 'ASC')
                    ->get()->getResultArray();
            } else {
                $it['komposisi'] = [];
            }
            $stokRow = $this->db->table('obat_stok_batch')
                ->select('COALESCE(SUM(stok_fisik - stok_terkunci), 0) AS tersedia', false)
                ->where('obat_id', (int) $it['obat_id'])
                ->where('depo_id', (int) $disp['depo_id'])
                ->where('tgl_kadaluarsa >', (new DateTimeImmutable('+30 days', $this->tz))->format('Y-m-d'))
                ->get()
                ->getRowArray();
            $it['stok_tersedia'] = (int) ($stokRow['tersedia'] ?? 0);
        }
        unset($it);

        $details = $this->db->table('farmasi_dispensing_detail fdd')
            ->select('fdd.*, osb.no_batch, osb.tgl_kadaluarsa, mo.nama_dagang, mo.satuan')
            ->join('resep_order_item roi', 'roi.item_id = fdd.resep_item_id', 'inner')
            ->join('master_obat mo', 'mo.obat_id = roi.obat_id', 'inner')
            ->join('obat_stok_batch osb', 'osb.batch_id = fdd.batch_id', 'left')
            ->where('fdd.dispensing_id', (int) $disp['dispensing_id'])
            ->get()
            ->getResultArray();

        return [
            'ok'          => true,
            'http_status' => 200,
            'data'        => [
                'dispensing' => $disp,
                'items'      => $items,
                'details'    => $details,
            ],
        ];
    }

    /**
     * FR-RX-04: Mulai Telaah 3 Aspek -> DITELAAH + Task ID 6.
     *
     * @return array<string, mixed>
     */
    public function startReview(int $resepId, array $telaahJson, array $actorUser): array
    {
        $det = $this->getDetail($resepId);
        if (! $det['ok']) {
            return $det;
        }
        $disp = $det['data']['dispensing'];
        if ($disp['status_dispensing'] !== 'MENUNGGU_TELAAH') {
            return ['ok' => false, 'http_status' => 422, 'message' => "Status {$disp['status_dispensing']} tidak dapat dimulai telaah."];
        }

        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $this->db->table('farmasi_dispensing')->where('dispensing_id', (int) $disp['dispensing_id'])->update([
            'apoteker_id'        => (int) $actorUser['id'],
            'status_dispensing'  => 'DITELAAH',
            'telaah_jsonb'       => json_encode($telaahJson, JSON_UNESCAPED_UNICODE),
            'waktu_mulai_telaah' => $nowSql,
        ]);

        $this->outbox->enqueue(
            (string) $disp['kode_booking'],
            'BPJS_ANTROL',
            'TASK_6',
            ['kodebooking' => $disp['kode_booking'], 'taskid' => 6, 'waktu' => (int) round(microtime(true) * 1000)],
            'TASK6_' . $disp['kode_booking'] . '_RX_' . $resepId
        );

        return ['ok' => true, 'http_status' => 200, 'message' => 'Telaah 3 aspek dicatat (DITELAAH) & Task 6 di-enqueue.'];
    }

    public function requestClarification(int $resepId, string $kategori, string $pesan, array $actorUser): array
    {
        $pesan = trim($pesan);
        if (strlen($pesan) < 5) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Pesan klarifikasi minimal 5 karakter.'];
        }
        $det = $this->getDetail($resepId);
        if (! $det['ok']) {
            return $det;
        }
        $disp = $det['data']['dispensing'];
        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');

        $this->db->table('resep_order')->where('resep_id', $resepId)->update(['status_order' => 'KLARIFIKASI']);
        $this->db->table('farmasi_dispensing')->where('dispensing_id', (int) $disp['dispensing_id'])->update(['status_dispensing' => 'KLARIFIKASI']);
        $this->db->table('resep_klarifikasi')->insert([
            'resep_id'             => $resepId,
            'pengirim_id'          => (int) $actorUser['id'],
            'pengirim_role'        => 'APOTEKER',
            'kategori'             => strtoupper(trim($kategori ?: 'LAINNYA')),
            'pesan'                => $pesan,
            'status_tindak_lanjut' => 'OPEN',
            'created_at'           => $nowSql,
        ]);

        return ['ok' => true, 'http_status' => 201, 'message' => 'Permintaan klarifikasi dikirim ke Dokter.'];
    }

    /**
     * Algoritma FEFO Deterministik Anti-Deadlock (Bab 5.1):
     * Urut obat_id ASC, SET LOCAL lock_timeout='2s', kadaluarsa > +30 hari, FOR UPDATE, TTL 4 jam.
     *
     * @return array<string, mixed>
     */
    public function prepareFefo(int $resepId, bool $allowPartialOrBeliLuar, array $actorUser): array
    {
        $det = $this->getDetail($resepId);
        if (! $det['ok']) {
            return $det;
        }
        $disp  = $det['data']['dispensing'];
        $items = $det['data']['items'];

        if (! in_array($disp['status_dispensing'], ['DITELAAH', 'MENUNGGU_TELAAH'], true)) {
            return ['ok' => false, 'http_status' => 422, 'message' => "Status {$disp['status_dispensing']} tidak dapat disiapkan FEFO."];
        }

        // 1. Expand item racikan menjadi daftar kebutuhan bahan baku, urut deterministik obat_id ASC anti-deadlock
        $allocTargets = [];
        foreach ($items as $it) {
            if (($it['jenis_item'] ?? '') === 'RACIKAN' && ! empty($it['komposisi'])) {
                foreach ($it['komposisi'] as $k) {
                    $allocTargets[] = [
                        'item_id'     => (int) $it['item_id'],
                        'obat_id'     => (int) $k['obat_id'],
                        'qty_diminta' => max(1, (int) ceil((float) $k['total_qty_obat'])),
                        'nama_dagang' => (string) ($k['nama_dagang'] ?? 'Bahan Racikan'),
                        'satuan'      => (string) ($k['satuan'] ?? 'unit'),
                        'harga_jual'  => (float) ($k['harga_jual'] ?? 0),
                    ];
                }
            } else {
                $allocTargets[] = [
                    'item_id'     => (int) $it['item_id'],
                    'obat_id'     => (int) $it['obat_id'],
                    'qty_diminta' => (int) $it['qty_diminta'],
                    'nama_dagang' => (string) ($it['nama_dagang'] ?? 'Obat'),
                    'satuan'      => (string) ($it['satuan'] ?? 'unit'),
                    'harga_jual'  => (float) ($it['harga_jual'] ?? 0),
                ];
            }
        }
        usort($allocTargets, static fn ($a, $b) => ((int) $a['obat_id']) <=> ((int) $b['obat_id']));
        $items = $allocTargets;

        $now       = new DateTimeImmutable('now', $this->tz);
        $nowSql    = $now->format('Y-m-d H:i:s');
        $expiresAt = $now->modify('+4 hours')->format('Y-m-d H:i:s');
        $minExp    = $now->modify('+30 days')->format('Y-m-d');
        $depoId    = (int) $disp['depo_id'];
        $dispId    = (int) $disp['dispensing_id'];

        $attempts = 0;
        while ($attempts < 3) {
            $attempts++;
            $this->db->transBegin();
            try {
                if ($this->db->DBDriver === 'Postgre') {
                    $this->db->query("SET LOCAL lock_timeout = '2s'");
                }

                $allBeliLuar = true;
                $anyPartial  = false;
                $allocated   = [];

                foreach ($items as $it) {
                    $need = (int) $it['qty_diminta'];
                    $forUpdate = $this->db->DBDriver === 'Postgre' ? ' FOR UPDATE' : '';
                    $batches = $this->db->query(
                        "SELECT batch_id, no_batch, tgl_kadaluarsa, stok_fisik, stok_terkunci
                         FROM obat_stok_batch
                         WHERE obat_id = ? AND depo_id = ? AND tgl_kadaluarsa > ? AND stok_fisik > stok_terkunci
                         ORDER BY tgl_kadaluarsa ASC, batch_id ASC{$forUpdate}",
                        [(int) $it['obat_id'], $depoId, $minExp]
                    )->getResultArray();

                    $rem = $need;
                    foreach ($batches as $b) {
                        if ($rem <= 0) {
                            break;
                        }
                        $avail = (int) $b['stok_fisik'] - (int) $b['stok_terkunci'];
                        if ($avail <= 0) {
                            continue;
                        }
                        $take = min($rem, $avail);
                        $newLocked = (int) $b['stok_terkunci'] + $take;

                        $this->db->table('obat_stok_batch')->where('batch_id', (int) $b['batch_id'])->update([
                            'stok_terkunci' => $newLocked,
                            'updated_at'    => $nowSql,
                        ]);

                        $this->db->table('farmasi_dispensing_detail')->insert([
                            'dispensing_id'  => $dispId,
                            'resep_item_id'  => (int) $it['item_id'],
                            'batch_id'       => (int) $b['batch_id'],
                            'qty_terkunci'   => $take,
                            'qty_diserahkan' => 0,
                            'qty_beli_luar'  => 0,
                            'qty_retur'      => 0,
                            'harga_snapshot' => (float) $it['harga_jual'],
                        ]);

                        $this->db->table('mutasi_stok')->insert([
                            'batch_id'              => (int) $b['batch_id'],
                            'obat_id'               => (int) $it['obat_id'],
                            'depo_id'               => $depoId,
                            'jenis_mutasi'          => 'RESERVE',
                            'qty_delta'             => $take,
                            'stok_fisik_sesudah'    => (int) $b['stok_fisik'],
                            'stok_terkunci_sesudah' => $newLocked,
                            'ref_type'              => 'FARMASI_DISPENSING',
                            'ref_id'                => $dispId,
                            'actor_id'              => (int) $actorUser['id'],
                            'created_at'            => $nowSql,
                        ]);

                        $rem -= $take;
                        $allBeliLuar = false;
                        $allocated[] = $b['no_batch'] . " ({$take})";
                    }

                    if ($rem > 0) {
                        if (! $allowPartialOrBeliLuar) {
                            $this->db->transRollback();

                            return [
                                'ok'          => false,
                                'http_status' => 409,
                                'message'     => "STOK_TIDAK_CUKUP untuk {$it['nama_dagang']} (kurang {$rem} {$it['satuan']}). Pilih Klarifikasi ke Dokter atau Serah Sebagian/Beli Luar.",
                            ];
                        }
                        $anyPartial = true;
                        $this->db->table('farmasi_dispensing_detail')->insert([
                            'dispensing_id'  => $dispId,
                            'resep_item_id'  => (int) $it['item_id'],
                            'batch_id'       => null,
                            'qty_terkunci'   => 0,
                            'qty_diserahkan' => 0,
                            'qty_beli_luar'  => $rem,
                            'qty_retur'      => 0,
                            'harga_snapshot' => (float) $it['harga_jual'],
                        ]);
                    }
                }

                $newStatus = $allBeliLuar ? 'BELI_LUAR' : ($anyPartial ? 'DISERAHKAN_SEBAGIAN' : 'DISIAPKAN');
                $this->db->table('farmasi_dispensing')->where('dispensing_id', $dispId)->update([
                    'apoteker_id'       => (int) $actorUser['id'],
                    'status_dispensing' => $newStatus,
                    'lock_expires_at'   => $allBeliLuar ? null : $expiresAt,
                ]);

                if ($this->db->transStatus() === false) {
                    $this->db->transRollback();

                    return ['ok' => false, 'http_status' => 500, 'message' => 'Gagal menyimpan reservasi FEFO.'];
                }
                $this->db->transCommit();

                return [
                    'ok'          => true,
                    'http_status' => 200,
                    'message'     => "Alokasi FEFO selesai ({$newStatus}). Batch: " . (implode(', ', $allocated) ?: 'Beli Luar'),
                    'data'        => ['status_dispensing' => $newStatus, 'lock_expires_at' => $expiresAt],
                ];
            } catch (Throwable $e) {
                $this->db->transRollback();
                if (str_contains($e->getMessage(), '55P03') && $attempts < 3) {
                    usleep(random_int(50, 150) * 1000);
                    continue;
                }

                return ['ok' => false, 'http_status' => 409, 'message' => 'Konflik/timeout kunci FEFO: ' . $e->getMessage()];
            }
        }

        return ['ok' => false, 'http_status' => 409, 'message' => 'Gagal mengunci stok FEFO setelah 3x percobaan.'];
    }

    /**
     * FR-RX-04: Obat Selesai Disiapkan -> isi obat_siap_at, SIAP_SERAH, picu Task ID 7.
     *
     * @return array<string, mixed>
     */
    public function markReady(int $resepId, array $actorUser): array
    {
        $det = $this->getDetail($resepId);
        if (! $det['ok']) {
            return $det;
        }
        $disp = $det['data']['dispensing'];
        if (! in_array($disp['status_dispensing'], ['DISIAPKAN', 'DISERAHKAN_SEBAGIAN'], true)) {
            return ['ok' => false, 'http_status' => 422, 'message' => "Status {$disp['status_dispensing']} belum melalui penyiapan FEFO."];
        }

        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $this->db->table('farmasi_dispensing')->where('dispensing_id', (int) $disp['dispensing_id'])->update([
            'status_dispensing' => 'SIAP_SERAH',
            'obat_siap_at'      => $nowSql,
        ]);

        // Task 7 tepat saat obat_siap_at (bukan saat diserahkan_at)
        $this->outbox->enqueue(
            (string) $disp['kode_booking'],
            'BPJS_ANTROL',
            'TASK_7',
            ['kodebooking' => $disp['kode_booking'], 'taskid' => 7, 'waktu' => (int) round(microtime(true) * 1000)],
            'TASK7_' . $disp['kode_booking'] . '_RX_' . $resepId
        );

        return ['ok' => true, 'http_status' => 200, 'message' => 'Obat siap diserahkan (SIAP_SERAH) & Task 7 di-enqueue.'];
    }

    /**
     * FR-RX-04: Serahkan Obat + KIE -> verifikasi 2 identitas, DISPENSE_OUT, billing OBAT_FARMASI.
     *
     * @return array<string, mixed>
     */
    public function handoverAndKie(int $resepId, string $catatanKie, array $actorUser): array
    {
        $det = $this->getDetail($resepId);
        if (! $det['ok']) {
            return $det;
        }
        $disp    = $det['data']['dispensing'];
        $details = $det['data']['details'];
        if ($disp['status_dispensing'] !== 'SIAP_SERAH') {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Obat harus berstatus SIAP_SERAH sebelum diserahkan.'];
        }

        $nowSql  = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $dispId  = (int) $disp['dispensing_id'];
        $anyBeliLuar = false;

        $this->db->transBegin();
        try {
            foreach ($details as $d) {
                $qtyLock = (int) $d['qty_terkunci'];
                if ((int) $d['qty_beli_luar'] > 0) {
                    $anyBeliLuar = true;
                }
                if ($qtyLock <= 0 || empty($d['batch_id'])) {
                    continue;
                }
                $batchId = (int) $d['batch_id'];
                $b = $this->db->table('obat_stok_batch')->where('batch_id', $batchId)->get()->getRowArray();
                $newFisik  = max(0, (int) $b['stok_fisik'] - $qtyLock);
                $newLocked = max(0, (int) $b['stok_terkunci'] - $qtyLock);

                $this->db->table('obat_stok_batch')->where('batch_id', $batchId)->update([
                    'stok_fisik'    => $newFisik,
                    'stok_terkunci' => $newLocked,
                    'updated_at'    => $nowSql,
                ]);

                $this->db->table('farmasi_dispensing_detail')->where('disp_detail_id', (int) $d['disp_detail_id'])->update([
                    'qty_terkunci'   => 0,
                    'qty_diserahkan' => $qtyLock,
                ]);

                $this->db->table('mutasi_stok')->insert([
                    'batch_id'              => $batchId,
                    'obat_id'               => (int) $b['obat_id'],
                    'depo_id'               => (int) $disp['depo_id'],
                    'jenis_mutasi'          => 'DISPENSE_OUT',
                    'qty_delta'             => -$qtyLock,
                    'stok_fisik_sesudah'    => $newFisik,
                    'stok_terkunci_sesudah' => $newLocked,
                    'ref_type'              => 'FARMASI_DISPENSING',
                    'ref_id'                => $dispId,
                    'actor_id'              => (int) $actorUser['id'],
                    'created_at'            => $nowSql,
                ]);

                $harga = (float) $d['harga_snapshot'];
                $itemRow = $this->db->table('resep_order_item')->select('qty_hari_7, qty_hari_23')->where('item_id', (int) $d['resep_item_id'])->get()->getRowArray();
                $kronisTag = ($itemRow && (float) ($itemRow['qty_hari_23'] ?? 0) > 0)
                    ? ' [KLAIM_KRONIS_23: 7+' . (int) $itemRow['qty_hari_23'] . ' hr]'
                    : '';
                $this->db->table('billing_charges_draft')->insert([
                    'kunjungan_id'   => (int) $disp['kunjungan_id'],
                    'episode_id'     => (int) $disp['episode_id'],
                    'sumber_modul'   => 'OBAT_FARMASI',
                    'ref_id'         => (int) $d['disp_detail_id'],
                    'tarif_id'       => null,
                    'jenis_penjamin' => $disp['tipe_penjamin'] ?? 'UMUM',
                    'deskripsi'      => 'Obat: ' . $d['nama_dagang'] . ' (' . ($d['no_batch'] ?? '-') . ')' . $kronisTag,
                    'qty'            => $qtyLock,
                    'harga_satuan'   => $harga,
                    'subtotal'       => $harga * $qtyLock,
                    'status'         => 'READY_FOR_CASHIER',
                    'created_at'     => $nowSql,
                ]);
            }

            $this->db->table('billing_charges_draft')
                ->where(['episode_id' => (int) $disp['episode_id'], 'status' => 'DRAFT'])
                ->update(['status' => 'READY_FOR_CASHIER']);

            $finalStatus = $anyBeliLuar ? 'DISERAHKAN_SEBAGIAN' : 'DISERAHKAN';
            $this->db->table('farmasi_dispensing')->where('dispensing_id', $dispId)->update([
                'status_dispensing' => $finalStatus,
                'diserahkan_at'     => $nowSql,
                'catatan_kie'       => trim($catatanKie) ?: 'KIE 5 benar obat telah disampaikan',
            ]);

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();

                return ['ok' => false, 'http_status' => 500, 'message' => 'Gagal menyerahkan obat.'];
            }
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'http_status' => 500, 'message' => 'Error serah obat: ' . $e->getMessage()];
        }

        $this->outbox->enqueue(
            (string) $disp['kode_booking'],
            'SATUSEHAT',
            'FHIR_MEDICATION_DISPENSE',
            ['kodebooking' => $disp['kode_booking'], 'dispensing_id' => $dispId],
            'FHIR_DISP_' . $dispId
        );

        return ['ok' => true, 'http_status' => 200, 'message' => "Obat diserahkan ({$finalStatus}), kartu stok & tagihan kasir diperbarui."];
    }

    /**
     * FR-RX-05: Retur Obat -> RETUR_IN di mutasi_stok + VOID kredit tagihan.
     *
     * @return array<string, mixed>
     */
    public function processReturn(int $resepId, int $dispDetailId, int $qtyRetur, string $alasan, array $actorUser): array
    {
        if ($qtyRetur <= 0 || trim($alasan) === '') {
            return ['ok' => false, 'http_status' => 422, 'message' => 'qty_retur (>0) dan alasan retur wajib diisi.'];
        }
        $det = $this->getDetail($resepId);
        if (! $det['ok']) {
            return $det;
        }
        $disp = $det['data']['dispensing'];
        $line = $this->db->table('farmasi_dispensing_detail')->where(['disp_detail_id' => $dispDetailId, 'dispensing_id' => (int) $disp['dispensing_id']])->get()->getRowArray();
        if (! $line || empty($line['batch_id']) || $qtyRetur > ((int) $line['qty_diserahkan'] - (int) $line['qty_retur'])) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Item detail atau kuantitas retur tidak valid.'];
        }

        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $batch  = $this->db->table('obat_stok_batch')->where('batch_id', (int) $line['batch_id'])->get()->getRowArray();
        $newFisik = (int) $batch['stok_fisik'] + $qtyRetur;

        $this->db->transBegin();
        $this->db->table('obat_stok_batch')->where('batch_id', (int) $batch['batch_id'])->update([
            'stok_fisik' => $newFisik,
            'updated_at' => $nowSql,
        ]);
        $this->db->table('farmasi_dispensing_detail')->where('disp_detail_id', $dispDetailId)->update([
            'qty_retur' => (int) $line['qty_retur'] + $qtyRetur,
        ]);
        $this->db->table('mutasi_stok')->insert([
            'batch_id'              => (int) $batch['batch_id'],
            'obat_id'               => (int) $batch['obat_id'],
            'depo_id'               => (int) $disp['depo_id'],
            'jenis_mutasi'          => 'RETUR_IN',
            'qty_delta'             => $qtyRetur,
            'stok_fisik_sesudah'    => $newFisik,
            'stok_terkunci_sesudah' => (int) $batch['stok_terkunci'],
            'ref_type'              => 'FARMASI_RETUR',
            'ref_id'                => $dispDetailId,
            'actor_id'              => (int) $actorUser['id'],
            'created_at'            => $nowSql,
        ]);

        // Kredit / VOID tagihan obat
        $origCharge = $this->db->table('billing_charges_draft')
            ->where(['sumber_modul' => 'OBAT_FARMASI', 'ref_id' => $dispDetailId])
            ->get()
            ->getRowArray();
        $harga = (float) $line['harga_snapshot'];
        $this->db->table('billing_charges_draft')->insert([
            'kunjungan_id'      => (int) $disp['kunjungan_id'],
            'episode_id'        => (int) $disp['episode_id'],
            'sumber_modul'      => 'OBAT_FARMASI',
            'ref_id'            => $dispDetailId,
            'tarif_id'          => null,
            'jenis_penjamin'    => $disp['tipe_penjamin'] ?? 'UMUM',
            'deskripsi'         => 'VOID/Retur Obat: ' . trim($alasan),
            'qty'               => -$qtyRetur,
            'harga_satuan'      => $harga,
            'subtotal'          => -($harga * $qtyRetur),
            'status'            => 'VOID',
            'void_of_charge_id' => $origCharge ? (int) $origCharge['charge_id'] : null,
            'created_at'        => $nowSql,
        ]);
        $this->db->table('farmasi_dispensing')->where('dispensing_id', (int) $disp['dispensing_id'])->update(['status_dispensing' => 'RETUR']);
        $this->db->transCommit();

        return ['ok' => true, 'http_status' => 200, 'message' => "Retur {$qtyRetur} unit berhasil: RETUR_IN + kredit VOID tagihan tercatat."];
    }

    /**
     * FR-RX-05: Scheduled Job lepas stok_terkunci lewat lock_expires_at (TTL 4 jam).
     *
     * @return array<string, int>
     */
    public function releaseExpiredLocks(): array
    {
        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $expired = $this->db->table('farmasi_dispensing')
            ->whereIn('status_dispensing', ['DISIAPKAN', 'DISERAHKAN_SEBAGIAN'])
            ->where('lock_expires_at IS NOT NULL', null, false)
            ->where('lock_expires_at <=', $nowSql)
            ->get()
            ->getResultArray();

        $releasedCount = 0;
        foreach ($expired as $disp) {
            $dispId  = (int) $disp['dispensing_id'];
            $details = $this->db->table('farmasi_dispensing_detail')->where('dispensing_id', $dispId)->where('qty_terkunci >', 0)->get()->getResultArray();

            $this->db->transBegin();
            foreach ($details as $d) {
                if (empty($d['batch_id'])) {
                    continue;
                }
                $b         = $this->db->table('obat_stok_batch')->where('batch_id', (int) $d['batch_id'])->get()->getRowArray();
                $qtyLock   = (int) $d['qty_terkunci'];
                $newLocked = max(0, (int) $b['stok_terkunci'] - $qtyLock);

                $this->db->table('obat_stok_batch')->where('batch_id', (int) $b['batch_id'])->update([
                    'stok_terkunci' => $newLocked,
                    'updated_at'    => $nowSql,
                ]);
                $this->db->table('farmasi_dispensing_detail')->where('disp_detail_id', (int) $d['disp_detail_id'])->update(['qty_terkunci' => 0]);
                $this->db->table('mutasi_stok')->insert([
                    'batch_id'              => (int) $b['batch_id'],
                    'obat_id'               => (int) $b['obat_id'],
                    'depo_id'               => (int) $disp['depo_id'],
                    'jenis_mutasi'          => 'RELEASE_EXPIRED',
                    'qty_delta'             => -$qtyLock,
                    'stok_fisik_sesudah'    => (int) $b['stok_fisik'],
                    'stok_terkunci_sesudah' => $newLocked,
                    'ref_type'              => 'FARMASI_EXPIRED',
                    'ref_id'                => $dispId,
                    'actor_id'              => (int) ($disp['apoteker_id'] ?? 1),
                    'created_at'            => $nowSql,
                ]);
            }
            $this->db->table('farmasi_dispensing')->where('dispensing_id', $dispId)->update(['status_dispensing' => 'KEDALUWARSA']);
            $this->db->transCommit();
            $releasedCount++;
        }

        return ['expired_released' => $releasedCount];
    }
}

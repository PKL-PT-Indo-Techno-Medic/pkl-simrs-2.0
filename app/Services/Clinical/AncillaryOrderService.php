<?php

namespace App\Services\Clinical;

use App\Services\AuditTrailService;
use App\Services\BridgingOutboxService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Throwable;

class AncillaryOrderService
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
    public function listCatalog(?string $unit = null): array
    {
        $b = $this->db->table('master_pemeriksaan_penunjang m')
            ->select('m.*, t.tarif_total')
            ->join('master_tarif_layanan t', 't.tarif_id = m.tarif_id', 'left')
            ->where('m.status_aktif', true);

        if ($unit !== null && $unit !== '') {
            $b->where('m.unit_penunjang', strtoupper(trim($unit)));
        }

        return $b->orderBy('m.unit_penunjang', 'ASC')->orderBy('m.nama_pemeriksaan', 'ASC')->get()->getResultArray();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listOrdersForEpisode(int $episodeId): array
    {
        $orders = $this->db->table('penunjang_order po')
            ->select('po.*, u.nama_lengkap AS validator_nama')
            ->join('users u', 'u.id = po.petugas_validasi_id', 'left')
            ->where('po.episode_id', $episodeId)
            ->orderBy('po.order_penunjang_id', 'DESC')
            ->get()->getResultArray();

        foreach ($orders as &$o) {
            $o['is_locked'] = $this->toBool($o['is_locked'] ?? false);
            $o['items'] = $this->db->table('penunjang_order_item poi')
                ->select('poi.*, m.kode_pemeriksaan, m.nama_pemeriksaan')
                ->join('master_pemeriksaan_penunjang m', 'm.pemeriksaan_id = poi.pemeriksaan_id', 'inner')
                ->where('poi.order_penunjang_id', (int) $o['order_penunjang_id'])
                ->orderBy('poi.item_penunjang_id', 'ASC')
                ->get()->getResultArray();
        }
        unset($o);

        return $orders;
    }

    /**
     * @param list<int|string> $pemeriksaanIds
     * @param array<string, mixed> $actorUser
     *
     * @return array<string, mixed>
     */
    public function createOrder(
        int $episodeId,
        string $unitPenunjang,
        array $pemeriksaanIds,
        string $indikasiKlinis,
        string $prioritas,
        array $actorUser,
        string $ipAddress
    ): array {
        $unit = strtoupper(trim($unitPenunjang));
        $prio = strtoupper(trim($prioritas ?: 'RUTIN'));
        if (! in_array($unit, ['LAB', 'RADIOLOGI', 'REHAB'], true)) {
            throw new DomainException('Unit penunjang tidak valid (LAB / RADIOLOGI / REHAB).');
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $pemeriksaanIds), static fn (int $v) => $v > 0)));
        if ($ids === []) {
            throw new DomainException('Minimal pilih 1 item pemeriksaan penunjang.');
        }
        if (trim($indikasiKlinis) === '') {
            throw new DomainException('Indikasi klinis wajib diisi.');
        }

        $ep = $this->db->table('episode_poli ep')
            ->select('ep.*, r.pasien_id, r.kode_booking')
            ->join('registrasi_antrean r', 'r.id = ep.kunjungan_id', 'inner')
            ->where('ep.episode_id', $episodeId)
            ->get()->getRowArray();

        if (! $ep) {
            throw new DomainException("Episode #{$episodeId} tidak ditemukan.");
        }

        ClinicalStateMachine::assertTransition((string) $ep['status_episode'], 'MENUNGGU_PENUNJANG');

        $masters = $this->db->table('master_pemeriksaan_penunjang')
            ->whereIn('pemeriksaan_id', $ids)
            ->where('unit_penunjang', $unit)
            ->where('status_aktif', true)
            ->get()->getResultArray();

        if (count($masters) !== count($ids)) {
            throw new DomainException('Terdapat item pemeriksaan yang tidak sesuai unit atau tidak aktif.');
        }

        $noOrder = sprintf('PNJ-%s-%s-%04d', substr($unit, 0, 3), date('Ymd'), random_int(1000, 9999));
        $nowSql  = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:sP');

        $this->db->transBegin();
        try {
            $this->db->table('penunjang_order')->insert([
                'no_order'           => $noOrder,
                'episode_id'         => $episodeId,
                'kunjungan_id'       => (int) $ep['kunjungan_id'],
                'pasien_id'          => (int) $ep['pasien_id'],
                'dokter_pengirim_id' => (int) $ep['dokter_id'],
                'unit_penunjang'     => $unit,
                'prioritas'          => $prio === 'CITO' ? 'CITO' : 'RUTIN',
                'indikasi_klinis'    => trim($indikasiKlinis),
                'status_order'       => 'DIMINTA',
                'waktu_diminta'      => $nowSql,
            ]);
            $orderId = (int) $this->db->insertID();

            foreach ($masters as $m) {
                $this->db->table('penunjang_order_item')->insert([
                    'order_penunjang_id' => $orderId,
                    'pemeriksaan_id'     => (int) $m['pemeriksaan_id'],
                    'satuan'             => $m['satuan'],
                    'nilai_rujukan'      => $m['nilai_rujukan'],
                    'updated_at'         => $nowSql,
                ]);
            }

            $fromState = (string) $ep['status_episode'];
            $this->db->table('episode_poli')
                ->where('episode_id', $episodeId)
                ->update(['status_episode' => 'MENUNGGU_PENUNJANG']);

            $this->db->table('klinis_status_history')->insert([
                'domain'     => 'EPISODE',
                'ref_id'     => $episodeId,
                'from_state' => $fromState,
                'to_state'   => 'MENUNGGU_PENUNJANG',
                'actor_id'   => (int) ($actorUser['id'] ?? 0),
                'actor_role' => strtoupper((string) ($actorUser['kode_role'] ?? 'DOKTER')),
                'reason'     => "E-Order Penunjang {$unit}: {$noOrder}",
                'created_at' => (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s'),
            ]);

            $this->outbox->enqueue(
                (string) $ep['kode_booking'],
                'SATUSEHAT_FHIR',
                'ServiceRequest',
                ['no_order' => $noOrder, 'unit' => $unit, 'episode_id' => $episodeId, 'prioritas' => $prio],
                'FHIR_SR_' . $noOrder
            );

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new DomainException('Gagal menyimpan E-Order penunjang.');
            }
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->audit->record(
            (int) ($actorUser['id'] ?? 0),
            'PENUNJANG_CREATE',
            'penunjang_order',
            $orderId,
            null,
            ['no_order' => $noOrder, 'unit' => $unit, 'episode_id' => $episodeId],
            $ipAddress
        );

        return [
            'order_penunjang_id' => $orderId,
            'no_order'           => $noOrder,
            'unit_penunjang'     => $unit,
            'status_episode'     => 'MENUNGGU_PENUNJANG',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listQueue(?string $unit = null, ?string $status = null): array
    {
        $b = $this->db->table('penunjang_order po')
            ->select(
                'po.*, r.kode_booking, r.no_rawat, ps.no_rm, ps.nama_lengkap, '
                . 'pl.nama_poli, d.nama_dokter, sv.perlu_isolasi_ppi, akl.kewaspadaan_ppi'
            )
            ->join('registrasi_antrean r', 'r.id = po.kunjungan_id', 'inner')
            ->join('pasien ps', 'ps.id = po.pasien_id', 'inner')
            ->join('episode_poli ep', 'ep.episode_id = po.episode_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep.poli_id', 'inner')
            ->join('dokter d', 'd.id = po.dokter_pengirim_id', 'inner')
            ->join('skrining_visual_awal sv', 'sv.registrasi_id = r.id', 'left')
            ->join('asesmen_perawat ap', 'ap.episode_id = ep.episode_id', 'left')
            ->join('asesmen_keperawatan_lanjutan akl', 'akl.asesmen_id = ap.asesmen_id', 'left');

        if ($unit !== null && $unit !== '') {
            $b->where('po.unit_penunjang', strtoupper(trim($unit)));
        }
        if ($status !== null && $status !== '') {
            $b->where('po.status_order', strtoupper(trim($status)));
        }

        $rows = $b->orderBy("CASE WHEN po.prioritas = 'CITO' THEN 0 ELSE 1 END", 'ASC', false)
            ->orderBy('po.waktu_diminta', 'ASC')
            ->limit(100)
            ->get()->getResultArray();

        foreach ($rows as &$r) {
            $r['is_locked']         = $this->toBool($r['is_locked'] ?? false);
            $r['perlu_isolasi_ppi'] = $this->toBool($r['perlu_isolasi_ppi'] ?? false);
            $r['kewaspadaan_ppi']   = (string) ($r['kewaspadaan_ppi'] ?? ($r['perlu_isolasi_ppi'] ? 'DROPLET' : 'STANDAR'));
        }
        unset($r);

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOrderDetail(int $orderPenunjangId): ?array
    {
        $order = $this->db->table('penunjang_order po')
            ->select(
                'po.*, r.kode_booking, r.no_rawat, ps.no_rm, ps.nama_lengkap, ps.tgl_lahir, ps.jenis_kelamin, '
                . 'pl.nama_poli, d.nama_dokter, ep.status_episode, sv.perlu_isolasi_ppi, akl.kewaspadaan_ppi'
            )
            ->join('registrasi_antrean r', 'r.id = po.kunjungan_id', 'inner')
            ->join('pasien ps', 'ps.id = po.pasien_id', 'inner')
            ->join('episode_poli ep', 'ep.episode_id = po.episode_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep.poli_id', 'inner')
            ->join('dokter d', 'd.id = po.dokter_pengirim_id', 'inner')
            ->join('skrining_visual_awal sv', 'sv.registrasi_id = r.id', 'left')
            ->join('asesmen_perawat ap', 'ap.episode_id = ep.episode_id', 'left')
            ->join('asesmen_keperawatan_lanjutan akl', 'akl.asesmen_id = ap.asesmen_id', 'left')
            ->where('po.order_penunjang_id', $orderPenunjangId)
            ->get()->getRowArray();

        if (! $order) {
            return null;
        }

        $order['is_locked']         = $this->toBool($order['is_locked'] ?? false);
        $order['perlu_isolasi_ppi'] = $this->toBool($order['perlu_isolasi_ppi'] ?? false);
        $order['kewaspadaan_ppi']   = (string) ($order['kewaspadaan_ppi'] ?? ($order['perlu_isolasi_ppi'] ? 'DROPLET' : 'STANDAR'));
        $order['items'] = $this->db->table('penunjang_order_item poi')
            ->select('poi.*, m.kode_pemeriksaan, m.nama_pemeriksaan, m.kode_loinc')
            ->join('master_pemeriksaan_penunjang m', 'm.pemeriksaan_id = poi.pemeriksaan_id', 'inner')
            ->where('poi.order_penunjang_id', $orderPenunjangId)
            ->orderBy('poi.item_penunjang_id', 'ASC')
            ->get()->getResultArray();

        return $order;
    }

    /**
     * Terima & mulai proses order penunjang.
     *
     * @param array<string, mixed> $actorUser
     *
     * @return array<string, mixed>
     */
    public function acceptOrder(int $orderPenunjangId, array $actorUser, string $ipAddress): array
    {
        $order = $this->db->table('penunjang_order')->where('order_penunjang_id', $orderPenunjangId)->get()->getRowArray();
        if (! $order) {
            throw new DomainException("Order penunjang #{$orderPenunjangId} tidak ditemukan.");
        }
        if ($this->toBool($order['is_locked'] ?? false)) {
            throw new DomainException('Order sudah tervalidasi & terkunci permanen.');
        }

        $next = $order['status_order'] === 'DIMINTA' ? 'DITERIMA' : 'DIPROSES';
        $this->db->table('penunjang_order')
            ->where('order_penunjang_id', $orderPenunjangId)
            ->update(['status_order' => $next]);

        $this->audit->record(
            (int) ($actorUser['id'] ?? 0),
            'PENUNJANG_ACCEPT',
            'penunjang_order',
            $orderPenunjangId,
            ['status_order' => $order['status_order']],
            ['status_order' => $next],
            $ipAddress
        );

        return ['order_penunjang_id' => $orderPenunjangId, 'status_order' => $next];
    }

    /**
     * Validasi & kunci hasil penunjang -> auto-billing + HASIL_PENUNJANG_SIAP (re-visit dokter hari sama).
     *
     * @param array<int|string, array<string, mixed>> $resultsByItemId
     * @param array<string, mixed> $actorUser
     *
     * @return array<string, mixed>
     */
    public function validateResults(
        int $orderPenunjangId,
        array $resultsByItemId,
        array $actorUser,
        string $ipAddress
    ): array {
        $order = $this->db->table('penunjang_order po')
            ->select('po.*, r.kode_booking, pj.tipe_penjamin, ep.status_episode')
            ->join('registrasi_antrean r', 'r.id = po.kunjungan_id', 'inner')
            ->join('penjamin pj', 'pj.id = r.penjamin_id', 'inner')
            ->join('episode_poli ep', 'ep.episode_id = po.episode_id', 'inner')
            ->where('po.order_penunjang_id', $orderPenunjangId)
            ->get()->getRowArray();

        if (! $order) {
            throw new DomainException("Order penunjang #{$orderPenunjangId} tidak ditemukan.");
        }
        if ($this->toBool($order['is_locked'] ?? false)) {
            throw new DomainException('Hasil penunjang sudah tervalidasi & terkunci permanen.');
        }

        $items = $this->db->table('penunjang_order_item poi')
            ->select('poi.*, m.tarif_id, m.nama_pemeriksaan, t.tarif_total, t.nama_layanan')
            ->join('master_pemeriksaan_penunjang m', 'm.pemeriksaan_id = poi.pemeriksaan_id', 'inner')
            ->join('master_tarif_layanan t', 't.tarif_id = m.tarif_id', 'left')
            ->where('poi.order_penunjang_id', $orderPenunjangId)
            ->get()->getResultArray();

        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $nowTz  = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:sP');

        $this->db->transBegin();
        try {
            $sumberModul = 'PENUNJANG_' . ($order['unit_penunjang'] === 'RADIOLOGI' ? 'RAD' : $order['unit_penunjang']);

            foreach ($items as $it) {
                $iid = (int) $it['item_penunjang_id'];
                $in  = $resultsByItemId[$iid] ?? ($resultsByItemId[(string) $iid] ?? null);
                if (! $in || trim((string) ($in['hasil_nilai'] ?? '')) === '') {
                    throw new DomainException("Hasil untuk {$it['nama_pemeriksaan']} wajib diisi.");
                }
                $flag = strtoupper(trim((string) ($in['flag_abnormal'] ?? 'NORMAL')));
                if (! in_array($flag, ['NORMAL', 'TINGGI', 'RENDAH', 'KRITIS'], true)) {
                    $flag = 'NORMAL';
                }

                $this->db->table('penunjang_order_item')
                    ->where('item_penunjang_id', $iid)
                    ->update([
                        'hasil_nilai'     => trim((string) $in['hasil_nilai']),
                        'flag_abnormal'   => $flag,
                        'kesan_expertise' => trim((string) ($in['kesan_expertise'] ?? '')) ?: null,
                        'updated_at'      => $nowTz,
                    ]);

                if (! empty($it['tarif_id'])) {
                    $harga = (float) ($it['tarif_total'] ?? 0);
                    $this->db->table('billing_charges_draft')->insert([
                        'kunjungan_id'   => (int) $order['kunjungan_id'],
                        'episode_id'     => (int) $order['episode_id'],
                        'sumber_modul'   => $sumberModul,
                        'ref_id'         => $iid,
                        'tarif_id'       => (int) $it['tarif_id'],
                        'jenis_penjamin' => $order['tipe_penjamin'] ?? 'UMUM',
                        'deskripsi'      => $it['nama_layanan'] ?? $it['nama_pemeriksaan'],
                        'qty'            => 1,
                        'harga_satuan'   => $harga,
                        'subtotal'       => $harga,
                        'status'         => 'READY_FOR_CASHIER',
                        'created_at'     => $nowSql,
                    ]);
                }
            }

            $this->db->table('penunjang_order')
                ->where('order_penunjang_id', $orderPenunjangId)
                ->update([
                    'status_order'        => 'TERVALIDASI',
                    'petugas_validasi_id' => (int) ($actorUser['id'] ?? 0),
                    'waktu_tervalidasi'   => $nowTz,
                    'is_locked'           => true,
                ]);

            // Jika seluruh order aktif pada episode ini selesai & episode menunggu penunjang -> HASIL_PENUNJANG_SIAP
            $openOrders = $this->db->table('penunjang_order')
                ->where('episode_id', (int) $order['episode_id'])
                ->whereIn('status_order', ['DIMINTA', 'DITERIMA', 'DIPROSES'])
                ->countAllResults();

            $nextEpStatus = (string) $order['status_episode'];
            if ($openOrders === 0 && $nextEpStatus === 'MENUNGGU_PENUNJANG') {
                ClinicalStateMachine::assertTransition($nextEpStatus, 'HASIL_PENUNJANG_SIAP');
                $this->db->table('episode_poli')
                    ->where('episode_id', (int) $order['episode_id'])
                    ->update(['status_episode' => 'HASIL_PENUNJANG_SIAP']);
                $this->db->table('klinis_status_history')->insert([
                    'domain'     => 'EPISODE',
                    'ref_id'     => (int) $order['episode_id'],
                    'from_state' => 'MENUNGGU_PENUNJANG',
                    'to_state'   => 'HASIL_PENUNJANG_SIAP',
                    'actor_id'   => (int) ($actorUser['id'] ?? 0),
                    'actor_role' => strtoupper((string) ($actorUser['kode_role'] ?? 'PENUNJANG_MEDIS')),
                    'reason'     => "Seluruh hasil penunjang tervalidasi ({$order['no_order']})",
                    'created_at' => $nowSql,
                ]);
                $nextEpStatus = 'HASIL_PENUNJANG_SIAP';
            }

            $this->outbox->enqueue(
                (string) $order['kode_booking'],
                'SATUSEHAT_FHIR',
                'DiagnosticReport',
                ['no_order' => $order['no_order'], 'order_penunjang_id' => $orderPenunjangId],
                'FHIR_DR_' . $order['no_order']
            );

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new DomainException('Gagal memvalidasi hasil penunjang.');
            }
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->audit->record(
            (int) ($actorUser['id'] ?? 0),
            'PENUNJANG_VALIDATE',
            'penunjang_order',
            $orderPenunjangId,
            ['status_order' => $order['status_order']],
            ['status_order' => 'TERVALIDASI', 'episode_status' => $nextEpStatus],
            $ipAddress
        );

        return [
            'order_penunjang_id' => $orderPenunjangId,
            'status_order'       => 'TERVALIDASI',
            'status_episode'     => $nextEpStatus,
        ];
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['t', 'true', '1', 'yes', 'on'], true);
    }
}

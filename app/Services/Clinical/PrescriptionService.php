<?php

namespace App\Services\Clinical;

use App\Services\AuditTrailService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DomainException;

class PrescriptionService
{
    private BaseConnection $db;
    private CdssEvaluationService $cdssService;
    private EpisodeService $episodeService;
    private DoctorExamService $doctorService;
    private ClinicalOutboxService $outboxService;
    private BillingStagingService $billingService;
    private AuditTrailService $auditTrail;

    public function __construct()
    {
        $this->db             = Database::connect();
        $this->cdssService    = new CdssEvaluationService();
        $this->episodeService = new EpisodeService();
        $this->doctorService  = new DoctorExamService();
        $this->outboxService  = new ClinicalOutboxService();
        $this->billingService = new BillingStagingService();
        $this->auditTrail     = new AuditTrailService();
    }

    /**
     * Terbitkan & kunci order resep (v1 atau revisi v+1). Stok 0 TIDAK memblokir SOAP maupun order.
     */
    public function createAndSendOrder(int $episodeId, array $items, ?string $alasanOverride, array $actorUser, string $ipAddress, ?int $parentResepId = null): array
    {
        if (empty($items)) {
            throw new DomainException('Daftar item obat tidak boleh kosong.');
        }
        $dokterId = $this->doctorService->resolveDokterIdOrFail((int) $actorUser['id']);
        $ep       = $this->episodeService->getEpisodeOrFail($episodeId);
        if ((int) $ep['dokter_id'] !== $dokterId) {
            throw new DomainException('IDOR_BLOCKED: Episode bukan milik dokter ini.');
        }

        // 1. Evaluasi CDSS Otoritatif di Server
        $cdss = $this->cdssService->evaluate($episodeId, $items);
        if ($cdss['has_hard_stop'] && trim((string) $alasanOverride) === '') {
            return [
                'blocked_by_cdss' => true,
                'http_status'     => 422,
                'message'         => 'Resep ditahan oleh CDSS (HARD_STOP). Ganti obat atau isi alasan_override medis wajib.',
                'cdss'            => $cdss,
            ];
        }

        $versiKe = 1;
        if ($parentResepId) {
            $parent = $this->db->table('resep_order')->where('resep_id', $parentResepId)->get()->getRowArray();
            if (! $parent || $parent['status_order'] !== 'KLARIFIKASI') {
                throw new DomainException('Revisi hanya dapat dibuat dari resep berstatus KLARIFIKASI.');
            }
            $versiKe = (int) $parent['versi_ke'] + 1;
        }

        $hasRacikan = false;
        foreach ($items as $it) {
            if (strtoupper((string) ($it['jenis_item'] ?? 'NON_RACIKAN')) === 'RACIKAN') {
                $hasRacikan = true;
            }
        }
        $tipeBpjs = $hasRacikan ? 'RACIKAN' : 'NON_RACIKAN';
        $noResep  = 'RX-' . date('Ymd') . '-' . $episodeId . '-V' . $versiKe . '-' . random_int(100, 999);
        $noAntreF = ($hasRacikan ? 'FR' : 'FN') . '-' . str_pad((string) random_int(1, 999), 3, '0', STR_PAD_LEFT);

        $this->db->transBegin();
        try {
            if ($parentResepId) {
                // Whitelist trigger mengizinkan transisi KLARIFIKASI -> DIREVISI
                $this->db->table('resep_order')->where('resep_id', $parentResepId)->update(['status_order' => 'DIREVISI']);
                $this->db->table('resep_klarifikasi')->where('resep_id', $parentResepId)->where('status_tindak_lanjut', 'OPEN')->update(['status_tindak_lanjut' => 'RESOLVED_REVISI']);
                $this->episodeService->recordStatusHistory('RESEP', $parentResepId, 'KLARIFIKASI', 'DIREVISI', $actorUser, "Digantikan oleh versi {$versiKe}");
            }

            $hash = hash('sha256', json_encode([$noResep, $episodeId, $items]));
            $this->db->table('resep_order')->insert([
                'no_resep'           => $noResep,
                'episode_id'         => $episodeId,
                'dokter_id'          => $dokterId,
                'versi_ke'           => $versiKe,
                'parent_resep_id'    => $parentResepId,
                'status_order'       => 'DIKIRIM',
                'tipe_antrean_bpjs'  => $tipeBpjs,
                'no_antrean_farmasi' => $noAntreF,
                'is_locked'          => false, // Insert item dulu, lalu kunci di akhir transaksi
                'signed_at'          => date('Y-m-d H:i:sP'),
                'integrity_hash'     => $hash,
            ]);
            $resepId = (int) $this->db->insertID();

            foreach ($items as $it) {
                $this->db->table('resep_order_item')->insert([
                    'resep_id'               => $resepId,
                    'jenis_item'             => strtoupper((string) ($it['jenis_item'] ?? 'NON_RACIKAN')),
                    'group_racikan'          => $it['group_racikan'] ?? null,
                    'obat_id'                => (int) $it['obat_id'],
                    'dosis_per_pakai_mg'     => (float) $it['dosis_per_pakai_mg'],
                    'frekuensi_per_hari'     => (float) $it['frekuensi_per_hari'],
                    'signa_terstruktur'      => (string) $it['signa_terstruktur'],
                    'durasi_hari'            => (int) ($it['durasi_hari'] ?? 3),
                    'qty_diminta'            => (float) $it['qty_diminta'],
                    'is_fornas_override'     => (bool) ($it['is_fornas_override'] ?? false),
                    'alasan_fornas_override' => $it['alasan_fornas_override'] ?? null,
                ]);
            }

            // Kunci permanen resep_order + seluruh resep_order_item
            $this->db->table('resep_order')->where('resep_id', $resepId)->update(['is_locked' => true]);

            // Catat cdss_override_log jika ada HARD_STOP yang di-override
            if ($cdss['has_hard_stop']) {
                foreach ($cdss['findings'] as $f) {
                    if ($f['tingkat'] === 'HARD_STOP') {
                        $this->db->table('cdss_override_log')->insert([
                            'resep_id'         => $resepId,
                            'jenis_peringatan' => $f['jenis_peringatan'],
                            'tingkat'          => 'HARD_STOP',
                            'detail_jsonb'     => json_encode($f),
                            'dokter_id'        => $dokterId,
                            'alasan_override'  => trim((string) $alasanOverride),
                        ]);
                    }
                }
            }

            $this->episodeService->recordStatusHistory('RESEP', $resepId, 'DRAFT', 'DIKIRIM', $actorUser, "Order resep v{$versiKe}");

            // Enqueue BPJS antrean/farmasi/add (sebelum Task 6) & FHIR MedicationRequest
            $this->outboxService->enqueue(
                (int) $ep['registrasi_id'],
                $ep['kode_booking'],
                'BPJS_ANTROL',
                'ANTREAN_FARMASI_ADD',
                [
                    'kodebooking'  => $ep['kode_booking'],
                    'jenisresep'   => $hasRacikan ? 'racikan' : 'non racikan',
                    'nomorantrean' => $noAntreF,
                    'keterangan'   => 'Order resep ' . $noResep,
                ],
                "BPJS_FARM_ADD_{$ep['kode_booking']}_V{$versiKe}"
            );
            $this->outboxService->enqueue(
                (int) $ep['registrasi_id'],
                $ep['kode_booking'],
                'SATUSEHAT',
                'FHIR_MEDICATION_REQUEST',
                ['resep_id' => $resepId, 'no_resep' => $noResep, 'no_rm' => $ep['no_rm']],
                "FHIR_MEDREQ_{$noResep}"
            );

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->auditTrail->record((int) $actorUser['id'], 'CREATE_RESEP', 'resep_order', $resepId, null, ['no_resep' => $noResep, 'versi_ke' => $versiKe], $ipAddress);

        return [
            'blocked_by_cdss' => false,
            'http_status'     => 201,
            'resep_id'        => $resepId,
            'no_resep'        => $noResep,
            'versi_ke'        => $versiKe,
            'cdss'            => $cdss,
        ];
    }

    public function cancelOrder(int $resepId, string $alasan, array $actorUser, string $ipAddress): array
    {
        $order = $this->db->table('resep_order')->where('resep_id', $resepId)->get()->getRowArray();
        if (! $order || ! in_array($order['status_order'], ['DIKIRIM', 'KLARIFIKASI'], true)) {
            throw new DomainException('Resep hanya bisa dibatalkan pada status DIKIRIM atau KLARIFIKASI.');
        }

        $disp = $this->db->table('farmasi_dispensing')->where('resep_id', $resepId)->get()->getRowArray();
        if ($disp && in_array($disp['status_dispensing'], ['DISIAPKAN', 'SIAP_SERAH', 'DISERAHKAN', 'DISERAHKAN_SEBAGIAN'], true)) {
            throw new DomainException('Resep sudah masuk tahap penyiapan/penyerahan, gunakan mekanisme Retur.');
        }

        $this->db->transBegin();
        $this->db->table('resep_order')->where('resep_id', $resepId)->update(['status_order' => 'BATAL']);
        if ($disp) {
            $this->db->table('farmasi_dispensing')->where('dispensing_id', $disp['dispensing_id'])->update(['status_dispensing' => 'BATAL']);
        }
        $this->db->table('resep_klarifikasi')->where('resep_id', $resepId)->where('status_tindak_lanjut', 'OPEN')->update(['status_tindak_lanjut' => 'RESOLVED_BATAL']);
        $this->episodeService->recordStatusHistory('RESEP', $resepId, $order['status_order'], 'BATAL', $actorUser, $alasan);
        $this->billingService->markReadyForCashierIfEligible((int) $order['episode_id']);
        $this->db->transCommit();

        $this->auditTrail->record((int) $actorUser['id'], 'CANCEL_RESEP', 'resep_order', $resepId, ['status' => $order['status_order']], ['status' => 'BATAL', 'alasan' => $alasan], $ipAddress);

        return ['resep_id' => $resepId, 'status_order' => 'BATAL'];
    }
}

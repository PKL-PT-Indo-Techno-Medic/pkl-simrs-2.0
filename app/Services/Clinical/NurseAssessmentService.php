<?php

namespace App\Services\Clinical;

use App\Services\AuditTrailService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DomainException;

class NurseAssessmentService
{
    private BaseConnection $db;
    private EpisodeService $episodeService;
    private ClinicalOutboxService $outboxService;
    private AuditTrailService $auditTrail;

    public function __construct()
    {
        $this->db             = Database::connect();
        $this->episodeService = new EpisodeService();
        $this->outboxService  = new ClinicalOutboxService();
        $this->auditTrail     = new AuditTrailService();
    }

    /**
     * Evaluasi TTV berbasis usia dalam hari terhadap master_referensi_ttv.
     */
    public function evaluateVitalsByAge(?string $tglLahir, array $vitals): array
    {
        $usiaHari = 9125; // fallback 25 th bila tgl_lahir kosong (darurat)
        if ($tglLahir) {
            $diff     = (new \DateTimeImmutable($tglLahir))->diff(new \DateTimeImmutable('today'));
            $usiaHari = $diff->invert ? 0 : (int) $diff->days;
        }

        $map = [
            'SISTOL'  => $vitals['sistol'] ?? null,
            'DIASTOL' => $vitals['diastol'] ?? null,
            'NADI'    => $vitals['nadi'] ?? null,
            'SUHU'    => $vitals['suhu'] ?? null,
            'RR'      => $vitals['rr'] ?? null,
            'SPO2'    => $vitals['spo2'] ?? null,
        ];

        $findings = [];
        $hasCritical = false;

        foreach ($map as $param => $val) {
            if ($val === null || $val === '') {
                continue;
            }
            $num = (float) $val;
            $ref = $this->db->query("
                SELECT kritis_rendah, normal_min, normal_max, kritis_tinggi
                FROM master_referensi_ttv
                WHERE parameter = ? AND status_aktif = TRUE
                  AND ? BETWEEN usia_min_hari AND usia_max_hari
                LIMIT 1
            ", [$param, $usiaHari])->getRowArray();

            if (! $ref) {
                $findings[$param] = ['nilai' => $num, 'status' => 'TIDAK_DIPERIKSA'];
                continue;
            }

            $status = 'NORMAL';
            if (($ref['kritis_rendah'] !== null && $num < (float) $ref['kritis_rendah']) ||
                ($ref['kritis_tinggi'] !== null && $num > (float) $ref['kritis_tinggi'])) {
                $status = 'KRITIS';
                $hasCritical = true;
            } elseif ($num < (float) $ref['normal_min'] || $num > (float) $ref['normal_max']) {
                $status = 'ABNORMAL';
            }
            $findings[$param] = ['nilai' => $num, 'status' => $status, 'batas_normal' => [$ref['normal_min'], $ref['normal_max']]];
        }

        return ['usia_hari' => $usiaHari, 'has_critical' => $hasCritical, 'detail' => $findings];
    }

    /**
     * Simpan & kunci asesmen perawat -> SIAP_DOKTER (atau kembalikan peringatan kritis bila zona merah).
     */
    public function saveAndLockAssessment(int $episodeId, array $input, array $actorUser, string $ipAddress): array
    {
        $ep = $this->episodeService->getEpisodeOrFail($episodeId);
        if ($ep['status_episode'] !== 'ASESMEN_PERAWAT') {
            throw new DomainException('Episode harus berada pada status ASESMEN_PERAWAT.');
        }

        $eval = $this->evaluateVitalsByAge($ep['tgl_lahir'], $input);
        if ($eval['has_critical'] && empty($input['konfirmasi_tetap_poli'])) {
            return [
                'critical_alert' => true,
                'message'        => 'TTV masuk ZONA KRITIS! Direkomendasikan ESKALASI_IGD segera.',
                'evaluasi_ttv'   => $eval,
            ];
        }

        // Validasi konfirmasi alergi eksplisit
        $konfirmasiAlergi = (string) ($input['status_konfirmasi_alergi'] ?? '');
        if (! in_array($konfirmasiAlergi, ['ADA_ALERGI', 'TIDAK_ADA_ALERGI', 'TIDAK_DIKETAHUI_PASIEN'], true)) {
            throw new DomainException('Field status_konfirmasi_alergi wajib dipilih secara eksplisit.');
        }

        // Validasi hamil/menyusui wajib untuk perempuan 12–55 tahun (4380–20075 hari)
        $isPerempuanUsiaSubur = strtoupper((string) $ep['jenis_kelamin']) === 'P'
            && $eval['usia_hari'] >= 4380 && $eval['usia_hari'] <= 20075;
        $statusHamil    = (string) ($input['status_hamil'] ?? ($isPerempuanUsiaSubur ? '' : 'TIDAK'));
        $statusMenyusui = (string) ($input['status_menyusui'] ?? ($isPerempuanUsiaSubur ? '' : 'TIDAK'));

        if ($isPerempuanUsiaSubur && ($statusHamil === '' || $statusMenyusui === '')) {
            throw new DomainException('Status hamil dan menyusui wajib diisi untuk pasien perempuan usia 12-55 tahun.');
        }

        $bb  = (float) $input['bb_kg'];
        $tbM = max(0.3, ((float) $input['tb_cm']) / 100.0);
        $imt = round($bb / ($tbM * $tbM), 2);

        $record = [
            'episode_id'               => $episodeId,
            'perawat_id'               => (int) $actorUser['id'],
            'sistol'                   => (int) $input['sistol'],
            'diastol'                  => (int) $input['diastol'],
            'nadi'                     => (int) $input['nadi'],
            'suhu'                     => (float) $input['suhu'],
            'rr'                       => (int) $input['rr'],
            'spo2'                     => (int) $input['spo2'],
            'bb_kg'                    => $bb,
            'tb_cm'                    => (float) $input['tb_cm'],
            'imt'                      => $imt,
            'keluhan_utama'            => trim((string) $input['keluhan_utama']),
            'skala_nyeri'              => (int) ($input['skala_nyeri'] ?? 0),
            'risiko_jatuh'             => (string) ($input['risiko_jatuh'] ?? 'RENDAH'),
            'status_konfirmasi_alergi' => $konfirmasiAlergi,
            'status_hamil'             => $statusHamil,
            'status_menyusui'          => $statusMenyusui,
            'evaluasi_ttv_jsonb'       => json_encode($eval, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'is_locked'                => true,
            'locked_at'                => date('Y-m-d H:i:sP'),
        ];
        $record['integrity_hash'] = hash('sha256', json_encode($record, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $this->db->transBegin();
        try {
            $this->db->table('asesmen_perawat')->insert($record);
            $asesmenId = (int) $this->db->insertID();

            if ($konfirmasiAlergi === 'ADA_ALERGI' && ! empty($input['alergi_list'])) {
                foreach ((array) $input['alergi_list'] as $al) {
                    $zatId  = ! empty($al['zat_aktif_id']) ? (int) $al['zat_aktif_id'] : null;
                    $silang = $al['kelompok_alergi_silang'] ?? null;
                    if ($zatId && ! $silang) {
                        $z = $this->db->table('master_zat_aktif')->where('zat_aktif_id', $zatId)->get()->getRowArray();
                        $silang = $z['kelompok_alergi_silang'] ?? null;
                    }
                    $this->db->table('pasien_alergi')->insert([
                        'pasien_id'              => (int) $ep['pasien_id'],
                        'kategori'               => (string) ($al['kategori'] ?? 'OBAT'),
                        'zat_aktif_id'           => $zatId,
                        'kelompok_alergi_silang' => $silang,
                        'deskripsi_alergen'      => (string) ($al['deskripsi_alergen'] ?? 'Alergen'),
                        'tingkat_reaksi'         => (string) ($al['tingkat_reaksi'] ?? 'SEDANG'),
                        'status'                 => 'AKTIF',
                        'dicatat_oleh'           => (int) $actorUser['id'],
                    ]);
                }
            }

            $this->db->table('episode_poli')->where('episode_id', $episodeId)->update(['status_episode' => 'SIAP_DOKTER']);
            $this->episodeService->recordStatusHistory('EPISODE', $episodeId, 'ASESMEN_PERAWAT', 'SIAP_DOKTER', $actorUser, 'Asesmen perawat terkunci');

            // Enqueue FHIR Observation ke outbox terenkripsi
            $this->outboxService->enqueue(
                (int) $ep['registrasi_id'],
                $ep['kode_booking'],
                'SATUSEHAT',
                'FHIR_OBSERVATION_TTV',
                ['asesmen_id' => $asesmenId, 'no_rm' => $ep['no_rm'], 'ttv' => $eval['detail']],
                "FHIR_OBS_{$ep['kode_booking']}_{$asesmenId}"
            );

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->auditTrail->record((int) $actorUser['id'], 'LOCK_ASESMEN', 'asesmen_perawat', $asesmenId, null, ['episode_id' => $episodeId, 'imt' => $imt], $ipAddress);

        return ['critical_alert' => false, 'asesmen_id' => $asesmenId, 'status_episode' => 'SIAP_DOKTER', 'imt' => $imt, 'evaluasi_ttv' => $eval];
    }

    /**
     * Jalur Eskalasi Gawat Darurat Perawat (Terminal Rawat Jalan).
     */
    public function escalateToIgd(int $episodeId, array $input, array $actorUser, string $ipAddress): array
    {
        $ep = $this->episodeService->getEpisodeOrFail($episodeId);
        if (! in_array($ep['status_episode'], ['ASESMEN_PERAWAT', 'MENUNGGU_PERAWAT'], true)) {
            throw new DomainException('Eskalasi IGD perawat hanya sah sebelum pemeriksaan dokter.');
        }

        $alasan = trim((string) ($input['alasan_eskalasi_igd'] ?? ''));
        if ($alasan === '') {
            throw new DomainException('Alasan eskalasi IGD wajib diisi.');
        }

        $this->db->transBegin();
        try {
            $this->db->table('episode_poli')->where('episode_id', $episodeId)->update([
                'status_episode'      => 'ESKALASI_IGD',
                'alasan_eskalasi_igd' => $alasan,
                'waktu_eskalasi_igd'  => $input['waktu_eskalasi_igd'] ?? date('Y-m-d H:i:sP'),
            ]);
            $this->episodeService->recordStatusHistory('EPISODE', $episodeId, $ep['status_episode'], 'ESKALASI_IGD', $actorUser, $alasan);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->auditTrail->record((int) $actorUser['id'], 'ESKALASI_IGD', 'episode_poli', $episodeId, ['status' => $ep['status_episode']], ['status' => 'ESKALASI_IGD', 'alasan' => $alasan], $ipAddress);

        return ['episode_id' => $episodeId, 'status_episode' => 'ESKALASI_IGD'];
    }

    /**
     * Tambah Addendum Perawat (Append-Only).
     */
    public function addAddendum(int $asesmenId, string $alasan, string $isi, array $actorUser, string $ipAddress): array
    {
        $row = $this->db->table('asesmen_perawat')->where('asesmen_id', $asesmenId)->get()->getRowArray();
        if (! $row || ! $this->isPgBoolTrue($row['is_locked'] ?? false)) {
            throw new DomainException('Addendum hanya untuk asesmen perawat yang sudah terkunci.');
        }

        $payload = [
            'entity_type'      => 'ASESMEN_PERAWAT',
            'entity_id'        => $asesmenId,
            'user_id'          => (int) $actorUser['id'],
            'user_role'        => 'PERAWAT',
            'alasan_perubahan' => trim($alasan),
            'isi_addendum'     => trim($isi),
        ];
        $payload['integrity_hash'] = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $this->db->table('rme_addendum')->insert($payload);
        $id = (int) $this->db->insertID();
        $this->auditTrail->record((int) $actorUser['id'], 'ADDENDUM_PERAWAT', 'rme_addendum', $id, null, $payload, $ipAddress);

        return ['addendum_id' => $id, 'integrity_hash' => $payload['integrity_hash']];
    }

    private function isPgBoolTrue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['t', 'true', '1', 'yes', 'on'], true);
    }
}

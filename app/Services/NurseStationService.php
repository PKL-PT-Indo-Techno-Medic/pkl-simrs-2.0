<?php

namespace App\Services;

use App\Services\Clinical\ClinicalStateMachine;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Throwable;

class NurseStationService
{
    private BaseConnection $db;
    private AuditTrailService $audit;
    private DateTimeZone $tz;

    public function __construct()
    {
        $this->db    = Database::connect();
        $this->audit = new AuditTrailService();
        $this->tz    = new DateTimeZone('Asia/Jakarta');
    }

    /**
     * Ambil poliklinik_id tugas perawat dari user_klinis_mapping (jika ada).
     */
    public function resolveMappedPoliId(int $userId): ?int
    {
        $row = $this->db->table('user_klinis_mapping')
            ->select('poliklinik_id')
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->get()
            ->getRowArray();

        return $row && ! empty($row['poliklinik_id']) ? (int) $row['poliklinik_id'] : null;
    }

    /**
     * Sinkronkan pasien CHECKED_IN / DIPANGGIL hari ini ke episode_poli (idempoten)
     * lalu kembalikan daftar antrean Nurse Station.
     *
     * @return array<string, mixed>
     */
    public function syncAndGetQueue(array $actorUser, ?string $statusFilter = null): array
    {
        $today        = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d');
        $mappedPoliId = $this->resolveMappedPoliId((int) ($actorUser['id'] ?? 0));

        // 1. Sinkronisasi otomatis kunjungan CHECKED_IN / DIPANGGIL hari ini ke episode_poli
        $regBuilder = $this->db->table('registrasi_antrean r')
            ->select('r.id AS kunjungan_id, j.poliklinik_id AS poli_id, j.dokter_id')
            ->join('kuota_harian k', 'k.id = r.kuota_harian_id', 'inner')
            ->join('jadwal_dokter j', 'j.id = k.jadwal_dokter_id', 'inner')
            ->where('k.tgl_periksa', $today)
            ->whereIn('r.status_antrean', ['CHECKED_IN', 'DIPANGGIL']);

        if ($mappedPoliId !== null) {
            $regBuilder->where('j.poliklinik_id', $mappedPoliId);
        }

        $regs = $regBuilder->get()->getResultArray();
        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');

        foreach ($regs as $r) {
            $exists = $this->db->table('episode_poli')
                ->where(['kunjungan_id' => (int) $r['kunjungan_id'], 'poli_id' => (int) $r['poli_id']])
                ->get()
                ->getRowArray();

            if (! $exists) {
                $this->db->table('episode_poli')->insert([
                    'kunjungan_id'   => (int) $r['kunjungan_id'],
                    'poli_id'        => (int) $r['poli_id'],
                    'dokter_id'      => (int) $r['dokter_id'],
                    'jenis_episode'  => 'UTAMA',
                    'status_episode' => 'MENUNGGU_PERAWAT',
                    'created_at'     => $nowSql,
                ]);
            }
        }

        // 2. Query daftar antrean Nurse Station
        $builder = $this->db->table('episode_poli ep')
            ->select(
                'ep.*, r.kode_booking, r.no_rawat, r.nomor_antrean_poli, r.status_antrean, r.waktu_checkin, '
                . 'ps.id AS pasien_id, ps.no_rm, ps.nama_lengkap, ps.tgl_lahir, ps.jenis_kelamin, '
                . 'pl.nama_poli, pl.kode_poli_rs, d.nama_dokter, pj.nama_penjamin, '
                . 'ap.asesmen_id, ap.is_locked AS asesmen_locked, ap.status_ttv_keseluruhan, ap.status_hamil, '
                . 'sv.tingkat_urgensi AS skrining_urgensi, sv.prioritas_antrean AS skrining_prioritas, '
                . 'sv.perlu_isolasi_ppi, sv.rekomendasi_igd, sv.sumber_kanal AS skrining_kanal, '
                . 'sv.catatan_singkat AS catatan_skrining_awal'
            )
            ->join('registrasi_antrean r', 'r.id = ep.kunjungan_id', 'inner')
            ->join('kuota_harian k', 'k.id = r.kuota_harian_id', 'inner')
            ->join('pasien ps', 'ps.id = r.pasien_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep.poli_id', 'inner')
            ->join('dokter d', 'd.id = ep.dokter_id', 'inner')
            ->join('penjamin pj', 'pj.id = r.penjamin_id', 'inner')
            ->join('asesmen_perawat ap', 'ap.episode_id = ep.episode_id', 'left')
            ->join('skrining_visual_awal sv', 'sv.registrasi_id = r.id', 'left')
            ->where('k.tgl_periksa', $today);

        if ($mappedPoliId !== null) {
            $builder->where('ep.poli_id', $mappedPoliId);
        }

        if ($statusFilter !== null && $statusFilter !== '') {
            $builder->where('ep.status_episode', strtoupper(trim($statusFilter)));
        }

        $rows = $builder->orderBy('ep.episode_id', 'ASC')->get()->getResultArray();
        $now  = new DateTimeImmutable('now', $this->tz);

        foreach ($rows as &$row) {
            $ageInfo                  = $this->computeAgeInfo($row['tgl_lahir'] ?? null, $now);
            $row['usia_hari']         = $ageInfo['usia_hari'];
            $row['usia_tahun']        = $ageInfo['usia_tahun'];
            $row['is_lansia']         = $ageInfo['usia_tahun'] >= 60;
            $row['is_usia_subur']     = ($row['jenis_kelamin'] === 'P') && $ageInfo['usia_tahun'] >= 12 && $ageInfo['usia_tahun'] <= 55;
            $row['is_hamil_prioritas'] = strtoupper((string) ($row['status_hamil'] ?? '')) === 'YA';
            $row['asesmen_locked']    = $this->toBool($row['asesmen_locked'] ?? false);
            $row['flag_koreksi_admisi'] = $this->toBool($row['flag_koreksi_admisi'] ?? false);
            $row['skrining_urgensi']  = strtoupper((string) ($row['skrining_urgensi'] ?? 'HIJAU'));
            $row['skrining_prioritas'] = (int) ($row['skrining_prioritas'] ?? 0);
            $row['perlu_isolasi_ppi'] = $this->toBool($row['perlu_isolasi_ppi'] ?? false);
            $row['rekomendasi_igd']   = $this->toBool($row['rekomendasi_igd'] ?? false);
            $row['can_rollback']      = $this->canRollback($row, $now);
        }
        unset($row);

        // Prioritaskan ASESMEN_PERAWAT / MENUNGGU_PERAWAT, lalu urgensi skrining visual (MERAH -> KUNING -> HIJAU), lalu lansia / hamil
        usort($rows, static function (array $a, array $b): int {
            $rank = static fn (string $st): int => match ($st) {
                'ASESMEN_PERAWAT'  => 0,
                'MENUNGGU_PERAWAT' => 1,
                'SIAP_DOKTER'      => 2,
                'TIDAK_HADIR'      => 3,
                default            => 4,
            };
            $ra = $rank((string) $a['status_episode']);
            $rb = $rank((string) $b['status_episode']);
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }
            $sa = (int) ($a['skrining_prioritas'] ?? 0);
            $sb = (int) ($b['skrining_prioritas'] ?? 0);
            if ($sa !== $sb) {
                return $sb <=> $sa;
            }
            $pa = ($a['is_lansia'] || $a['is_hamil_prioritas']) ? 0 : 1;
            $pb = ($b['is_lansia'] || $b['is_hamil_prioritas']) ? 0 : 1;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            return ((int) $a['episode_id']) <=> ((int) $b['episode_id']);
        });

        return [
            'mapped_poli_id' => $mappedPoliId,
            'today'          => $today,
            'items'          => $rows,
        ];
    }

    /**
     * @return array{ok: bool, http_status: int, message?: string, data?: array<string, mixed>}
     */
    public function getEpisodeDetail(int $episodeId, array $actorUser): array
    {
        $ep = $this->fetchEpisodeForActor($episodeId, $actorUser);
        if (! $ep['ok']) {
            return $ep;
        }

        $row     = $ep['data'];
        $now     = new DateTimeImmutable('now', $this->tz);
        $ageInfo = $this->computeAgeInfo($row['tgl_lahir'] ?? null, $now);

        $asesmen = $this->db->table('asesmen_perawat')->where('episode_id', $episodeId)->get()->getRowArray();
        $lanjutan = null;
        if ($asesmen) {
            $asesmen['is_locked'] = $this->toBool($asesmen['is_locked'] ?? false);
            $asesmen['evaluasi_ttv'] = json_decode((string) ($asesmen['evaluasi_ttv_json'] ?? '[]'), true) ?: [];
            if ($this->db->tableExists('asesmen_keperawatan_lanjutan')) {
                $lanjutan = $this->db->table('asesmen_keperawatan_lanjutan')
                    ->where('asesmen_id', (int) $asesmen['asesmen_id'])
                    ->get()->getRowArray();
            }
        }

        $alergi = $this->db->table('pasien_alergi pa')
            ->select('pa.*, z.nama_zat, z.kode_atc')
            ->join('master_zat_aktif z', 'z.zat_aktif_id = pa.zat_aktif_id', 'left')
            ->where('pa.pasien_id', (int) $row['pasien_id'])
            ->where('pa.status', 'AKTIF')
            ->orderBy('pa.alergi_id', 'DESC')
            ->get()
            ->getResultArray();

        $history = $this->db->table('klinis_status_history h')
            ->select('h.*, u.nama_lengkap AS actor_nama')
            ->join('users u', 'u.id = h.actor_id', 'left')
            ->where('h.domain', 'EPISODE')
            ->where('h.ref_id', $episodeId)
            ->orderBy('h.history_id', 'DESC')
            ->get()
            ->getResultArray();

        $addendums = [];
        if ($asesmen) {
            $addendums = $this->db->table('rme_addendum a')
                ->select('a.*, u.nama_lengkap AS user_nama')
                ->join('users u', 'u.id = a.user_id', 'left')
                ->where('a.entity_type', 'ASESMEN_PERAWAT')
                ->where('a.entity_id', (int) $asesmen['asesmen_id'])
                ->orderBy('a.addendum_id', 'DESC')
                ->get()
                ->getResultArray();
        }

        $row['usia_hari']     = $ageInfo['usia_hari'];
        $row['usia_tahun']    = $ageInfo['usia_tahun'];
        $row['is_lansia']     = $ageInfo['usia_tahun'] >= 60;
        $row['is_usia_subur'] = ($row['jenis_kelamin'] === 'P') && $ageInfo['usia_tahun'] >= 12 && $ageInfo['usia_tahun'] <= 55;
        $row['can_rollback']  = $this->canRollback($row, $now);

        $skriningVisual = (new VisualScreeningService())->findByRegistrationId((int) $row['kunjungan_id']);
        $admisiIndikasi = (new \App\Services\Clinical\TtvHistoryService())->getAdmisiIndikasi((int) $row['kunjungan_id']);

        return [
            'ok'          => true,
            'http_status' => 200,
            'data'        => [
                'episode'         => $row,
                'asesmen'         => $asesmen ?: null,
                'asesmen_lanjut'  => $lanjutan ?: null,
                'alergi'          => $alergi,
                'history'         => $history,
                'addendums'       => $addendums,
                'skrining_visual' => $skriningVisual,
                'admisi_indikasi' => $admisiIndikasi,
            ],
        ];
    }

    /**
     * FR-NUR-01: Panggil pasien -> ASESMEN_PERAWAT + Task ID 4 idempoten.
     *
     * @return array<string, mixed>
     */
    public function callPatient(int $episodeId, array $actorUser, string $ipAddress): array
    {
        $ep = $this->fetchEpisodeForActor($episodeId, $actorUser);
        if (! $ep['ok']) {
            return $ep;
        }

        $row = $ep['data'];
        if (! ClinicalStateMachine::canTransition((string) $row['status_episode'], 'ASESMEN_PERAWAT')) {
            return ['ok' => false, 'http_status' => 422, 'message' => "Episode berstatus {$row['status_episode']} tidak dapat dipanggil."];
        }

        $nowSql   = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $nextCall = ((int) $row['jumlah_panggil']) + 1;
        $from     = (string) $row['status_episode'];

        $this->db->table('episode_poli')->where('episode_id', $episodeId)->update([
            'status_episode'         => 'ASESMEN_PERAWAT',
            'jumlah_panggil'         => $nextCall,
            'waktu_panggil_terakhir' => $nowSql,
        ]);

        if ($from !== 'ASESMEN_PERAWAT') {
            $this->recordHistory('EPISODE', $episodeId, $from, 'ASESMEN_PERAWAT', $actorUser, 'Panggil pasien di Nurse Station');
        }

        // Trigger Task ID 4 idempoten via AntrolTaskService
        $taskRes = (new AntrolTaskService())->pushTask((string) $row['kode_booking'], 4, null, false);

        return [
            'ok'          => true,
            'http_status' => 200,
            'message'     => "Pasien {$row['nomor_antrean_poli']} dipanggil (panggilan ke-{$nextCall}).",
            'data'        => [
                'episode_id'     => $episodeId,
                'status_episode' => 'ASESMEN_PERAWAT',
                'jumlah_panggil' => $nextCall,
                'task4_status'   => $taskRes['data']['status_kirim'] ?? ($taskRes['http_status'] === 409 ? 'ALREADY_SENT' : 'QUEUED'),
            ],
        ];
    }

    /**
     * Rollback panggilan salah < 2 menit tanpa simpan TTV.
     *
     * @return array<string, mixed>
     */
    public function rollbackCall(int $episodeId, string $reason, array $actorUser): array
    {
        $reason = trim($reason);
        if (strlen($reason) < 3) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Alasan rollback panggilan wajib diisi.'];
        }

        $ep = $this->fetchEpisodeForActor($episodeId, $actorUser);
        if (! $ep['ok']) {
            return $ep;
        }

        $row = $ep['data'];
        if ($row['status_episode'] !== 'ASESMEN_PERAWAT') {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Hanya status ASESMEN_PERAWAT yang bisa di-rollback.'];
        }

        $asesmen = $this->db->table('asesmen_perawat')->where('episode_id', $episodeId)->get()->getRowArray();
        if ($asesmen) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Asesmen TTV sudah tersimpan; rollback diblokir.'];
        }

        $now = new DateTimeImmutable('now', $this->tz);
        if (! $this->canRollback($row, $now)) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Batas waktu rollback (< 2 menit dari panggilan) telah terlewati.'];
        }

        $this->db->table('episode_poli')->where('episode_id', $episodeId)->update([
            'status_episode' => 'MENUNGGU_PERAWAT',
        ]);
        $this->recordHistory('EPISODE', $episodeId, 'ASESMEN_PERAWAT', 'MENUNGGU_PERAWAT', $actorUser, 'Rollback < 2 mnt: ' . $reason);

        return ['ok' => true, 'http_status' => 200, 'message' => 'Panggilan dikembalikan ke MENUNGGU_PERAWAT.'];
    }

    /**
     * Tandai Tidak Hadir setelah 3x panggilan.
     *
     * @return array<string, mixed>
     */
    public function markAbsent(int $episodeId, array $actorUser): array
    {
        $ep = $this->fetchEpisodeForActor($episodeId, $actorUser);
        if (! $ep['ok']) {
            return $ep;
        }

        $row      = $ep['data'];
        $nowSql   = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $curCalls = (int) $row['jumlah_panggil'];

        if ($curCalls < 3) {
            $nextCall = $curCalls + 1;
            $this->db->table('episode_poli')->where('episode_id', $episodeId)->update([
                'jumlah_panggil'         => $nextCall,
                'waktu_panggil_terakhir' => $nowSql,
            ]);

            if ($nextCall < 3) {
                return [
                    'ok'          => true,
                    'http_status' => 200,
                    'message'     => "Panggilan ke-{$nextCall}/3 dicatat. Tandai Tidak Hadir aktif setelah 3x panggilan.",
                    'data'        => ['jumlah_panggil' => $nextCall, 'status_episode' => $row['status_episode']],
                ];
            }
        }

        $from = (string) $row['status_episode'];
        $this->db->table('episode_poli')->where('episode_id', $episodeId)->update([
            'status_episode' => 'TIDAK_HADIR',
        ]);
        $this->recordHistory('EPISODE', $episodeId, $from, 'TIDAK_HADIR', $actorUser, 'Pasien tidak hadir setelah 3x panggilan');

        return [
            'ok'          => true,
            'http_status' => 200,
            'message'     => 'Pasien ditandai TIDAK_HADIR (3x panggilan).',
            'data'        => ['jumlah_panggil' => max(3, $curCalls), 'status_episode' => 'TIDAK_HADIR'],
        ];
    }

    /**
     * Flag Koreksi Admisi.
     *
     * @return array<string, mixed>
     */
    public function flagAdmisiCorrection(int $episodeId, string $note, array $actorUser, string $ipAddress): array
    {
        $note = trim($note);
        if (strlen($note) < 5) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Catatan koreksi admisi minimal 5 karakter.'];
        }

        $ep = $this->fetchEpisodeForActor($episodeId, $actorUser);
        if (! $ep['ok']) {
            return $ep;
        }

        $this->db->table('episode_poli')->where('episode_id', $episodeId)->update([
            'flag_koreksi_admisi'    => true,
            'catatan_koreksi_admisi' => $note,
        ]);

        $this->recordHistory('EPISODE', $episodeId, $ep['data']['status_episode'], $ep['data']['status_episode'], $actorUser, 'FLAG_KOREKSI_ADMISI: ' . $note);
        $this->audit->record((int) $actorUser['id'], 'UPDATE', 'episode_poli', $episodeId, null, ['flag_koreksi_admisi' => true, 'catatan' => $note], $ipAddress);

        return ['ok' => true, 'http_status' => 200, 'message' => 'Flag koreksi admisi berhasil dicatat.'];
    }

    /**
     * FR-NUR-02: Kalkulasi IMT + Evaluasi Ambang Batas TTV Berbasis Usia (Hari).
     *
     * @return array<string, mixed>
     */
    public function evaluateTtv(array $input, ?string $tglLahir): array
    {
        $now      = new DateTimeImmutable('now', $this->tz);
        $ageInfo  = $this->computeAgeInfo($tglLahir, $now);
        $usiaHari = $ageInfo['usia_hari'];

        $bb  = isset($input['bb_kg']) && $input['bb_kg'] !== '' ? (float) $input['bb_kg'] : null;
        $tb  = isset($input['tb_cm']) && $input['tb_cm'] !== '' ? (float) $input['tb_cm'] : null;
        $imt = ($bb !== null && $tb !== null && $tb > 0) ? round($bb / pow($tb / 100, 2), 2) : null;

        $paramsMap = [
            'SISTOL'  => $input['sistol'] ?? null,
            'DIASTOL' => $input['diastol'] ?? null,
            'NADI'    => $input['nadi'] ?? null,
            'SUHU'    => $input['suhu'] ?? null,
            'RR'      => $input['rr'] ?? null,
            'SPO2'    => $input['spo2'] ?? null,
        ];

        $details = [];
        $overall = 'NORMAL';

        foreach ($paramsMap as $param => $rawVal) {
            if ($rawVal === null || $rawVal === '') {
                continue;
            }
            $val = (float) $rawVal;
            $ref = $this->db->table('master_referensi_ttv')
                ->where('parameter', $param)
                ->where('status_aktif', true)
                ->where('usia_min_hari <=', $usiaHari)
                ->where('usia_max_hari >=', $usiaHari)
                ->orderBy('usia_min_hari', 'DESC')
                ->get()
                ->getRowArray();

            $level = 'NORMAL';
            if ($ref) {
                $kr = $ref['kritis_rendah'] !== null ? (float) $ref['kritis_rendah'] : null;
                $kt = $ref['kritis_tinggi'] !== null ? (float) $ref['kritis_tinggi'] : null;
                $n1 = (float) $ref['normal_min'];
                $n2 = (float) $ref['normal_max'];

                if (($kr !== null && $val < $kr) || ($kt !== null && $val > $kt)) {
                    $level = 'KRITIS';
                } elseif ($val < $n1 || $val > $n2) {
                    $level = 'ABNORMAL';
                }
            }

            if ($level === 'KRITIS') {
                $overall = 'KRITIS';
            } elseif ($level === 'ABNORMAL' && $overall === 'NORMAL') {
                $overall = 'ABNORMAL';
            }

            $details[$param] = [
                'value'      => $val,
                'level'      => $level,
                'satuan'     => $ref['satuan'] ?? '',
                'normal_min' => $ref['normal_min'] ?? null,
                'normal_max' => $ref['normal_max'] ?? null,
            ];
        }

        return [
            'usia_hari'              => $usiaHari,
            'usia_tahun'             => $ageInfo['usia_tahun'],
            'imt'                    => $imt,
            'status_ttv_keseluruhan' => $overall,
            'details'                => $details,
        ];
    }

    /**
     * FR-NUR-04 & FR-NUR-05: Simpan & Kunci Asesmen Perawat -> SIAP_DOKTER.
     *
     * @return array<string, mixed>
     */
    public function saveAndLockAssessment(int $episodeId, array $payload, array $actorUser, string $ipAddress): array
    {
        $ep = $this->fetchEpisodeForActor($episodeId, $actorUser);
        if (! $ep['ok']) {
            return $ep;
        }

        $row = $ep['data'];
        if (! ClinicalStateMachine::canTransition((string) $row['status_episode'], 'SIAP_DOKTER')) {
            return ['ok' => false, 'http_status' => 422, 'message' => "Status episode {$row['status_episode']} tidak dapat dikunci asesmennya."];
        }

        $existingAsesmen = $this->db->table('asesmen_perawat')->where('episode_id', $episodeId)->get()->getRowArray();
        if ($existingAsesmen && $this->toBool($existingAsesmen['is_locked'] ?? false)) {
            return ['ok' => false, 'http_status' => 409, 'message' => 'Asesmen perawat sudah terkunci permanen. Gunakan Addendum untuk koreksi.'];
        }

        $konfirmasiAlergi = strtoupper(trim((string) ($payload['status_konfirmasi_alergi'] ?? '')));
        if (! in_array($konfirmasiAlergi, ['ADA_ALERGI', 'TIDAK_ADA_ALERGI', 'TIDAK_DIKETAHUI_PASIEN'], true)) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'status_konfirmasi_alergi wajib dipilih (ADA_ALERGI / TIDAK_ADA_ALERGI / TIDAK_DIKETAHUI_PASIEN).'];
        }

        $alergiItems = is_array($payload['alergi_items'] ?? null) ? $payload['alergi_items'] : [];
        if ($konfirmasiAlergi === 'ADA_ALERGI' && $alergiItems === []) {
            $existingActiveAllergy = $this->db->table('pasien_alergi')->where(['pasien_id' => (int) $row['pasien_id'], 'status' => 'AKTIF'])->countAllResults();
            if ($existingActiveAllergy === 0) {
                return ['ok' => false, 'http_status' => 422, 'message' => 'Status ADA_ALERGI mewajibkan minimal 1 data alergen (zat aktif / kelompok alergi silang).'];
            }
        }

        $now          = new DateTimeImmutable('now', $this->tz);
        $ageInfo      = $this->computeAgeInfo($row['tgl_lahir'] ?? null, $now);
        $isUsiaSubur  = ($row['jenis_kelamin'] === 'P') && $ageInfo['usia_tahun'] >= 12 && $ageInfo['usia_tahun'] <= 55;
        $statusHamil  = strtoupper(trim((string) ($payload['status_hamil'] ?? '')));
        $statusMenyus = strtoupper(trim((string) ($payload['status_menyusui'] ?? '')));

        if ($isUsiaSubur) {
            $validStates = ['YA', 'TIDAK', 'TIDAK_DIKETAHUI'];
            if (! in_array($statusHamil, $validStates, true) || ! in_array($statusMenyus, $validStates, true)) {
                return ['ok' => false, 'http_status' => 422, 'message' => 'Pasien perempuan usia subur (12–55 thn) wajib mengisi status_hamil dan status_menyusui.'];
            }
        }

        foreach (['sistol', 'diastol', 'nadi', 'suhu', 'rr', 'spo2'] as $reqField) {
            if (! isset($payload[$reqField]) || $payload[$reqField] === '') {
                return ['ok' => false, 'http_status' => 422, 'message' => "TTV inti ({$reqField}) wajib diisi sebelum mengunci asesmen."];
            }
        }

        $eval   = $this->evaluateTtv($payload, $row['tgl_lahir'] ?? null);
        $nowSql = $now->format('Y-m-d H:i:s');

        $asesmenData = [
            'episode_id'               => $episodeId,
            'perawat_id'               => (int) $actorUser['id'],
            'sistol'                   => (int) $payload['sistol'],
            'diastol'                  => (int) $payload['diastol'],
            'nadi'                     => (int) $payload['nadi'],
            'suhu'                     => (float) $payload['suhu'],
            'rr'                       => (int) $payload['rr'],
            'spo2'                     => (int) $payload['spo2'],
            'bb_kg'                    => isset($payload['bb_kg']) && $payload['bb_kg'] !== '' ? (float) $payload['bb_kg'] : null,
            'tb_cm'                    => isset($payload['tb_cm']) && $payload['tb_cm'] !== '' ? (float) $payload['tb_cm'] : null,
            'imt'                      => $eval['imt'],
            'keluhan_utama'            => trim((string) ($payload['keluhan_utama'] ?? '')) ?: null,
            'skala_nyeri'              => isset($payload['skala_nyeri']) && $payload['skala_nyeri'] !== '' ? (int) $payload['skala_nyeri'] : null,
            'risiko_jatuh'             => trim((string) ($payload['risiko_jatuh'] ?? '')) ?: 'RENDAH',
            'status_konfirmasi_alergi' => $konfirmasiAlergi,
            'status_hamil'             => $statusHamil ?: null,
            'status_menyusui'          => $statusMenyus ?: null,
            'evaluasi_ttv_json'        => json_encode($eval['details'], JSON_UNESCAPED_UNICODE),
            'status_ttv_keseluruhan'   => $eval['status_ttv_keseluruhan'],
            'is_locked'                => true,
            'locked_at'                => $nowSql,
            'tte_provider'             => 'SIMRS_LOCAL_SHA256',
            'tte_certificate_sn'       => 'CERT-NUR-' . str_pad((string) $actorUser['id'], 6, '0', STR_PAD_LEFT),
        ];
        $asesmenData['integrity_hash'] = hash('sha256', json_encode($asesmenData, JSON_UNESCAPED_UNICODE));

        $this->db->transBegin();
        try {
            foreach ($alergiItems as $item) {
                $desc = trim((string) ($item['deskripsi_alergen'] ?? ''));
                if ($desc === '') {
                    continue;
                }
                $this->db->table('pasien_alergi')->insert([
                    'pasien_id'              => (int) $row['pasien_id'],
                    'kategori'               => strtoupper(trim((string) ($item['kategori'] ?? 'OBAT'))),
                    'zat_aktif_id'           => ! empty($item['zat_aktif_id']) ? (int) $item['zat_aktif_id'] : null,
                    'kelompok_alergi_silang' => strtoupper(trim((string) ($item['kelompok_alergi_silang'] ?? ''))) ?: null,
                    'deskripsi_alergen'      => $desc,
                    'tingkat_reaksi'         => strtoupper(trim((string) ($item['tingkat_reaksi'] ?? 'SEDANG'))),
                    'status'                 => 'AKTIF',
                    'dicatat_oleh'           => (int) $actorUser['id'],
                    'created_at'             => $nowSql,
                ]);
            }

            $this->db->table('asesmen_perawat')->insert($asesmenData);
            $asesmenId = (int) $this->db->insertID();

            // Rekam snapshot kronologis IMMUTABLE ke ttv_riwayat_log secara atomik (PMK 24/2022)
            if ($this->db->tableExists('ttv_riwayat_log')) {
                (new \App\Services\Clinical\TtvHistoryService())->recordValidatedTtv([
                    'pasien_id'          => (int) $row['pasien_id'],
                    'registrasi_id'      => (int) $row['kunjungan_id'],
                    'episode_id'         => $episodeId,
                    'asesmen_id'         => $asesmenId,
                    'td_sistolik'        => $payload['td_sistolik'] ?? $payload['sistol'],
                    'td_diastolik'       => $payload['td_diastolik'] ?? $payload['diastol'],
                    'posisi_td'          => $payload['posisi_td'] ?? 'DUDUK',
                    'nadi_bpm'           => $payload['nadi_bpm'] ?? $payload['nadi'],
                    'irama_nadi'         => $payload['irama_nadi'] ?? 'TERATUR',
                    'kekuatan_nadi'      => $payload['kekuatan_nadi'] ?? 'KUAT',
                    'rr_per_menit'       => $payload['rr_per_menit'] ?? $payload['rr'],
                    'suhu_c'             => $payload['suhu_c'] ?? $payload['suhu'],
                    'lokasi_suhu'        => $payload['lokasi_suhu'] ?? 'AKSILA',
                    'spo2_persen'        => $payload['spo2_persen'] ?? $payload['spo2'],
                    'status_oksigen'     => $payload['status_oksigen'] ?? 'UDARA_RUANGAN',
                    'o2_flow_lpm'        => $payload['o2_flow_lpm'] ?? null,
                    'bb_kg'              => $payload['bb_kg'] ?? null,
                    'tb_cm'              => $payload['tb_cm'] ?? null,
                    'skor_nyeri'         => $payload['skor_nyeri'] ?? ($payload['skala_nyeri'] ?? 0),
                    'metode_nyeri'       => $payload['metode_nyeri'] ?? 'NRS',
                    'lokasi_nyeri'       => $payload['lokasi_nyeri'] ?? null,
                    'kesadaran_avpu'     => $payload['kesadaran_avpu'] ?? 'ALERT',
                    'gcs_e'              => $payload['gcs_e'] ?? 4,
                    'gcs_v'              => $payload['gcs_v'] ?? 5,
                    'gcs_m'              => $payload['gcs_m'] ?? 6,
                    'lingkar_kepala_cm'  => $payload['lingkar_kepala_cm'] ?? null,
                    'lingkar_lengan_cm'  => $payload['lingkar_lengan_cm'] ?? null,
                    'unit_layanan'       => $row['nama_poli'] ?? 'Poliklinik Rawat Jalan',
                    'catatan_kondisi'    => $payload['catatan_kondisi'] ?? ($payload['catatan_keperawatan'] ?? null),
                    'sumber_copy_ttv_id' => $payload['sumber_copy_ttv_id'] ?? null,
                ], $actorUser, $ipAddress);
            }

            // Simpan pengkajian keperawatan lanjutan (Morse Fall, Nyeri, Psikologis, Fungsional, LK/LILA, PPI)
            if ($this->db->tableExists('asesmen_keperawatan_lanjutan')) {
                $skorJatuh = max(0, min(125, (int) ($payload['skor_risiko_jatuh'] ?? 0)));
                $katJatuh  = $skorJatuh >= 45 ? 'TINGGI' : ($skorJatuh >= 25 ? 'SEDANG' : 'RENDAH');
                if (! empty($payload['kategori_risiko_jatuh']) && in_array(strtoupper((string) $payload['kategori_risiko_jatuh']), ['RENDAH', 'SEDANG', 'TINGGI'], true) && ! isset($payload['skor_risiko_jatuh'])) {
                    $katJatuh = strtoupper((string) $payload['kategori_risiko_jatuh']);
                }
                $skorNyeri = max(0, min(10, (int) ($payload['skala_nyeri'] ?? ($payload['skor_nyeri'] ?? 0))));
                $psiAllowed = ['TENANG', 'CEMAS', 'TAKUT', 'MARAH', 'SEDIH', 'LAINNYA'];
                $psi = strtoupper(trim((string) ($payload['status_psikologis'] ?? 'TENANG')));
                if (! in_array($psi, $psiAllowed, true)) {
                    $psi = 'TENANG';
                }
                $fungAllowed = ['MANDIRI', 'PERLU_BANTUAN', 'KETERGANTUNGAN_TOTAL'];
                $fung = strtoupper(trim((string) ($payload['status_fungsional'] ?? 'MANDIRI')));
                if (! in_array($fung, $fungAllowed, true)) {
                    $fung = 'MANDIRI';
                }
                $ppiAllowed = ['STANDAR', 'DROPLET', 'AIRBORNE', 'KONTAK'];
                $ppi = strtoupper(trim((string) ($payload['kewaspadaan_ppi'] ?? '')));
                if (! in_array($ppi, $ppiAllowed, true)) {
                    $sv = (new VisualScreeningService())->findByRegistrationId((int) $row['kunjungan_id']);
                    $ppi = ($sv && ! empty($sv['perlu_isolasi_ppi'])) ? 'DROPLET' : 'STANDAR';
                }
                $this->db->table('asesmen_keperawatan_lanjutan')->insert([
                    'asesmen_id'            => $asesmenId,
                    'skor_risiko_jatuh'     => $skorJatuh,
                    'kategori_risiko_jatuh' => $katJatuh,
                    'skor_nyeri'            => $skorNyeri,
                    'lokasi_nyeri'          => trim((string) ($payload['lokasi_nyeri'] ?? '')) ?: null,
                    'status_psikologis'     => $psi,
                    'status_fungsional'     => $fung,
                    'lingkar_kepala_cm'     => isset($payload['lingkar_kepala_cm']) && $payload['lingkar_kepala_cm'] !== '' ? (float) $payload['lingkar_kepala_cm'] : null,
                    'lingkar_lengan_cm'     => isset($payload['lingkar_lengan_cm']) && $payload['lingkar_lengan_cm'] !== '' ? (float) $payload['lingkar_lengan_cm'] : null,
                    'kewaspadaan_ppi'       => $ppi,
                    'catatan_keperawatan'   => trim((string) ($payload['catatan_keperawatan'] ?? '')) ?: null,
                ]);
            }

            $from = (string) $row['status_episode'];
            ClinicalStateMachine::assertTransition($from, 'SIAP_DOKTER');
            $this->db->table('episode_poli')->where('episode_id', $episodeId)->update([
                'status_episode' => 'SIAP_DOKTER',
            ]);
            $this->recordHistory('EPISODE', $episodeId, $from, 'SIAP_DOKTER', $actorUser, 'Asesmen perawat dikunci & siap diperiksa dokter');
            $this->audit->record((int) $actorUser['id'], 'CREATE', 'asesmen_perawat', $asesmenId, null, ['episode_id' => $episodeId, 'integrity_hash' => $asesmenData['integrity_hash']], $ipAddress);

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();

                return ['ok' => false, 'http_status' => 500, 'message' => 'Gagal menyimpan & mengunci asesmen perawat.'];
            }
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'http_status' => 500, 'message' => 'Kesalahan database saat mengunci asesmen: ' . $e->getMessage()];
        }

        return [
            'ok'          => true,
            'http_status' => 201,
            'message'     => 'Asesmen perawat dikunci (is_locked=TRUE). Pasien siap diperiksa Dokter (SIAP_DOKTER).',
            'data'        => [
                'asesmen_id'             => $asesmenId,
                'status_episode'         => 'SIAP_DOKTER',
                'status_ttv_keseluruhan' => $eval['status_ttv_keseluruhan'],
                'integrity_hash'         => $asesmenData['integrity_hash'],
            ],
        ];
    }

    /**
     * FR-NUR-03: Jalur Eskalasi Gawat Darurat Perawat -> ESKALASI_IGD.
     *
     * @return array<string, mixed>
     */
    public function escalateToIgd(int $episodeId, string $alasan, array $actorUser, string $ipAddress): array
    {
        $alasan = trim($alasan);
        if (strlen($alasan) < 5) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Alasan eskalasi IGD minimal 5 karakter.'];
        }

        $ep = $this->fetchEpisodeForActor($episodeId, $actorUser);
        if (! $ep['ok']) {
            return $ep;
        }

        $row = $ep['data'];
        if (! ClinicalStateMachine::canTransition((string) $row['status_episode'], 'ESKALASI_IGD')) {
            return ['ok' => false, 'http_status' => 409, 'message' => "Episode sudah berada pada status terminal {$row['status_episode']}."];
        }

        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $from   = (string) $row['status_episode'];

        $this->db->table('episode_poli')->where('episode_id', $episodeId)->update([
            'status_episode'      => 'ESKALASI_IGD',
            'alasan_eskalasi_igd' => $alasan,
            'waktu_eskalasi_igd'  => $nowSql,
        ]);

        $this->recordHistory('EPISODE', $episodeId, $from, 'ESKALASI_IGD', $actorUser, 'ESKALASI_IGD: ' . $alasan);
        $this->audit->record((int) $actorUser['id'], 'UPDATE', 'episode_poli', $episodeId, ['status_episode' => $from], ['status_episode' => 'ESKALASI_IGD', 'alasan_eskalasi_igd' => $alasan], $ipAddress);

        return [
            'ok'          => true,
            'http_status' => 200,
            'message'     => 'Pasien berhasil dieskalasi ke IGD (ESKALASI_IGD) dan antrean poli ditutup.',
            'data'        => ['episode_id' => $episodeId, 'status_episode' => 'ESKALASI_IGD', 'waktu_eskalasi_igd' => $nowSql],
        ];
    }

    /**
     * FR-NUR-05: Addendum Perawat (Append-Only pasca is_locked = TRUE).
     *
     * @return array<string, mixed>
     */
    public function addAddendum(int $episodeId, string $alasan, string $isi, array $actorUser, string $ipAddress): array
    {
        $alasan = trim($alasan);
        $isi    = trim($isi);
        if (strlen($alasan) < 3 || strlen($isi) < 5) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Alasan perubahan dan isi addendum wajib diisi.'];
        }

        $ep = $this->fetchEpisodeForActor($episodeId, $actorUser);
        if (! $ep['ok']) {
            return $ep;
        }

        $asesmen = $this->db->table('asesmen_perawat')->where('episode_id', $episodeId)->get()->getRowArray();
        if (! $asesmen || ! $this->toBool($asesmen['is_locked'] ?? false)) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Addendum hanya dapat dibuat setelah asesmen perawat terkunci (is_locked=TRUE).'];
        }

        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $hash   = hash('sha256', json_encode([$asesmen['asesmen_id'], $actorUser['id'], $alasan, $isi, $nowSql], JSON_UNESCAPED_UNICODE));

        $this->db->table('rme_addendum')->insert([
            'entity_type'        => 'ASESMEN_PERAWAT',
            'entity_id'          => (int) $asesmen['asesmen_id'],
            'user_id'            => (int) $actorUser['id'],
            'user_role'          => strtoupper((string) ($actorUser['kode_role'] ?? 'PERAWAT')),
            'alasan_perubahan'   => $alasan,
            'isi_addendum'       => $isi,
            'created_at'         => $nowSql,
            'integrity_hash'     => $hash,
            'tte_certificate_sn' => 'CERT-NUR-' . str_pad((string) $actorUser['id'], 6, '0', STR_PAD_LEFT),
        ]);
        $addId = (int) $this->db->insertID();
        $this->audit->record((int) $actorUser['id'], 'CREATE', 'rme_addendum', $addId, null, ['entity_type' => 'ASESMEN_PERAWAT', 'entity_id' => $asesmen['asesmen_id']], $ipAddress);

        return ['ok' => true, 'http_status' => 201, 'message' => 'Addendum asesmen perawat berhasil disimpan (append-only).'];
    }

    /**
     * Snapshot Display TV Poli (tanpa data PII pasien).
     *
     * @return array<string, mixed>
     */
    public function getDisplayPoliSnapshot(?int $poliId = null): array
    {
        $today = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d');

        $base = $this->db->table('episode_poli ep')
            ->select('ep.episode_id, ep.status_episode, ep.jumlah_panggil, ep.waktu_panggil_terakhir, r.nomor_antrean_poli, pl.nama_poli, d.nama_dokter')
            ->join('registrasi_antrean r', 'r.id = ep.kunjungan_id', 'inner')
            ->join('kuota_harian k', 'k.id = r.kuota_harian_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep.poli_id', 'inner')
            ->join('dokter d', 'd.id = ep.dokter_id', 'inner')
            ->where('k.tgl_periksa', $today);

        if ($poliId !== null && $poliId > 0) {
            $base->where('ep.poli_id', $poliId);
        }

        $rows = $base->orderBy('ep.waktu_panggil_terakhir', 'DESC')->orderBy('ep.episode_id', 'ASC')->get()->getResultArray();

        $activeCalls = array_values(array_filter($rows, static fn ($r) => in_array($r['status_episode'], ['ASESMEN_PERAWAT', 'PERIKSA_DOKTER'], true)));
        $waiting     = array_values(array_filter($rows, static fn ($r) => in_array($r['status_episode'], ['MENUNGGU_PERAWAT', 'SIAP_DOKTER'], true)));

        return [
            'tgl_periksa'  => $today,
            'server_time'  => (new DateTimeImmutable('now', $this->tz))->format('H:i:s'),
            'active_calls' => array_slice($activeCalls, 0, 6),
            'waiting_list' => array_slice($waiting, 0, 12),
        ];
    }

    /**
     * @return array{ok: bool, http_status: int, message?: string, data?: array<string, mixed>}
     */
    private function fetchEpisodeForActor(int $episodeId, array $actorUser): array
    {
        $row = $this->db->table('episode_poli ep')
            ->select(
                'ep.*, r.kode_booking, r.no_rawat, r.nomor_antrean_poli, r.status_antrean, r.waktu_checkin, '
                . 'ps.id AS pasien_id, ps.no_rm, ps.nama_lengkap, ps.tgl_lahir, ps.jenis_kelamin, '
                . 'pl.nama_poli, pl.kode_poli_rs, d.nama_dokter, pj.nama_penjamin'
            )
            ->join('registrasi_antrean r', 'r.id = ep.kunjungan_id', 'inner')
            ->join('pasien ps', 'ps.id = r.pasien_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep.poli_id', 'inner')
            ->join('dokter d', 'd.id = ep.dokter_id', 'inner')
            ->join('penjamin pj', 'pj.id = r.penjamin_id', 'inner')
            ->where('ep.episode_id', $episodeId)
            ->get()
            ->getRowArray();

        if (! $row) {
            return ['ok' => false, 'http_status' => 404, 'message' => 'Episode klinis tidak ditemukan.'];
        }

        $mappedPoliId = $this->resolveMappedPoliId((int) ($actorUser['id'] ?? 0));
        if ($mappedPoliId !== null && (int) $row['poli_id'] !== $mappedPoliId) {
            return ['ok' => false, 'http_status' => 403, 'message' => 'Akses ditolak: episode ini berada di luar poliklinik penugasan Anda.'];
        }

        return ['ok' => true, 'http_status' => 200, 'data' => $row];
    }

    private function recordHistory(string $domain, int $refId, ?string $from, string $to, array $actorUser, string $reason): void
    {
        $this->db->table('klinis_status_history')->insert([
            'domain'     => $domain,
            'ref_id'     => $refId,
            'from_state' => $from,
            'to_state'   => $to,
            'actor_id'   => (int) ($actorUser['id'] ?? 0),
            'actor_role' => strtoupper((string) ($actorUser['kode_role'] ?? 'PERAWAT')),
            'reason'     => $reason,
            'created_at' => (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s'),
        ]);
    }

    private function canRollback(array $row, DateTimeImmutable $now): bool
    {
        if (($row['status_episode'] ?? '') !== 'ASESMEN_PERAWAT' || ! empty($row['asesmen_id'])) {
            return false;
        }
        $ts = (string) ($row['waktu_panggil_terakhir'] ?? '');
        if ($ts === '') {
            return false;
        }
        try {
            $calledAt = new DateTimeImmutable($ts, $this->tz);

            return ($now->getTimestamp() - $calledAt->getTimestamp()) < 120;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array{usia_hari: int, usia_tahun: int}
     */
    private function computeAgeInfo(?string $tglLahir, DateTimeImmutable $now): array
    {
        if (! $tglLahir) {
            return ['usia_hari' => 10950, 'usia_tahun' => 30];
        }
        try {
            $dob  = new DateTimeImmutable($tglLahir, $this->tz);
            $diff = $dob->diff($now);

            return [
                'usia_hari'  => max(0, (int) $diff->days),
                'usia_tahun' => max(0, (int) $diff->y),
            ];
        } catch (Throwable) {
            return ['usia_hari' => 10950, 'usia_tahun' => 30];
        }
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['t', 'true', '1', 'yes', 'on'], true);
    }
}

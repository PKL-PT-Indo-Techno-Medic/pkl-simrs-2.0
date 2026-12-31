<?php

namespace App\Services\Clinical;

use App\Services\AuditTrailService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DomainException;

class TtvHistoryService
{
    private BaseConnection $db;
    private AuditTrailService $audit;

    public function __construct()
    {
        $this->db    = Database::connect();
        $this->audit = new AuditTrailService();
    }

    /**
     * Ambil indikasi awal kunjungan berdasarkan registrasi_id.
     */
    public function getAdmisiIndikasi(int $registrasiId): ?array
    {
        if ($registrasiId <= 0 || ! $this->db->tableExists('admisi_indikasi_kunjungan')) {
            return null;
        }

        return $this->db->table('admisi_indikasi_kunjungan a')
            ->select('a.*, u.nama_lengkap AS petugas_nama')
            ->join('users u', 'u.id = a.petugas_admisi_id', 'left')
            ->where('a.registrasi_id', $registrasiId)
            ->get()
            ->getRowArray() ?: null;
    }

    /**
     * Simpan/perbarui Indikasi Awal Kunjungan dari Loket Admisi agar sinkron ke Nurse Station & Riwayat TTV.
     */
    public function saveAdmisiIndikasi(array $input, array $admisiUser, string $ipAddress): array
    {
        $registrasiId = (int) ($input['registrasi_id'] ?? 0);
        $keluhan      = trim((string) ($input['keluhan_awal'] ?? ''));
        $indikasi     = strtoupper(trim((string) ($input['indikasi_khusus'] ?? 'REGULER')));
        $kondisi      = strtoupper(trim((string) ($input['kondisi_datang'] ?? 'JALAN_SENDIRI')));
        $catatan      = trim((string) ($input['catatan_admisi'] ?? ''));

        if ($registrasiId <= 0) {
            throw new DomainException('ID registrasi kunjungan wajib dipilih.');
        }
        if (mb_strlen($keluhan) < 3) {
            throw new DomainException('Indikasi / keluhan awal pasien minimal 3 karakter.');
        }
        if (! in_array($indikasi, ['REGULER', 'GAWAT_DARURAT', 'IBU_HAMIL', 'PENYAKIT_MENULAR', 'LANSIA_KURSI_RODA', 'NYERI_HEBAT'], true)) {
            $indikasi = 'REGULER';
        }
        if (! in_array($kondisi, ['JALAN_SENDIRI', 'KURSI_RODA', 'BRANKAR', 'DIGENDONG'], true)) {
            $kondisi = 'JALAN_SENDIRI';
        }

        $reg = $this->db->table('registrasi_antrean')->select('id, pasien_id')->where('id', $registrasiId)->get()->getRowArray();
        if (! $reg) {
            throw new DomainException('Data registrasi kunjungan tidak ditemukan.');
        }

        $now = date('Y-m-d H:i:sP');
        $this->db->query(
            "INSERT INTO admisi_indikasi_kunjungan
                (registrasi_id, pasien_id, keluhan_awal, indikasi_khusus, kondisi_datang, catatan_admisi, petugas_admisi_id, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (registrasi_id) DO UPDATE SET
                keluhan_awal      = EXCLUDED.keluhan_awal,
                indikasi_khusus   = EXCLUDED.indikasi_khusus,
                kondisi_datang    = EXCLUDED.kondisi_datang,
                catatan_admisi    = EXCLUDED.catatan_admisi,
                petugas_admisi_id = EXCLUDED.petugas_admisi_id,
                updated_at        = EXCLUDED.updated_at",
            [
                $registrasiId,
                (int) $reg['pasien_id'],
                mb_substr($keluhan, 0, 255),
                $indikasi,
                $kondisi,
                $catatan !== '' ? $catatan : null,
                (int) $admisiUser['id'],
                $now,
                $now,
            ]
        );

        $this->audit->record(
            (int) $admisiUser['id'],
            'ADMISI_SAVE_INDIKASI',
            'admisi_indikasi_kunjungan',
            $registrasiId,
            null,
            ['indikasi_khusus' => $indikasi, 'kondisi_datang' => $kondisi],
            $ipAddress
        );

        return [
            'registrasi_id'   => $registrasiId,
            'pasien_id'       => (int) $reg['pasien_id'],
            'keluhan_awal'    => mb_substr($keluhan, 0, 255),
            'indikasi_khusus' => $indikasi,
            'kondisi_datang'  => $kondisi,
            'catatan_admisi'  => $catatan !== '' ? $catatan : null,
        ];
    }

    /**
     * Rekam entri baru ke ttv_riwayat_log (IMMUTABLE) dengan validasi ketat seluruh parameter klinis.
     * Dipanggil otomatis di dalam transaksi NurseStationService saat Perawat mengunci TTV.
     */
    public function recordValidatedTtv(array $payload, array $actorUser, string $ipAddress): array
    {
        $pasienId = (int) ($payload['pasien_id'] ?? 0);
        $pasien   = $this->db->table('pasien')
            ->select('id, no_rm, nama_lengkap')
            ->where('id', $pasienId)
            ->where('merged_to_id IS NULL', null, false)
            ->get()
            ->getRowArray();

        if (! $pasien || trim((string) $pasien['no_rm']) === '') {
            throw new DomainException('Pasien valid dengan No. RM tidak ditemukan.');
        }

        $sistolik  = (int) ($payload['td_sistolik'] ?? ($payload['sistol'] ?? 0));
        $diastolik = (int) ($payload['td_diastolik'] ?? ($payload['diastol'] ?? 0));
        $nadi      = (int) ($payload['nadi_bpm'] ?? ($payload['nadi'] ?? 0));
        $rr        = (int) ($payload['rr_per_menit'] ?? ($payload['rr'] ?? 0));
        $suhu      = (float) str_replace(',', '.', (string) ($payload['suhu_c'] ?? ($payload['suhu'] ?? 0)));
        $spo2      = (int) ($payload['spo2_persen'] ?? ($payload['spo2'] ?? 0));

        if ($sistolik < 40 || $sistolik > 300 || $diastolik < 20 || $diastolik > 200 || $diastolik >= $sistolik) {
            throw new DomainException('Nilai Tekanan Darah tidak valid (sistolik harus > diastolik dan dalam rentang fisiologis).');
        }
        if ($nadi < 20 || $nadi > 260) {
            throw new DomainException('Denyut nadi tidak valid (rentang 20-260 bpm).');
        }
        if ($rr < 5 || $rr > 90) {
            throw new DomainException('Laju pernapasan tidak valid (rentang 5-90 x/menit).');
        }
        if ($suhu < 30.0 || $suhu > 44.0) {
            throw new DomainException('Suhu tubuh tidak valid (rentang 30.0-44.0 °C).');
        }
        if ($spo2 < 40 || $spo2 > 100) {
            throw new DomainException('Saturasi oksigen (SpO2) tidak valid (rentang 40-100%).');
        }

        $posisiTd = $this->whitelist($payload['posisi_td'] ?? 'DUDUK', ['DUDUK', 'BERBARING', 'BERDIRI'], 'DUDUK');
        $irama    = $this->whitelist($payload['irama_nadi'] ?? 'TERATUR', ['TERATUR', 'TIDAK_TERATUR'], 'TERATUR');
        $kekuatan = $this->whitelist($payload['kekuatan_nadi'] ?? 'KUAT', ['KUAT', 'SEDANG', 'LEMAH', 'TIDAK_TERABA'], 'KUAT');
        $lokSuhu  = $this->whitelist($payload['lokasi_suhu'] ?? 'AKSILA', ['AKSILA', 'ORAL', 'TIMPANI', 'REKTAL'], 'AKSILA');
        $statusO2 = $this->whitelist($payload['status_oksigen'] ?? 'UDARA_RUANGAN', ['UDARA_RUANGAN', 'NASAL_KANUL', 'SIMPLE_MASK', 'NRM', 'VENTILATOR'], 'UDARA_RUANGAN');
        $rawFlow  = $payload['o2_flow_lpm'] ?? '';
        $o2Flow   = ($statusO2 === 'UDARA_RUANGAN' || $rawFlow === '' || $rawFlow === null)
            ? null
            : round((float) str_replace(',', '.', (string) $rawFlow), 1);

        if ($statusO2 !== 'UDARA_RUANGAN' && ($o2Flow === null || $o2Flow <= 0)) {
            throw new DomainException('Aliran oksigen (L/menit) wajib diisi bila pasien memakai alat bantu oksigen.');
        }

        $rawBb = $payload['bb_kg'] ?? '';
        $rawTb = $payload['tb_cm'] ?? '';
        $bb    = ($rawBb !== '' && $rawBb !== null) ? round((float) str_replace(',', '.', (string) $rawBb), 2) : null;
        $tb    = ($rawTb !== '' && $rawTb !== null) ? round((float) str_replace(',', '.', (string) $rawTb), 2) : null;
        $imt   = ($bb !== null && $tb !== null && $tb > 20) ? round($bb / (($tb / 100) ** 2), 2) : null;

        $skorNyeri = max(0, min(10, (int) ($payload['skor_nyeri'] ?? ($payload['skala_nyeri'] ?? 0))));
        $metodeNyr = $this->whitelist($payload['metode_nyeri'] ?? 'NRS', ['NRS', 'WONG_BAKER'], 'NRS');
        $lokNyeri  = trim((string) ($payload['lokasi_nyeri'] ?? '')) ?: null;

        $avpu = $this->whitelist($payload['kesadaran_avpu'] ?? 'ALERT', ['ALERT', 'VERBAL', 'PAIN', 'UNRESPONSIVE'], 'ALERT');
        $gcsE = max(1, min(4, (int) ($payload['gcs_e'] ?? 4)));
        $gcsV = max(1, min(5, (int) ($payload['gcs_v'] ?? 5)));
        $gcsM = max(1, min(6, (int) ($payload['gcs_m'] ?? 6)));
        $gcsT = $gcsE + $gcsV + $gcsM;

        $rawLk   = $payload['lingkar_kepala_cm'] ?? '';
        $rawLila = $payload['lingkar_lengan_cm'] ?? '';
        $lk      = ($rawLk !== '' && $rawLk !== null) ? round((float) str_replace(',', '.', (string) $rawLk), 2) : null;
        $lila    = ($rawLila !== '' && $rawLila !== null) ? round((float) str_replace(',', '.', (string) $rawLila), 2) : null;

        $registrasiId = ! empty($payload['registrasi_id']) ? (int) $payload['registrasi_id'] : null;
        $episodeId    = ! empty($payload['episode_id']) ? (int) $payload['episode_id'] : null;
        $asesmenId    = ! empty($payload['asesmen_id']) ? (int) $payload['asesmen_id'] : null;

        // Ambil indikasi Admisi otomatis bila belum dikirim eksplisit
        $indikasiAdmisi = trim((string) ($payload['indikasi_admisi'] ?? ''));
        if ($indikasiAdmisi === '' && $registrasiId !== null && $this->db->tableExists('admisi_indikasi_kunjungan')) {
            $ind = $this->db->table('admisi_indikasi_kunjungan')->where('registrasi_id', $registrasiId)->get()->getRowArray();
            if ($ind) {
                $indikasiAdmisi = '[' . $ind['indikasi_khusus'] . ' / ' . $ind['kondisi_datang'] . '] ' . $ind['keluhan_awal'];
            }
        }

        // Gunakan ep.poli_id sesuai skema aktual episode_poli
        $unitLayanan = trim((string) ($payload['unit_layanan'] ?? ''));
        if ($unitLayanan === '' && $episodeId !== null) {
            $poli = $this->db->table('episode_poli ep')
                ->select('pl.nama_poli')
                ->join('poliklinik pl', 'pl.id = ep.poli_id')
                ->where('ep.episode_id', $episodeId)
                ->get()
                ->getRowArray();
            $unitLayanan = (string) ($poli['nama_poli'] ?? 'Poliklinik Rawat Jalan');
        }
        if ($unitLayanan === '') {
            $unitLayanan = 'Poliklinik Rawat Jalan';
        }

        $now       = date('Y-m-d H:i:sP');
        $waktuUkur = ! empty($payload['waktu_pemeriksaan']) ? (string) $payload['waktu_pemeriksaan'] : $now;

        $catatan = trim((string) ($payload['catatan_kondisi'] ?? ($payload['catatan_keperawatan'] ?? '')));

        $row = [
            'pasien_id'             => $pasienId,
            'no_rm_snapshot'        => (string) $pasien['no_rm'],
            'registrasi_id'         => $registrasiId,
            'episode_id'            => $episodeId,
            'asesmen_id'            => $asesmenId,
            'td_sistolik'           => $sistolik,
            'td_diastolik'          => $diastolik,
            'posisi_td'             => $posisiTd,
            'nadi_bpm'              => $nadi,
            'irama_nadi'            => $irama,
            'kekuatan_nadi'         => $kekuatan,
            'rr_per_menit'          => $rr,
            'suhu_c'                => $suhu,
            'lokasi_suhu'           => $lokSuhu,
            'spo2_persen'           => $spo2,
            'status_oksigen'        => $statusO2,
            'o2_flow_lpm'           => $o2Flow,
            'bb_kg'                 => $bb,
            'tb_cm'                 => $tb,
            'imt'                   => $imt,
            'skor_nyeri'            => $skorNyeri,
            'metode_nyeri'          => $metodeNyr,
            'lokasi_nyeri'          => $lokNyeri !== null ? mb_substr($lokNyeri, 0, 120) : null,
            'kesadaran_avpu'        => $avpu,
            'gcs_e'                 => $gcsE,
            'gcs_v'                 => $gcsV,
            'gcs_m'                 => $gcsM,
            'gcs_total'             => $gcsT,
            'lingkar_kepala_cm'     => $lk,
            'lingkar_lengan_cm'     => $lila,
            'waktu_pemeriksaan'     => $waktuUkur,
            'unit_layanan'          => mb_substr($unitLayanan, 0, 120),
            'petugas_id'            => (int) $actorUser['id'],
            'nama_petugas_snapshot' => mb_substr((string) ($actorUser['nama_lengkap'] ?? $actorUser['username'] ?? 'Petugas'), 0, 150),
            'indikasi_admisi'       => $indikasiAdmisi !== '' ? mb_substr($indikasiAdmisi, 0, 255) : null,
            'catatan_kondisi'       => $catatan !== '' ? $catatan : null,
            'sumber_copy_ttv_id'    => ! empty($payload['sumber_copy_ttv_id']) ? (int) $payload['sumber_copy_ttv_id'] : null,
            'status_valid'          => true,
            'created_at'            => $now,
        ];

        $this->db->table('ttv_riwayat_log')->insert($row);
        $ttvId = (int) $this->db->insertID();

        $this->audit->record(
            (int) $actorUser['id'],
            'RECORD_TTV_RIWAYAT',
            'ttv_riwayat_log',
            $ttvId,
            null,
            [
                'pasien_id'          => $pasienId,
                'td'                 => "{$sistolik}/{$diastolik}",
                'spo2'               => $spo2,
                'sumber_copy_ttv_id' => $row['sumber_copy_ttv_id'],
            ],
            $ipAddress
        );

        $row['ttv_id']    = $ttvId;
        $row['copy_text'] = $this->formatClipboardText($row, (string) $pasien['nama_lengkap']);

        return $row;
    }

    /**
     * Ambil TTV valid terakhir pasien untuk tombol Copy-Forward kanan atas di halaman skrining cepat.
     * Hanya mengembalikan has_valid_history = true jika pasien memiliki No. RM valid & data TTV valid.
     */
    public function getLatestValidForCopyForward(int $pasienId, ?int $excludeEpisodeId = null): array
    {
        $pasien = $this->db->table('pasien')
            ->select('id, no_rm, nama_lengkap')
            ->where('id', $pasienId)
            ->where('merged_to_id IS NULL', null, false)
            ->get()
            ->getRowArray();

        if (! $pasien || trim((string) $pasien['no_rm']) === '') {
            return ['has_valid_history' => false, 'pasien' => null, 'latest' => null];
        }

        $qb = $this->db->table('ttv_riwayat_log')
            ->where('pasien_id', $pasienId)
            ->where('status_valid', true);

        if ($excludeEpisodeId !== null && $excludeEpisodeId > 0) {
            $qb->groupStart()
                ->where('episode_id IS NULL', null, false)
                ->orWhere('episode_id !=', $excludeEpisodeId)
                ->groupEnd();
        }

        $latest = $qb->orderBy('waktu_pemeriksaan', 'DESC')
            ->orderBy('ttv_id', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        if (! $latest || ! $this->isRecordClinicallyValid($latest)) {
            return ['has_valid_history' => false, 'pasien' => $pasien, 'latest' => null];
        }

        $ts = strtotime((string) $latest['waktu_pemeriksaan']);
        $latest['tanggal_singkat'] = $ts ? date('d/m/Y H:i', $ts) : (string) $latest['waktu_pemeriksaan'];
        $latest['button_label']    = sprintf('%s · %s', $pasien['nama_lengkap'], $latest['tanggal_singkat']);
        $latest['copy_text']       = $this->formatClipboardText($latest, (string) $pasien['nama_lengkap']);

        return [
            'has_valid_history' => true,
            'pasien'            => $pasien,
            'latest'            => $latest,
        ];
    }

    /**
     * Daftar kronologis riwayat TTV untuk menu aside /riwayat-ttv (paginasi server-side + tren).
     */
    public function listHistory(array $filters): array
    {
        $page     = max(1, (int) ($filters['page'] ?? 1));
        $perPage  = min(100, max(10, (int) ($filters['per_page'] ?? 20)));
        $search   = trim((string) ($filters['search'] ?? ''));
        $unit     = trim((string) ($filters['unit_layanan'] ?? ''));
        $tglDari  = trim((string) ($filters['tgl_dari'] ?? ''));
        $tglSamp  = trim((string) ($filters['tgl_sampai'] ?? ''));
        $pasienId = (int) ($filters['pasien_id'] ?? 0);

        $qb = $this->db->table('ttv_riwayat_log t')
            ->select('t.*, p.nama_lengkap AS nama_pasien, p.tgl_lahir, p.jenis_kelamin')
            ->join('pasien p', 'p.id = t.pasien_id')
            ->where('t.status_valid', true);

        if ($pasienId > 0) {
            $qb->where('t.pasien_id', $pasienId);
        }
        if ($search !== '') {
            $qb->groupStart()
                ->like('t.no_rm_snapshot', $search, 'both', null, true)
                ->orLike('p.nama_lengkap', $search, 'both', null, true)
                ->orLike('t.nama_petugas_snapshot', $search, 'both', null, true)
                ->groupEnd();
        }
        if ($unit !== '') {
            $qb->where('t.unit_layanan', $unit);
        }
        if ($tglDari !== '') {
            $qb->where('DATE(t.waktu_pemeriksaan) >=', $tglDari);
        }
        if ($tglSamp !== '') {
            $qb->where('DATE(t.waktu_pemeriksaan) <=', $tglSamp);
        }

        $total = $qb->countAllResults(false);
        $rows  = $qb->orderBy('t.waktu_pemeriksaan', 'DESC')
            ->orderBy('t.ttv_id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()
            ->getResultArray();

        foreach ($rows as &$r) {
            $r['status_klinis'] = $this->evaluateClinicalAlert($r);
            $r['copy_text']     = $this->formatClipboardText($r, (string) $r['nama_pasien']);
        }
        unset($r);

        return [
            'data' => $rows,
            'meta' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * Format teks standar klinis siap salin ke clipboard (tombol ikon Copy di /riwayat-ttv).
     */
    public function formatClipboardText(array $row, string $namaPasien): string
    {
        $ts      = strtotime((string) ($row['waktu_pemeriksaan'] ?? 'now'));
        $waktu   = $ts ? date('d/m/Y H:i', $ts) : (string) ($row['waktu_pemeriksaan'] ?? '-');
        $o2Label = ($row['status_oksigen'] ?? 'UDARA_RUANGAN') === 'UDARA_RUANGAN'
            ? 'Udara Ruangan'
            : str_replace('_', ' ', (string) $row['status_oksigen']) . ' ' . ($row['o2_flow_lpm'] ?? '-') . ' L/mnt';

        $lines = [
            '=== RIWAYAT TANDA-TANDA VITAL (TTV) ===',
            sprintf('Pasien      : %s (%s)', $namaPasien, (string) ($row['no_rm_snapshot'] ?? '-')),
            sprintf('Waktu / Unit: %s | %s', $waktu, (string) ($row['unit_layanan'] ?? '-')),
            sprintf('Pemeriksa   : %s', (string) ($row['nama_petugas_snapshot'] ?? '-')),
            sprintf('TD          : %s/%s mmHg (%s)', $row['td_sistolik'], $row['td_diastolik'], $row['posisi_td']),
            sprintf('Nadi        : %s bpm (%s, %s)', $row['nadi_bpm'], $row['irama_nadi'], $row['kekuatan_nadi']),
            sprintf('Respirasi   : %s x/menit', $row['rr_per_menit']),
            sprintf('Suhu        : %s °C (%s)', $row['suhu_c'], $row['lokasi_suhu']),
            sprintf('SpO2        : %s%% (%s)', $row['spo2_persen'], $o2Label),
            sprintf('Antropometri: BB %s kg | TB %s cm | IMT %s', $row['bb_kg'] ?? '-', $row['tb_cm'] ?? '-', $row['imt'] ?? '-'),
            sprintf('Nyeri       : %s/10 (%s%s)', $row['skor_nyeri'], $row['metode_nyeri'], ! empty($row['lokasi_nyeri']) ? ', lokasi: ' . $row['lokasi_nyeri'] : ''),
            sprintf('Kesadaran   : %s | GCS %s (E%s V%s M%s)', $row['kesadaran_avpu'], $row['gcs_total'], $row['gcs_e'], $row['gcs_v'], $row['gcs_m']),
        ];

        if (! empty($row['lingkar_kepala_cm']) || ! empty($row['lingkar_lengan_cm'])) {
            $lines[] = sprintf('LK / LILA   : LK %s cm | LILA %s cm', $row['lingkar_kepala_cm'] ?? '-', $row['lingkar_lengan_cm'] ?? '-');
        }
        if (! empty($row['indikasi_admisi'])) {
            $lines[] = 'Indikasi    : ' . $row['indikasi_admisi'];
        }
        if (! empty($row['catatan_kondisi'])) {
            $lines[] = 'Catatan     : ' . $row['catatan_kondisi'];
        }

        return implode("\n", $lines);
    }

    private function isRecordClinicallyValid(array $row): bool
    {
        $valid = is_bool($row['status_valid'])
            ? $row['status_valid']
            : in_array(strtolower((string) $row['status_valid']), ['t', 'true', '1'], true);

        return $valid
            && (int) ($row['td_sistolik'] ?? 0) >= 40
            && (int) ($row['td_diastolik'] ?? 0) >= 20
            && (int) ($row['nadi_bpm'] ?? 0) >= 20
            && (int) ($row['rr_per_menit'] ?? 0) >= 5
            && (int) ($row['spo2_persen'] ?? 0) >= 40;
    }

    private function evaluateClinicalAlert(array $r): string
    {
        if ((int) $r['spo2_persen'] < 92 || (int) $r['gcs_total'] < 13 || (int) $r['td_sistolik'] >= 180 || (int) $r['td_sistolik'] < 90 || (float) $r['suhu_c'] >= 39.0) {
            return 'KRITIS';
        }
        if ((int) $r['td_sistolik'] >= 140 || (int) $r['td_diastolik'] >= 90 || (float) $r['suhu_c'] >= 37.8 || (int) $r['skor_nyeri'] >= 6 || (int) $r['spo2_persen'] < 95) {
            return 'WASPADA';
        }

        return 'STABIL';
    }

    private function whitelist($val, array $allowed, string $default): string
    {
        $up = strtoupper(trim((string) $val));
        return in_array($up, $allowed, true) ? $up : $default;
    }
}

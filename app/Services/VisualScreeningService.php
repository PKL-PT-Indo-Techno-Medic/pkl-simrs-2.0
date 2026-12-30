<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Throwable;

class VisualScreeningService
{
    private BaseConnection $db;
    private AuditTrailService $auditTrail;
    private DateTimeZone $tz;

    public function __construct()
    {
        $this->db         = Database::connect();
        $this->auditTrail = new AuditTrailService();
        $this->tz         = new DateTimeZone('Asia/Jakarta');
    }

    /**
     * Evaluasi deterministik non-diagnostik (< 10 detik) dari 4 observasi visual/lisan cepat.
     * Bukan TTV, bukan diagnosis, dan bukan SOAP.
     *
     * @param array<string, mixed> $input
     *
     * @return array{
     *   tanda_gawat_darurat: bool,
     *   gejala_infeksi_ppi: bool,
     *   tampak_lemah_risiko_jatuh: bool,
     *   riwayat_luka_trauma: bool,
     *   tingkat_urgensi: string,
     *   perlu_isolasi_ppi: bool,
     *   prioritas_antrean: int,
     *   rekomendasi_igd: bool,
     *   instruksi_petugas: string
     * }
     */
    public function evaluateFlags(array $input): array
    {
        $gawat   = $this->toBool($input['tanda_gawat_darurat'] ?? false);
        $infeksi = $this->toBool($input['gejala_infeksi_ppi'] ?? false);
        $lemah   = $this->toBool($input['tampak_lemah_risiko_jatuh'] ?? false);
        $luka    = $this->toBool($input['riwayat_luka_trauma'] ?? false);

        $rekomendasiIgd = $gawat;
        $isolasiPpi     = $infeksi;

        if ($rekomendasiIgd) {
            $urgensi   = 'MERAH';
            $prioritas = 2;
            $instruksi = 'PERINGATAN MERAH: Arahkan pasien langsung ke IGD. Jangan antrekan di poli reguler kecuali atas instruksi medis.';
        } elseif ($isolasiPpi || $lemah || $luka) {
            $urgensi   = 'KUNING';
            $prioritas = 1;
            $bagian    = [];
            if ($isolasiPpi) {
                $bagian[] = 'berikan masker medis & arahkan ke kursi tunggu terpisah (Isolasi PPI)';
            }
            if ($lemah || $luka) {
                $bagian[] = 'tandai prioritas antrean perawat & sediakan kursi roda bila perlu';
            }
            $instruksi = 'PERHATIAN KUNING: ' . ucfirst(implode('; ', $bagian)) . '.';
        } else {
            $urgensi   = 'HIJAU';
            $prioritas = 0;
            $instruksi = 'Kondisi visual stabil - lanjutkan ke antrean poli reguler.';
        }

        return [
            'tanda_gawat_darurat'       => $gawat,
            'gejala_infeksi_ppi'        => $infeksi,
            'tampak_lemah_risiko_jatuh' => $lemah,
            'riwayat_luka_trauma'       => $luka,
            'tingkat_urgensi'           => $urgensi,
            'perlu_isolasi_ppi'         => $isolasiPpi,
            'prioritas_antrean'         => $prioritas,
            'rekomendasi_igd'           => $rekomendasiIgd,
            'instruksi_petugas'         => $instruksi,
        ];
    }

    /**
     * Simpan skrining visual awal untuk registrasi_antrean (kanal ADMISI atau APM_KIOSK).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actorUser
     *
     * @return array<string, mixed>
     */
    public function recordForRegistration(
        int $registrasiId,
        string $sumberKanal,
        array $input,
        array $actorUser,
        string $ipAddress
    ): array {
        $kanal = strtoupper(trim($sumberKanal));
        if (! in_array($kanal, ['ADMISI', 'APM_KIOSK'], true)) {
            throw new DomainException('Kanal skrining visual tidak sah.');
        }

        $actorId = (int) ($actorUser['id'] ?? 0);
        if ($actorId <= 0) {
            throw new DomainException('Identitas petugas/kanal tidak valid.');
        }

        $reg = $this->db->table('registrasi_antrean')
            ->select('id, kode_booking, status_antrean')
            ->where('id', $registrasiId)
            ->get()
            ->getRowArray();

        if (! $reg) {
            throw new DomainException("Registrasi #{$registrasiId} tidak ditemukan.", 404);
        }

        if (in_array((string) $reg['status_antrean'], ['SELESAI', 'BATAL'], true)) {
            throw new DomainException("Skrining visual ditolak karena registrasi berstatus {$reg['status_antrean']}.", 422);
        }

        $eval    = $this->evaluateFlags($input);
        $catatan = trim((string) ($input['catatan_singkat'] ?? ''));
        $catatan = $catatan !== '' ? mb_substr($catatan, 0, 255) : null;

        // Jika MERAH dan belum dikonfirmasi eksplisit, tahan penyimpanan & kirim igd_alert
        if ($eval['rekomendasi_igd'] && ! $this->toBool($input['konfirmasi_tetap_simpan'] ?? false)) {
            return [
                'saved'         => false,
                'igd_alert'     => true,
                'http_status'   => 200,
                'registrasi_id' => $registrasiId,
                'kode_booking'  => (string) $reg['kode_booking'],
                'hasil'         => $eval,
            ];
        }

        // Cek kunci status episode (paritas untuk SQLite & pesan ramah sebelum trigger PG)
        $ep = $this->db->table('episode_poli')
            ->select('status_episode')
            ->where('kunjungan_id', $registrasiId)
            ->where('jenis_episode', 'UTAMA')
            ->get()
            ->getRowArray();

        $existing = $this->db->table('skrining_visual_awal')
            ->where('registrasi_id', $registrasiId)
            ->get()
            ->getRowArray();

        if ($existing && $ep && (string) $ep['status_episode'] !== 'MENUNGGU_PERAWAT') {
            throw new DomainException("skrining_visual_awal terkunci karena pasien sudah berstatus {$ep['status_episode']}.", 409);
        }

        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $payload = [
            'registrasi_id'             => $registrasiId,
            'sumber_kanal'              => $kanal,
            'petugas_id'                => $actorId,
            'tanda_gawat_darurat'       => $eval['tanda_gawat_darurat'],
            'gejala_infeksi_ppi'        => $eval['gejala_infeksi_ppi'],
            'tampak_lemah_risiko_jatuh' => $eval['tampak_lemah_risiko_jatuh'],
            'riwayat_luka_trauma'       => $eval['riwayat_luka_trauma'],
            'tingkat_urgensi'           => $eval['tingkat_urgensi'],
            'perlu_isolasi_ppi'         => $eval['perlu_isolasi_ppi'],
            'prioritas_antrean'         => $eval['prioritas_antrean'],
            'rekomendasi_igd'           => $eval['rekomendasi_igd'],
            'catatan_singkat'           => $catatan,
            'updated_at'                => $nowSql,
        ];

        $this->db->transBegin();
        try {
            if ($existing) {
                $skriningId = (int) $existing['skrining_id'];
                $this->db->table('skrining_visual_awal')
                    ->where('skrining_id', $skriningId)
                    ->update($payload);
                $aksi = 'SKRINING_UPDATE';
            } else {
                $payload['created_at'] = $nowSql;
                $this->db->table('skrining_visual_awal')->insert($payload);
                $skriningId = (int) $this->db->insertID();
                $aksi       = 'SKRINING_CREATE';
            }

            if ($this->db->transStatus() === false) {
                $dbErr = $this->db->error();
                throw new DomainException($dbErr['message'] ?: 'Gagal menyimpan skrining visual.');
            }

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        // audit_logs.aksi bertipe VARCHAR(20): SKRINING_CREATE (15) / SKRINING_UPDATE (15)
        $this->auditTrail->record(
            $actorId,
            $aksi,
            'skrining_visual_awal',
            $skriningId,
            $existing ? [
                'tingkat_urgensi'   => $existing['tingkat_urgensi'],
                'perlu_isolasi_ppi' => $this->toBool($existing['perlu_isolasi_ppi']),
                'prioritas_antrean' => (int) $existing['prioritas_antrean'],
                'rekomendasi_igd'   => $this->toBool($existing['rekomendasi_igd']),
            ] : null,
            [
                'registrasi_id'     => $registrasiId,
                'sumber_kanal'      => $kanal,
                'tingkat_urgensi'   => $eval['tingkat_urgensi'],
                'perlu_isolasi_ppi' => $eval['perlu_isolasi_ppi'],
                'prioritas_antrean' => $eval['prioritas_antrean'],
                'rekomendasi_igd'   => $eval['rekomendasi_igd'],
            ],
            $ipAddress
        );

        return [
            'saved'         => true,
            'igd_alert'     => $eval['rekomendasi_igd'],
            'http_status'   => $existing ? 200 : 201,
            'skrining_id'   => $skriningId,
            'registrasi_id' => $registrasiId,
            'kode_booking'  => (string) $reg['kode_booking'],
            'sumber_kanal'  => $kanal,
            'hasil'         => $eval,
        ];
    }

    /**
     * Ambil skrining visual untuk tampilan read-only di Nurse Station & Sticky Banner Dokter.
     *
     * @return array<string, mixed>|null
     */
    public function findByRegistrationId(int $registrasiId): ?array
    {
        $row = $this->db->table('skrining_visual_awal')
            ->where('registrasi_id', $registrasiId)
            ->get()
            ->getRowArray();

        if (! $row) {
            return null;
        }

        return [
            'skrining_id'               => (int) $row['skrining_id'],
            'registrasi_id'             => (int) $row['registrasi_id'],
            'sumber_kanal'              => (string) $row['sumber_kanal'],
            'tanda_gawat_darurat'       => $this->toBool($row['tanda_gawat_darurat']),
            'gejala_infeksi_ppi'        => $this->toBool($row['gejala_infeksi_ppi']),
            'tampak_lemah_risiko_jatuh' => $this->toBool($row['tampak_lemah_risiko_jatuh']),
            'riwayat_luka_trauma'       => $this->toBool($row['riwayat_luka_trauma']),
            'tingkat_urgensi'           => (string) $row['tingkat_urgensi'],
            'perlu_isolasi_ppi'         => $this->toBool($row['perlu_isolasi_ppi']),
            'prioritas_antrean'         => (int) $row['prioritas_antrean'],
            'rekomendasi_igd'           => $this->toBool($row['rekomendasi_igd']),
            'catatan_singkat'           => $row['catatan_singkat'],
            'created_at'                => $row['created_at'],
            'updated_at'                => $row['updated_at'],
        ];
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        return in_array(strtolower(trim((string) $value)), ['t', 'true', '1', 'yes', 'on'], true);
    }
}

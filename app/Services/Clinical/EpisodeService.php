<?php

namespace App\Services\Clinical;

use App\Services\AuditTrailService;
use App\Services\RegistrationService;
use App\Services\VisitStateMachine;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DomainException;

class EpisodeService
{
    private BaseConnection $db;
    private RegistrationService $registrationService;
    private AuditTrailService $auditTrail;

    public function __construct()
    {
        $this->db                  = Database::connect();
        $this->registrationService = new RegistrationService();
        $this->auditTrail          = new AuditTrailService();
    }

    /**
     * Ambil/sinkronkan antrean pasien CHECKED_IN dari Titik 1 menjadi episode_poli (MENUNGGU_PERAWAT).
     */
    public function listNurseQueue(int $poliklinikId): array
    {
        $this->db->query("
            INSERT INTO episode_poli (registrasi_id, poliklinik_id, dokter_id, jenis_episode, status_episode)
            SELECT r.id, j.poliklinik_id, j.dokter_id, 'UTAMA', 'MENUNGGU_PERAWAT'
            FROM registrasi_antrean r
            JOIN kuota_harian k ON k.id = r.kuota_harian_id
            JOIN jadwal_dokter j ON j.id = k.jadwal_dokter_id
            LEFT JOIN episode_poli ep ON ep.registrasi_id = r.id AND ep.jenis_episode = 'UTAMA'
            WHERE r.status_antrean = 'CHECKED_IN'
              AND j.poliklinik_id = ?
              AND ep.episode_id IS NULL
            ON CONFLICT DO NOTHING
        ", [$poliklinikId]);

        return $this->db->query("
            SELECT ep.episode_id, ep.registrasi_id, ep.status_episode, ep.jumlah_panggil,
                   r.no_rawat, r.kode_booking, r.nomor_antrean_poli,
                   p.id AS pasien_id, p.no_rm, p.nama_lengkap, p.tgl_lahir, p.jenis_kelamin,
                   d.nama_dokter, pn.nama_penjamin,
                   (CURRENT_DATE - p.tgl_lahir) AS usia_hari
            FROM episode_poli ep
            JOIN registrasi_antrean r ON r.id = ep.registrasi_id
            JOIN pasien p ON p.id = r.pasien_id
            JOIN dokter d ON d.id = ep.dokter_id
            JOIN penjamin pn ON pn.id = r.penjamin_id
            WHERE ep.poliklinik_id = ?
              AND ep.status_episode IN ('MENUNGGU_PERAWAT','TIDAK_HADIR','ASESMEN_PERAWAT')
            ORDER BY ep.episode_id ASC
        ", [$poliklinikId])->getResultArray();
    }

    /**
     * Perawat memanggil pasien -> ASESMEN_PERAWAT + sinkron Titik 1 DIPANGGIL (Task 4 tunggal).
     */
    public function callPatient(int $episodeId, array $actorUser, string $ipAddress): array
    {
        $ep = $this->getEpisodeOrFail($episodeId);
        if (! in_array($ep['status_episode'], ['MENUNGGU_PERAWAT', 'TIDAK_HADIR'], true)) {
            throw new DomainException("Episode #{$episodeId} berstatus {$ep['status_episode']}, tidak dapat dipanggil.");
        }

        // Single Write Authority Titik 1: ubah CHECKED_IN -> DIPANGGIL (otomatis push Task 4 idempoten)
        $regTransition = null;
        if ($ep['status_antrean'] === VisitStateMachine::STATUS_CHECKED_IN) {
            $regTransition = $this->registrationService->transitionStatus(
                $ep['kode_booking'],
                VisitStateMachine::STATUS_DIPANGGIL,
                $actorUser,
                $ipAddress
            );
            if (! ($regTransition['success'] ?? false)) {
                throw new DomainException($regTransition['message'] ?? 'Gagal transisi status Titik 1.');
            }
        }

        $this->db->transBegin();
        $this->db->query("
            UPDATE episode_poli
            SET status_episode = 'ASESMEN_PERAWAT',
                jumlah_panggil = jumlah_panggil + 1,
                waktu_panggil_awal = COALESCE(waktu_panggil_awal, CURRENT_TIMESTAMP)
            WHERE episode_id = ?
        ", [$episodeId]);

        $this->recordStatusHistory('EPISODE', $episodeId, $ep['status_episode'], 'ASESMEN_PERAWAT', $actorUser, 'Perawat memanggil pasien');
        $this->db->transCommit();

        $this->auditTrail->record((int) $actorUser['id'], 'CALL_PATIENT', 'episode_poli', $episodeId, ['status' => $ep['status_episode']], ['status' => 'ASESMEN_PERAWAT'], $ipAddress);

        return ['episode_id' => $episodeId, 'status_episode' => 'ASESMEN_PERAWAT', 'titik1_sync' => $regTransition];
    }

    /**
     * Rollback salah panggil (< 2 menit & belum ada asesmen tersimpan).
     */
    public function rollbackWrongCall(int $episodeId, string $alasan, array $actorUser, string $ipAddress): array
    {
        $ep = $this->getEpisodeOrFail($episodeId);
        if ($ep['status_episode'] !== 'ASESMEN_PERAWAT') {
            throw new DomainException('Rollback hanya berlaku saat status ASESMEN_PERAWAT.');
        }

        $hasAsesmen = $this->db->table('asesmen_perawat')->where('episode_id', $episodeId)->countAllResults() > 0;
        if ($hasAsesmen) {
            throw new DomainException('Rollback ditolak karena data TTV sudah tersimpan.');
        }

        $elapsed = $this->db->query("SELECT EXTRACT(EPOCH FROM (CURRENT_TIMESTAMP - waktu_panggil_awal)) AS detik FROM episode_poli WHERE episode_id = ?", [$episodeId])->getRowArray();
        if ((float) ($elapsed['detik'] ?? 999) > 120.0) {
            throw new DomainException('Batas waktu rollback salah panggil (2 menit) telah terlewati.');
        }

        $this->db->transBegin();
        $this->db->table('episode_poli')->where('episode_id', $episodeId)->update(['status_episode' => 'MENUNGGU_PERAWAT']);
        $this->recordStatusHistory('EPISODE', $episodeId, 'ASESMEN_PERAWAT', 'MENUNGGU_PERAWAT', $actorUser, 'Rollback salah panggil: ' . $alasan);
        $this->db->transCommit();

        $this->auditTrail->record((int) $actorUser['id'], 'ROLLBACK_CALL', 'episode_poli', $episodeId, ['status' => 'ASESMEN_PERAWAT'], ['status' => 'MENUNGGU_PERAWAT', 'alasan' => $alasan], $ipAddress);

        return ['episode_id' => $episodeId, 'status_episode' => 'MENUNGGU_PERAWAT'];
    }

    /**
     * Tandai tidak hadir setelah 3x panggilan (bisa dipanggil ulang bila pasien melapor kembali).
     */
    public function markNoShow(int $episodeId, array $actorUser, string $ipAddress): array
    {
        $ep = $this->getEpisodeOrFail($episodeId);
        $newCount = (int) $ep['jumlah_panggil'] + 1;
        $target   = $newCount >= 3 ? 'TIDAK_HADIR' : 'MENUNGGU_PERAWAT';

        $this->db->transBegin();
        $this->db->table('episode_poli')->where('episode_id', $episodeId)->update([
            'jumlah_panggil' => $newCount,
            'status_episode' => $target,
        ]);
        $this->recordStatusHistory('EPISODE', $episodeId, $ep['status_episode'], $target, $actorUser, "Panggilan tidak dijawab ke-{$newCount}");
        $this->db->transCommit();

        return ['episode_id' => $episodeId, 'jumlah_panggil' => $newCount, 'status_episode' => $target];
    }

    public function recordStatusHistory(string $domain, int $refId, ?string $from, string $to, array $actorUser, ?string $reason = null): void
    {
        $this->db->table('klinis_status_history')->insert([
            'domain'     => $domain,
            'ref_id'     => $refId,
            'from_state' => $from,
            'to_state'   => $to,
            'actor_id'   => (int) $actorUser['id'],
            'actor_role' => (string) ($actorUser['kode_role'] ?? 'SYSTEM'),
            'reason'     => $reason,
        ]);
    }

    public function getEpisodeOrFail(int $episodeId): array
    {
        $row = $this->db->query("
            SELECT ep.*, r.kode_booking, r.no_rawat, r.status_antrean, r.pasien_id, r.penjamin_id,
                   p.no_rm, p.nama_lengkap, p.tgl_lahir, p.jenis_kelamin, pn.kode_penjamin
            FROM episode_poli ep
            JOIN registrasi_antrean r ON r.id = ep.registrasi_id
            JOIN pasien p ON p.id = r.pasien_id
            JOIN penjamin pn ON pn.id = r.penjamin_id
            WHERE ep.episode_id = ?
        ", [$episodeId])->getRowArray();

        if (! $row) {
            throw new DomainException("Episode #{$episodeId} tidak ditemukan.");
        }
        return $row;
    }
}

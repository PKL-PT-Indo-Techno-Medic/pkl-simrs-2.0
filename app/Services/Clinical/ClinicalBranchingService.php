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

class ClinicalBranchingService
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
     * Skenario 2: Konsul Antar-Poli di hari sama tanpa membuat registrasi_antrean baru.
     *
     * @param array<string, mixed> $actorUser
     *
     * @return array<string, mixed>
     */
    public function createInternalConsult(
        int $episodeAsalId,
        int $poliTujuanId,
        int $dokterTujuanId,
        string $alasanKonsul,
        ?string $ringkasanKlinis,
        array $actorUser,
        string $ipAddress
    ): array {
        $asal = $this->db->table('episode_poli')->where('episode_id', $episodeAsalId)->get()->getRowArray();
        if (! $asal) {
            throw new DomainException("Episode asal #{$episodeAsalId} tidak ditemukan.");
        }
        if ((int) $asal['poli_id'] === $poliTujuanId) {
            throw new DomainException('Konsul internal harus menuju poliklinik yang berbeda.');
        }
        if (! empty($asal['parent_episode_id'])) {
            throw new DomainException('Konsul berantai melebihi batas maksimal 1 tingkat.');
        }
        if (trim($alasanKonsul) === '') {
            throw new DomainException('Alasan konsul internal wajib diisi.');
        }

        $dup = $this->db->table('episode_poli')
            ->where(['kunjungan_id' => (int) $asal['kunjungan_id'], 'poli_id' => $poliTujuanId])
            ->get()->getRowArray();
        if ($dup) {
            throw new DomainException('Pasien sudah memiliki episode aktif pada poliklinik tujuan hari ini.');
        }

        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            $this->db->table('episode_poli')->insert([
                'kunjungan_id'      => (int) $asal['kunjungan_id'],
                'poli_id'           => $poliTujuanId,
                'dokter_id'         => $dokterTujuanId,
                'jenis_episode'     => 'KONSUL_INTERNAL',
                'parent_episode_id' => $episodeAsalId,
                'status_episode'    => 'SIAP_DOKTER',
                'created_at'        => $nowSql,
            ]);
            $episodeTujuanId = (int) $this->db->insertID();

            $this->db->table('konsul_internal')->insert([
                'episode_asal_id'    => $episodeAsalId,
                'episode_tujuan_id'  => $episodeTujuanId,
                'poli_asal_id'       => (int) $asal['poli_id'],
                'poli_tujuan_id'     => $poliTujuanId,
                'dokter_pengirim_id' => (int) $asal['dokter_id'],
                'dokter_tujuan_id'   => $dokterTujuanId,
                'alasan_konsul'      => trim($alasanKonsul),
                'ringkasan_klinis'   => trim((string) $ringkasanKlinis) ?: null,
                'status_konsul'      => 'MENUNGGU',
            ]);
            $konsulId = (int) $this->db->insertID();

            $this->db->table('klinis_status_history')->insert([
                'domain'     => 'EPISODE',
                'ref_id'     => $episodeTujuanId,
                'from_state' => null,
                'to_state'   => 'SIAP_DOKTER',
                'actor_id'   => (int) ($actorUser['id'] ?? 0),
                'actor_role' => strtoupper((string) ($actorUser['kode_role'] ?? 'DOKTER')),
                'reason'     => "Konsul internal dari episode #{$episodeAsalId}",
                'created_at' => $nowSql,
            ]);

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new DomainException('Gagal membuat konsul internal.');
            }
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->audit->record(
            (int) ($actorUser['id'] ?? 0),
            'KONSUL_CREATE',
            'konsul_internal',
            $konsulId,
            null,
            ['episode_asal_id' => $episodeAsalId, 'episode_tujuan_id' => $episodeTujuanId],
            $ipAddress
        );

        return ['konsul_id' => $konsulId, 'episode_tujuan_id' => $episodeTujuanId];
    }

    /**
     * Jawab konsul internal oleh dokter tujuan.
     *
     * @param array<string, mixed> $actorUser
     *
     * @return array<string, mixed>
     */
    public function answerInternalConsult(int $konsulId, string $jawaban, array $actorUser, string $ipAddress): array
    {
        $jawaban = trim($jawaban);
        if (strlen($jawaban) < 5) {
            throw new DomainException('Jawaban konsul minimal 5 karakter.');
        }

        $k = $this->db->table('konsul_internal')->where('konsul_id', $konsulId)->get()->getRowArray();
        if (! $k) {
            throw new DomainException("Konsul internal #{$konsulId} tidak ditemukan.");
        }

        $nowTz = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:sP');
        $this->db->table('konsul_internal')->where('konsul_id', $konsulId)->update([
            'jawaban_konsul' => $jawaban,
            'status_konsul'  => 'DIJAWAB',
            'answered_at'    => $nowTz,
        ]);

        $this->audit->record(
            (int) ($actorUser['id'] ?? 0),
            'KONSUL_ANSWER',
            'konsul_internal',
            $konsulId,
            ['status_konsul' => $k['status_konsul']],
            ['status_konsul' => 'DIJAWAB'],
            $ipAddress
        );

        return ['konsul_id' => $konsulId, 'status_konsul' => 'DIJAWAB', 'answered_at' => $nowTz];
    }

    /**
     * @return array{sent: list<array<string, mixed>>, incoming: list<array<string, mixed>>}
     */
    public function listConsultsForEpisode(int $episodeId): array
    {
        $sent = $this->db->table('konsul_internal ki')
            ->select('ki.*, pa.nama_poli AS poli_asal_nama, pt.nama_poli AS poli_tujuan_nama, da.nama_dokter AS dokter_pengirim_nama, dt.nama_dokter AS dokter_tujuan_nama')
            ->join('poliklinik pa', 'pa.id = ki.poli_asal_id', 'inner')
            ->join('poliklinik pt', 'pt.id = ki.poli_tujuan_id', 'inner')
            ->join('dokter da', 'da.id = ki.dokter_pengirim_id', 'inner')
            ->join('dokter dt', 'dt.id = ki.dokter_tujuan_id', 'inner')
            ->where('ki.episode_asal_id', $episodeId)
            ->orderBy('ki.konsul_id', 'DESC')
            ->get()->getResultArray();

        $incoming = $this->db->table('konsul_internal ki')
            ->select('ki.*, pa.nama_poli AS poli_asal_nama, pt.nama_poli AS poli_tujuan_nama, da.nama_dokter AS dokter_pengirim_nama, dt.nama_dokter AS dokter_tujuan_nama')
            ->join('poliklinik pa', 'pa.id = ki.poli_asal_id', 'inner')
            ->join('poliklinik pt', 'pt.id = ki.poli_tujuan_id', 'inner')
            ->join('dokter da', 'da.id = ki.dokter_pengirim_id', 'inner')
            ->join('dokter dt', 'dt.id = ki.dokter_tujuan_id', 'inner')
            ->where('ki.episode_tujuan_id', $episodeId)
            ->orderBy('ki.konsul_id', 'DESC')
            ->get()->getResultArray();

        return ['sent' => $sent, 'incoming' => $incoming];
    }

    /**
     * Skenario 3: Terbitkan SPRI Digital -> DIRUJUK_RANAP + Antrean TPPRI + Outbox VClaim.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actorUser
     *
     * @return array<string, mixed>
     */
    public function issueSpri(int $episodeId, array $input, array $actorUser, string $ipAddress): array
    {
        $ep = $this->db->table('episode_poli ep')
            ->select('ep.*, r.pasien_id, r.kode_booking')
            ->join('registrasi_antrean r', 'r.id = ep.kunjungan_id', 'inner')
            ->where('ep.episode_id', $episodeId)
            ->get()->getRowArray();

        if (! $ep) {
            throw new DomainException("Episode #{$episodeId} tidak ditemukan.");
        }

        ClinicalStateMachine::assertTransition((string) $ep['status_episode'], 'DIRUJUK_RANAP');

        $icd = strtoupper(trim((string) ($input['kode_icd10_masuk'] ?? '')));
        $indikasi = trim((string) ($input['indikasi_rawat'] ?? ''));
        if ($icd === '' || $indikasi === '') {
            throw new DomainException('Kode ICD-10 masuk dan indikasi rawat inap wajib diisi.');
        }

        $allowedRuang = ['BANGSAL_BIASA', 'HCU', 'ICU', 'ISOLASI', 'VK_OBGYN', 'PERINATOLOGI', 'CITO_IGD'];
        $ruang = strtoupper(trim((string) ($input['ruang_target'] ?? 'BANGSAL_BIASA')));
        if (! in_array($ruang, $allowedRuang, true)) {
            $ruang = 'BANGSAL_BIASA';
        }
        $tglMasuk = (string) ($input['rencana_tgl_masuk'] ?? date('Y-m-d'));
        $noSpri   = sprintf('SPRI-%s-%04d', date('Ymd'), random_int(1000, 9999));
        $nowSql   = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            $this->db->table('surat_pengantar_ranap')->insert([
                'no_spri_lokal'     => $noSpri,
                'episode_id'        => $episodeId,
                'kunjungan_id'      => (int) $ep['kunjungan_id'],
                'pasien_id'         => (int) $ep['pasien_id'],
                'dokter_dpjp_id'    => (int) ($input['dokter_dpjp_id'] ?? $ep['dokter_id']),
                'kode_icd10_masuk'  => $icd,
                'indikasi_rawat'    => $indikasi,
                'ruang_target'      => $ruang,
                'rencana_tgl_masuk' => $tglMasuk,
                'status_tppri'      => 'MENUNGGU_TPPRI',
            ]);
            $spriId = (int) $this->db->insertID();

            $fromState = (string) $ep['status_episode'];
            $this->db->table('episode_poli')
                ->where('episode_id', $episodeId)
                ->update(['status_episode' => 'DIRUJUK_RANAP']);

            $this->db->table('klinis_status_history')->insert([
                'domain'     => 'EPISODE',
                'ref_id'     => $episodeId,
                'from_state' => $fromState,
                'to_state'   => 'DIRUJUK_RANAP',
                'actor_id'   => (int) ($actorUser['id'] ?? 0),
                'actor_role' => strtoupper((string) ($actorUser['kode_role'] ?? 'DOKTER')),
                'reason'     => "SPRI Digital {$noSpri} ({$ruang})",
                'created_at' => $nowSql,
            ]);

            $this->outbox->enqueue(
                (string) $ep['kode_booking'],
                'BPJS_VCLAIM',
                'RencanaKontrol/InsertSPRI',
                ['spri_id' => $spriId, 'no_spri_lokal' => $noSpri, 'tgl_masuk' => $tglMasuk, 'ruang_target' => $ruang],
                'VCLAIM_SPRI_' . $noSpri
            );

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new DomainException('Gagal menerbitkan SPRI digital.');
            }
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->audit->record(
            (int) ($actorUser['id'] ?? 0),
            'SPRI_ISSUE',
            'surat_pengantar_ranap',
            $spriId,
            null,
            ['no_spri_lokal' => $noSpri, 'ruang_target' => $ruang],
            $ipAddress
        );

        return ['spri_id' => $spriId, 'no_spri_lokal' => $noSpri, 'status_episode' => 'DIRUJUK_RANAP'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listTppriQueue(?string $status = null): array
    {
        $b = $this->db->table('surat_pengantar_ranap s')
            ->select('s.*, r.kode_booking, r.no_rawat, ps.no_rm, ps.nama_lengkap, d.nama_dokter, pl.nama_poli, pj.nama_penjamin')
            ->join('registrasi_antrean r', 'r.id = s.kunjungan_id', 'inner')
            ->join('pasien ps', 'ps.id = s.pasien_id', 'inner')
            ->join('episode_poli ep', 'ep.episode_id = s.episode_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep.poli_id', 'inner')
            ->join('dokter d', 'd.id = s.dokter_dpjp_id', 'inner')
            ->join('penjamin pj', 'pj.id = r.penjamin_id', 'inner');

        if ($status !== null && $status !== '') {
            $b->where('s.status_tppri', strtoupper(trim($status)));
        }

        return $b->orderBy('s.spri_id', 'DESC')->limit(100)->get()->getResultArray();
    }

    /**
     * @param array<string, mixed> $actorUser
     *
     * @return array<string, mixed>
     */
    public function updateTppriStatus(int $spriId, string $status, ?string $catatan, array $actorUser, string $ipAddress): array
    {
        $status  = strtoupper(trim($status));
        $allowed = ['MENUNGGU_TPPRI', 'KAMAR_DIALOKASIKAN', 'MASUK_RANAP', 'BATAL'];
        if (! in_array($status, $allowed, true)) {
            throw new DomainException('Status TPPRI tidak valid.');
        }

        $row = $this->db->table('surat_pengantar_ranap')->where('spri_id', $spriId)->get()->getRowArray();
        if (! $row) {
            throw new DomainException("SPRI #{$spriId} tidak ditemukan.");
        }

        $this->db->table('surat_pengantar_ranap')->where('spri_id', $spriId)->update([
            'status_tppri'     => $status,
            'catatan_tppri'    => trim((string) $catatan) ?: null,
            'petugas_tppri_id' => (int) ($actorUser['id'] ?? 0),
            'updated_at'       => (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:sP'),
        ]);

        $this->audit->record(
            (int) ($actorUser['id'] ?? 0),
            'SPRI_TPPRI_UPDATE',
            'surat_pengantar_ranap',
            $spriId,
            ['status_tppri' => $row['status_tppri']],
            ['status_tppri' => $status, 'catatan_tppri' => $catatan],
            $ipAddress
        );

        return ['spri_id' => $spriId, 'status_tppri' => $status];
    }

    /**
     * Skenario 4: Terbitkan SKDP / Surat Rencana Kontrol (Outbox VClaim + tampil di E-Pasien).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actorUser
     *
     * @return array<string, mixed>
     */
    public function issueSkdp(int $episodeId, array $input, array $actorUser, string $ipAddress): array
    {
        $ep = $this->db->table('episode_poli ep')
            ->select('ep.*, r.pasien_id, r.kode_booking')
            ->join('registrasi_antrean r', 'r.id = ep.kunjungan_id', 'inner')
            ->where('ep.episode_id', $episodeId)
            ->get()->getRowArray();

        if (! $ep) {
            throw new DomainException("Episode #{$episodeId} tidak ditemukan.");
        }

        $tglKontrol = trim((string) ($input['tgl_rencana_kontrol'] ?? ''));
        $today      = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d');
        if ($tglKontrol === '' || strtotime($tglKontrol) <= strtotime($today)) {
            throw new DomainException('Tanggal rencana kontrol harus lebih besar dari hari ini.');
        }
        $alasan = trim((string) ($input['alasan_kontrol'] ?? ''));
        if ($alasan === '') {
            throw new DomainException('Alasan kontrol wajib diisi.');
        }

        $noSkdp = sprintf('SKDP-%s-%04d', date('Ymd'), random_int(1000, 9999));

        $this->db->transBegin();
        try {
            $this->db->table('surat_rencana_kontrol')->insert([
                'no_skdp_lokal'         => $noSkdp,
                'episode_id'            => $episodeId,
                'kunjungan_id'          => (int) $ep['kunjungan_id'],
                'pasien_id'             => (int) $ep['pasien_id'],
                'poli_tujuan_id'        => (int) ($input['poli_tujuan_id'] ?? $ep['poli_id']),
                'dokter_tujuan_id'      => (int) ($input['dokter_tujuan_id'] ?? $ep['dokter_id']),
                'tgl_rencana_kontrol'   => $tglKontrol,
                'alasan_kontrol'        => $alasan,
                'rencana_tindak_lanjut' => trim((string) ($input['rencana_tindak_lanjut'] ?? '')) ?: null,
                'status_skdp'           => 'TERBIT',
            ]);
            $skdpId = (int) $this->db->insertID();

            $this->outbox->enqueue(
                (string) $ep['kode_booking'],
                'BPJS_VCLAIM',
                'RencanaKontrol/insert',
                ['skdp_id' => $skdpId, 'no_skdp_lokal' => $noSkdp, 'tgl_kontrol' => $tglKontrol],
                'VCLAIM_SKDP_' . $noSkdp
            );

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new DomainException('Gagal menerbitkan SKDP.');
            }
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->audit->record(
            (int) ($actorUser['id'] ?? 0),
            'SKDP_ISSUE',
            'surat_rencana_kontrol',
            $skdpId,
            null,
            ['no_skdp_lokal' => $noSkdp, 'tgl_rencana_kontrol' => $tglKontrol],
            $ipAddress
        );

        return ['skdp_id' => $skdpId, 'no_skdp_lokal' => $noSkdp, 'tgl_rencana_kontrol' => $tglKontrol];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listSkdpForPatient(int $pasienId): array
    {
        return $this->db->table('surat_rencana_kontrol s')
            ->select('s.*, pl.nama_poli, d.nama_dokter')
            ->join('poliklinik pl', 'pl.id = s.poli_tujuan_id', 'inner')
            ->join('dokter d', 'd.id = s.dokter_tujuan_id', 'inner')
            ->where('s.pasien_id', $pasienId)
            ->orderBy('s.tgl_rencana_kontrol', 'DESC')
            ->limit(20)
            ->get()->getResultArray();
    }

    /**
     * @param array<string, mixed> $actorUser
     *
     * @return array<string, mixed>|null
     */
    public function getSkdpForPrint(int $skdpId, array $actorUser): ?array
    {
        $row = $this->db->table('surat_rencana_kontrol s')
            ->select('s.*, ps.no_rm, ps.nama_lengkap, ps.tgl_lahir, pl.nama_poli, d.nama_dokter, r.no_rawat, pj.nama_penjamin')
            ->join('pasien ps', 'ps.id = s.pasien_id', 'inner')
            ->join('poliklinik pl', 'pl.id = s.poli_tujuan_id', 'inner')
            ->join('dokter d', 'd.id = s.dokter_tujuan_id', 'inner')
            ->join('registrasi_antrean r', 'r.id = s.kunjungan_id', 'inner')
            ->join('penjamin pj', 'pj.id = r.penjamin_id', 'inner')
            ->where('s.skdp_id', $skdpId)
            ->get()->getRowArray();

        if (! $row) {
            return null;
        }

        // Anti-IDOR untuk role PASIEN
        if (strtoupper((string) ($actorUser['kode_role'] ?? '')) === 'PASIEN') {
            if ((int) ($actorUser['pasien_id'] ?? 0) !== (int) $row['pasien_id']) {
                return null;
            }
        }

        return $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSpriForPrint(int $spriId): ?array
    {
        return $this->db->table('surat_pengantar_ranap s')
            ->select('s.*, ps.no_rm, ps.nama_lengkap, ps.tgl_lahir, d.nama_dokter, pl.nama_poli, r.no_rawat, pj.nama_penjamin')
            ->join('pasien ps', 'ps.id = s.pasien_id', 'inner')
            ->join('dokter d', 'd.id = s.dokter_dpjp_id', 'inner')
            ->join('episode_poli ep', 'ep.episode_id = s.episode_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep.poli_id', 'inner')
            ->join('registrasi_antrean r', 'r.id = s.kunjungan_id', 'inner')
            ->join('penjamin pj', 'pj.id = r.penjamin_id', 'inner')
            ->where('s.spri_id', $spriId)
            ->get()->getRowArray();
    }
}

<?php

namespace App\Services\Clinical;

use App\Services\AuditTrailService;
use App\Services\RegistrationService;
use App\Services\VisitStateMachine;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DomainException;

class DoctorExamService
{
    private BaseConnection $db;
    private EpisodeService $episodeService;
    private BillingStagingService $billingService;
    private RegistrationService $registrationService;
    private ClinicalOutboxService $outboxService;
    private AuditTrailService $auditTrail;

    public function __construct()
    {
        $this->db                  = Database::connect();
        $this->episodeService      = new EpisodeService();
        $this->billingService      = new BillingStagingService();
        $this->registrationService = new RegistrationService();
        $this->outboxService       = new ClinicalOutboxService();
        $this->auditTrail          = new AuditTrailService();
    }

    public function resolveDokterIdOrFail(int $userId): int
    {
        $map = $this->db->table('user_klinis_mapping')->where('user_id', $userId)->get()->getRowArray();
        if (! $map || empty($map['dokter_id'])) {
            throw new DomainException('Akun dokter belum dipetakan di user_klinis_mapping.');
        }
        return (int) $map['dokter_id'];
    }

    private function assertEpisodeOwnedByDoctor(array $ep, int $dokterId): void
    {
        if ((int) $ep['dokter_id'] !== $dokterId) {
            throw new DomainException('IDOR_BLOCKED: Anda tidak berwenang mengakses episode dokter lain.');
        }
    }

    /**
     * Mulai pemeriksaan -> PERIKSA_DOKTER + auto-posting JASA_KONSUL + muat Sticky Risk Flags.
     */
    public function startExam(int $episodeId, array $actorUser, string $ipAddress): array
    {
        $dokterId = $this->resolveDokterIdOrFail((int) $actorUser['id']);
        $ep       = $this->episodeService->getEpisodeOrFail($episodeId);
        $this->assertEpisodeOwnedByDoctor($ep, $dokterId);

        if (! in_array($ep['status_episode'], ['SIAP_DOKTER', 'PERIKSA_DOKTER'], true)) {
            throw new DomainException("Episode #{$episodeId} belum berstatus SIAP_DOKTER.");
        }

        $this->db->transBegin();
        try {
            $pem = $this->db->table('pemeriksaan_dokter')->where('episode_id', $episodeId)->get()->getRowArray();
            if (! $pem) {
                $this->db->table('pemeriksaan_dokter')->insert([
                    'episode_id'  => $episodeId,
                    'dokter_id'   => $dokterId,
                    'status_sign' => 'DRAFT',
                ]);
                $pemId = (int) $this->db->insertID();

                // Auto-posting JASA_KONSUL sesuai jenis penjamin
                $penjaminType = stripos((string) $ep['kode_penjamin'], 'BPJS') !== false ? 'BPJS' : 'UMUM';
                $tarif = $this->db->table('master_tarif_layanan')
                    ->where('kategori', 'JASA_KONSUL')
                    ->where('jenis_penjamin', $penjaminType)
                    ->where('status_aktif', true)
                    ->get()->getRowArray();

                if ($tarif) {
                    $this->billingService->postCharge(
                        (int) $ep['registrasi_id'],
                        $episodeId,
                        'JASA_KONSUL',
                        $pemId,
                        (int) $tarif['tarif_id'],
                        $penjaminType,
                        $tarif['nama_layanan'],
                        1.0,
                        (float) $tarif['tarif_total']
                    );
                }
            } else {
                $pemId = (int) $pem['pemeriksaan_id'];
            }

            if ($ep['status_episode'] === 'SIAP_DOKTER') {
                $this->db->table('episode_poli')->where('episode_id', $episodeId)->update(['status_episode' => 'PERIKSA_DOKTER']);
                $this->episodeService->recordStatusHistory('EPISODE', $episodeId, 'SIAP_DOKTER', 'PERIKSA_DOKTER', $actorUser, 'Dokter mulai pemeriksaan');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $asesmen = $this->db->table('asesmen_perawat')->where('episode_id', $episodeId)->get()->getRowArray();
        $alergi  = $this->db->table('pasien_alergi')->where('pasien_id', (int) $ep['pasien_id'])->where('status', 'AKTIF')->get()->getResultArray();

        return [
            'pemeriksaan_id' => $pemId,
            'episode_id'     => $episodeId,
            'asesmen_perawat'=> $asesmen,
            'sticky_banner'  => [
                'has_alergi'      => count($alergi) > 0,
                'alergi_list'     => $alergi,
                'status_hamil'    => $asesmen['status_hamil'] ?? 'TIDAK',
                'status_menyusui' => $asesmen['status_menyusui'] ?? 'TIDAK',
            ],
        ];
    }

    public function saveSoapDraft(int $pemeriksaanId, array $input, array $actorUser): array
    {
        $dokterId = $this->resolveDokterIdOrFail((int) $actorUser['id']);
        $pem = $this->db->table('pemeriksaan_dokter')->where('pemeriksaan_id', $pemeriksaanId)->get()->getRowArray();
        if (! $pem || (int) $pem['dokter_id'] !== $dokterId) {
            throw new DomainException('IDOR_BLOCKED: Pemeriksaan tidak ditemukan atau bukan milik Anda.');
        }

        $this->db->table('pemeriksaan_dokter')->where('pemeriksaan_id', $pemeriksaanId)->update([
            'subjektif'  => (string) ($input['subjektif'] ?? $pem['subjektif']),
            'objektif'   => (string) ($input['objektif'] ?? $pem['objektif']),
            'asesmen'    => (string) ($input['asesmen'] ?? $pem['asesmen']),
            'plan'       => (string) ($input['plan'] ?? $pem['plan']),
            'updated_at' => date('Y-m-d H:i:sP'),
        ]);

        return ['pemeriksaan_id' => $pemeriksaanId, 'saved_at' => date('c')];
    }

    /**
     * Simpan diagnosa ICD-10 (1 Primer + Sekunder), tindakan (tarif + ICD-9), dan BHP (Opsi A ke master_obat).
     */
    public function saveClinicalItems(int $pemeriksaanId, array $input, array $actorUser): array
    {
        $dokterId = $this->resolveDokterIdOrFail((int) $actorUser['id']);
        $pem = $this->db->table('pemeriksaan_dokter')->where('pemeriksaan_id', $pemeriksaanId)->get()->getRowArray();
        if (! $pem || (int) $pem['dokter_id'] !== $dokterId) {
            throw new DomainException('IDOR_BLOCKED: Pemeriksaan tidak ditemukan atau bukan milik Anda.');
        }
        $ep = $this->episodeService->getEpisodeOrFail((int) $pem['episode_id']);
        $penjaminType = stripos((string) $ep['kode_penjamin'], 'BPJS') !== false ? 'BPJS' : 'UMUM';

        $this->db->transBegin();
        try {
            foreach ((array) ($input['diagnosa'] ?? []) as $d) {
                $this->db->table('kunjungan_diagnosa')->insert([
                    'pemeriksaan_id' => $pemeriksaanId,
                    'icd10_id'       => (int) $d['icd10_id'],
                    'jenis'          => strtoupper((string) ($d['jenis'] ?? 'PRIMER')),
                    'catatan'        => $d['catatan'] ?? null,
                ]);
            }

            foreach ((array) ($input['tindakan'] ?? []) as $t) {
                $tarif = $this->db->table('master_tarif_layanan')->where('tarif_id', (int) $t['tarif_id'])->get()->getRowArray();
                if (! $tarif) {
                    continue;
                }
                $qty = max(1.0, (float) ($t['qty'] ?? 1));
                $this->db->table('kunjungan_tindakan')->insert([
                    'pemeriksaan_id' => $pemeriksaanId,
                    'tarif_id'       => (int) $tarif['tarif_id'],
                    'icd9_id'        => $tarif['icd9_id'],
                    'qty'            => $qty,
                    'tarif_snapshot' => (float) $tarif['tarif_total'],
                    'pelaksana_id'   => (int) $actorUser['id'],
                ]);
                $tindId = (int) $this->db->insertID();
                $this->billingService->postCharge((int) $ep['registrasi_id'], (int) $ep['episode_id'], 'TINDAKAN_POLI', $tindId, (int) $tarif['tarif_id'], $penjaminType, $tarif['nama_layanan'], $qty, (float) $tarif['tarif_total']);
            }

            foreach ((array) ($input['bhp'] ?? []) as $b) {
                $tarif = $this->db->table('master_tarif_layanan')->where('tarif_id', (int) $b['tarif_id'])->get()->getRowArray();
                if (! $tarif) {
                    continue;
                }
                $qty = max(1.0, (float) ($b['qty'] ?? 1));
                $this->db->table('kunjungan_bhp')->insert([
                    'pemeriksaan_id' => $pemeriksaanId,
                    'tarif_id'       => (int) $tarif['tarif_id'],
                    'obat_bhp_id'    => ! empty($b['obat_bhp_id']) ? (int) $b['obat_bhp_id'] : null,
                    'qty'            => $qty,
                    'harga_snapshot' => (float) $tarif['tarif_total'],
                    'pelaksana_id'   => (int) $actorUser['id'],
                ]);
                $bhpId = (int) $this->db->insertID();
                $this->billingService->postCharge((int) $ep['registrasi_id'], (int) $ep['episode_id'], 'BHP_POLI', $bhpId, (int) $tarif['tarif_id'], $penjaminType, $tarif['nama_layanan'], $qty, (float) $tarif['tarif_total']);
            }

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return ['pemeriksaan_id' => $pemeriksaanId, 'status' => 'ITEMS_SAVED'];
    }

    /**
     * Selesai Layanan Poli (memicu BPJS Task 5 via Titik 1, TERPISAH dari Sign & Lock SOAP 24 jam).
     */
    public function finishPoliVisit(int $episodeId, array $actorUser, string $ipAddress): array
    {
        $dokterId = $this->resolveDokterIdOrFail((int) $actorUser['id']);
        $ep       = $this->episodeService->getEpisodeOrFail($episodeId);
        $this->assertEpisodeOwnedByDoctor($ep, $dokterId);

        $regSync = null;
        if ($ep['status_antrean'] === VisitStateMachine::STATUS_DIPANGGIL) {
            $regSync = $this->registrationService->transitionStatus(
                $ep['kode_booking'],
                VisitStateMachine::STATUS_SELESAI,
                $actorUser,
                $ipAddress
            );
        }

        $this->db->transBegin();
        $this->db->table('episode_poli')->where('episode_id', $episodeId)->update([
            'status_episode'     => 'SELESAI_PERIKSA',
            'waktu_selesai_poli' => date('Y-m-d H:i:sP'),
        ]);
        // Tandai deadline 24 jam jika dokter belum melakukan Sign SOAP
        $this->db->query("
            UPDATE pemeriksaan_dokter
            SET status_sign = 'MENUNGGU_SIGN_SOAP',
                sla_sign_deadline = CURRENT_TIMESTAMP + INTERVAL '24 hours'
            WHERE episode_id = ? AND is_locked = FALSE
        ", [$episodeId]);

        $this->episodeService->recordStatusHistory('EPISODE', $episodeId, $ep['status_episode'], 'SELESAI_PERIKSA', $actorUser, 'Selesai layanan poli (Task 5)');
        $this->billingService->markReadyForCashierIfEligible($episodeId);
        $this->db->transCommit();

        return ['episode_id' => $episodeId, 'status_episode' => 'SELESAI_PERIKSA', 'titik1_task5' => $regSync];
    }

    /**
     * Sign & Lock RME permanen (mengunci induk + seluruh tabel anak via trigger PostgreSQL).
     */
    public function signAndLockRme(int $pemeriksaanId, array $actorUser, string $ipAddress): array
    {
        $dokterId = $this->resolveDokterIdOrFail((int) $actorUser['id']);
        $pem = $this->db->table('pemeriksaan_dokter')->where('pemeriksaan_id', $pemeriksaanId)->get()->getRowArray();
        if (! $pem || (int) $pem['dokter_id'] !== $dokterId) {
            throw new DomainException('IDOR_BLOCKED: Pemeriksaan bukan milik Anda.');
        }

        if (trim((string) $pem['subjektif']) === '' || trim((string) $pem['asesmen']) === '') {
            throw new DomainException('SOAP minimal (Subjektif & Asesmen) wajib terisi sebelum Sign RME.');
        }

        $primer = $this->db->table('kunjungan_diagnosa')->where('pemeriksaan_id', $pemeriksaanId)->where('jenis', 'PRIMER')->countAllResults();
        if ($primer < 1) {
            throw new DomainException('Minimal 1 diagnosa ICD-10 PRIMER wajib diisi sebelum Sign RME.');
        }

        $ep   = $this->episodeService->getEpisodeOrFail((int) $pem['episode_id']);
        $hash = hash('sha256', json_encode([$pem['subjektif'], $pem['objektif'], $pem['asesmen'], $pem['plan'], $pemeriksaanId]));

        $this->db->transBegin();
        $this->db->table('pemeriksaan_dokter')->where('pemeriksaan_id', $pemeriksaanId)->update([
            'status_sign'        => 'SIGNED',
            'is_locked'          => true,
            'locked_at'          => date('Y-m-d H:i:sP'),
            'integrity_hash'     => $hash,
            'tte_provider'       => 'HOOK_BSRE_READY',
            'tte_certificate_sn' => 'PENDING_BSRE_CERT',
        ]);
        $this->outboxService->enqueue(
            (int) $ep['registrasi_id'],
            $ep['kode_booking'],
            'SATUSEHAT',
            'FHIR_CONDITION_PROCEDURE',
            ['pemeriksaan_id' => $pemeriksaanId, 'no_rm' => $ep['no_rm'], 'integrity_hash' => $hash],
            "FHIR_COND_{$ep['kode_booking']}_{$pemeriksaanId}"
        );
        $this->db->transCommit();

        $this->auditTrail->record((int) $actorUser['id'], 'SIGN_LOCK_RME', 'pemeriksaan_dokter', $pemeriksaanId, null, ['integrity_hash' => $hash], $ipAddress);

        return ['pemeriksaan_id' => $pemeriksaanId, 'is_locked' => true, 'integrity_hash' => $hash];
    }

    public function addAddendum(int $pemeriksaanId, string $alasan, string $isi, array $actorUser, string $ipAddress): array
    {
        $dokterId = $this->resolveDokterIdOrFail((int) $actorUser['id']);
        $pem = $this->db->table('pemeriksaan_dokter')->where('pemeriksaan_id', $pemeriksaanId)->get()->getRowArray();
        $isLocked = is_bool($pem['is_locked'] ?? null)
            ? $pem['is_locked']
            : in_array(strtolower(trim((string) ($pem['is_locked'] ?? ''))), ['t', 'true', '1', 'yes', 'on'], true);
        if (! $pem || (int) $pem['dokter_id'] !== $dokterId || ! $isLocked) {
            throw new DomainException('Addendum hanya sah untuk RME milik Anda yang sudah terkunci.');
        }
        $payload = [
            'entity_type'      => 'PEMERIKSAAN_DOKTER',
            'entity_id'        => $pemeriksaanId,
            'user_id'          => (int) $actorUser['id'],
            'user_role'        => 'DOKTER',
            'alasan_perubahan' => trim($alasan),
            'isi_addendum'     => trim($isi),
        ];
        $payload['integrity_hash'] = hash('sha256', json_encode($payload));
        $this->db->table('rme_addendum')->insert($payload);
        $id = (int) $this->db->insertID();
        $this->auditTrail->record((int) $actorUser['id'], 'ADDENDUM_DOKTER', 'rme_addendum', $id, null, $payload, $ipAddress);

        return ['addendum_id' => $id, 'integrity_hash' => $payload['integrity_hash']];
    }

    /**
     * Autocomplete < 100 ms (GIN + pg_trgm, LIMIT 15).
     */
    public function lookupIcd10(string $q): array
    {
        $q = trim($q);
        return $this->db->query("
            SELECT icd10_id, kode_icd10, versi_kode, is_im, nama_id, nama_en
            FROM master_icd10
            WHERE status_aktif = TRUE
              AND (kode_icd10 ILIKE ? OR nama_id ILIKE ? OR search_vector @@ plainto_tsquery('simple', ?))
            ORDER BY (kode_icd10 ILIKE ?) DESC, kode_icd10 ASC
            LIMIT 15
        ", [$q . '%', '%' . $q . '%', $q, $q . '%'])->getResultArray();
    }

    public function lookupTarif(string $q, ?string $kategori = null): array
    {
        $sql = "SELECT t.tarif_id, t.kode_layanan, t.nama_layanan, t.kategori, t.jenis_penjamin, t.tarif_total, i.kode_icd9
                FROM master_tarif_layanan t
                LEFT JOIN master_icd9cm i ON i.icd9_id = t.icd9_id
                WHERE t.status_aktif = TRUE AND (t.kode_layanan ILIKE ? OR t.nama_layanan ILIKE ?)";
        $binds = ['%' . $q . '%', '%' . $q . '%'];
        if ($kategori) {
            $sql .= ' AND t.kategori = ?';
            $binds[] = $kategori;
        }
        $sql .= ' ORDER BY t.nama_layanan ASC LIMIT 15';
        return $this->db->query($sql, $binds)->getResultArray();
    }

    public function lookupObat(string $q, string $kategori = 'OBAT'): array
    {
        return $this->db->query("
            SELECT o.obat_id, o.kategori_item, o.kode_kfa, o.nama_generik, o.nama_dagang,
                   o.bentuk_sediaan, o.satuan, o.is_fornas, o.harga_jual,
                   COALESCE(SUM(GREATEST(0, b.stok_fisik - b.stok_terkunci)), 0) AS stok_tersedia
            FROM master_obat o
            LEFT JOIN obat_stok_batch b ON b.obat_id = o.obat_id AND b.tgl_kadaluarsa > CURRENT_DATE + INTERVAL '30 days'
            WHERE o.status_aktif = TRUE AND o.kategori_item = ?
              AND (o.nama_generik ILIKE ? OR COALESCE(o.nama_dagang,'') ILIKE ?)
            GROUP BY o.obat_id
            ORDER BY o.nama_generik ASC
            LIMIT 15
        ", [$kategori, '%' . $q . '%', '%' . $q . '%'])->getResultArray();
    }
}

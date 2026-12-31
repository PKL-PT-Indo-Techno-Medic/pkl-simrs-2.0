<?php

namespace App\Services;

use App\Services\Clinical\AncillaryOrderService;
use App\Services\Clinical\ClinicalBranchingService;
use App\Services\Clinical\ClinicalStateMachine;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Throwable;

class DoctorWorkspaceService
{
    private BaseConnection $db;
    private AuditTrailService $audit;
    private BridgingOutboxService $outbox;
    private CdssEvaluationService $cdss;
    private DateTimeZone $tz;

    public function __construct()
    {
        $this->db     = Database::connect();
        $this->audit  = new AuditTrailService();
        $this->outbox = new BridgingOutboxService();
        $this->cdss   = new CdssEvaluationService();
        $this->tz     = new DateTimeZone('Asia/Jakarta');
    }

    /**
     * Ambil mapping poliklinik_id & dokter_id untuk akun DOKTER (Anti-IDOR).
     *
     * @return array{poliklinik_id: int|null, dokter_id: int|null}
     */
    public function resolveDoctorMapping(int $userId): array
    {
        $row = $this->db->table('user_klinis_mapping')
            ->select('poliklinik_id, dokter_id')
            ->where('user_id', $userId)
            ->where('user_klinis_mapping.is_active', true)
            ->get()
            ->getRowArray();

        return [
            'poliklinik_id' => $row && ! empty($row['poliklinik_id']) ? (int) $row['poliklinik_id'] : null,
            'dokter_id'     => $row && ! empty($row['dokter_id']) ? (int) $row['dokter_id'] : null,
        ];
    }

    /**
     * Antrean dokter hari ini (SIAP_DOKTER, PERIKSA_DOKTER, SELESAI_PERIKSA) + Pending Sign < 24 jam + Klarifikasi Apoteker.
     *
     * @return array<string, mixed>
     */
    public function getQueue(array $actorUser): array
    {
        $today   = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d');
        $mapping = $this->resolveDoctorMapping((int) ($actorUser['id'] ?? 0));

        $builder = $this->db->table('episode_poli ep')
            ->select(
                'ep.*, r.kode_booking, r.no_rawat, r.nomor_antrean_poli, '
                . 'ps.no_rm, ps.nama_lengkap, ps.tgl_lahir, ps.jenis_kelamin, '
                . 'pl.nama_poli, d.nama_dokter, pj.nama_penjamin, pj.tipe_penjamin, '
                . 'pd.pemeriksaan_id, pd.status_sign, pd.is_locked AS rme_locked, '
                . 'ap.status_ttv_keseluruhan, ap.status_konfirmasi_alergi, ap.status_hamil, ap.status_menyusui, '
                . 'sv.tingkat_urgensi AS skrining_urgensi, sv.perlu_isolasi_ppi, sv.rekomendasi_igd, sv.prioritas_antrean AS skrining_prioritas'
            )
            ->join('registrasi_antrean r', 'r.id = ep.kunjungan_id', 'inner')
            ->join('kuota_harian k', 'k.id = r.kuota_harian_id', 'inner')
            ->join('pasien ps', 'ps.id = r.pasien_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep.poli_id', 'inner')
            ->join('dokter d', 'd.id = ep.dokter_id', 'inner')
            ->join('penjamin pj', 'pj.id = r.penjamin_id', 'inner')
            ->join('pemeriksaan_dokter pd', 'pd.episode_id = ep.episode_id', 'left')
            ->join('asesmen_perawat ap', 'ap.episode_id = ep.episode_id', 'left')
            ->join('skrining_visual_awal sv', 'sv.registrasi_id = r.id', 'left')
            ->where('k.tgl_periksa', $today)
            ->whereIn('ep.status_episode', [
                'SIAP_DOKTER',
                'PERIKSA_DOKTER',
                'MENUNGGU_PENUNJANG',
                'HASIL_PENUNJANG_SIAP',
                'DIRUJUK_RANAP',
                'SELESAI_PERIKSA',
            ]);

        if ($mapping['poliklinik_id'] !== null) {
            $builder->where('ep.poli_id', $mapping['poliklinik_id']);
        }
        if ($mapping['dokter_id'] !== null) {
            $builder->where('ep.dokter_id', $mapping['dokter_id']);
        }

        $items = $builder->orderBy('ep.episode_id', 'ASC')->get()->getResultArray();

        $pendingSignCount = 0;
        $klarifikasiCount = 0;
        foreach ($items as &$it) {
            $it['rme_locked']         = $this->toBool($it['rme_locked'] ?? false);
            $it['skrining_urgensi']   = strtoupper((string) ($it['skrining_urgensi'] ?? 'HIJAU'));
            $it['perlu_isolasi_ppi']  = $this->toBool($it['perlu_isolasi_ppi'] ?? false);
            $it['rekomendasi_igd']    = $this->toBool($it['rekomendasi_igd'] ?? false);
            $it['skrining_prioritas'] = (int) ($it['skrining_prioritas'] ?? 0);
            $it['pending_sign']       = ($it['status_episode'] === 'SELESAI_PERIKSA' && ! $it['rme_locked']);
            if ($it['pending_sign']) {
                $pendingSignCount++;
            }
            $klarOpen = $this->db->table('resep_order ro')
                ->where('ro.episode_id', (int) $it['episode_id'])
                ->where('ro.status_order', 'KLARIFIKASI')
                ->countAllResults();
            $it['has_klarifikasi'] = $klarOpen > 0;
            if ($klarOpen > 0) {
                $klarifikasiCount++;
            }
        }
        unset($it);

        return [
            'today'              => $today,
            'items'              => $items,
            'pending_sign_count' => $pendingSignCount,
            'klarifikasi_count'  => $klarifikasiCount,
        ];
    }

    /**
     * Buka workspace dokter -> transisi SIAP_DOKTER -> PERIKSA_DOKTER + auto-post JASA_KONSUL.
     *
     * @return array<string, mixed>
     */
    public function openEpisode(int $episodeId, array $actorUser, string $ipAddress): array
    {
        $epRes = $this->fetchEpisodeForDoctor($episodeId, $actorUser);
        if (! $epRes['ok']) {
            return $epRes;
        }

        $ep     = $epRes['data'];
        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');

        // Jika masih SIAP_DOKTER atau HASIL_PENUNJANG_SIAP (re-visit hari sama) -> mulai PERIKSA_DOKTER & auto-post JASA_KONSUL (idempoten)
        if (in_array($ep['status_episode'], ['SIAP_DOKTER', 'HASIL_PENUNJANG_SIAP'], true)) {
            $fromOpen = (string) $ep['status_episode'];
            ClinicalStateMachine::assertTransition($fromOpen, 'PERIKSA_DOKTER');
            $this->db->table('episode_poli')->where('episode_id', $episodeId)->update([
                'status_episode' => 'PERIKSA_DOKTER',
            ]);
            $reasonOpen = $fromOpen === 'HASIL_PENUNJANG_SIAP'
                ? 'Re-visit dokter membaca hasil penunjang siap'
                : 'Dokter memulai pemeriksaan poli';
            $this->recordHistory('EPISODE', $episodeId, $fromOpen, 'PERIKSA_DOKTER', $actorUser, $reasonOpen);
            $ep['status_episode'] = 'PERIKSA_DOKTER';

            $this->ensureJasaKonsulCharge($ep);
        }

        $asesmen = $this->db->table('asesmen_perawat')->where('episode_id', $episodeId)->get()->getRowArray();
        $asesmenLanjut = null;
        $nurseAddendums = [];
        if ($asesmen) {
            $asesmen['is_locked'] = $this->toBool($asesmen['is_locked'] ?? false);
            if ($this->db->tableExists('asesmen_keperawatan_lanjutan')) {
                $asesmenLanjut = $this->db->table('asesmen_keperawatan_lanjutan')
                    ->where('asesmen_id', (int) $asesmen['asesmen_id'])
                    ->get()->getRowArray();
            }
            $nurseAddendums = $this->db->table('rme_addendum a')
                ->select('a.*, u.nama_lengkap AS user_nama')
                ->join('users u', 'u.id = a.user_id', 'left')
                ->where(['a.entity_type' => 'ASESMEN_PERAWAT', 'a.entity_id' => (int) $asesmen['asesmen_id']])
                ->orderBy('a.addendum_id', 'ASC')
                ->get()
                ->getResultArray();
        }
        $alergi  = $this->db->table('pasien_alergi')
            ->where(['pasien_id' => (int) $ep['pasien_id'], 'status' => 'AKTIF'])
            ->get()
            ->getResultArray();

        $pemeriksaan = $this->db->table('pemeriksaan_dokter')->where('episode_id', $episodeId)->get()->getRowArray();
        $diagnosa    = [];
        $tindakan    = [];
        $bhp         = [];
        $addendums   = [];

        if ($pemeriksaan) {
            $pemeriksaan['is_locked'] = $this->toBool($pemeriksaan['is_locked'] ?? false);
            $pid = (int) $pemeriksaan['pemeriksaan_id'];

            $diagnosa = $this->db->table('kunjungan_diagnosa kd')
                ->select('kd.*, m.kode_icd10, m.versi_kode, m.is_im, m.nama_id, m.nama_en')
                ->join('master_icd10 m', 'm.icd10_id = kd.icd10_id', 'inner')
                ->where('kd.pemeriksaan_id', $pid)
                ->orderBy('kd.jenis', 'ASC')
                ->get()
                ->getResultArray();
            foreach ($diagnosa as &$dg) {
                $dg['is_im'] = $this->toBool($dg['is_im'] ?? false);
            }
            unset($dg);

            $tindakan = $this->db->table('kunjungan_tindakan kt')
                ->select('kt.*, mt.kode_layanan, mt.nama_layanan, m9.kode_icd9')
                ->join('master_tarif_layanan mt', 'mt.tarif_id = kt.tarif_id', 'inner')
                ->join('master_icd9cm m9', 'm9.icd9_id = kt.icd9_id', 'left')
                ->where('kt.pemeriksaan_id', $pid)
                ->get()
                ->getResultArray();

            $bhp = $this->db->table('kunjungan_bhp kb')
                ->select('kb.*, mo.nama_dagang, mo.satuan')
                ->join('master_obat mo', 'mo.obat_id = kb.obat_bhp_id', 'left')
                ->where('kb.pemeriksaan_id', $pid)
                ->get()
                ->getResultArray();

            $addendums = $this->db->table('rme_addendum a')
                ->select('a.*, u.nama_lengkap AS user_nama')
                ->join('users u', 'u.id = a.user_id', 'left')
                ->where(['a.entity_type' => 'PEMERIKSAAN_DOKTER', 'a.entity_id' => $pid])
                ->orderBy('a.addendum_id', 'DESC')
                ->get()
                ->getResultArray();
        }

        // Riwayat 5 kunjungan terakhir pasien
        $riwayat = $this->db->table('episode_poli ep2')
            ->select('ep2.episode_id, ep2.status_episode, ep2.created_at, pl.nama_poli, d.nama_dokter, pd.subjektif, pd.asesmen')
            ->join('registrasi_antrean r2', 'r2.id = ep2.kunjungan_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep2.poli_id', 'inner')
            ->join('dokter d', 'd.id = ep2.dokter_id', 'inner')
            ->join('pemeriksaan_dokter pd', 'pd.episode_id = ep2.episode_id', 'left')
            ->where('r2.pasien_id', (int) $ep['pasien_id'])
            ->where('ep2.episode_id !=', $episodeId)
            ->orderBy('ep2.episode_id', 'DESC')
            ->limit(5)
            ->get()
            ->getResultArray();

        // Resep order & klarifikasi apoteker
        $reseps = $this->db->table('resep_order')
            ->where('episode_id', $episodeId)
            ->orderBy('versi_ke', 'DESC')
            ->get()
            ->getResultArray();

        foreach ($reseps as &$ro) {
            $ro['is_locked']     = $this->toBool($ro['is_locked'] ?? false);
            $ro['is_kronis_prb'] = $this->toBool($ro['is_kronis_prb'] ?? false);
            $ro['items']         = $this->db->table('resep_order_item roi')
                ->select('roi.*, mo.nama_dagang, mo.nama_generik, mo.satuan, mo.is_fornas')
                ->join('master_obat mo', 'mo.obat_id = roi.obat_id', 'inner')
                ->where('roi.resep_id', (int) $ro['resep_id'])
                ->get()
                ->getResultArray();
            foreach ($ro['items'] as &$roi) {
                $roi['is_fornas'] = $this->toBool($roi['is_fornas'] ?? false);
                if ($this->db->tableExists('resep_racikan_komposisi') && ($roi['jenis_item'] ?? '') === 'RACIKAN') {
                    $roi['komposisi'] = $this->db->table('resep_racikan_komposisi rrk')
                        ->select('rrk.*, mo.nama_dagang, mo.satuan')
                        ->join('master_obat mo', 'mo.obat_id = rrk.obat_id', 'inner')
                        ->where('rrk.item_id', (int) $roi['item_id'])
                        ->get()->getResultArray();
                }
            }
            unset($roi);
            $ro['klarifikasi'] = $this->db->table('resep_klarifikasi rk')
                ->select('rk.*, u.nama_lengkap AS pengirim_nama')
                ->join('users u', 'u.id = rk.pengirim_id', 'left')
                ->where('rk.resep_id', (int) $ro['resep_id'])
                ->orderBy('rk.klarifikasi_id', 'DESC')
                ->get()
                ->getResultArray();
        }
        unset($ro);

        // Sticky Red Risk Banner evaluation (termasuk flag Skrining Visual Awal read-only)
        $skriningVisual = (new VisualScreeningService())->findByRegistrationId((int) $ep['kunjungan_id']);
        $riskAlerts = [];
        if ($alergi !== []) {
            $riskAlerts[] = 'ALERGI AKTIF: ' . implode(', ', array_column($alergi, 'deskripsi_alergen'));
        }
        if ($skriningVisual) {
            if ($skriningVisual['rekomendasi_igd']) {
                $riskAlerts[] = 'SKRINING AWAL MERAH (REKOMENDASI IGD)';
            }
            if ($skriningVisual['perlu_isolasi_ppi']) {
                $riskAlerts[] = 'ISOLASI PPI (RISIKO INFEKSI - WAJIB MASKER)';
            }
            if ($skriningVisual['tampak_lemah_risiko_jatuh']) {
                $riskAlerts[] = 'RISIKO JATUH / TAMPAK LEMAH (SKRINING AWAL)';
            }
            if ($skriningVisual['riwayat_luka_trauma']) {
                $riskAlerts[] = 'LUKA / TRAUMA RINGAN (SKRINING AWAL)';
            }
        }
        if ($asesmen) {
            if (strtoupper((string) ($asesmen['status_hamil'] ?? '')) === 'YA') {
                $riskAlerts[] = 'PASIEN HAMIL';
            }
            if (strtoupper((string) ($asesmen['status_menyusui'] ?? '')) === 'YA') {
                $riskAlerts[] = 'PASIEN MENYUSUI';
            }
            if (in_array($asesmen['status_ttv_keseluruhan'] ?? '', ['ABNORMAL', 'KRITIS'], true)) {
                $riskAlerts[] = 'TTV ' . $asesmen['status_ttv_keseluruhan'];
            }
        }

        // Longitudinal RME & Percabangan Non-Linier (prioritaskan ttv_riwayat_log immutable bila tersedia)
        $longTtv = [];
        if ($this->db->tableExists('ttv_riwayat_log')) {
            $ttvSvc  = new \App\Services\Clinical\TtvHistoryService();
            $histRes = $ttvSvc->listHistory(['pasien_id' => (int) $ep['pasien_id'], 'page' => 1, 'per_page' => 10]);
            foreach ($histRes['data'] ?? [] as $tr) {
                $longTtv[] = array_merge($tr, [
                    'sistol'     => $tr['td_sistolik'],
                    'diastol'    => $tr['td_diastolik'],
                    'nadi'       => $tr['nadi_bpm'],
                    'suhu'       => $tr['suhu_c'],
                    'spo2'       => $tr['spo2_persen'],
                    'nama_poli'  => $tr['unit_layanan'],
                    'created_at' => $tr['waktu_pemeriksaan'],
                ]);
            }
        }
        if ($longTtv === []) {
            $longTtv = $this->db->table('asesmen_perawat ap2')
                ->select('ap2.sistol, ap2.diastol, ap2.nadi, ap2.suhu, ap2.spo2, ap2.bb_kg, ap2.tb_cm, ap2.imt, ep2.created_at, pl.nama_poli')
                ->join('episode_poli ep2', 'ep2.episode_id = ap2.episode_id', 'inner')
                ->join('registrasi_antrean r2', 'r2.id = ep2.kunjungan_id', 'inner')
                ->join('poliklinik pl', 'pl.id = ep2.poli_id', 'inner')
                ->where('r2.pasien_id', (int) $ep['pasien_id'])
                ->orderBy('ap2.asesmen_id', 'DESC')
                ->limit(10)
                ->get()->getResultArray();
        }

        $longPenunjang = $this->db->tableExists('penunjang_order')
            ? $this->db->table('penunjang_order po')
                ->select('po.no_order, po.unit_penunjang, po.status_order, po.waktu_tervalidasi, m.nama_pemeriksaan, poi.hasil_nilai, poi.satuan, poi.flag_abnormal, poi.kesan_expertise')
                ->join('penunjang_order_item poi', 'poi.order_penunjang_id = po.order_penunjang_id', 'inner')
                ->join('master_pemeriksaan_penunjang m', 'm.pemeriksaan_id = poi.pemeriksaan_id', 'inner')
                ->where('po.pasien_id', (int) $ep['pasien_id'])
                ->where('po.status_order', 'TERVALIDASI')
                ->orderBy('po.waktu_tervalidasi', 'DESC')
                ->limit(20)
                ->get()->getResultArray()
            : [];

        $longObat = $this->db->table('resep_order_item roi2')
            ->select('ro2.no_resep, ro2.created_at, ro2.is_kronis_prb, mo2.nama_dagang, roi2.jenis_item, roi2.nama_racikan, roi2.signa_terstruktur, roi2.qty_diminta')
            ->join('resep_order ro2', 'ro2.resep_id = roi2.resep_id', 'inner')
            ->join('episode_poli ep3', 'ep3.episode_id = ro2.episode_id', 'inner')
            ->join('registrasi_antrean r3', 'r3.id = ep3.kunjungan_id', 'inner')
            ->join('master_obat mo2', 'mo2.obat_id = roi2.obat_id', 'inner')
            ->where('r3.pasien_id', (int) $ep['pasien_id'])
            ->whereNotIn('ro2.status_order', ['BATAL', 'DIREVISI'])
            ->orderBy('ro2.resep_id', 'DESC')
            ->limit(20)
            ->get()->getResultArray();

        $templates = $this->listTemplates((int) $ep['dokter_id']);
        $ancillarySvc = new AncillaryOrderService();
        $branchSvc    = new ClinicalBranchingService();
        $penunjangOrders = $this->db->tableExists('penunjang_order') ? $ancillarySvc->listOrdersForEpisode($episodeId) : [];
        $konsulData      = $this->db->tableExists('konsul_internal') ? $branchSvc->listConsultsForEpisode($episodeId) : ['sent' => [], 'incoming' => []];
        $spriRow         = $this->db->tableExists('surat_pengantar_ranap')
            ? $this->db->table('surat_pengantar_ranap')->where('episode_id', $episodeId)->get()->getRowArray()
            : null;
        $skdpRows        = $this->db->tableExists('surat_rencana_kontrol')
            ? $this->db->table('surat_rencana_kontrol s')
                ->select('s.*, pl.nama_poli, d.nama_dokter')
                ->join('poliklinik pl', 'pl.id = s.poli_tujuan_id', 'inner')
                ->join('dokter d', 'd.id = s.dokter_tujuan_id', 'inner')
                ->where('s.episode_id', $episodeId)
                ->orderBy('s.skdp_id', 'DESC')
                ->get()->getResultArray()
            : [];

        return [
            'ok'          => true,
            'http_status' => 200,
            'data'        => [
                'episode'                => $ep,
                'asesmen'                => $asesmen,
                'asesmen_lanjut'         => $asesmenLanjut,
                'alergi'                 => $alergi,
                'risk_alerts'            => $riskAlerts,
                'skrining_visual'        => $skriningVisual,
                'sticky_banner'          => [
                    'has_alergi'      => count($alergi) > 0,
                    'alergi_list'     => $alergi,
                    'status_hamil'    => $asesmen['status_hamil'] ?? 'TIDAK',
                    'status_menyusui' => $asesmen['status_menyusui'] ?? 'TIDAK',
                    'skrining_visual' => $skriningVisual,
                ],
                'pemeriksaan'            => $pemeriksaan,
                'diagnosa'               => $diagnosa,
                'tindakan'               => $tindakan,
                'bhp'                    => $bhp,
                'addendums'              => $addendums,
                'nurse_addendums'        => $nurseAddendums,
                'riwayat'                => $riwayat,
                'reseps'                 => $reseps,
                'templates'              => $templates,
                'penunjang_orders'       => $penunjangOrders,
                'konsul'                 => $konsulData,
                'spri'                   => $spriRow,
                'skdp'                   => $skdpRows,
                'longitudinal_ttv'       => $longTtv,
                'longitudinal_penunjang' => $longPenunjang,
                'longitudinal_obat'      => $longObat,
            ],
        ];
    }

    /**
     * FR-DOC-01 / 02: Auto-save draft SOAP, Diagnosa (1 PRIMER + Sekunder), Tindakan & BHP.
     *
     * @return array<string, mixed>
     */
    public function saveDraft(int $episodeId, array $payload, array $actorUser): array
    {
        $epRes = $this->fetchEpisodeForDoctor($episodeId, $actorUser);
        if (! $epRes['ok']) {
            return $epRes;
        }
        $ep = $epRes['data'];

        $nowSql      = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $pemeriksaan = $this->db->table('pemeriksaan_dokter')->where('episode_id', $episodeId)->get()->getRowArray();

        if ($pemeriksaan && $this->toBool($pemeriksaan['is_locked'] ?? false)) {
            return ['ok' => false, 'http_status' => 409, 'message' => 'RME sudah dikunci (is_locked=TRUE). Gunakan Addendum untuk koreksi.'];
        }

        $this->db->transBegin();
        try {
            $soapFields = [
                'subjektif'      => trim((string) ($payload['subjektif'] ?? '')),
                'objektif'       => trim((string) ($payload['objektif'] ?? '')),
                'status_lokalis' => trim((string) ($payload['status_lokalis'] ?? '')) ?: null,
                'asesmen'        => trim((string) ($payload['asesmen'] ?? '')),
                'plan'           => trim((string) ($payload['plan'] ?? '')),
                'updated_at'     => $nowSql,
            ];

            if (! $pemeriksaan) {
                $soapFields['episode_id']  = $episodeId;
                $soapFields['dokter_id']   = (int) $ep['dokter_id'];
                $soapFields['status_sign'] = 'DRAFT';
                $soapFields['is_locked']   = false;
                $soapFields['created_at']  = $nowSql;
                $this->db->table('pemeriksaan_dokter')->insert($soapFields);
                $pid = (int) $this->db->insertID();
            } else {
                $pid = (int) $pemeriksaan['pemeriksaan_id'];
                $this->db->table('pemeriksaan_dokter')->where('pemeriksaan_id', $pid)->update($soapFields);
            }

            if (isset($payload['diagnosa']) && is_array($payload['diagnosa'])) {
                $this->db->table('kunjungan_diagnosa')->where('pemeriksaan_id', $pid)->delete();
                $primerCount = 0;
                foreach ($payload['diagnosa'] as $d) {
                    $icdId = (int) ($d['icd10_id'] ?? 0);
                    $jenis = strtoupper(trim((string) ($d['jenis'] ?? 'SEKUNDER')));
                    if ($icdId <= 0) {
                        continue;
                    }
                    if ($jenis === 'PRIMER') {
                        $primerCount++;
                        if ($primerCount > 1) {
                            $jenis = 'SEKUNDER';
                        }
                    }
                    $this->db->table('kunjungan_diagnosa')->insert([
                        'pemeriksaan_id' => $pid,
                        'icd10_id'       => $icdId,
                        'jenis'          => $jenis,
                        'catatan'        => trim((string) ($d['catatan'] ?? '')) ?: null,
                    ]);
                }
            }

            if (isset($payload['tindakan']) && is_array($payload['tindakan'])) {
                $this->db->table('kunjungan_tindakan')->where('pemeriksaan_id', $pid)->delete();
                $this->db->table('billing_charges_draft')->where([
                    'episode_id'   => $episodeId,
                    'sumber_modul' => 'TINDAKAN_POLI',
                    'status'       => 'DRAFT',
                ])->delete();

                foreach ($payload['tindakan'] as $t) {
                    $tarifId = (int) ($t['tarif_id'] ?? 0);
                    $qty     = max(1, (int) ($t['qty'] ?? 1));
                    $tarif   = $this->db->table('master_tarif_layanan')->where('tarif_id', $tarifId)->get()->getRowArray();
                    if (! $tarif) {
                        continue;
                    }
                    $icd9Id = null;
                    if (! empty($tarif['kode_icd9_ref'])) {
                        $m9 = $this->db->table('master_icd9cm')->where('kode_icd9', $tarif['kode_icd9_ref'])->get()->getRowArray();
                        $icd9Id = $m9 ? (int) $m9['icd9_id'] : null;
                    }
                    $harga = (float) $tarif['tarif_total'];
                    $this->db->table('kunjungan_tindakan')->insert([
                        'pemeriksaan_id' => $pid,
                        'tarif_id'       => $tarifId,
                        'icd9_id'        => $icd9Id,
                        'qty'            => $qty,
                        'tarif_snapshot' => $harga,
                        'pelaksana_id'   => (int) $actorUser['id'],
                    ]);
                    $tid = (int) $this->db->insertID();
                    $this->db->table('billing_charges_draft')->insert([
                        'kunjungan_id'   => (int) $ep['kunjungan_id'],
                        'episode_id'     => $episodeId,
                        'sumber_modul'   => 'TINDAKAN_POLI',
                        'ref_id'         => $tid,
                        'tarif_id'       => $tarifId,
                        'jenis_penjamin' => $ep['tipe_penjamin'] ?? 'UMUM',
                        'deskripsi'      => $tarif['nama_layanan'],
                        'qty'            => $qty,
                        'harga_satuan'   => $harga,
                        'subtotal'       => $harga * $qty,
                        'status'         => 'DRAFT',
                        'created_at'     => $nowSql,
                    ]);
                }
            }

            if (isset($payload['bhp']) && is_array($payload['bhp'])) {
                $this->db->table('kunjungan_bhp')->where('pemeriksaan_id', $pid)->delete();
                $this->db->table('billing_charges_draft')->where([
                    'episode_id'   => $episodeId,
                    'sumber_modul' => 'BHP_POLI',
                    'status'       => 'DRAFT',
                ])->delete();

                foreach ($payload['bhp'] as $b) {
                    $obatBhpId = (int) ($b['obat_bhp_id'] ?? 0);
                    $qty       = max(1, (int) ($b['qty'] ?? 1));
                    $obat      = $this->db->table('master_obat')->where(['obat_id' => $obatBhpId, 'kategori_item' => 'BHP'])->get()->getRowArray();
                    if (! $obat) {
                        continue;
                    }
                    $harga = (float) $obat['harga_jual'];
                    $this->db->table('kunjungan_bhp')->insert([
                        'pemeriksaan_id' => $pid,
                        'tarif_id'       => null,
                        'obat_bhp_id'    => $obatBhpId,
                        'qty'            => $qty,
                        'harga_snapshot' => $harga,
                        'pelaksana_id'   => (int) $actorUser['id'],
                    ]);
                    $bid = (int) $this->db->insertID();
                    $this->db->table('billing_charges_draft')->insert([
                        'kunjungan_id'   => (int) $ep['kunjungan_id'],
                        'episode_id'     => $episodeId,
                        'sumber_modul'   => 'BHP_POLI',
                        'ref_id'         => $bid,
                        'tarif_id'       => null,
                        'jenis_penjamin' => $ep['tipe_penjamin'] ?? 'UMUM',
                        'deskripsi'      => 'BHP: ' . $obat['nama_dagang'],
                        'qty'            => $qty,
                        'harga_satuan'   => $harga,
                        'subtotal'       => $harga * $qty,
                        'status'         => 'DRAFT',
                        'created_at'     => $nowSql,
                    ]);
                }
            }

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();

                return ['ok' => false, 'http_status' => 500, 'message' => 'Gagal menyimpan draft pemeriksaan dokter.'];
            }
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'http_status' => 500, 'message' => 'Error draft pemeriksaan: ' . $e->getMessage()];
        }

        return [
            'ok'          => true,
            'http_status' => 200,
            'message'     => 'Draft pemeriksaan tersimpan.',
            'data'        => ['pemeriksaan_id' => $pid, 'saved_at' => $nowSql],
        ];
    }

    /**
     * FR-DOC-03: Selesai Layanan Poli (Task 5) - TERPISAH dari Sign & Lock RME.
     *
     * @return array<string, mixed>
     */
    public function finishService(int $episodeId, array $actorUser, string $ipAddress, bool $confirmReadLater = false): array
    {
        $epRes = $this->fetchEpisodeForDoctor($episodeId, $actorUser);
        if (! $epRes['ok']) {
            return $epRes;
        }
        $ep = $epRes['data'];

        if ($ep['status_episode'] === 'SELESAI_PERIKSA') {
            return ['ok' => true, 'http_status' => 200, 'message' => 'Layanan poli sudah berstatus SELESAI_PERIKSA.'];
        }

        // Pengaman State Machine: dilarang SELESAI_PERIKSA bila masih ada E-Order penunjang DITERIMA/DIPROSES tanpa konfirmasi eksplisit
        if ($this->db->tableExists('penunjang_order')) {
            $openOrders = $this->db->table('penunjang_order')
                ->where('episode_id', $episodeId)
                ->whereIn('status_order', ['DITERIMA', 'DIPROSES'])
                ->countAllResults();
            if ($openOrders > 0 && ! $confirmReadLater) {
                return [
                    'ok'          => false,
                    'http_status' => 422,
                    'message'     => "Masih terdapat {$openOrders} order penunjang yang sedang diproses. Centang konfirmasi 'Hasil dibaca pada kunjungan kontrol berikutnya' jika ingin menyelesaikan poli sekarang.",
                ];
            }
            if ($openOrders > 0 && $confirmReadLater) {
                $this->db->table('penunjang_order')
                    ->where('episode_id', $episodeId)
                    ->whereIn('status_order', ['DITERIMA', 'DIPROSES'])
                    ->update(['catatan_hasil_baca_nanti' => true]);
            }
        }

        try {
            ClinicalStateMachine::assertTransition((string) $ep['status_episode'], 'SELESAI_PERIKSA');
        } catch (DomainException $e) {
            return ['ok' => false, 'http_status' => 422, 'message' => $e->getMessage()];
        }

        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $from   = (string) $ep['status_episode'];

        $this->ensureJasaKonsulCharge($ep);

        $this->db->table('episode_poli')->where('episode_id', $episodeId)->update([
            'status_episode'    => 'SELESAI_PERIKSA',
            'waktu_selesai_poli' => $nowSql,
        ]);

        // Jika tidak ada resep aktif, billing konsultasi/tindakan/BHP siap untuk kasir
        $activeResep = $this->db->table('resep_order')
            ->where('episode_id', $episodeId)
            ->whereNotIn('status_order', ['BATAL', 'DIREVISI'])
            ->countAllResults();
        if ($activeResep === 0) {
            $this->db->table('billing_charges_draft')
                ->where(['episode_id' => $episodeId, 'status' => 'DRAFT'])
                ->update(['status' => 'READY_FOR_CASHIER']);
        }

        $this->recordHistory('EPISODE', $episodeId, $from, 'SELESAI_PERIKSA', $actorUser, 'Selesai layanan poli (Task 5 terpisah dari Sign RME)');

        // Enqueue Task 5 ke bridging_outbox terenkripsi
        $this->outbox->enqueue(
            (string) $ep['kode_booking'],
            'BPJS_ANTROL',
            'TASK_5',
            [
                'kodebooking' => $ep['kode_booking'],
                'taskid'      => 5,
                'waktu'       => (int) round(microtime(true) * 1000),
                'nik'         => $ep['nik'] ?? '',
            ],
            'TASK5_' . $ep['kode_booking'] . '_EP_' . $episodeId
        );

        return [
            'ok'          => true,
            'http_status' => 200,
            'message'     => 'Layanan poli selesai (SELESAI_PERIKSA) & Task 5 masuk antrean outbox. Jangan lupa Sign & Lock RME < 24 jam.',
        ];
    }

    /**
     * FR-DOC-03: Sign & Lock RME (SHA-256 + hook TTE BSrE/PSrE).
     *
     * @return array<string, mixed>
     */
    public function signAndLockRme(int $episodeId, array $actorUser, string $ipAddress): array
    {
        $epRes = $this->fetchEpisodeForDoctor($episodeId, $actorUser);
        if (! $epRes['ok']) {
            return $epRes;
        }
        $ep = $epRes['data'];

        $pemeriksaan = $this->db->table('pemeriksaan_dokter')->where('episode_id', $episodeId)->get()->getRowArray();
        if (! $pemeriksaan) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Simpan catatan SOAP dahulu sebelum Sign & Lock RME.'];
        }
        if ($this->toBool($pemeriksaan['is_locked'] ?? false)) {
            return ['ok' => false, 'http_status' => 409, 'message' => 'RME sudah terkunci permanen.'];
        }

        $pid    = (int) $pemeriksaan['pemeriksaan_id'];
        $primer = $this->db->table('kunjungan_diagnosa')->where(['pemeriksaan_id' => $pid, 'jenis' => 'PRIMER'])->countAllResults();
        if ($primer === 0) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Minimal 1 Diagnosa Primer ICD-10 wajib dipilih sebelum Sign RME.'];
        }

        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $hash   = hash('sha256', json_encode([$pemeriksaan, $pid, $nowSql], JSON_UNESCAPED_UNICODE));

        $this->db->table('pemeriksaan_dokter')->where('pemeriksaan_id', $pid)->update([
            'status_sign'           => 'SIGNED',
            'is_locked'             => true,
            'locked_at'             => $nowSql,
            'integrity_hash'        => $hash,
            'tte_provider'          => 'BSRE_PSRE_HOOK',
            'tte_certificate_sn'    => 'CERT-DOC-' . str_pad((string) $actorUser['id'], 6, '0', STR_PAD_LEFT),
            'tte_signature_payload' => base64_encode($hash),
            'updated_at'            => $nowSql,
        ]);

        $this->audit->record((int) $actorUser['id'], 'UPDATE', 'pemeriksaan_dokter', $pid, null, ['status_sign' => 'SIGNED', 'integrity_hash' => $hash], $ipAddress);

        // Enqueue SatuSehat FHIR Condition / Procedure / Encounter(finished)
        $this->outbox->enqueue(
            (string) $ep['kode_booking'],
            'SATUSEHAT',
            'FHIR_ENCOUNTER_CONDITION_PROCEDURE',
            [
                'kodebooking'    => $ep['kode_booking'],
                'episode_id'     => $episodeId,
                'pemeriksaan_id' => $pid,
                'nik'            => $ep['nik'] ?? '',
                'integrity_hash' => $hash,
            ],
            'FHIR_RME_' . $pid
        );

        return [
            'ok'          => true,
            'http_status' => 200,
            'message'     => 'RME berhasil di-Sign & dikunci permanen (SHA-256 + hook TTE BSrE/PSrE).',
            'data'        => ['integrity_hash' => $hash, 'locked_at' => $nowSql],
        ];
    }

    public function addDoctorAddendum(int $episodeId, string $alasan, string $isi, array $actorUser, string $ipAddress): array
    {
        $alasan = trim($alasan);
        $isi    = trim($isi);
        if (strlen($alasan) < 3 || strlen($isi) < 5) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Alasan perubahan dan isi addendum wajib diisi.'];
        }

        $epRes = $this->fetchEpisodeForDoctor($episodeId, $actorUser);
        if (! $epRes['ok']) {
            return $epRes;
        }

        $pd = $this->db->table('pemeriksaan_dokter')->where('episode_id', $episodeId)->get()->getRowArray();
        if (! $pd || ! $this->toBool($pd['is_locked'] ?? false)) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Addendum Dokter hanya dibuat setelah RME dikunci (is_locked=TRUE).'];
        }

        $nowSql = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');
        $hash   = hash('sha256', json_encode([$pd['pemeriksaan_id'], $actorUser['id'], $alasan, $isi, $nowSql], JSON_UNESCAPED_UNICODE));

        $this->db->table('rme_addendum')->insert([
            'entity_type'        => 'PEMERIKSAAN_DOKTER',
            'entity_id'          => (int) $pd['pemeriksaan_id'],
            'user_id'            => (int) $actorUser['id'],
            'user_role'          => 'DOKTER',
            'alasan_perubahan'   => $alasan,
            'isi_addendum'       => $isi,
            'created_at'         => $nowSql,
            'integrity_hash'     => $hash,
            'tte_certificate_sn' => 'CERT-DOC-' . str_pad((string) $actorUser['id'], 6, '0', STR_PAD_LEFT),
        ]);

        return ['ok' => true, 'http_status' => 201, 'message' => 'Addendum RME Dokter tersimpan (append-only).'];
    }

    /**
     * FR-RX-01 / 02: Kirim Resep (CDSS 5 Lapis Server-Side + Outbox antrean/farmasi/add + MedicationRequest).
     *
     * @return array<string, mixed>
     */
    public function sendPrescription(int $episodeId, array $payload, array $actorUser, string $ipAddress): array
    {
        $epRes = $this->fetchEpisodeForDoctor($episodeId, $actorUser);
        if (! $epRes['ok']) {
            return $epRes;
        }
        $ep    = $epRes['data'];
        $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        if ($items === []) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Resep minimal harus memiliki 1 item obat (non-racikan atau racikan).'];
        }

        $isKronisPrb = ! empty($payload['is_kronis_prb']);
        $hasRacikan  = false;
        foreach ($items as $itCheck) {
            if (strtoupper((string) ($itCheck['jenis_item'] ?? 'NON_RACIKAN')) === 'RACIKAN') {
                $hasRacikan = true;
                break;
            }
        }
        $tipeAntreanBpjs = $hasRacikan ? 'RACIKAN' : 'NON_RACIKAN';

        $cdssRes        = $this->cdss->evaluate($episodeId, $items);
        $overrideReason = trim((string) ($payload['alasan_override'] ?? ''));

        // Validasi wajib Fornas untuk pasien BPJS
        $tipePenjamin  = strtoupper(trim((string) ($ep['tipe_penjamin'] ?? 'UMUM')));
        $missingFornas = [];
        if ($tipePenjamin === 'BPJS') {
            foreach ($items as $it) {
                $obatId = (int) ($it['obat_id'] ?? 0);
                if ($obatId <= 0) {
                    continue;
                }
                $obat = $this->db->table('master_obat')->select('obat_id, nama_dagang, is_fornas')->where('obat_id', $obatId)->get()->getRowArray();
                if ($obat && ! $this->toBool($obat['is_fornas'] ?? true)) {
                    $fornasOk     = ! empty($it['is_fornas_override']);
                    $fornasReason = trim((string) ($it['alasan_fornas_override'] ?? ''));
                    if (! $fornasOk || strlen($fornasReason) < 5) {
                        $missingFornas[] = $obat['nama_dagang'] ?? "Obat #{$obatId}";
                    }
                }
            }
            if ($missingFornas !== []) {
                return [
                    'ok'          => false,
                    'http_status' => 422,
                    'message'     => 'Item Non-Fornas untuk pasien BPJS wajib menyertakan is_fornas_override dan alasan_fornas_override (minimal 5 karakter): ' . implode(', ', $missingFornas) . '.',
                    'data'        => ['non_fornas_items' => $missingFornas, 'cdss' => $cdssRes],
                ];
            }
        }

        if ($cdssRes['has_hard_stop'] && strlen($overrideReason) < 5) {
            return [
                'ok'          => false,
                'http_status' => 422,
                'message'     => 'Terdapat peringatan HARD-STOP CDSS. Ganti obat atau isi alasan medis override (minimal 5 karakter).',
                'data'        => ['cdss' => $cdssRes],
            ];
        }

        $now    = new DateTimeImmutable('now', $this->tz);
        $nowSql = $now->format('Y-m-d H:i:s');
        $parentId = ! empty($payload['parent_resep_id']) ? (int) $payload['parent_resep_id'] : null;
        $versi    = 1;

        $this->db->transBegin();
        try {
            if ($parentId !== null) {
                $parent = $this->db->table('resep_order')->where('resep_id', $parentId)->get()->getRowArray();
                if ($parent) {
                    $versi = ((int) $parent['versi_ke']) + 1;
                    $this->db->table('resep_order')->where('resep_id', $parentId)->update(['status_order' => 'DIREVISI']);
                    $this->db->table('resep_klarifikasi')->where(['resep_id' => $parentId, 'status_tindak_lanjut' => 'OPEN'])->update(['status_tindak_lanjut' => 'RESOLVED_REVISI']);
                    $this->db->table('farmasi_dispensing')->where('resep_id', $parentId)->update(['status_dispensing' => 'BATAL']);
                }
            }

            $noResep = sprintf('RX-%s-%04d-V%d', $now->format('Ymd'), $episodeId, $versi);
            $hash    = hash('sha256', json_encode([$noResep, $episodeId, $items, $nowSql], JSON_UNESCAPED_UNICODE));

            $this->db->table('resep_order')->insert([
                'no_resep'           => $noResep,
                'episode_id'         => $episodeId,
                'dokter_id'          => (int) $ep['dokter_id'],
                'versi_ke'           => $versi,
                'parent_resep_id'    => $parentId,
                'status_order'       => 'DIKIRIM',
                'tipe_antrean_bpjs'  => $tipeAntreanBpjs,
                'no_antrean_farmasi' => 'F-' . str_pad((string) $episodeId, 3, '0', STR_PAD_LEFT),
                'is_kronis_prb'      => $isKronisPrb,
                'is_locked'          => false,
                'signed_at'          => $nowSql,
                'integrity_hash'     => $hash,
                'created_at'         => $nowSql,
            ]);
            $resepId = (int) $this->db->insertID();

            foreach ($items as $it) {
                $jenisItem   = strtoupper(trim((string) ($it['jenis_item'] ?? 'NON_RACIKAN')));
                if (! in_array($jenisItem, ['NON_RACIKAN', 'RACIKAN'], true)) {
                    $jenisItem = 'NON_RACIKAN';
                }
                $durasiHari  = max(1, (int) ($it['durasi_hari'] ?? 3));
                $qtyDiminta  = max(1, (int) ($it['qty_diminta'] ?? 1));
                $qtyHari7    = null;
                $qtyHari23   = null;
                if ($isKronisPrb && $tipePenjamin === 'BPJS' && $durasiHari >= 30) {
                    $qtyHari7  = (float) ceil($qtyDiminta * 7 / 30);
                    $qtyHari23 = (float) max(0, $qtyDiminta - $qtyHari7);
                }
                $komposisi   = is_array($it['komposisi'] ?? null) ? $it['komposisi'] : [];
                $primaryObatId = (int) ($it['obat_id'] ?? 0);
                if ($jenisItem === 'RACIKAN' && $primaryObatId <= 0 && ! empty($komposisi[0]['obat_id'])) {
                    $primaryObatId = (int) $komposisi[0]['obat_id'];
                }

                $this->db->table('resep_order_item')->insert([
                    'resep_id'               => $resepId,
                    'jenis_item'             => $jenisItem,
                    'group_racikan'          => $jenisItem === 'RACIKAN' ? (trim((string) ($it['group_racikan'] ?? 'R1')) ?: 'R1') : null,
                    'nama_racikan'           => $jenisItem === 'RACIKAN' ? (trim((string) ($it['nama_racikan'] ?? 'Racikan')) ?: 'Racikan') : null,
                    'metode_racik'           => $jenisItem === 'RACIKAN' ? (trim((string) ($it['metode_racik'] ?? 'PUYER')) ?: 'PUYER') : null,
                    'jumlah_bungkus'         => $jenisItem === 'RACIKAN' ? max(1, (int) ($it['jumlah_bungkus'] ?? $qtyDiminta)) : null,
                    'obat_id'                => $primaryObatId,
                    'dosis_per_pakai_mg'     => (float) ($it['dosis_per_pakai_mg'] ?? 0),
                    'frekuensi_per_hari'     => max(1, (int) ($it['frekuensi_per_hari'] ?? 1)),
                    'signa_terstruktur'      => trim((string) ($it['signa_terstruktur'] ?? '3x1 sesudah makan')),
                    'durasi_hari'            => $durasiHari,
                    'qty_diminta'            => $qtyDiminta,
                    'qty_hari_7'             => $qtyHari7,
                    'qty_hari_23'            => $qtyHari23,
                    'is_fornas_override'     => ! empty($it['is_fornas_override']),
                    'alasan_fornas_override' => trim((string) ($it['alasan_fornas_override'] ?? '')) ?: null,
                ]);
                $resepItemId = (int) $this->db->insertID();

                if ($jenisItem === 'RACIKAN' && $this->db->tableExists('resep_racikan_komposisi')) {
                    foreach ($komposisi as $k) {
                        $kObatId = (int) ($k['obat_id'] ?? 0);
                        $kTotal  = (float) ($k['total_qty_obat'] ?? 0);
                        if ($kObatId <= 0 || $kTotal <= 0) {
                            continue;
                        }
                        $this->db->table('resep_racikan_komposisi')->insert([
                            'item_id'              => $resepItemId,
                            'obat_id'              => $kObatId,
                            'dosis_per_bungkus_mg' => (float) ($k['dosis_per_bungkus_mg'] ?? 0),
                            'total_qty_obat'       => $kTotal,
                        ]);
                    }
                }
            }

            // Kunci resep setelah seluruh item selesai di-insert (trigger fn_block_locked_resep_item)
            $this->db->table('resep_order')->where('resep_id', $resepId)->update(['is_locked' => true]);

            if ($cdssRes['has_hard_stop']) {
                $this->db->table('cdss_override_log')->insert([
                    'resep_id'         => $resepId,
                    'item_id'          => null,
                    'jenis_peringatan' => 'CDSS_HARD_STOP',
                    'tingkat'          => 'HARD_STOP',
                    'detail_jsonb'     => json_encode($cdssRes['alerts'], JSON_UNESCAPED_UNICODE),
                    'dokter_id'        => (int) $ep['dokter_id'],
                    'alasan_override'  => $overrideReason,
                    'created_at'       => $nowSql,
                ]);
            }

            $this->db->table('farmasi_dispensing')->insert([
                'resep_id'          => $resepId,
                'depo_id'           => 1,
                'status_dispensing' => 'MENUNGGU_TELAAH',
                'created_at'        => $nowSql,
            ]);

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();

                return ['ok' => false, 'http_status' => 500, 'message' => 'Gagal mengirim resep ke Farmasi.'];
            }
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            return ['ok' => false, 'http_status' => 500, 'message' => 'Kesalahan database saat kirim resep: ' . $e->getMessage()];
        }

        // Enqueue BPJS antrean/farmasi/add & SatuSehat MedicationRequest
        $this->outbox->enqueue(
            (string) $ep['kode_booking'],
            'BPJS_ANTROL',
            'ANTREAN_FARMASI_ADD',
            [
                'kodebooking'  => $ep['kode_booking'],
                'jenisresep'   => $hasRacikan ? 'racikan' : 'non racikan',
                'nomorantrean' => $episodeId,
                'keterangan'   => $noResep,
            ],
            'FARMASI_ADD_' . $resepId
        );
        $this->outbox->enqueue(
            (string) $ep['kode_booking'],
            'SATUSEHAT',
            'FHIR_MEDICATION_REQUEST',
            ['kodebooking' => $ep['kode_booking'], 'resep_id' => $resepId, 'no_resep' => $noResep],
            'FHIR_RX_' . $resepId
        );

        return [
            'ok'          => true,
            'http_status' => 201,
            'message'     => "Resep {$noResep} terkirim ke Farmasi & antrean/farmasi/add di-enqueue.",
            'data'        => ['resep_id' => $resepId, 'no_resep' => $noResep, 'cdss' => $cdssRes],
        ];
    }

    public function cancelPrescription(int $resepId, array $actorUser): array
    {
        $ro = $this->db->table('resep_order')->where('resep_id', $resepId)->get()->getRowArray();
        if (! $ro) {
            return ['ok' => false, 'http_status' => 404, 'message' => 'Resep tidak ditemukan.'];
        }
        $epRes = $this->fetchEpisodeForDoctor((int) $ro['episode_id'], $actorUser);
        if (! $epRes['ok']) {
            return $epRes;
        }
        if (! in_array($ro['status_order'], ['DIKIRIM', 'KLARIFIKASI'], true)) {
            return ['ok' => false, 'http_status' => 422, 'message' => "Status {$ro['status_order']} tidak dapat dibatalkan dokter."];
        }

        $this->db->table('resep_order')->where('resep_id', $resepId)->update(['status_order' => 'BATAL']);
        $this->db->table('resep_klarifikasi')->where(['resep_id' => $resepId, 'status_tindak_lanjut' => 'OPEN'])->update(['status_tindak_lanjut' => 'RESOLVED_BATAL']);
        $this->db->table('farmasi_dispensing')->where('resep_id', $resepId)->update(['status_dispensing' => 'BATAL']);

        return ['ok' => true, 'http_status' => 200, 'message' => "Resep {$ro['no_resep']} dibatalkan."];
    }

    private function ensureJasaKonsulCharge(array $ep): void
    {
        $exists = $this->db->table('billing_charges_draft')
            ->where(['episode_id' => (int) $ep['episode_id'], 'sumber_modul' => 'JASA_KONSUL'])
            ->countAllResults();
        if ($exists > 0) {
            return;
        }

        $penj      = strtoupper((string) ($ep['tipe_penjamin'] ?? 'UMUM'));
        $dokterRow = $this->db->table('dokter')->where('id', (int) ($ep['dokter_id'] ?? 0))->get()->getRowArray();
        $isSpesialis = $dokterRow && (
            preg_match('/\bSp\./i', (string) ($dokterRow['nama_dokter'] ?? '')) === 1
            || (trim((string) ($dokterRow['spesialisasi'] ?? '')) !== ''
                && stripos((string) $dokterRow['spesialisasi'], 'umum') === false)
        );
        $kodePrefix = $isSpesialis ? 'KONSUL-SPES-%' : 'KONSUL-UMU%';

        $tarif = $this->db->query(
            "SELECT * FROM master_tarif_layanan
             WHERE kategori = 'JASA_KONSUL'
               AND jenis_penjamin = ?
               AND is_active = TRUE
             ORDER BY (kode_layanan ILIKE ?) DESC, tarif_id ASC
             LIMIT 1",
            [$penj, $kodePrefix]
        )->getRowArray()
            ?? $this->db->table('master_tarif_layanan')->where('kategori', 'JASA_KONSUL')->get()->getRowArray();

        if (! $tarif) {
            return;
        }

        $harga = (float) $tarif['tarif_total'];
        $this->db->table('billing_charges_draft')->insert([
            'kunjungan_id'   => (int) $ep['kunjungan_id'],
            'episode_id'     => (int) $ep['episode_id'],
            'sumber_modul'   => 'JASA_KONSUL',
            'ref_id'         => (int) $ep['episode_id'],
            'tarif_id'       => (int) $tarif['tarif_id'],
            'jenis_penjamin' => $penj,
            'deskripsi'      => $tarif['nama_layanan'],
            'qty'            => 1,
            'harga_satuan'   => $harga,
            'subtotal'       => $harga,
            'status'         => 'DRAFT',
            'created_at'     => (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s'),
        ]);
    }

    public function listTemplates(?int $dokterId): array
    {
        if (! $this->db->tableExists('template_soap_dokter') || ! $dokterId) {
            return [];
        }

        return $this->db->table('template_soap_dokter')
            ->where('dokter_id', $dokterId)
            ->where('status_aktif', true)
            ->orderBy('nama_template', 'ASC')
            ->get()->getResultArray();
    }

    public function saveTemplate(array $payload, array $actorUser): array
    {
        $mapping  = $this->resolveDoctorMapping((int) ($actorUser['id'] ?? 0));
        $dokterId = $mapping['dokter_id'] ?? (int) ($payload['dokter_id'] ?? 0);
        $nama     = trim((string) ($payload['nama_template'] ?? ''));
        if ($dokterId <= 0 || $nama === '') {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Nama template dan mapping dokter wajib tersedia.'];
        }

        $this->db->table('template_soap_dokter')->insert([
            'dokter_id'          => $dokterId,
            'nama_template'      => $nama,
            'kode_icd10_default' => trim((string) ($payload['kode_icd10_default'] ?? '')) ?: null,
            'subjective_tpl'     => trim((string) ($payload['subjective_tpl'] ?? '')) ?: null,
            'objective_tpl'      => trim((string) ($payload['objective_tpl'] ?? '')) ?: null,
            'status_lokalis_tpl' => trim((string) ($payload['status_lokalis_tpl'] ?? '')) ?: null,
            'assessment_tpl'     => trim((string) ($payload['assessment_tpl'] ?? '')) ?: null,
            'plan_tpl'           => trim((string) ($payload['plan_tpl'] ?? '')) ?: null,
            'status_aktif'       => true,
        ]);

        return ['ok' => true, 'http_status' => 201, 'message' => 'Template SOAP tersimpan.', 'data' => ['template_id' => (int) $this->db->insertID()]];
    }

    public function verifyEpisodeAccess(int $episodeId, array $actorUser): array
    {
        return $this->fetchEpisodeForDoctor($episodeId, $actorUser);
    }

    /**
     * @return array{ok: bool, http_status: int, message?: string, data?: array<string, mixed>}
     */
    private function fetchEpisodeForDoctor(int $episodeId, array $actorUser): array
    {
        $row = $this->db->table('episode_poli ep')
            ->select(
                'ep.*, r.kode_booking, r.no_rawat, r.nomor_antrean_poli, '
                . 'ps.id AS pasien_id, ps.no_rm, ps.nik, ps.nama_lengkap, ps.tgl_lahir, ps.jenis_kelamin, '
                . 'pl.nama_poli, d.nama_dokter, pj.nama_penjamin, pj.tipe_penjamin'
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

        $mapping = $this->resolveDoctorMapping((int) ($actorUser['id'] ?? 0));
        if ($mapping['poliklinik_id'] !== null && (int) $row['poli_id'] !== $mapping['poliklinik_id']) {
            return ['ok' => false, 'http_status' => 403, 'message' => 'Akses ditolak: episode di luar poliklinik penugasan dokter.'];
        }
        if ($mapping['dokter_id'] !== null && (int) $row['dokter_id'] !== $mapping['dokter_id']) {
            return ['ok' => false, 'http_status' => 403, 'message' => 'Akses ditolak: episode ini ditugaskan ke dokter lain.'];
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
            'actor_role' => strtoupper((string) ($actorUser['kode_role'] ?? 'DOKTER')),
            'reason'     => $reason,
            'created_at' => (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s'),
        ]);
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['t', 'true', '1', 'yes', 'on'], true);
    }
}

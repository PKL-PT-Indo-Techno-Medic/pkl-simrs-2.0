<?php

namespace App\Controllers\Api\Doctor;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Services\CdssEvaluationService;
use App\Services\Clinical\AncillaryOrderService;
use App\Services\Clinical\ClinicalBranchingService;
use App\Services\DoctorWorkspaceService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use DomainException;

class DoctorWorkspaceApiController extends BaseAdminApiController
{
    private DoctorWorkspaceService $service;

    public function __construct()
    {
        $this->service = new DoctorWorkspaceService();
    }

    public function queue(): ResponseInterface
    {
        return $this->jsonSuccess(['data' => $this->service->getQueue(session()->get('user') ?? [])]);
    }

    public function open(int $episodeId): ResponseInterface
    {
        $res = $this->service->openEpisode($episodeId, session()->get('user') ?? [], $this->request->getIPAddress());
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['data' => $res['data']]);
    }

    public function saveDraft(int $episodeId): ResponseInterface
    {
        $res = $this->service->saveDraft($episodeId, $this->getPayload(), session()->get('user') ?? []);
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message'], 'data' => $res['data']]);
    }

    public function finish(int $episodeId): ResponseInterface
    {
        $raw = $this->getPayload();
        $confirmReadLater = $this->toBool($raw['konfirmasi_hasil_baca_nanti'] ?? false);
        $res = $this->service->finishService($episodeId, session()->get('user') ?? [], $this->request->getIPAddress(), $confirmReadLater);
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message']]);
    }

    public function signRme(int $episodeId): ResponseInterface
    {
        $res = $this->service->signAndLockRme($episodeId, session()->get('user') ?? [], $this->request->getIPAddress());
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message'], 'data' => $res['data']]);
    }

    public function addendum(int $episodeId): ResponseInterface
    {
        $raw = $this->getPayload();
        $res = $this->service->addDoctorAddendum(
            $episodeId,
            (string) ($raw['alasan_perubahan'] ?? ''),
            (string) ($raw['isi_addendum'] ?? ''),
            session()->get('user') ?? [],
            $this->request->getIPAddress()
        );
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message']], (int) $res['http_status']);
    }

    public function evaluateCdss(int $episodeId): ResponseInterface
    {
        $access = $this->service->verifyEpisodeAccess($episodeId, session()->get('user') ?? []);
        if (! $access['ok']) {
            return $this->jsonError((string) $access['message'], (int) $access['http_status']);
        }

        $raw   = $this->getPayload();
        $items = is_array($raw['items'] ?? null) ? $raw['items'] : [];

        return $this->jsonSuccess(['data' => (new CdssEvaluationService())->evaluate($episodeId, $items)]);
    }

    public function sendPrescription(int $episodeId): ResponseInterface
    {
        $res = $this->service->sendPrescription($episodeId, $this->getPayload(), session()->get('user') ?? [], $this->request->getIPAddress());
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status'], $res['data'] ?? []);
        }

        return $this->jsonSuccess(['message' => $res['message'], 'data' => $res['data']], (int) $res['http_status']);
    }

    public function cancelPrescription(int $resepId): ResponseInterface
    {
        $res = $this->service->cancelPrescription($resepId, session()->get('user') ?? []);
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message']]);
    }

    public function searchIcd10(): ResponseInterface
    {
        $q  = trim((string) ($this->request->getGet('q') ?? ''));
        $db = Database::connect();
        $b  = $db->table('master_icd10')->select('icd10_id, kode_icd10, versi_kode, is_im, nama_id, nama_en')->where('master_icd10.is_active', true);
        if ($q !== '') {
            $b->groupStart()
                ->like('kode_icd10', $q, 'both', null, true)
                ->orLike('nama_id', $q, 'both', null, true)
                ->orLike('nama_en', $q, 'both', null, true)
                ->groupEnd();
        }

        $rows = $b->orderBy('kode_icd10', 'ASC')->limit(15)->get()->getResultArray();
        foreach ($rows as &$r) {
            $r['is_im'] = $this->toBool($r['is_im'] ?? false);
        }
        unset($r);

        return $this->jsonSuccess(['data' => $rows]);
    }

    public function searchTarif(): ResponseInterface
    {
        $q   = trim((string) ($this->request->getGet('q') ?? ''));
        $kat = strtoupper(trim((string) ($this->request->getGet('kategori') ?? 'TINDAKAN')));
        $db  = Database::connect();
        $b   = $db->table('master_tarif_layanan')->where('master_tarif_layanan.is_active', true)->where('kategori', $kat);
        if ($q !== '') {
            $b->groupStart()
                ->like('kode_layanan', $q, 'both', null, true)
                ->orLike('nama_layanan', $q, 'both', null, true)
                ->groupEnd();
        }

        return $this->jsonSuccess(['data' => $b->orderBy('nama_layanan', 'ASC')->limit(15)->get()->getResultArray()]);
    }

    public function searchObat(): ResponseInterface
    {
        $q   = trim((string) ($this->request->getGet('q') ?? ''));
        $kat = strtoupper(trim((string) ($this->request->getGet('kategori') ?? 'OBAT')));
        $db  = Database::connect();
        $b   = $db->table('master_obat')->where('master_obat.is_active', true)->where('kategori_item', $kat);
        if ($q !== '') {
            $b->groupStart()
                ->like('nama_dagang', $q, 'both', null, true)
                ->orLike('nama_generik', $q, 'both', null, true)
                ->orLike('kode_kfa', $q, 'both', null, true)
                ->groupEnd();
        }

        $rows = $b->orderBy('nama_dagang', 'ASC')->limit(15)->get()->getResultArray();
        foreach ($rows as &$r) {
            $r['is_fornas']  = $this->toBool($r['is_fornas'] ?? false);
            $r['harga_jual'] = (float) ($r['harga_jual'] ?? 0);
        }
        unset($r);

        return $this->jsonSuccess(['data' => $rows]);
    }

    public function listTemplates(): ResponseInterface
    {
        $map = $this->service->resolveDoctorMapping((int) (session()->get('user')['id'] ?? 0));
        return $this->jsonSuccess(['data' => $this->service->listTemplates($map['dokter_id'])]);
    }

    public function saveTemplate(): ResponseInterface
    {
        $res = $this->service->saveTemplate($this->getPayload(), session()->get('user') ?? []);
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }
        return $this->jsonSuccess(['message' => $res['message'], 'data' => $res['data']], (int) $res['http_status']);
    }

    public function listPenunjangCatalog(): ResponseInterface
    {
        $unit = $this->request->getGet('unit');
        return $this->jsonSuccess(['data' => (new AncillaryOrderService())->listCatalog(is_string($unit) ? $unit : null)]);
    }

    public function createPenunjangOrder(int $episodeId): ResponseInterface
    {
        $access = $this->service->verifyEpisodeAccess($episodeId, session()->get('user') ?? []);
        if (! $access['ok']) {
            return $this->jsonError((string) $access['message'], (int) $access['http_status']);
        }
        $raw = $this->getPayload();
        try {
            $res = (new AncillaryOrderService())->createOrder(
                $episodeId,
                (string) ($raw['unit_penunjang'] ?? 'LAB'),
                is_array($raw['pemeriksaan_ids'] ?? null) ? $raw['pemeriksaan_ids'] : [],
                (string) ($raw['indikasi_klinis'] ?? ''),
                (string) ($raw['prioritas'] ?? 'RUTIN'),
                session()->get('user') ?? [],
                $this->request->getIPAddress()
            );
            return $this->jsonSuccess(['message' => "E-Order {$res['no_order']} terkirim ({$res['status_episode']}).", 'data' => $res], 201);
        } catch (DomainException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function createKonsulInternal(int $episodeId): ResponseInterface
    {
        $access = $this->service->verifyEpisodeAccess($episodeId, session()->get('user') ?? []);
        if (! $access['ok']) {
            return $this->jsonError((string) $access['message'], (int) $access['http_status']);
        }
        $raw = $this->getPayload();
        try {
            $res = (new ClinicalBranchingService())->createInternalConsult(
                $episodeId,
                (int) ($raw['poli_tujuan_id'] ?? 0),
                (int) ($raw['dokter_tujuan_id'] ?? 0),
                (string) ($raw['alasan_konsul'] ?? ''),
                isset($raw['ringkasan_klinis']) ? (string) $raw['ringkasan_klinis'] : null,
                session()->get('user') ?? [],
                $this->request->getIPAddress()
            );
            return $this->jsonSuccess(['message' => 'Konsul internal berhasil dibuat.', 'data' => $res], 201);
        } catch (DomainException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function answerKonsulInternal(int $konsulId): ResponseInterface
    {
        $raw = $this->getPayload();
        try {
            $res = (new ClinicalBranchingService())->answerInternalConsult(
                $konsulId,
                (string) ($raw['jawaban_konsul'] ?? ''),
                session()->get('user') ?? [],
                $this->request->getIPAddress()
            );
            return $this->jsonSuccess(['message' => 'Jawaban konsul internal tersimpan.', 'data' => $res]);
        } catch (DomainException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function issueSpri(int $episodeId): ResponseInterface
    {
        $access = $this->service->verifyEpisodeAccess($episodeId, session()->get('user') ?? []);
        if (! $access['ok']) {
            return $this->jsonError((string) $access['message'], (int) $access['http_status']);
        }
        try {
            $res = (new ClinicalBranchingService())->issueSpri(
                $episodeId,
                $this->getPayload(),
                session()->get('user') ?? [],
                $this->request->getIPAddress()
            );
            return $this->jsonSuccess(['message' => "SPRI {$res['no_spri_lokal']} diterbitkan & masuk antrean TPPRI.", 'data' => $res], 201);
        } catch (DomainException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function issueSkdp(int $episodeId): ResponseInterface
    {
        $access = $this->service->verifyEpisodeAccess($episodeId, session()->get('user') ?? []);
        if (! $access['ok']) {
            return $this->jsonError((string) $access['message'], (int) $access['http_status']);
        }
        try {
            $res = (new ClinicalBranchingService())->issueSkdp(
                $episodeId,
                $this->getPayload(),
                session()->get('user') ?? [],
                $this->request->getIPAddress()
            );
            return $this->jsonSuccess(['message' => "SKDP {$res['no_skdp_lokal']} diterbitkan.", 'data' => $res], 201);
        } catch (DomainException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function metaPolisDokters(): ResponseInterface
    {
        $db = Database::connect();
        $polis = $db->table('poliklinik')->select('id, nama_poli, zona_layanan')->where('status_aktif', true)->orderBy('nama_poli', 'ASC')->get()->getResultArray();
        $dokters = $db->table('dokter')->select('id, nama_dokter, spesialisasi')->where('status_aktif', true)->orderBy('nama_dokter', 'ASC')->get()->getResultArray();
        return $this->jsonSuccess(['data' => ['polis' => $polis, 'dokters' => $dokters]]);
    }
}

<?php

namespace App\Controllers\Api\Doctor;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Services\CdssEvaluationService;
use App\Services\DoctorWorkspaceService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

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
        $res = $this->service->finishService($episodeId, session()->get('user') ?? [], $this->request->getIPAddress());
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
}

<?php

namespace App\Controllers\Api\Nurse;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Models\MasterZatAktifModel;
use App\Services\NurseStationService;
use CodeIgniter\HTTP\ResponseInterface;

class NurseStationApiController extends BaseAdminApiController
{
    private NurseStationService $service;

    public function __construct()
    {
        $this->service = new NurseStationService();
    }

    public function queue(): ResponseInterface
    {
        $user   = session()->get('user') ?? [];
        $status = $this->request->getGet('status');

        return $this->jsonSuccess([
            'data' => $this->service->syncAndGetQueue($user, is_string($status) ? $status : null),
        ]);
    }

    public function detail(int $episodeId): ResponseInterface
    {
        $res = $this->service->getEpisodeDetail($episodeId, session()->get('user') ?? []);
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['data' => $res['data']]);
    }

    public function call(int $episodeId): ResponseInterface
    {
        $res = $this->service->callPatient($episodeId, session()->get('user') ?? [], $this->request->getIPAddress());
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message'], 'data' => $res['data']]);
    }

    public function rollback(int $episodeId): ResponseInterface
    {
        $raw = $this->getPayload();
        $res = $this->service->rollbackCall($episodeId, (string) ($raw['reason'] ?? ''), session()->get('user') ?? []);
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message']]);
    }

    public function markAbsent(int $episodeId): ResponseInterface
    {
        $res = $this->service->markAbsent($episodeId, session()->get('user') ?? []);
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message'], 'data' => $res['data'] ?? []]);
    }

    public function flagAdmisi(int $episodeId): ResponseInterface
    {
        $raw = $this->getPayload();
        $res = $this->service->flagAdmisiCorrection($episodeId, (string) ($raw['catatan'] ?? ''), session()->get('user') ?? [], $this->request->getIPAddress());
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message']]);
    }

    public function evaluateTtv(int $episodeId): ResponseInterface
    {
        $det = $this->service->getEpisodeDetail($episodeId, session()->get('user') ?? []);
        if (! $det['ok']) {
            return $this->jsonError((string) $det['message'], (int) $det['http_status']);
        }

        $eval = $this->service->evaluateTtv($this->getPayload(), $det['data']['episode']['tgl_lahir'] ?? null);

        return $this->jsonSuccess(['data' => $eval]);
    }

    public function saveAndLock(int $episodeId): ResponseInterface
    {
        $res = $this->service->saveAndLockAssessment($episodeId, $this->getPayload(), session()->get('user') ?? [], $this->request->getIPAddress());
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message'], 'data' => $res['data']], (int) $res['http_status']);
    }

    public function escalateIgd(int $episodeId): ResponseInterface
    {
        $raw = $this->getPayload();
        $res = $this->service->escalateToIgd($episodeId, (string) ($raw['alasan'] ?? ''), session()->get('user') ?? [], $this->request->getIPAddress());
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message'], 'data' => $res['data']]);
    }

    public function addendum(int $episodeId): ResponseInterface
    {
        $raw = $this->getPayload();
        $res = $this->service->addAddendum(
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

    public function searchZatAktif(): ResponseInterface
    {
        $q = trim((string) ($this->request->getGet('q') ?? ''));
        $model = new MasterZatAktifModel();
        $builder = $model->select('zat_aktif_id, nama_zat, kode_atc, kelompok_alergi_silang');
        if ($q !== '') {
            $builder->groupStart()
                ->like('nama_zat', $q, 'both', null, true)
                ->orLike('kelompok_alergi_silang', $q, 'both', null, true)
                ->groupEnd();
        }

        return $this->jsonSuccess(['data' => $builder->orderBy('nama_zat', 'ASC')->findAll(20)]);
    }

    public function displayPoliStatus(): ResponseInterface
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $poliRaw = $this->request->getGet('poli_id');
        $poliId  = is_numeric($poliRaw) ? (int) $poliRaw : null;

        return $this->jsonSuccess(['data' => $this->service->getDisplayPoliSnapshot($poliId)]);
    }
}

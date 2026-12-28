<?php

namespace App\Controllers\Api\Clinical;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Services\Clinical\EpisodeService;
use App\Services\Clinical\NurseAssessmentService;
use Config\Database;

class NurseApiController extends BaseAdminApiController
{
    private EpisodeService $episodeService;
    private NurseAssessmentService $nurseService;

    public function __construct()
    {
        $this->episodeService = new EpisodeService();
        $this->nurseService   = new NurseAssessmentService();
    }

    public function queue()
    {
        $user = session('user');
        $map  = Database::connect()->table('user_klinis_mapping')->where('user_id', (int) $user['id'])->get()->getRowArray();
        if (! $map || empty($map['poliklinik_id'])) {
            return $this->jsonError('Akun perawat belum dipetakan ke poliklinik.', 403);
        }
        return $this->jsonSuccess(['data' => $this->episodeService->listNurseQueue((int) $map['poliklinik_id'])]);
    }

    public function callPatient()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            $res  = $this->episodeService->callPatient((int) ($body['episode_id'] ?? 0), session('user'), $this->request->getIPAddress());
            return $this->jsonSuccess(['data' => $res]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function rollbackCall()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            $res  = $this->episodeService->rollbackWrongCall((int) ($body['episode_id'] ?? 0), (string) ($body['alasan'] ?? 'Salah panggil'), session('user'), $this->request->getIPAddress());
            return $this->jsonSuccess(['data' => $res]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function markNoShow()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            $res  = $this->episodeService->markNoShow((int) ($body['episode_id'] ?? 0), session('user'), $this->request->getIPAddress());
            return $this->jsonSuccess(['data' => $res]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function saveAssessment()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            $res  = $this->nurseService->saveAndLockAssessment((int) ($body['episode_id'] ?? 0), $body, session('user'), $this->request->getIPAddress());
            return $this->jsonSuccess(['data' => $res]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function escalateIgd()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            $res  = $this->nurseService->escalateToIgd((int) ($body['episode_id'] ?? 0), $body, session('user'), $this->request->getIPAddress());
            return $this->jsonSuccess(['data' => $res]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function addAddendum()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            $res  = $this->nurseService->addAddendum((int) ($body['asesmen_id'] ?? 0), (string) ($body['alasan_perubahan'] ?? ''), (string) ($body['isi_addendum'] ?? ''), session('user'), $this->request->getIPAddress());
            return $this->jsonSuccess(['data' => $res], 201);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }
}

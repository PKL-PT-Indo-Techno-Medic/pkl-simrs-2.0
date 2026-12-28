<?php

namespace App\Controllers\Api\Clinical;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Services\Clinical\DoctorExamService;
use Config\Database;

class DoctorApiController extends BaseAdminApiController
{
    private DoctorExamService $doctorService;

    public function __construct()
    {
        $this->doctorService = new DoctorExamService();
    }

    public function queue()
    {
        try {
            $dokterId = $this->doctorService->resolveDokterIdOrFail((int) session('user')['id']);
            $rows = Database::connect()->query("
                SELECT ep.episode_id, ep.status_episode, r.no_rawat, r.kode_booking, p.no_rm, p.nama_lengkap,
                       a.sistol, a.diastol, a.suhu, a.spo2, a.status_konfirmasi_alergi
                FROM episode_poli ep
                JOIN registrasi_antrean r ON r.id = ep.registrasi_id
                JOIN pasien p ON p.id = r.pasien_id
                LEFT JOIN asesmen_perawat a ON a.episode_id = ep.episode_id
                WHERE ep.dokter_id = ? AND ep.status_episode IN ('SIAP_DOKTER','PERIKSA_DOKTER')
                ORDER BY ep.episode_id ASC
            ", [$dokterId])->getResultArray();
            return $this->jsonSuccess(['data' => $rows]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 403);
        }
    }

    public function startExam()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            return $this->jsonSuccess(['data' => $this->doctorService->startExam((int) ($body['episode_id'] ?? 0), session('user'), $this->request->getIPAddress())]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), str_contains($e->getMessage(), 'IDOR_BLOCKED') ? 403 : 422);
        }
    }

    public function saveSoapDraft()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            return $this->jsonSuccess(['data' => $this->doctorService->saveSoapDraft((int) ($body['pemeriksaan_id'] ?? 0), $body, session('user'))]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function saveClinicalItems()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            return $this->jsonSuccess(['data' => $this->doctorService->saveClinicalItems((int) ($body['pemeriksaan_id'] ?? 0), $body, session('user'))]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function finishVisit()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            return $this->jsonSuccess(['data' => $this->doctorService->finishPoliVisit((int) ($body['episode_id'] ?? 0), session('user'), $this->request->getIPAddress())]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function signRme()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            return $this->jsonSuccess(['data' => $this->doctorService->signAndLockRme((int) ($body['pemeriksaan_id'] ?? 0), session('user'), $this->request->getIPAddress())]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function addAddendum()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            return $this->jsonSuccess(['data' => $this->doctorService->addAddendum((int) ($body['pemeriksaan_id'] ?? 0), (string) ($body['alasan_perubahan'] ?? ''), (string) ($body['isi_addendum'] ?? ''), session('user'), $this->request->getIPAddress())], 201);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function lookupIcd10() { return $this->jsonSuccess(['data' => $this->doctorService->lookupIcd10((string) $this->request->getGet('q'))]); }
    public function lookupTarif() { return $this->jsonSuccess(['data' => $this->doctorService->lookupTarif((string) $this->request->getGet('q'), $this->request->getGet('kategori'))]); }
    public function lookupObat()  { return $this->jsonSuccess(['data' => $this->doctorService->lookupObat((string) $this->request->getGet('q'), (string) ($this->request->getGet('kategori') ?: 'OBAT'))]); }
}

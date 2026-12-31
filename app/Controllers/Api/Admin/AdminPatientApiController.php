<?php

namespace App\Controllers\Api\Admin;

use App\Services\AccountSecurityService;
use App\Services\PatientMergeService;
use App\Services\PatientSelfService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class AdminPatientApiController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        $db      = Database::connect();
        $page    = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage = min(100, max(10, (int) ($this->request->getGet('per_page') ?? 20)));
        $search  = trim((string) ($this->request->getGet('search') ?? ''));
        $status  = strtoupper(trim((string) ($this->request->getGet('status_verifikasi') ?? '')));

        $builder = $db->table('pasien p')
            ->select(
                'p.id, p.no_rm, p.nik, p.nama_lengkap, p.tgl_lahir, p.jenis_kelamin, p.no_hp, p.alamat, p.no_bpjs, p.status_pasien, p.merged_to_id, p.created_at, '
                . 'pv.status_verifikasi, pv.sumber_daftar, pv.general_consent_signed, u.id AS portal_user_id, u.username AS portal_username, u.status_aktif AS portal_aktif'
            )
            ->join('pasien_portal_verifikasi pv', 'pv.pasien_id = p.id', 'left')
            ->join('users u', 'u.id = pv.user_id', 'left');

        if ($search !== '') {
            $builder->groupStart()
                ->like('p.no_rm', $search, 'both', null, true)
                ->orLike('p.nama_lengkap', $search, 'both', null, true)
                ->orLike('p.nik', $search, 'both', null, true)
                ->orLike('p.no_bpjs', $search, 'both', null, true)
                ->groupEnd();
        }
        if (in_array($status, ['BELUM_VERIFIKASI_LOKET', 'TERVERIFIKASI_LOKET'], true)) {
            $builder->where('pv.status_verifikasi', $status);
        }

        $total = $builder->countAllResults(false);
        $rows  = $builder->orderBy('p.id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()->getResultArray();

        foreach ($rows as &$r) {
            $r['portal_aktif']           = $this->toBool($r['portal_aktif'] ?? false);
            $r['general_consent_signed'] = $this->toBool($r['general_consent_signed'] ?? false);
        }
        unset($r);

        return $this->jsonSuccess([
            'data' => $rows,
            'meta' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => (int) ceil($total / max(1, $perPage)),
            ],
        ]);
    }

    public function update(int $pasienId): ResponseInterface
    {
        try {
            $body = $this->getPayload();
            $res  = (new PatientSelfService())->adminCorrectPatient(
                $pasienId,
                $body,
                session()->get('user') ?? [],
                $this->request->getIPAddress()
            );

            return $this->jsonSuccess(['message' => 'Data pasien diperbarui dan dicatat di audit log.', 'data' => $res]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function toggleArchive(int $pasienId): ResponseInterface
    {
        try {
            $body  = $this->getPayload();
            $aktif = $this->toBool($body['status_aktif'] ?? false);
            $res   = (new PatientSelfService())->adminToggleArchive(
                $pasienId,
                $aktif,
                (string) ($body['alasan'] ?? ''),
                session()->get('user') ?? [],
                $this->request->getIPAddress()
            );

            return $this->jsonSuccess([
                'message' => $aktif ? 'Pasien diaktifkan kembali.' : 'Pasien diarsipkan (nonaktif).',
                'data'    => $res,
            ]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function merge(): ResponseInterface
    {
        $body     = $this->getPayload();
        $sourceId = (int) ($body['source_pasien_id'] ?? 0);
        $targetId = (int) ($body['target_pasien_id'] ?? 0);
        $alasan   = (string) ($body['alasan_merge'] ?? 'Merge data duplikat oleh Admin');

        $res = (new PatientMergeService())->mergePatient(
            $sourceId,
            $targetId,
            $alasan,
            session()->get('user') ?? [],
            $this->request->getIPAddress()
        );

        if (empty($res['ok']) && ($res['status'] ?? '') !== 'OK') {
            $http = (int) ($res['http_status'] ?? 422);
            return $this->jsonError((string) ($res['message'] ?? 'Gagal merge No. RM.'), $http >= 400 ? $http : 422);
        }

        return $this->jsonSuccess(['message' => 'Merge No. RM berhasil.', 'data' => $res]);
    }

    public function resetPortalPassword(int $pasienId): ResponseInterface
    {
        try {
            $userId = (new PatientSelfService())->findUserIdLinkedToPatient($pasienId);
            if ($userId === null) {
                return $this->jsonError('Pasien ini belum memiliki akun portal aktif.', 422);
            }

            $res = (new AccountSecurityService())->adminResetPassword(
                $userId,
                session()->get('user') ?? [],
                $this->request->getIPAddress()
            );

            return $this->jsonSuccess(['message' => 'Kata sandi akun portal pasien berhasil di-reset.', 'data' => $res]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }
}

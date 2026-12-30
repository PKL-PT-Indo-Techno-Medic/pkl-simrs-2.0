<?php

namespace App\Controllers\Api;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Services\VisualScreeningService;
use CodeIgniter\HTTP\ResponseInterface;
use DomainException;
use Throwable;

class VisualScreeningApiController extends BaseAdminApiController
{
    private VisualScreeningService $service;

    public function __construct()
    {
        $this->service = new VisualScreeningService();
    }

    /**
     * POST /api/loket/skrining-visual (ADMISI) & POST /api/apm/skrining-visual (APM_KIOSK)
     */
    public function save(): ResponseInterface
    {
        try {
            $user = session()->get('user');
            $role = strtoupper(trim((string) ($user['kode_role'] ?? session()->get('kode_role') ?? '')));
            if (! in_array($role, ['ADMISI', 'APM_KIOSK'], true) || ! is_array($user) || empty($user['id'])) {
                return $this->jsonError('Akses ditolak.', 403);
            }

            $body  = $this->getPayload();
            $regId = (int) ($body['registrasi_id'] ?? 0);
            if ($regId <= 0) {
                return $this->jsonError('registrasi_id wajib diisi.', 422);
            }

            $res = $this->service->recordForRegistration(
                $regId,
                $role,
                $body,
                $user,
                $this->request->getIPAddress()
            );

            $message = ($res['saved'] ?? false)
                ? 'Skrining visual (' . ($res['hasil']['tingkat_urgensi'] ?? 'HIJAU') . ') berhasil disimpan.'
                : ($res['hasil']['instruksi_petugas'] ?? 'Konfirmasi diperlukan.');

            return $this->jsonSuccess([
                'status'  => 'OK',
                'message' => $message,
                'data'    => $res,
            ], (int) ($res['http_status'] ?? 200));
        } catch (DomainException $e) {
            $code = in_array($e->getCode(), [403, 404, 409, 422], true) ? $e->getCode() : 422;

            return $this->jsonError($e->getMessage(), $code);
        } catch (Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    /**
     * GET /api/loket/skrining-visual/(:num) (ADMISI)
     */
    public function show(int $registrasiId): ResponseInterface
    {
        if ($registrasiId <= 0) {
            return $this->jsonError('registrasi_id tidak valid.', 422);
        }

        $row = $this->service->findByRegistrationId($registrasiId);

        return $this->jsonSuccess([
            'status' => 'OK',
            'data'   => $row,
        ]);
    }
}

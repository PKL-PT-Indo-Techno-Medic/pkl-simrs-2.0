<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\AuthContext;
use App\Models\UserModel;
use App\Services\RegistrationService;

class EPasienTicketController extends BaseController
{
    protected RegistrationService $registrationService;

    public function __construct()
    {
        $this->registrationService = new RegistrationService();
    }

    /**
     * GET /api/e-pasien/tiket-aktif?kode_booking=...&pasien_id=...&no_rm=...
     * GET /api/v1/registrations/(:segment)/live-status
     * Mengembalikan detail tiket + urutan antrean real-time (untuk polling 10 detik).
     */
    public function activeTicket(string $routeKodeBooking = '')
    {
        $kodeBooking = trim($routeKodeBooking !== '' ? $routeKodeBooking : (string) ($this->request->getGet('kode_booking') ?? ''));
        $authUser    = AuthContext::user() ?? session()->get('user');
        if (! is_array($authUser) || empty($authUser['id'])) {
            return $this->response->setStatusCode(401)->setJSON([
                'success' => false,
                'message' => 'Silakan login terlebih dahulu.',
            ]);
        }

        $role     = strtoupper((string) ($authUser['kode_role'] ?? ''));
        $isPasien = $role === 'PASIEN';
        $pasienId = (int) ($this->request->getGet('pasien_id') ?? 0);
        $noRm     = trim((string) ($this->request->getGet('no_rm') ?? ''));
        $namaHint = '';

        if ($isPasien) {
            // Anti-IDOR (OWASP A01): akun PASIEN hanya boleh membaca tiket miliknya sendiri
            $ownPasienId = ! empty($authUser['pasien_id'])
                ? (int) $authUser['pasien_id']
                : (new UserModel())->resolvePasienIdForUser($authUser);

            if ($ownPasienId === null || $ownPasienId <= 0) {
                return $this->response->setStatusCode($kodeBooking !== '' ? 404 : 200)->setJSON([
                    'success' => $kodeBooking === '',
                    'message' => $kodeBooking !== '' ? 'Kode booking tidak ditemukan atau bukan milik akun Anda.' : null,
                    'data'    => null,
                    'list'    => [],
                ]);
            }

            $pasienId = $ownPasienId;
            $noRm     = '';
        } else {
            if ($pasienId <= 0 && $noRm === '' && ! empty($authUser['pasien_id'])) {
                $pasienId = (int) $authUser['pasien_id'];
            }
            $namaHint = (string) ($authUser['nama_lengkap'] ?? $authUser['name'] ?? '');
        }

        // 1. Jika kode_booking spesifik diminta -> kembalikan detail + posisi real-time-nya
        if ($kodeBooking !== '') {
            $ticket = $this->registrationService->getLiveTicketByKodeBooking($kodeBooking);
            if (! $ticket || ($isPasien && (int) $ticket['pasien_id'] !== $pasienId)) {
                return $this->response->setStatusCode(404)->setJSON([
                    'success' => false,
                    'message' => 'Kode booking tidak ditemukan atau bukan milik akun Anda.',
                ]);
            }

            $list = $this->registrationService->getLatestActiveBookingsForPatient(
                $pasienId > 0 ? $pasienId : null,
                $noRm !== '' ? $noRm : null,
                $isPasien ? null : ($namaHint !== '' ? $namaHint : null)
            );

            return $this->response->setJSON([
                'success' => true,
                'data'    => $ticket,
                'list'    => $list,
            ]);
        }

        // 2. Jika belum ada kode_booking di parameter -> cari otomatis tiket aktif terbaru pasien ini
        $list = $this->registrationService->getLatestActiveBookingsForPatient(
            $pasienId > 0 ? $pasienId : null,
            $noRm !== '' ? $noRm : null,
            $isPasien ? null : ($namaHint !== '' ? $namaHint : null)
        );

        return $this->response->setJSON([
            'success' => true,
            'data'    => $list[0] ?? null,
            'list'    => $list,
        ]);
    }
}

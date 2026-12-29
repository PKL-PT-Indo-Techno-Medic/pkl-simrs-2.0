<?php

namespace App\Filters;

use App\Libraries\AuthContext;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class RbacFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $currentRole = strtoupper(trim((string) AuthContext::role()));
        if ($currentRole === '') {
            return Services::response()
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 'UNAUTHORIZED',
                    'message' => 'Akses ditolak.',
                ]);
        }

        $allowedRoles = array_map(
            static fn (string $r): string => strtoupper(trim($r)),
            (array) $arguments
        );

        if (! empty($allowedRoles) && ! in_array($currentRole, $allowedRoles, true)) {
            return Services::response()
                ->setStatusCode(403)
                ->setJSON([
                    'status'        => 'FORBIDDEN',
                    'message'       => 'Akses ditolak.',
                    'your_role'     => $currentRole,
                    'allowed_roles' => $allowedRoles,
                ]);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Tidak ada aksi tambahan
    }
}

<?php

namespace App\Services\Clinical;

use DomainException;

class ClinicalStateMachine
{
    private const ALLOWED_TRANSITIONS = [
        'MENUNGGU_PERAWAT'     => ['ASESMEN_PERAWAT', 'TIDAK_HADIR'],
        'TIDAK_HADIR'          => ['ASESMEN_PERAWAT'],
        'ASESMEN_PERAWAT'      => ['MENUNGGU_PERAWAT', 'SIAP_DOKTER', 'ESKALASI_IGD'],
        'SIAP_DOKTER'          => ['PERIKSA_DOKTER', 'ESKALASI_IGD'],
        'PERIKSA_DOKTER'       => ['MENUNGGU_PENUNJANG', 'DIRUJUK_RANAP', 'ESKALASI_IGD', 'SELESAI_PERIKSA'],
        'MENUNGGU_PENUNJANG'   => ['HASIL_PENUNJANG_SIAP', 'PERIKSA_DOKTER', 'DIRUJUK_RANAP', 'SELESAI_PERIKSA'],
        'HASIL_PENUNJANG_SIAP' => ['PERIKSA_DOKTER', 'DIRUJUK_RANAP', 'SELESAI_PERIKSA'],
        'DIRUJUK_RANAP'        => [],
        'ESKALASI_IGD'         => [],
        'SELESAI_PERIKSA'      => [],
    ];

    public static function assertTransition(string $from, string $to): void
    {
        $from = strtoupper(trim($from));
        $to   = strtoupper(trim($to));

        if ($from === $to) {
            return;
        }

        $allowed = self::ALLOWED_TRANSITIONS[$from] ?? [];
        if (! in_array($to, $allowed, true)) {
            throw new DomainException("Transisi episode tidak sah: {$from} -> {$to}.");
        }
    }

    public static function canTransition(string $from, string $to): bool
    {
        $from = strtoupper(trim($from));
        $to   = strtoupper(trim($to));

        if ($from === $to) {
            return true;
        }

        return in_array($to, self::ALLOWED_TRANSITIONS[$from] ?? [], true);
    }
}

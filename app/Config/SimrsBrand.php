<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class SimrsBrand extends BaseConfig
{
    public const SHORT_NAME   = 'SIMRS';
    public const SUBTITLE     = 'Pendaftaran & Layanan Klinis Rawat Jalan';
    public const FULL_NAME    = 'Sistem SIMRS Pendaftaran & Layanan Klinis Rawat Jalan';
    public const FOOTER_TEXT  = 'Sistem SIMRS Pendaftaran & Layanan Klinis Rawat Jalan';
    public const TITLE_SUFFIX = 'Sistem SIMRS Pendaftaran & Layanan Klinis Rawat Jalan';

    public static function pageTitle(?string $pageTitle = null): string
    {
        $clean = trim((string) $pageTitle);
        return $clean !== '' ? $clean . ' — ' . self::TITLE_SUFFIX : self::FULL_NAME;
    }
}

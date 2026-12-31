<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class ImportMasterKlinisCommand extends BaseCommand
{
    protected $group       = 'SIMRS';
    protected $name        = 'master:import-klinis';
    protected $description = 'Impor aman & idempoten 18.542 ICD-10, 4.626 ICD-9-CM dari writable/imports/ beserta indeks GIN pg_trgm';
    protected $usage       = 'master:import-klinis [--icd10=icd10.csv] [--icd9=icd9cm.csv]';

    private const BATCH_SIZE = 500;

    public function run(array $params)
    {
        $db        = Database::connect();
        $importDir = WRITEPATH . 'imports';
        if (! is_dir($importDir)) {
            mkdir($importDir, 0755, true);
        }
        $baseDir = realpath($importDir);
        if ($baseDir === false) {
            CLI::write('[ERROR] Direktori writable/imports/ tidak valid.', 'red');
            return EXIT_ERROR;
        }

        $icd10Opt = CLI::getOption('icd10') ?? 'icd10.csv';
        $icd9Opt  = CLI::getOption('icd9') ?? 'icd9cm.csv';

        // 1. Impor ICD-10 ke master_icd10 (skema aktual: kode_icd10, versi_kode, is_im, nama_en, nama_id, search_vector)
        $icd10Path = $this->findCsvInImportDir($baseDir, (string) $icd10Opt, ['*ICD10*.csv', '*icd10*.csv']);
        if ($icd10Path !== null && $db->tableExists('master_icd10')) {
            $t0    = microtime(true);
            $count = $this->importIcd10($db, $icd10Path);
            $ms    = round((microtime(true) - $t0) * 1000, 1);
            CLI::write("[OK] master_icd10: {$count} kode di-upsert dalam {$ms} ms.", 'green');
        } else {
            CLI::write('[WARN] File ICD-10 CSV tidak ditemukan di writable/imports/.', 'yellow');
        }

        // 2. Impor ICD-9-CM ke master_icd9cm (skema aktual: kode_icd9, versi_kode, is_im, deskripsi, search_vector)
        $icd9Path = $this->findCsvInImportDir($baseDir, (string) $icd9Opt, ['*ICD9*.csv', '*icd9*.csv']);
        if ($icd9Path !== null && $db->tableExists('master_icd9cm')) {
            $t0    = microtime(true);
            $count = $this->importIcd9($db, $icd9Path);
            $ms    = round((microtime(true) - $t0) * 1000, 1);
            CLI::write("[OK] master_icd9cm: {$count} kode di-upsert dalam {$ms} ms.", 'green');
        } else {
            CLI::write('[WARN] File ICD-9-CM CSV tidak ditemukan di writable/imports/.', 'yellow');
        }

        // 3. Aktifkan pg_trgm + indeks GIN untuk autocomplete < 50 ms
        $db->query('CREATE EXTENSION IF NOT EXISTS pg_trgm;');
        $db->query('CREATE INDEX IF NOT EXISTS idx_master_icd10_kode_trgm ON master_icd10 USING GIN (kode_icd10 gin_trgm_ops);');
        $db->query('CREATE INDEX IF NOT EXISTS idx_master_icd10_nama_en_trgm ON master_icd10 USING GIN (nama_en gin_trgm_ops);');
        $db->query('CREATE INDEX IF NOT EXISTS idx_master_icd10_nama_id_trgm ON master_icd10 USING GIN (nama_id gin_trgm_ops);');
        $db->query('CREATE INDEX IF NOT EXISTS idx_master_icd9cm_kode_trgm ON master_icd9cm USING GIN (kode_icd9 gin_trgm_ops);');
        $db->query('CREATE INDEX IF NOT EXISTS idx_master_icd9cm_deskripsi_trgm ON master_icd9cm USING GIN (deskripsi gin_trgm_ops);');
        $db->query('ANALYZE master_icd10;');
        $db->query('ANALYZE master_icd9cm;');

        CLI::write('[SELESAI] Indeks GIN pg_trgm & ANALYZE selesai untuk master_icd10 & master_icd9cm.', 'green');
        return EXIT_SUCCESS;
    }

    /**
     * @param list<string> $globPatterns
     */
    private function findCsvInImportDir(string $baseDir, string $preferred, array $globPatterns): ?string
    {
        $direct = $this->safeJoin($baseDir, $preferred);
        if ($direct !== null) {
            return $direct;
        }
        foreach ($globPatterns as $pat) {
            $matches = glob($baseDir . DIRECTORY_SEPARATOR . $pat) ?: [];
            foreach ($matches as $m) {
                $safe = $this->safeJoin($baseDir, basename($m));
                if ($safe !== null) {
                    return $safe;
                }
            }
        }
        return null;
    }

    private function safeJoin(string $baseDir, string $filename): ?string
    {
        $clean = basename(trim($filename));
        if ($clean === '' || ! str_ends_with(strtolower($clean), '.csv')) {
            return null;
        }
        $real = realpath($baseDir . DIRECTORY_SEPARATOR . $clean);
        if ($real === false || ! str_starts_with($real, $baseDir) || ! is_file($real)) {
            return null;
        }
        return $real;
    }

    private function importIcd10($db, string $csvPath): int
    {
        $handle = fopen($csvPath, 'rb');
        if (! $handle) {
            throw new \RuntimeException("Gagal membaca {$csvPath}");
        }

        $header = fgetcsv($handle);
        if (! is_array($header)) {
            fclose($handle);
            return 0;
        }
        $header  = array_map(static fn ($h) => strtoupper(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);
        $idxCode = array_search('CODE', $header, true);
        $idxDisp = array_search('DISPLAY', $header, true);
        $idxVer  = array_search('VERSION', $header, true);

        if ($idxCode === false || $idxDisp === false) {
            fclose($handle);
            throw new \RuntimeException("Header {$csvPath} wajib memiliki kolom CODE dan DISPLAY.");
        }

        $total = 0;
        $batch = [];
        $db->transBegin();
        try {
            while (($row = fgetcsv($handle)) !== false) {
                $code = strtoupper(trim((string) ($row[$idxCode] ?? '')));
                $disp = $this->sanitizeCell((string) ($row[$idxDisp] ?? ''));
                $ver  = trim((string) ($idxVer !== false ? ($row[$idxVer] ?? 'ICD10_2010') : 'ICD10_2010'));
                if ($ver === '') {
                    $ver = 'ICD10_2010';
                }

                if ($code === '' || $disp === '' || strlen($code) > 20) {
                    continue;
                }

                $key = $code . '|' . $ver;
                $batch[$key] = [
                    'kode_icd10' => $code,
                    'versi_kode' => mb_substr($ver, 0, 30),
                    'is_im'      => str_contains(strtoupper($ver), 'IM'),
                    'nama_en'    => mb_substr($disp, 0, 255),
                    'nama_id'    => mb_substr($disp, 0, 255),
                ];

                if (count($batch) >= self::BATCH_SIZE) {
                    $total += $this->flushIcd10($db, array_values($batch));
                    $batch = [];
                }
            }
            if ($batch !== []) {
                $total += $this->flushIcd10($db, array_values($batch));
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            fclose($handle);
            throw $e;
        }
        fclose($handle);

        return $total;
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function flushIcd10($db, array $rows): int
    {
        $placeholders = [];
        $bindings     = [];
        foreach ($rows as $r) {
            $placeholders[] = "(?, ?, ?, ?, ?, to_tsvector('simple', ? || ' ' || ?))";
            $bindings[]     = $r['kode_icd10'];
            $bindings[]     = $r['versi_kode'];
            $bindings[]     = $r['is_im'] ? 'true' : 'false';
            $bindings[]     = $r['nama_en'];
            $bindings[]     = $r['nama_id'];
            $bindings[]     = $r['kode_icd10'];
            $bindings[]     = $r['nama_en'];
        }

        // Pertahankan nama_id terjemahan Indonesia yang sudah ada apabila berbeda dari nama_en
        $sql = 'INSERT INTO master_icd10 (kode_icd10, versi_kode, is_im, nama_en, nama_id, search_vector) VALUES '
            . implode(', ', $placeholders)
            . ' ON CONFLICT (kode_icd10, versi_kode) DO UPDATE SET '
            . 'is_im = EXCLUDED.is_im, '
            . 'nama_en = EXCLUDED.nama_en, '
            . "nama_id = CASE WHEN master_icd10.nama_id = '' OR master_icd10.nama_id = master_icd10.nama_en THEN EXCLUDED.nama_id ELSE master_icd10.nama_id END, "
            . "search_vector = to_tsvector('simple', EXCLUDED.kode_icd10 || ' ' || EXCLUDED.nama_en || ' ' || master_icd10.nama_id)";

        $db->query($sql, $bindings);

        return count($rows);
    }

    private function importIcd9($db, string $csvPath): int
    {
        $handle = fopen($csvPath, 'rb');
        if (! $handle) {
            throw new \RuntimeException("Gagal membaca {$csvPath}");
        }

        $header = fgetcsv($handle);
        if (! is_array($header)) {
            fclose($handle);
            return 0;
        }
        $header  = array_map(static fn ($h) => strtoupper(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);
        $idxCode = array_search('CODE', $header, true);
        $idxDisp = array_search('DISPLAY', $header, true);
        $idxVer  = array_search('VERSION', $header, true);

        if ($idxCode === false || $idxDisp === false) {
            fclose($handle);
            throw new \RuntimeException("Header {$csvPath} wajib memiliki kolom CODE dan DISPLAY.");
        }

        $total = 0;
        $batch = [];
        $db->transBegin();
        try {
            while (($row = fgetcsv($handle)) !== false) {
                $code = strtoupper(trim((string) ($row[$idxCode] ?? '')));
                $disp = $this->sanitizeCell((string) ($row[$idxDisp] ?? ''));
                $ver  = trim((string) ($idxVer !== false ? ($row[$idxVer] ?? 'ICD9CM_2010') : 'ICD9CM_2010'));
                if ($ver === '') {
                    $ver = 'ICD9CM_2010';
                }

                if ($code === '' || $disp === '' || strlen($code) > 20) {
                    continue;
                }

                $key = $code . '|' . $ver;
                $batch[$key] = [
                    'kode_icd9'  => $code,
                    'versi_kode' => mb_substr($ver, 0, 30),
                    'is_im'      => str_contains(strtoupper($ver), 'IM'),
                    'deskripsi'  => mb_substr($disp, 0, 255),
                ];

                if (count($batch) >= self::BATCH_SIZE) {
                    $total += $this->flushIcd9($db, array_values($batch));
                    $batch = [];
                }
            }
            if ($batch !== []) {
                $total += $this->flushIcd9($db, array_values($batch));
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            fclose($handle);
            throw $e;
        }
        fclose($handle);

        return $total;
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function flushIcd9($db, array $rows): int
    {
        $placeholders = [];
        $bindings     = [];
        foreach ($rows as $r) {
            $placeholders[] = "(?, ?, ?, ?, to_tsvector('simple', ? || ' ' || ?))";
            $bindings[]     = $r['kode_icd9'];
            $bindings[]     = $r['versi_kode'];
            $bindings[]     = $r['is_im'] ? 'true' : 'false';
            $bindings[]     = $r['deskripsi'];
            $bindings[]     = $r['kode_icd9'];
            $bindings[]     = $r['deskripsi'];
        }

        $sql = 'INSERT INTO master_icd9cm (kode_icd9, versi_kode, is_im, deskripsi, search_vector) VALUES '
            . implode(', ', $placeholders)
            . ' ON CONFLICT (kode_icd9, versi_kode) DO UPDATE SET '
            . 'is_im = EXCLUDED.is_im, '
            . 'deskripsi = EXCLUDED.deskripsi, '
            . 'search_vector = EXCLUDED.search_vector';

        $db->query($sql, $bindings);

        return count($rows);
    }

    private function sanitizeCell(string $value): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $value) ?? '');
        if ($clean !== '' && in_array($clean[0], ['=', '+', '-', '@'], true)) {
            $clean = "'" . $clean;
        }

        return $clean;
    }
}

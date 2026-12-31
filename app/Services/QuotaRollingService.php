<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

class QuotaRollingService
{
    private BaseConnection $db;
    private DateTimeZone $tz;

    /** @var array<int, string> Peta ISODOW (1=Senin..7=Minggu) ke nama hari Indonesia */
    private const DAY_NAMES_ID = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    public function __construct()
    {
        $this->db = Database::connect();
        $this->tz = new DateTimeZone('Asia/Jakarta');
    }

    /**
     * Pastikan baris kuota_harian tersedia untuk jendela H-0 sampai H+$maxDaysAhead (default: 1 = besok).
     * Idempoten 100% (tidak menimpa kuota_terpakai atau kuota yang sengaja ditutup admin).
     *
     * @return array{dates: array<int, string>, inserted: int}
     */
    public function ensureRollingWindow(?int $maxDaysAhead = null): array
    {
        $days  = $maxDaysAhead !== null ? $maxDaysAhead : $this->getMaxBookingDaysAhead();
        $days  = max(0, min(7, $days));
        $today = new DateTimeImmutable('now', $this->tz);

        $dates    = [];
        $inserted = 0;

        for ($offset = 0; $offset <= $days; $offset++) {
            $target = $today->modify("+{$offset} day");
            $tgl    = $target->format('Y-m-d');
            $isoDow = (int) $target->format('N'); // 1 (Senin) .. 7 (Minggu)
            $dates[] = $tgl;

            $jadwals = $this->db->table('jadwal_dokter jd')
                ->select('jd.id, jd.kuota_default_jkn, jd.kuota_default_non_jkn')
                ->join('poliklinik p', 'p.id = jd.poliklinik_id', 'inner')
                ->join('dokter d', 'd.id = jd.dokter_id', 'inner')
                ->where('jd.status_aktif', true)
                ->where('p.status_aktif', true)
                ->where('d.status_aktif', true)
                ->where('jd.hari_ke', $isoDow)
                ->get()
                ->getResultArray();

            foreach ($jadwals as $j) {
                $jadwalId = (int) $j['id'];
                $exists   = $this->db->table('kuota_harian')
                    ->select('id')
                    ->where('jadwal_dokter_id', $jadwalId)
                    ->where('tgl_periksa', $tgl)
                    ->get()
                    ->getRowArray();

                if ($exists) {
                    continue;
                }

                $kuotaJkn    = max(1, (int) ($j['kuota_default_jkn'] ?? 20));
                $kuotaNonJkn = max(1, (int) ($j['kuota_default_non_jkn'] ?? 15));

                try {
                    $this->db->query(
                        "INSERT INTO kuota_harian (
                            jadwal_dokter_id, tgl_periksa,
                            kuota_maks_jkn, kuota_terpakai_jkn,
                            kuota_maks_non_jkn, kuota_terpakai_non_jkn,
                            nomor_urut_terakhir, status_kuota
                        ) VALUES (?, ?, ?, 0, ?, 0, 0, 'BUKA')
                        ON CONFLICT (jadwal_dokter_id, tgl_periksa) DO NOTHING",
                        [$jadwalId, $tgl, $kuotaJkn, $kuotaNonJkn]
                    );
                    if ($this->db->affectedRows() > 0) {
                        $inserted++;
                    }
                } catch (\Throwable $e) {
                    // Abaikan race condition unique constraint (jadwal_dokter_id, tgl_periksa)
                }
            }
        }

        return ['dates' => $dates, 'inserted' => $inserted];
    }

    /**
     * Ambil batas hari booking maksimal dari system_configs (default = 1 untuk H-0 & H-1).
     */
    public function getMaxBookingDaysAhead(): int
    {
        if (! $this->db->tableExists('system_configs')) {
            return 1;
        }

        $row = $this->db->table('system_configs')
            ->select('config_value')
            ->where('config_key', 'BOOKING_MAX_DAYS_AHEAD')
            ->get()
            ->getRowArray();

        if (! $row || ! is_numeric((string) ($row['config_value'] ?? ''))) {
            return 1;
        }

        return max(0, (int) $row['config_value']);
    }

    /**
     * Cek apakah booking pada hari ini (H-0) diperbolehkan (default = true).
     */
    public function isAllowH0(): bool
    {
        if (! $this->db->tableExists('system_configs')) {
            return true;
        }

        $row = $this->db->table('system_configs')
            ->select('config_value')
            ->where('config_key', 'BOOKING_ALLOW_H0')
            ->get()
            ->getRowArray();

        if (! $row) {
            return true;
        }

        $val = strtolower(trim((string) ($row['config_value'] ?? 'true')));
        return ! in_array($val, ['false', '0', 'no', 'off'], true);
    }

    /**
     * Hitung batas maksimal hari efektif antara aturan penjamin dan system_configs.
     */
    public function getEffectiveMaxDays(int $penjaminMaxDays): int
    {
        return min(max(0, $penjaminMaxDays), $this->getMaxBookingDaysAhead());
    }

    /**
     * Validasi jendela tanggal booking reguler (H-0 sampai H+maxDaysAhead, default H-0 & H-1).
     *
     * @throws DomainException
     */
    public function assertValidBookingDate(string $tanggal, ?int $overrideMaxDays = null): int
    {
        $clean = trim($tanggal);
        $dt    = DateTimeImmutable::createFromFormat('!Y-m-d', $clean, $this->tz);
        if (! $dt || $dt->format('Y-m-d') !== $clean) {
            throw new DomainException('Format tanggal kunjungan tidak valid (wajib YYYY-MM-DD).');
        }

        $today    = new DateTimeImmutable((new DateTimeImmutable('now', $this->tz))->format('Y-m-d'), $this->tz);
        $diffDays = (int) $today->diff($dt)->format('%r%a');
        $maxDays  = $overrideMaxDays !== null ? max(0, $overrideMaxDays) : $this->getMaxBookingDaysAhead();

        if ($diffDays < 0) {
            throw new DomainException('Tanggal kunjungan tidak boleh di masa lampau.');
        }

        if ($diffDays === 0 && ! $this->isAllowH0()) {
            throw new DomainException('Pendaftaran poli online untuk hari ini (H-0) sedang ditutup. Silakan pilih besok (H-1).');
        }

        if ($diffDays > $maxDays) {
            $maxTgl = $today->modify("+{$maxDays} day")->format('d/m/Y');
            throw new DomainException(
                "Pendaftaran poli online hanya dibuka untuk hari ini (H-0) dan besok (H-1, maksimal {$maxTgl}). H-2/H-3 ke atas belum dapat dipesan."
            );
        }

        return $diffDays;
    }

    /**
     * Metadata jendela booking untuk controller/view portal.
     *
     * @return array{today_date: string, tomorrow_date: string, max_booking_days: int, allow_h0: bool}
     */
    public function getBookingWindowMeta(): array
    {
        $now     = new DateTimeImmutable('now', $this->tz);
        $maxDays = $this->getMaxBookingDaysAhead();

        return [
            'today_date'       => $now->format('Y-m-d'),
            'tomorrow_date'    => $now->modify('+' . max(1, $maxDays) . ' day')->format('Y-m-d'),
            'max_booking_days' => $maxDays,
            'allow_h0'         => $this->isAllowH0(),
        ];
    }

    public static function dayNameId(int $isoDow): string
    {
        return self::DAY_NAMES_ID[$isoDow] ?? '-';
    }
}

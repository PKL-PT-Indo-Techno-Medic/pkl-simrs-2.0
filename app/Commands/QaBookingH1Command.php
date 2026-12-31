<?php

namespace App\Commands;

use App\Services\CoreBridgeClient;
use App\Services\PatientSelfService;
use App\Services\PortalCatalogService;
use App\Services\QuotaRollingService;
use App\Services\RegistrationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

class QaBookingH1Command extends BaseCommand
{
    protected $group       = 'SIMRS';
    protected $name        = 'qa:booking-h1';
    protected $description = 'Validasi otomatis auto-kuota H-0/H-1, booking online Dimas Pratama (pra-registrasi), blokir H-2/H-3, dan gerbang APM';

    public function run(array $params)
    {
        $db      = Database::connect();
        $tz      = new DateTimeZone('Asia/Jakarta');
        $now     = new DateTimeImmutable('now', $tz);
        $qSvc    = new QuotaRollingService();
        $pSvc    = new PatientSelfService();
        $regSvc  = new RegistrationService();
        $catSvc  = new PortalCatalogService();
        $bridge  = new CoreBridgeClient();

        $pass   = 0;
        $fail   = 0;
        $assert = static function (string $code, bool $ok, string $msg) use (&$pass, &$fail): void {
            if ($ok) {
                $pass++;
                CLI::write("[PASS] {$code} — {$msg}", 'green');
            } else {
                $fail++;
                CLI::write("[FAIL] {$code} — {$msg}", 'red');
            }
        };

        $today    = $now->format('Y-m-d');
        $tomorrow = $now->modify('+1 day')->format('Y-m-d');
        $h2       = $now->modify('+2 days')->format('Y-m-d');
        $h3       = $now->modify('+3 days')->format('Y-m-d');
        $past     = $now->modify('-1 day')->format('Y-m-d');

        // BH-01: Auto-materialize kuota H-0 & H-1 menghasilkan jadwal aktif berstatus BUKA
        $qSvc->ensureRollingWindow(1);
        $cntH0 = $db->table('kuota_harian')->where('tgl_periksa', $today)->where('status_kuota', 'BUKA')->countAllResults();
        $cntH1 = $db->table('kuota_harian')->where('tgl_periksa', $tomorrow)->where('status_kuota', 'BUKA')->countAllResults();
        $assert('BH-01', $cntH0 > 0 && $cntH1 > 0, "Kuota harian BUKA otomatis tersedia untuk H-0 ({$today}: {$cntH0} sesi) dan H-1 ({$tomorrow}: {$cntH1} sesi).");

        // BH-02: Validasi jendela tanggal menerima H-0 & H-1, menolak H-2, H-3, dan tanggal lampau
        $okH0    = false;
        $okH1    = false;
        $blkH2   = false;
        $blkH3   = false;
        $blkPast = false;
        try { $okH0 = $qSvc->assertValidBookingDate($today) === 0; } catch (\Throwable) {}
        try { $okH1 = $qSvc->assertValidBookingDate($tomorrow) === 1; } catch (\Throwable) {}
        try { $qSvc->assertValidBookingDate($h2); } catch (\Throwable) { $blkH2 = true; }
        try { $qSvc->assertValidBookingDate($h3); } catch (\Throwable) { $blkH3 = true; }
        try { $qSvc->assertValidBookingDate($past); } catch (\Throwable) { $blkPast = true; }
        $assert('BH-02', $okH0 && $okH1 && $blkH2 && $blkH3 && $blkPast, 'Aturan window booking: H-0 & H-1 DITERIMA; H-2, H-3, dan tanggal lampau DITOLAK.');

        // BH-03: Akun Dimas Pratama (pra-registrasi, Umum) ditemukan & status BELUM_VERIFIKASI_LOKET
        $dimas = $db->table('pasien')->where('nik', '3402042109970005')->get()->getRowArray();
        $assert('BH-03', $dimas !== null && $pSvc->isVerifiedAtLoket((int) $dimas['id']) === false, 'Data Dimas Pratama (RM-2026-0005) terverifikasi sebagai pasien pra-registrasi BELUM_VERIFIKASI_LOKET.');

        // BH-04: Konfigurasi system_configs + uji booking nyata H-1 Dimas + tolak H-2 + gerbang APM 409 + batal bersih
        $cfgOk    = ($qSvc->getMaxBookingDaysAhead() === 1) && $qSvc->isAllowH0();
        $umumRow  = $db->table('penjamin')->where('kode_penjamin', 'UMUM')->get()->getRowArray();
        $bpjsRow  = $db->table('penjamin')->where('kode_penjamin', 'BPJS')->get()->getRowArray();
        $pasActor = $db->table('users u')->select('u.*, r.kode_role')->join('roles r', 'r.id = u.role_id')->where('r.kode_role', 'PASIEN')->orderBy('u.id', 'ASC')->get()->getRowArray();

        $slotUmumH1 = $umumRow ? $catSvc->getAvailableSlots($tomorrow, (int) $umumRow['id']) : ['slots' => []];
        $pickSlot   = null;
        foreach ($slotUmumH1['slots'] ?? [] as $sl) {
            if (! empty($sl['bisa_daftar'])) {
                $pickSlot = $sl;
                break;
            }
        }

        $bookOk      = false;
        $incOk       = false;
        $blkH2Umum   = false;
        $blkH2Bpjs   = false;
        $apmBlk409   = false;
        $cancelOk    = false;
        $leakZero    = false;
        $kodeBooking = '';

        if ($dimas && $umumRow && $bpjsRow && $pasActor && $pickSlot) {
            $kuotaId    = (int) $pickSlot['kuota_harian_id'];
            $jadwalId   = (int) $pickSlot['jadwal_dokter_id'];
            $beforeUsed = (int) $db->table('kuota_harian')->where('id', $kuotaId)->get()->getRowArray()['kuota_terpakai_non_jkn'];

            // 1. Booking nyata H-1 untuk Dimas (UMUM)
            $resBook = $regSvc->createOnlineBooking([
                'pasien_id'        => (int) $dimas['id'],
                'jadwal_dokter_id' => $jadwalId,
                'penjamin_id'      => (int) $umumRow['id'],
                'tgl_periksa'      => $tomorrow,
                'kanal_daftar'     => 'EPASIEN',
                'jenis_kunjungan'  => 1,
            ], $pasActor, '127.0.0.1');

            $kodeBooking = (string) ($resBook['data']['kode_booking'] ?? '');
            $afterUsed   = (int) $db->table('kuota_harian')->where('id', $kuotaId)->get()->getRowArray()['kuota_terpakai_non_jkn'];
            $bookOk      = ($resBook['success'] ?? false) === true && ($resBook['data']['status_antrean'] ?? '') === 'BOOKED' && $kodeBooking !== '';
            $incOk       = ($afterUsed === $beforeUsed + 1);

            // 2. Uji tolak booking H-2 (UMUM & BPJS wajib HTTP 422)
            $rejUmum = $regSvc->createOnlineBooking([
                'pasien_id'        => (int) $dimas['id'],
                'jadwal_dokter_id' => $jadwalId,
                'penjamin_id'      => (int) $umumRow['id'],
                'tgl_periksa'      => $h2,
                'kanal_daftar'     => 'EPASIEN',
                'jenis_kunjungan'  => 1,
            ], $pasActor, '127.0.0.1');
            $blkH2Umum = ((int) ($rejUmum['http_status'] ?? 0) === 422);

            $rejBpjs = $regSvc->createOnlineBooking([
                'pasien_id'        => (int) $dimas['id'],
                'jadwal_dokter_id' => $jadwalId,
                'penjamin_id'      => (int) $bpjsRow['id'],
                'tgl_periksa'      => $h2,
                'kanal_daftar'     => 'EPASIEN',
                'jenis_kunjungan'  => 1,
            ], $pasActor, '127.0.0.1');
            $blkH2Bpjs = ((int) ($rejBpjs['http_status'] ?? 0) === 422);

            // 3. Uji gerbang APM menolak Dimas dengan 409 VERIFIKASI_LOKET_REQUIRED
            if ($bookOk) {
                $apmRes    = $bridge->forwardApmCheckIn($kodeBooking, []);
                $apmBlk409 = ((int) ($apmRes['http_status'] ?? 0) === 409) && (($apmRes['code'] ?? '') === 'VERIFIKASI_LOKET_REQUIRED');

                // 4. Batalkan booking uji agar kuota & data demo Dimas kembali bersih (+0 leak)
                $cRes = $regSvc->cancelBooking(
                    $kodeBooking,
                    'Pembersihan otomatis QA booking H-1',
                    $pasActor,
                    '127.0.0.1',
                    (string) $dimas['no_rm']
                );
                $cancelOk  = ($cRes['success'] ?? false) === true;
                $finalUsed = (int) $db->table('kuota_harian')->where('id', $kuotaId)->get()->getRowArray()['kuota_terpakai_non_jkn'];
                $leakZero  = ($finalUsed === $beforeUsed);
            }
        }

        $assert(
            'BH-04',
            $cfgOk && $bookOk && $incOk && $blkH2Umum && $blkH2Bpjs && $apmBlk409 && $cancelOk && $leakZero,
            sprintf(
                'Config=1/true(%s), BookingH1=%s(%s), Kuota+1(%s), BlockH2-UMUM=%s, BlockH2-BPJS=%s, APM-409=%s, Cancel=%s, Leak0=%s.',
                $cfgOk ? 'OK' : 'NO',
                $bookOk ? 'OK' : 'NO',
                $kodeBooking ?: '-',
                $incOk ? 'OK' : 'NO',
                $blkH2Umum ? 'OK' : 'NO',
                $blkH2Bpjs ? 'OK' : 'NO',
                $apmBlk409 ? 'OK' : 'NO',
                $cancelOk ? 'OK' : 'NO',
                $leakZero ? 'OK' : 'NO'
            )
        );

        // BH-05: Katalog PortalCatalogService menampilkan slot H-1 24 jam penuh (tidak terkena cut-off H-0) & menolak H-2
        $catH0Umum = $umumRow ? $catSvc->getAvailableSlots($today, (int) $umumRow['id']) : [];
        $catH1Umum = $umumRow ? $catSvc->getAvailableSlots($tomorrow, (int) $umumRow['id']) : [];
        $catH1Bpjs = $bpjsRow ? $catSvc->getAvailableSlots($tomorrow, (int) $bpjsRow['id']) : [];
        $catH2Bpjs = $bpjsRow ? $catSvc->getAvailableSlots($h2, (int) $bpjsRow['id']) : [];

        $h1UmumOpen = count(array_filter($catH1Umum['slots'] ?? [], static fn($s) => ! empty($s['bisa_daftar']))) > 0;
        $h1BpjsOpen = count(array_filter($catH1Bpjs['slots'] ?? [], static fn($s) => ! empty($s['bisa_daftar']))) > 0;
        $h1NoCutoff = count(array_filter($catH1Umum['slots'] ?? [], static fn($s) => ! empty($s['is_cutoff_h0']))) === 0;
        $h2Blocked  = (($catH2Bpjs['window_valid'] ?? true) === false);

        $assert(
            'BH-05',
            ($catH0Umum['window_valid'] ?? false) && $h1UmumOpen && $h1BpjsOpen && $h1NoCutoff && $h2Blocked,
            sprintf(
                'Katalog Portal: H-0 valid (%d sesi), H-1 Umum bisa daftar=%s, H-1 BPJS bisa daftar=%s, H-1 bebas cut-off H-0=%s, H-2 BPJS ditolak=%s.',
                count($catH0Umum['slots'] ?? []),
                $h1UmumOpen ? 'OK' : 'NO',
                $h1BpjsOpen ? 'OK' : 'NO',
                $h1NoCutoff ? 'OK' : 'NO',
                $h2Blocked ? 'OK' : 'NO'
            )
        );

        CLI::write("=== HASIL QA BOOKING H-1: {$pass} PASS | {$fail} FAIL ===", $fail === 0 ? 'green' : 'red');

        return $fail === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}

<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// =========================================================================
// RUTE WEB UI, MASTER DATA, E-PASIEN, APM, LOKET, DISPLAY TV & LAPORAN (DEV 2)
// Dilindungi global default-deny & isolasi role oleh StrictSessionFilter
// =========================================================================

// === GERBANG UTAMA & AUTH (PUBLIK) ===
$routes->get('/', 'AuthController::login');
$routes->get('login', 'AuthController::login');
$routes->post('login', 'AuthController::attemptLogin');
$routes->get('auth/tab-reset', 'AuthController::tabReset');
$routes->match(['get', 'post'], 'logout', 'AuthController::logout');
$routes->get('api/session/status', 'AuthController::sessionStatus');

// Publik: Aktivasi Pasien Lama, Pra-Registrasi Pasien Baru & OTP Lupa Sandi Mandiri (rate limit 5/menit/IP)
$routes->get('daftar-pasien', 'PublicPatientRegisterController::index');
$routes->post('api/public/pasien/aktivasi', 'PublicPatientRegisterController::activate');
$routes->post('api/public/pasien/pra-registrasi', 'PublicPatientRegisterController::preRegister');
$routes->get('lupa-password', 'PublicPatientRegisterController::forgotForm');
$routes->post('api/public/pasien/lupa-password/request', 'PublicPatientRegisterController::requestOtp');
$routes->post('api/public/pasien/lupa-password/confirm', 'PublicPatientRegisterController::confirmOtp');

// Semua 10 Role: Ganti Password Mandiri / Paksa Ganti Pasca-Reset
$routes->get('akun/ganti-password', 'AccountPasswordController::index');
$routes->post('api/akun/ganti-password', 'AccountPasswordController::update');

// === ROLE ADMIN (EKSKLUSIF) ===
$routes->group('admin', static function (RouteCollection $routes) {
    $routes->get('dashboard', 'DashboardController::index');
    $routes->get('master/poliklinik', 'Admin\MasterPageController::poliklinik');
    $routes->get('master/dokter', 'Admin\MasterPageController::dokter');
    $routes->get('master/penjamin', 'Admin\MasterPageController::penjamin');
    $routes->get('master/loket', 'Admin\MasterPageController::loket');
    $routes->get('jadwal-dokter', 'Admin\MasterPageController::jadwalDokter');
    $routes->get('kuota-harian', 'Admin\MasterPageController::kuotaHarian');
    $routes->get('configs', 'Admin\MasterPageController::configs');
    $routes->get('users', 'Admin\MasterPageController::users');
    $routes->get('pasien', 'Admin\AdminPatientController::index');
    $routes->get('user-klinis-mapping', 'Admin\MasterPageController::userKlinisMapping');
    $routes->get('monitoring', 'Admin\MonitoringController::index');
    $routes->get('klinis-sla', 'Admin\ClinicalOpsController::klinisSla');
    $routes->get('kartu-stok', 'Admin\ClinicalOpsController::kartuStok');
    $routes->get('billing-staging', 'Admin\ClinicalOpsController::billingStaging');
    $routes->get('bridging-outbox', 'Admin\ClinicalOpsController::bridgingOutbox');
});

// Riwayat & Laporan Terfilter (EKSKLUSIF ADMIN)
$routes->get('laporan', 'LaporanController::index');
$routes->group('api/laporan', static function (RouteCollection $routes) {
    $routes->get('kunjungan', 'Api\LaporanApiController::kunjungan');
    $routes->get('task-compliance', 'Api\LaporanApiController::taskCompliance');
    $routes->get('rekap', 'Api\LaporanApiController::rekap');
    $routes->get('export', 'Api\LaporanApiController::export');
});

// REST API Admin Web (EKSKLUSIF ADMIN)
$routes->group('api/admin', static function (RouteCollection $routes) {
    // Poliklinik
    $routes->get('poliklinik', 'Api\Admin\PoliklinikController::index');
    $routes->get('poliklinik/(:num)', 'Api\Admin\PoliklinikController::show/$1');
    $routes->post('poliklinik', 'Api\Admin\PoliklinikController::create');
    $routes->put('poliklinik/(:num)', 'Api\Admin\PoliklinikController::update/$1');
    $routes->patch('poliklinik/(:num)/status', 'Api\Admin\PoliklinikController::toggleStatus/$1');

    // Dokter
    $routes->get('dokter', 'Api\Admin\DokterController::index');
    $routes->get('dokter/(:num)', 'Api\Admin\DokterController::show/$1');
    $routes->post('dokter', 'Api\Admin\DokterController::create');
    $routes->put('dokter/(:num)', 'Api\Admin\DokterController::update/$1');
    $routes->patch('dokter/(:num)/status', 'Api\Admin\DokterController::toggleStatus/$1');

    // Penjamin
    $routes->get('penjamin', 'Api\Admin\PenjaminController::index');
    $routes->get('penjamin/(:num)', 'Api\Admin\PenjaminController::show/$1');
    $routes->post('penjamin', 'Api\Admin\PenjaminController::create');
    $routes->put('penjamin/(:num)', 'Api\Admin\PenjaminController::update/$1');
    $routes->patch('penjamin/(:num)/status', 'Api\Admin\PenjaminController::toggleStatus/$1');

    // Loket Admisi
    $routes->get('loket', 'Api\Admin\LoketAdmisiController::index');
    $routes->get('loket/(:num)', 'Api\Admin\LoketAdmisiController::show/$1');
    $routes->post('loket', 'Api\Admin\LoketAdmisiController::create');
    $routes->put('loket/(:num)', 'Api\Admin\LoketAdmisiController::update/$1');
    $routes->patch('loket/(:num)/status', 'Api\Admin\LoketAdmisiController::toggleStatus/$1');

    // System Configs
    $routes->get('configs', 'Api\Admin\SystemConfigController::index');
    $routes->post('configs', 'Api\Admin\SystemConfigController::create');
    $routes->put('configs/batch', 'Api\Admin\SystemConfigController::batchUpdate');
    $routes->put('configs/(:num)', 'Api\Admin\SystemConfigController::update/$1');

    // Roles & Users
    $routes->get('roles', 'Api\Admin\UserController::roles');
    $routes->get('users', 'Api\Admin\UserController::index');
    $routes->post('users', 'Api\Admin\UserController::create');
    $routes->put('users/(:num)', 'Api\Admin\UserController::update/$1');
    $routes->patch('users/(:num)/status', 'Api\Admin\UserController::toggleStatus/$1');
    $routes->patch('users/(:num)/password', 'Api\Admin\UserController::resetPassword/$1');
    $routes->post('users/(:num)/reset-password', 'Api\Admin\UserController::resetPassword/$1');

    // Manajemen Data Pasien Admin (ZERO DELETE - PMK 24/2022)
    $routes->get('pasien', 'Api\Admin\AdminPatientApiController::index');
    $routes->patch('pasien/(:num)', 'Api\Admin\AdminPatientApiController::update/$1');
    $routes->post('pasien/(:num)/arsip', 'Api\Admin\AdminPatientApiController::toggleArchive/$1');
    $routes->post('pasien/merge', 'Api\Admin\AdminPatientApiController::merge');
    $routes->post('pasien/(:num)/reset-password', 'Api\Admin\AdminPatientApiController::resetPortalPassword/$1');

    // Mapping Akun Nakes Klinis (user_klinis_mapping)
    $routes->get('user-klinis-mapping', 'Api\Admin\UserKlinisMappingController::index');
    $routes->post('user-klinis-mapping', 'Api\Admin\UserKlinisMappingController::create');
    $routes->put('user-klinis-mapping/(:num)', 'Api\Admin\UserKlinisMappingController::update/$1');
    $routes->patch('user-klinis-mapping/(:num)/status', 'Api\Admin\UserKlinisMappingController::toggleStatus/$1');

    // S5 Admin Klinis: SLA 4 Segmen, Kartu Stok, Billing Staging & Bridging Outbox
    $routes->get('klinis-sla', 'Api\Admin\ClinicalOpsApiController::sla');
    $routes->get('kartu-stok', 'Api\Admin\ClinicalOpsApiController::kartuStok');
    $routes->get('kartu-stok/export', 'Api\Admin\ClinicalOpsApiController::exportKartuStokCsv');
    $routes->get('billing-staging', 'Api\Admin\ClinicalOpsApiController::billingStaging');
    $routes->get('bridging-outbox', 'Api\Admin\ClinicalOpsApiController::outbox');
    $routes->post('bridging-outbox/(:num)/retrigger', 'Api\Admin\ClinicalOpsApiController::retriggerOutbox/$1');

    // Jadwal Dokter
    $routes->get('jadwal-dokter', 'Api\Admin\JadwalDokterController::index');
    $routes->post('jadwal-dokter', 'Api\Admin\JadwalDokterController::create');
    $routes->put('jadwal-dokter/(:num)', 'Api\Admin\JadwalDokterController::update/$1');
    $routes->patch('jadwal-dokter/(:num)/status', 'Api\Admin\JadwalDokterController::toggleStatus/$1');

    // Kuota Harian Generator & Kontrol Slot
    $routes->get('kuota-harian', 'Api\Admin\KuotaHarianController::index');
    $routes->post('kuota-harian/generate', 'Api\Admin\KuotaHarianController::generate');
    $routes->patch('kuota-harian/(:num)/slot', 'Api\Admin\KuotaHarianController::updateSlot/$1');

    // Monitoring Admin: AUDIT_LOGS & BRIDGING_LOGS + Retry
    $routes->get('monitoring/audit-logs', 'Api\Admin\MonitoringApiController::auditLogs');
    $routes->get('monitoring/bridging-logs', 'Api\Admin\MonitoringApiController::bridgingLogs');
    $routes->post('monitoring/bridging-logs/(:num)/retry', 'Api\Admin\MonitoringApiController::retryBridging/$1');
});

// === ROLE ADMISI (EKSKLUSIF) ===
$routes->get('admisi', 'LoketPageController::admisi');
$routes->group('api/loket', static function (RouteCollection $routes) {
    $routes->get('antrean', 'Api\AntreanLoketController::index');
    $routes->post('panggil', 'Api\AntreanLoketController::panggil');
    $routes->patch('(:num)/panggil-ulang', 'Api\AntreanLoketController::panggilUlang/$1');
    $routes->patch('(:num)/lewat', 'Api\AntreanLoketController::lewat/$1');
    $routes->patch('(:num)/selesai', 'Api\AntreanLoketController::selesai/$1');
    $routes->post('eskalasi-registrasi', 'Api\AntreanLoketController::eskalasiRegistrasi');
    $routes->post('skrining-visual', 'Api\VisualScreeningApiController::save');
    $routes->get('skrining-visual/(:num)', 'Api\VisualScreeningApiController::show/$1');
    $routes->get('indikasi/(:num)', 'Api\TtvHistoryApiController::getAdmisiIndikasi/$1');
    $routes->post('indikasi', 'Api\TtvHistoryApiController::saveAdmisiIndikasi');
    $routes->get('pasien/pra-registrasi', 'Api\AntreanLoketController::listPreRegistered');
    $routes->post('pasien/(:num)/verifikasi', 'Api\AntreanLoketController::verifyPreRegistered/$1');
    $routes->post('pasien/(:num)/reset-password', 'Api\AntreanLoketController::resetPatientPassword/$1');
});
$routes->get('api/admisi/tppri', 'Api\TppriApiController::index');
$routes->patch('api/admisi/tppri/(:num)', 'Api\TppriApiController::updateStatus/$1');

// Manajemen Pasien (EKSKLUSIF ADMISI)
$routes->get('pasien', 'PasienPageController::index');
$routes->group('api/pasien', static function (RouteCollection $routes) {
    $routes->get('/', 'Api\PasienController::index');
    $routes->get('search', 'Api\PasienController::search');
    $routes->get('next-no-rm', 'Api\PasienController::nextNoRm');
    $routes->get('(:num)', 'Api\PasienController::show/$1');
    $routes->post('/', 'Api\PasienController::create');
    $routes->put('(:num)', 'Api\PasienController::update/$1');
    $routes->patch('(:num)/status', 'Api\PasienController::toggleStatus/$1');
});

// === ROLE APM_KIOSK (EKSKLUSIF) ===
$routes->get('apm', 'ApmController::index');
$routes->group('api/apm', static function (RouteCollection $routes) {
    $routes->post('lookup', 'Api\ApmApiController::lookup');
    $routes->post('checkin', 'Api\ApmApiController::checkin');
    $routes->post('skrining-visual', 'Api\VisualScreeningApiController::save');
});
$routes->get('antrean-tiket', 'LoketPageController::tiket');
$routes->post('api/loket/tiket', 'Api\AntreanLoketController::ambilTiket');

// === ROLE PASIEN (EKSKLUSIF) ===
$routes->get('e-pasien/dashboard', 'DashboardController::index');
$routes->get('e-pasien', 'PortalController::index');
$routes->get('e-pasien/status', 'PortalController::status');
$routes->get('api/e-pasien/tiket-aktif', 'Api\EPasienTicketController::activeTicket');
$routes->get('api/e-pasien/skdp', 'Api\EPasienSkdpApiController::index');
$routes->get('api/e-pasien/profil', 'Api\EPasienProfilApiController::show');
$routes->patch('api/e-pasien/profil', 'Api\EPasienProfilApiController::update');
$routes->group('api/portal', static function (RouteCollection $routes) {
    $routes->get('slots', 'Api\PortalApiController::slots');
    $routes->post('booking', 'Api\PortalApiController::booking');
    $routes->get('status', 'Api\PortalApiController::status');
    $routes->post('cancel', 'Api\PortalApiController::cancel');
});

// === MONITOR TV LOBI (ADMISI & APM_KIOSK) ===
$routes->get('display-tv', 'LoketPageController::displayTv');
$routes->get('api/display/status', 'Api\DisplayController::status');
$routes->get('api/display/stream', 'Api\DisplayController::stream');

// === CETAK PERANGKAT EKSTERNAL (ADMIN, ADMISI, APM_KIOSK) ===
$routes->group('cetak', static function (RouteCollection $routes) {
    $routes->get('thermal/(:segment)', 'PrintController::thermal/$1');
    $routes->get('sep/(:segment)', 'PrintController::sep/$1');
});
$routes->get('api/cetak/thermal/(:segment)/escpos', 'PrintController::thermalEscPos/$1');

// === RIWAYAT TTV KRONOLOGIS IMMUTABLE (READ-ONLY PMK 24/2022) ===
$routes->get('riwayat-ttv', 'TtvHistoryController::index');
$routes->group('api/ttv', static function (RouteCollection $routes) {
    $routes->get('riwayat', 'Api\TtvHistoryApiController::index');
    $routes->get('terakhir/(:num)', 'Api\TtvHistoryApiController::latestForPatient/$1');
    $routes->get('copy-text/(:num)', 'Api\TtvHistoryApiController::copyText/$1');
});

// =========================================================================
// TITIK 2 FASE 1: NAVIGASI 5 ROLE KLINIS, MASTER KFT & MASTER TARIF
// =========================================================================
$routes->get('perawat', 'Klinis\NurseStationController::index');
$routes->get('poli/perawat', 'Klinis\NurseStationController::index');
$routes->group('perawat/api', static function (RouteCollection $routes) {
    $routes->get('queue', 'Api\Nurse\NurseStationApiController::queue');
    $routes->get('episodes/(:num)', 'Api\Nurse\NurseStationApiController::detail/$1');
    $routes->post('episodes/(:num)/call', 'Api\Nurse\NurseStationApiController::call/$1');
    $routes->post('episodes/(:num)/rollback', 'Api\Nurse\NurseStationApiController::rollback/$1');
    $routes->post('episodes/(:num)/absent', 'Api\Nurse\NurseStationApiController::markAbsent/$1');
    $routes->post('episodes/(:num)/flag-admisi', 'Api\Nurse\NurseStationApiController::flagAdmisi/$1');
    $routes->post('episodes/(:num)/evaluate-ttv', 'Api\Nurse\NurseStationApiController::evaluateTtv/$1');
    $routes->post('episodes/(:num)/save-lock', 'Api\Nurse\NurseStationApiController::saveAndLock/$1');
    $routes->post('episodes/(:num)/escalate-igd', 'Api\Nurse\NurseStationApiController::escalateIgd/$1');
    $routes->post('episodes/(:num)/addendum', 'Api\Nurse\NurseStationApiController::addendum/$1');
    $routes->get('zat-aktif/search', 'Api\Nurse\NurseStationApiController::searchZatAktif');
});

$routes->get('display-poli', 'Klinis\NurseStationController::displayPoli');
$routes->get('api/display-poli/status', 'Api\Nurse\NurseStationApiController::displayPoliStatus');

$routes->get('dokter', 'Klinis\DoctorWorkspaceController::index');
$routes->get('poli/dokter', 'Klinis\DoctorWorkspaceController::index');
$routes->group('dokter/api', static function (RouteCollection $routes) {
    $routes->get('queue', 'Api\Doctor\DoctorWorkspaceApiController::queue');
    $routes->get('episodes/(:num)', 'Api\Doctor\DoctorWorkspaceApiController::open/$1');
    $routes->post('episodes/(:num)/draft', 'Api\Doctor\DoctorWorkspaceApiController::saveDraft/$1');
    $routes->post('episodes/(:num)/finish', 'Api\Doctor\DoctorWorkspaceApiController::finish/$1');
    $routes->post('episodes/(:num)/sign', 'Api\Doctor\DoctorWorkspaceApiController::signRme/$1');
    $routes->post('episodes/(:num)/addendum', 'Api\Doctor\DoctorWorkspaceApiController::addendum/$1');
    $routes->post('episodes/(:num)/cdss', 'Api\Doctor\DoctorWorkspaceApiController::evaluateCdss/$1');
    $routes->post('episodes/(:num)/resep', 'Api\Doctor\DoctorWorkspaceApiController::sendPrescription/$1');
    $routes->post('resep/(:num)/cancel', 'Api\Doctor\DoctorWorkspaceApiController::cancelPrescription/$1');
    $routes->get('icd10/search', 'Api\Doctor\DoctorWorkspaceApiController::searchIcd10');
    $routes->get('tarif/search', 'Api\Doctor\DoctorWorkspaceApiController::searchTarif');
    $routes->get('obat/search', 'Api\Doctor\DoctorWorkspaceApiController::searchObat');
    // Ekstensi Non-Linier: Template SOAP, Penunjang, Konsul Internal, SPRI & SKDP
    $routes->get('templates', 'Api\Doctor\DoctorWorkspaceApiController::listTemplates');
    $routes->post('templates', 'Api\Doctor\DoctorWorkspaceApiController::saveTemplate');
    $routes->get('penunjang/catalog', 'Api\Doctor\DoctorWorkspaceApiController::listPenunjangCatalog');
    $routes->post('episodes/(:num)/penunjang', 'Api\Doctor\DoctorWorkspaceApiController::createPenunjangOrder/$1');
    $routes->post('episodes/(:num)/konsul', 'Api\Doctor\DoctorWorkspaceApiController::createKonsulInternal/$1');
    $routes->post('konsul/(:num)/answer', 'Api\Doctor\DoctorWorkspaceApiController::answerKonsulInternal/$1');
    $routes->post('episodes/(:num)/spri', 'Api\Doctor\DoctorWorkspaceApiController::issueSpri/$1');
    $routes->post('episodes/(:num)/skdp', 'Api\Doctor\DoctorWorkspaceApiController::issueSkdp/$1');
    $routes->get('meta/polis-dokters', 'Api\Doctor\DoctorWorkspaceApiController::metaPolisDokters');
});

// === ROLE PENUNJANG_MEDIS (LAB, RADIOLOGI & REHAB MEDIK) ===
$routes->get('penunjang', 'Klinis\PenunjangController::index');
$routes->group('penunjang/api', static function (RouteCollection $routes) {
    $routes->get('queue', 'Api\Penunjang\PenunjangApiController::queue');
    $routes->get('orders/(:num)', 'Api\Penunjang\PenunjangApiController::detail/$1');
    $routes->post('orders/(:num)/accept', 'Api\Penunjang\PenunjangApiController::accept/$1');
    $routes->post('orders/(:num)/validate', 'Api\Penunjang\PenunjangApiController::validateOrder/$1');
});

$routes->get('cetak/skdp/(:num)', 'Klinis\PenunjangController::printSkdp/$1');
$routes->get('cetak/spri/(:num)', 'Klinis\PenunjangController::printSpri/$1');

$routes->get('farmasi', 'Klinis\PharmacyController::index');
$routes->group('farmasi/api', static function (RouteCollection $routes) {
    $routes->get('queue', 'Api\Pharmacy\PharmacyApiController::queue');
    $routes->get('resep/(:num)', 'Api\Pharmacy\PharmacyApiController::detail/$1');
    $routes->post('resep/(:num)/review', 'Api\Pharmacy\PharmacyApiController::startReview/$1');
    $routes->post('resep/(:num)/clarify', 'Api\Pharmacy\PharmacyApiController::clarify/$1');
    $routes->post('resep/(:num)/prepare-fefo', 'Api\Pharmacy\PharmacyApiController::prepareFefo/$1');
    $routes->post('resep/(:num)/ready', 'Api\Pharmacy\PharmacyApiController::markReady/$1');
    $routes->post('resep/(:num)/handover', 'Api\Pharmacy\PharmacyApiController::handover/$1');
    $routes->post('resep/(:num)/return', 'Api\Pharmacy\PharmacyApiController::processReturn/$1');
});
$routes->get('cetak/farmasi/etiket/(:num)', 'Klinis\PharmacyController::printEtiket/$1');
$routes->get('cetak/farmasi/salinan-resep/(:num)', 'Klinis\PharmacyController::printSalinanResep/$1');

// === ROLE ADMIN_KFT (EKSKLUSIF) ===
$routes->group('master-klinis/kft', static function (RouteCollection $routes) {
    $routes->get('obat', 'MasterKlinis\KftPageController::obat');
    $routes->get('zat-aktif', 'MasterKlinis\KftPageController::zatAktif');
    $routes->get('aturan-dosis', 'MasterKlinis\KftPageController::aturanDosis');
    $routes->get('interaksi', 'MasterKlinis\KftPageController::interaksi');
    $routes->get('batch', 'MasterKlinis\KftPageController::batch');

    $routes->group('api', static function (RouteCollection $routes) {
        $routes->get('zat-aktif', 'Api\Kft\ZatAktifController::index');
        $routes->post('zat-aktif', 'Api\Kft\ZatAktifController::create');
        $routes->put('zat-aktif/(:num)', 'Api\Kft\ZatAktifController::update/$1');
        $routes->patch('zat-aktif/(:num)/verify', 'Api\Kft\ZatAktifController::verify/$1');

        $routes->get('obat', 'Api\Kft\ObatController::index');
        $routes->post('obat', 'Api\Kft\ObatController::create');
        $routes->put('obat/(:num)', 'Api\Kft\ObatController::update/$1');
        $routes->patch('obat/(:num)/status', 'Api\Kft\ObatController::toggleStatus/$1');
        $routes->get('obat/(:num)/komposisi', 'Api\Kft\ObatController::komposisi/$1');
        $routes->post('obat/(:num)/komposisi', 'Api\Kft\ObatController::saveKomposisi/$1');
        $routes->delete('obat/(:num)/komposisi/(:num)', 'Api\Kft\ObatController::deleteKomposisi/$1/$2');

        $routes->get('aturan-dosis', 'Api\Kft\AturanDosisController::index');
        $routes->post('aturan-dosis', 'Api\Kft\AturanDosisController::create');
        $routes->put('aturan-dosis/(:num)', 'Api\Kft\AturanDosisController::update/$1');
        $routes->patch('aturan-dosis/(:num)/verify', 'Api\Kft\AturanDosisController::verify/$1');

        $routes->get('interaksi', 'Api\Kft\InteraksiObatController::index');
        $routes->post('interaksi', 'Api\Kft\InteraksiObatController::create');
        $routes->put('interaksi/(:num)', 'Api\Kft\InteraksiObatController::update/$1');
        $routes->patch('interaksi/(:num)/verify', 'Api\Kft\InteraksiObatController::verify/$1');

        $routes->get('batch', 'Api\Kft\ObatBatchController::index');
        $routes->post('batch', 'Api\Kft\ObatBatchController::create');
        $routes->put('batch/(:num)', 'Api\Kft\ObatBatchController::update/$1');
    });
});

// === ROLE ADMIN_TARIF (EKSKLUSIF) ===
$routes->group('master-klinis/tarif', static function (RouteCollection $routes) {
    $routes->get('layanan', 'MasterKlinis\TarifPageController::layanan');
    $routes->get('icd10', 'MasterKlinis\TarifPageController::icd10');
    $routes->get('icd9cm', 'MasterKlinis\TarifPageController::icd9cm');
    $routes->get('referensi-ttv', 'MasterKlinis\TarifPageController::referensiTtv');

    $routes->group('api', static function (RouteCollection $routes) {
        $routes->get('layanan', 'Api\Tarif\TarifLayananController::index');
        $routes->post('layanan', 'Api\Tarif\TarifLayananController::create');
        $routes->put('layanan/(:num)', 'Api\Tarif\TarifLayananController::update/$1');
        $routes->patch('layanan/(:num)/status', 'Api\Tarif\TarifLayananController::toggleStatus/$1');

        $routes->get('icd10', 'Api\Tarif\Icd10Controller::index');
        $routes->post('icd10', 'Api\Tarif\Icd10Controller::create');
        $routes->put('icd10/(:num)', 'Api\Tarif\Icd10Controller::update/$1');
        $routes->patch('icd10/(:num)/status', 'Api\Tarif\Icd10Controller::toggleStatus/$1');

        $routes->get('icd9cm', 'Api\Tarif\Icd9cmController::index');
        $routes->post('icd9cm', 'Api\Tarif\Icd9cmController::create');
        $routes->put('icd9cm/(:num)', 'Api\Tarif\Icd9cmController::update/$1');
        $routes->patch('icd9cm/(:num)/status', 'Api\Tarif\Icd9cmController::toggleStatus/$1');

        $routes->get('referensi-ttv', 'Api\Tarif\ReferensiTtvController::index');
        $routes->post('referensi-ttv', 'Api\Tarif\ReferensiTtvController::create');
        $routes->put('referensi-ttv/(:num)', 'Api\Tarif\ReferensiTtvController::update/$1');
        $routes->patch('referensi-ttv/(:num)/status', 'Api\Tarif\ReferensiTtvController::toggleStatus/$1');
    });
});

// =========================================================================
// WEB SERVICE RESMI BPJS MOBILE JKN (WS RS ANTROL V2)
// =========================================================================
$routes->group('api/ws-bpjs', static function (RouteCollection $routes) {
    $routes->get('token', 'Api\MjknWebhookController::token');
    $routes->post('antrean', 'Api\MjknWebhookController::ambilAntrean');
    $routes->post('antrean/status', 'Api\MjknWebhookController::sisaAntrean');
    $routes->post('antrean/batal', 'Api\MjknWebhookController::batalAntrean');
    $routes->post('antrean/checkin', 'Api\MjknWebhookController::checkIn');
});

// =========================================================================
// 2. RUTE CORE API ENGINE, AUTH JWT, TRANSAKSI & BRIDGING BPJS (DEV 1)
// =========================================================================
$routes->get('api/health-db', 'Api\HealthController::index');

$routes->group('api/v1', static function ($routes) {
    // --- Langkah 1: Auth JWT, RBAC & Audit Logs ---
    $routes->post('auth/login', 'Api\AuthController::login');
    $routes->get('auth/me', 'Api\AuthController::me', ['filter' => 'jwt']);
    $routes->post('auth/logout', 'Api\AuthController::logout', ['filter' => 'jwt']);
    $routes->get('admin/audit-logs', 'Api\AuthController::recentAuditLogs', [
        'filter' => ['jwt', 'rbac:ADMIN'],
    ]);

    // --- Langkah 2: Engine Reservasi Multi-Channel & Concurrency Kuota ---
    $routes->post('registrations', 'Api\RegistrationController::create', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK,PASIEN'],
    ]);
    $routes->get('registrations', 'Api\RegistrationController::index', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);
    $routes->get('registrations/(:segment)', 'Api\RegistrationController::show/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK,PASIEN'],
    ]);
    $routes->get('registrations/(:segment)/live-status', 'Api\EPasienTicketController::activeTicket/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK,PASIEN'],
    ]);

    // --- Langkah 3: State Machine Check-in, Pembatalan Atomik & Merge Pasien ---
    $routes->post('registrations/(:segment)/checkin', 'Api\RegistrationController::checkIn/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK'],
    ]);
    $routes->post('registrations/(:segment)/cancel', 'Api\RegistrationController::cancel/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,PASIEN'],
    ]);
    $routes->patch('registrations/(:segment)/status', 'Api\RegistrationController::updateStatus/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);
    $routes->post('patients/merge', 'Api\PatientController::merge', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);
    $routes->get('patients/(:num)', 'Api\PatientController::show/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);

    // --- Langkah 4: Bridging BPJS VClaim V2, Antrol Task Sequencer & SATUSEHAT ---
    $routes->get('bridging/vclaim/peserta/(:segment)', 'Api\BridgingController::cekPeserta/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK'],
    ]);
    $routes->post('bridging/vclaim/sep', 'Api\BridgingController::insertSep', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK'],
    ]);
    $routes->post('bridging/vclaim/sep/(:segment)/cancel', 'Api\BridgingController::cancelSep/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);
    $routes->post('bridging/antrol/task', 'Api\BridgingController::pushTask', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK'],
    ]);
    $routes->get('bridging/antrol/task/(:segment)', 'Api\BridgingController::taskTimeline/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);
    $routes->post('bridging/satusehat/patients/(:num)/sync', 'Api\BridgingController::syncSatuSehatPatient/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);

    // --- Langkah 5: Monitoring Bridging Error Logs & Manual/Batch Auto-Retry ---
    $routes->get('admin/bridging-logs', 'Api\BridgingAdminController::index', [
        'filter' => ['jwt', 'rbac:ADMIN'],
    ]);
    $routes->post('admin/bridging-logs/(:num)/retry', 'Api\BridgingAdminController::retrySingle/$1', [
        'filter' => ['jwt', 'rbac:ADMIN'],
    ]);
    $routes->post('admin/bridging/retry-batch', 'Api\BridgingAdminController::retryBatch', [
        'filter' => ['jwt', 'rbac:ADMIN'],
    ]);
});

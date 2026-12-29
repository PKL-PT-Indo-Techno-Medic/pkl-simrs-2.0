<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Read-Only Model untuk Dashboard SLA 4 Segmen, Kartu Stok, Billing Preview, & Bridging Outbox (S5).
 */
class ClinicalAnalyticsReadModel
{
    use ServerSideTableTrait;

    private \CodeIgniter\Database\BaseConnection $db;
    private DateTimeZone $tz;

    public function __construct()
    {
        $this->db = Database::connect();
        $this->tz = new DateTimeZone('Asia/Jakarta');
    }

    /**
     * FR-MON-01: 4 Segmen SLA + Klarifikasi tertunda + Pending Sign < 24 jam + Status Outbox.
     *
     * @return array<string, mixed>
     */
    public function getSlaDashboard(): array
    {
        $today = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d');

        $episodes = $this->db->table('episode_poli ep')
            ->select(
                'ep.episode_id, ep.status_episode, ep.created_at, ep.waktu_panggil_terakhir, ep.waktu_selesai_poli, '
                . 'r.kode_booking, r.waktu_checkin, ps.no_rm, ps.nama_lengkap, pl.nama_poli, d.nama_dokter, '
                . 'pd.status_sign, pd.is_locked AS rme_locked'
            )
            ->join('registrasi_antrean r', 'r.id = ep.kunjungan_id', 'inner')
            ->join('kuota_harian k', 'k.id = r.kuota_harian_id', 'inner')
            ->join('pasien ps', 'ps.id = r.pasien_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep.poli_id', 'inner')
            ->join('dokter d', 'd.id = ep.dokter_id', 'inner')
            ->join('pemeriksaan_dokter pd', 'pd.episode_id = ep.episode_id', 'left')
            ->where('k.tgl_periksa', $today)
            ->get()
            ->getResultArray();

        $nowTs   = (new DateTimeImmutable('now', $this->tz))->getTimestamp();
        $parseTs = function (mixed $val): ?int {
            $str = trim((string) ($val ?? ''));
            if ($str === '') {
                return null;
            }
            try {
                return (new DateTimeImmutable($str, $this->tz))->getTimestamp();
            } catch (\Throwable) {
                $ts = strtotime($str);

                return $ts === false ? null : $ts;
            }
        };

        $tTungguPoli = [];
        $tLayanPoli  = [];
        $pendingSign = [];

        foreach ($episodes as $ep) {
            $checkin = $parseTs($ep['waktu_checkin'] ?? null);
            $panggil = $parseTs($ep['waktu_panggil_terakhir'] ?? null);
            $selesai = $parseTs($ep['waktu_selesai_poli'] ?? null);

            if ($checkin && $panggil && $panggil >= $checkin) {
                $tTungguPoli[] = round(($panggil - $checkin) / 60, 1);
            }
            if ($panggil && $selesai && $selesai >= $panggil) {
                $tLayanPoli[] = round(($selesai - $panggil) / 60, 1);
            }

            $locked = in_array(strtolower(trim((string) ($ep['rme_locked'] ?? ''))), ['t', 'true', '1'], true);
            if ($ep['status_episode'] === 'SELESAI_PERIKSA' && ! $locked) {
                $jamLewat = $selesai ? round(($nowTs - $selesai) / 3600, 1) : 0;
                $pendingSign[] = [
                    'kode_booking'  => $ep['kode_booking'],
                    'nama_lengkap'  => $ep['nama_lengkap'],
                    'nama_poli'     => $ep['nama_poli'],
                    'nama_dokter'   => $ep['nama_dokter'],
                    'jam_berlalu'   => $jamLewat,
                    'mendekati_24j' => $jamLewat >= 18,
                ];
            }
        }

        $disps = $this->db->table('farmasi_dispensing fd')
            ->select('fd.waktu_mulai_telaah, fd.obat_siap_at, fd.diserahkan_at, ro.created_at AS order_at')
            ->join('resep_order ro', 'ro.resep_id = fd.resep_id', 'inner')
            ->get()
            ->getResultArray();

        $tSiapObat  = [];
        $tTungguObat = [];
        foreach ($disps as $dp) {
            $tOrder = $parseTs($dp['order_at'] ?? null);
            $tSiap  = $parseTs($dp['obat_siap_at'] ?? null);
            $tSerah = $parseTs($dp['diserahkan_at'] ?? null);

            if ($tOrder && $tSiap && $tSiap >= $tOrder) {
                $tSiapObat[] = round(($tSiap - $tOrder) / 60, 1);
            }
            if ($tSiap && $tSerah && $tSerah >= $tSiap) {
                $tTungguObat[] = round(($tSerah - $tSiap) / 60, 1);
            }
        }

        $klarifikasi = $this->db->table('resep_order ro')
            ->select('ro.resep_id, ro.no_resep, ro.versi_ke, rk.kategori, rk.pesan, rk.created_at, pl.nama_poli, d.nama_dokter')
            ->join('resep_klarifikasi rk', 'rk.resep_id = ro.resep_id', 'inner')
            ->join('episode_poli ep', 'ep.episode_id = ro.episode_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep.poli_id', 'inner')
            ->join('dokter d', 'd.id = ro.dokter_id', 'inner')
            ->where('ro.status_order', 'KLARIFIKASI')
            ->where('rk.status_tindak_lanjut', 'OPEN')
            ->orderBy('rk.klarifikasi_id', 'DESC')
            ->get()
            ->getResultArray();

        $outboxCounts = [];
        foreach (['PENDING', 'BLOCKED_DEPENDENCY', 'SENT', 'FAILED', 'DEAD_LETTER'] as $st) {
            $outboxCounts[$st] = $this->db->table('bridging_outbox')->where('status', $st)->countAllResults();
        }

        $eskalasiIgd = $this->db->table('episode_poli ep')
            ->select('ep.episode_id, r.kode_booking, ps.no_rm, ps.nama_lengkap, pl.nama_poli, ep.alasan_eskalasi_igd, ep.waktu_eskalasi_igd')
            ->join('registrasi_antrean r', 'r.id = ep.kunjungan_id', 'inner')
            ->join('pasien ps', 'ps.id = r.pasien_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep.poli_id', 'inner')
            ->where('ep.status_episode', 'ESKALASI_IGD')
            ->orderBy('ep.waktu_eskalasi_igd', 'DESC')
            ->limit(20)
            ->get()
            ->getResultArray();

        $avg = static fn (array $arr): float => $arr === [] ? 0.0 : round(array_sum($arr) / count($arr), 1);

        return [
            'today' => $today,
            'sla_segments' => [
                'T_tunggu_poli'       => ['avg_mnt' => $avg($tTungguPoli), 'target_mnt' => 30, 'count' => count($tTungguPoli)],
                'T_layan_poli'        => ['avg_mnt' => $avg($tLayanPoli), 'target_mnt' => 15, 'count' => count($tLayanPoli)],
                'T_siap_obat'         => ['avg_mnt' => $avg($tSiapObat), 'target_mnt' => 30, 'count' => count($tSiapObat)],
                'T_tunggu_ambil_obat' => ['avg_mnt' => $avg($tTungguObat), 'target_mnt' => 15, 'count' => count($tTungguObat)],
            ],
            'klarifikasi_tertunda' => $klarifikasi,
            'pending_sign_rme'     => $pendingSign,
            'eskalasi_igd'         => $eskalasiIgd,
            'outbox_summary'       => $outboxCounts,
        ];
    }

    /**
     * Kartu Stok (mutasi_stok) ber-pagination + Rekonsiliasi obat_stok_batch.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function getKartuStokList(array $params): array
    {
        $builder = $this->db->table('mutasi_stok ms')
            ->select('ms.*, mo.kode_kfa, mo.nama_dagang, mo.satuan, osb.no_batch, osb.tgl_kadaluarsa, u.nama_lengkap AS actor_nama')
            ->join('master_obat mo', 'mo.obat_id = ms.obat_id', 'inner')
            ->join('obat_stok_batch osb', 'osb.batch_id = ms.batch_id', 'inner')
            ->join('users u', 'u.id = ms.actor_id', 'left');

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['mo.nama_dagang', 'mo.kode_kfa', 'osb.no_batch', 'ms.ref_type'],
            [
                'mutasi_id'    => 'ms.mutasi_id',
                'created_at'   => 'ms.created_at',
                'jenis_mutasi' => 'ms.jenis_mutasi',
            ],
            [
                'depo_id'      => ['column' => 'ms.depo_id', 'type' => 'int'],
                'obat_id'      => ['column' => 'ms.obat_id', 'type' => 'int'],
                'jenis_mutasi' => ['column' => 'ms.jenis_mutasi', 'type' => 'string'],
            ],
            'mutasi_id',
            'desc',
            'ms.created_at'
        );

        $reconcile = $this->db->table('obat_stok_batch osb')
            ->select('osb.batch_id, osb.no_batch, osb.depo_id, mo.nama_dagang, osb.stok_fisik, osb.stok_terkunci, (osb.stok_fisik - osb.stok_terkunci) AS tersedia', false)
            ->join('master_obat mo', 'mo.obat_id = osb.obat_id', 'inner')
            ->orderBy('mo.nama_dagang', 'ASC')
            ->orderBy('osb.tgl_kadaluarsa', 'ASC')
            ->limit(50)
            ->get()
            ->getResultArray();

        $res['reconcile'] = $reconcile;

        return $res;
    }

    /**
     * Preview Tagihan Staging (billing_charges_draft).
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function getBillingStagingList(array $params): array
    {
        $builder = $this->db->table('billing_charges_draft bcd')
            ->select('bcd.*, r.kode_booking, r.no_rawat, ps.no_rm, ps.nama_lengkap, pl.nama_poli')
            ->join('registrasi_antrean r', 'r.id = bcd.kunjungan_id', 'inner')
            ->join('pasien ps', 'ps.id = r.pasien_id', 'inner')
            ->join('episode_poli ep', 'ep.episode_id = bcd.episode_id', 'inner')
            ->join('poliklinik pl', 'pl.id = ep.poli_id', 'inner');

        return $this->paginateQuery(
            $builder,
            $params,
            ['r.kode_booking', 'r.no_rawat', 'ps.no_rm', 'ps.nama_lengkap', 'bcd.deskripsi'],
            [
                'charge_id'  => 'bcd.charge_id',
                'created_at' => 'bcd.created_at',
                'subtotal'   => 'bcd.subtotal',
                'status'     => 'bcd.status',
            ],
            [
                'sumber_modul'   => ['column' => 'bcd.sumber_modul', 'type' => 'string'],
                'jenis_penjamin' => ['column' => 'bcd.jenis_penjamin', 'type' => 'string'],
                'status'         => ['column' => 'bcd.status', 'type' => 'string'],
            ],
            'charge_id',
            'desc',
            'bcd.created_at'
        );
    }

    /**
     * Monitor bridging_outbox (payload_masked_preview, DEAD_LETTER / BLOCKED_DEPENDENCY).
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function getOutboxList(array $params): array
    {
        $builder = $this->db->table('bridging_outbox')
            ->select('outbox_id, kodebooking, sequence_no, target_sistem, endpoint_action, payload_masked_preview, idempotency_key, status, retry_count, next_retry_at, last_http_code, last_error_masked, created_at, sent_at');

        return $this->paginateQuery(
            $builder,
            $params,
            ['bridging_outbox.kodebooking', 'bridging_outbox.endpoint_action', 'bridging_outbox.last_error_masked'],
            [
                'outbox_id'   => 'bridging_outbox.outbox_id',
                'sequence_no' => 'bridging_outbox.sequence_no',
                'status'      => 'bridging_outbox.status',
                'created_at'  => 'bridging_outbox.created_at',
            ],
            [
                'target_sistem' => ['column' => 'bridging_outbox.target_sistem', 'type' => 'string'],
                'status'        => ['column' => 'bridging_outbox.status', 'type' => 'string'],
            ],
            'outbox_id',
            'desc',
            'bridging_outbox.created_at'
        );
    }
}

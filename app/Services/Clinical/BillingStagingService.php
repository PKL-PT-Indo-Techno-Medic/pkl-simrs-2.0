<?php

namespace App\Services\Clinical;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class BillingStagingService
{
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    public function postCharge(
        int $registrasiId,
        int $episodeId,
        string $sumberModul,
        int $refId,
        ?int $tarifId,
        string $jenisPenjamin,
        string $deskripsi,
        float $qty,
        float $hargaSatuan
    ): int {
        $this->db->table('billing_charges_draft')->insert([
            'registrasi_id'  => $registrasiId,
            'episode_id'     => $episodeId,
            'sumber_modul'   => $sumberModul,
            'ref_id'         => $refId,
            'tarif_id'       => $tarifId,
            'jenis_penjamin' => $jenisPenjamin,
            'deskripsi'      => $deskripsi,
            'qty'            => $qty,
            'harga_satuan'   => $hargaSatuan,
            'status'         => 'DRAFT',
        ]);
        return (int) $this->db->insertID();
    }

    /**
     * Baris kompensasi VOID/kredit negatif untuk retur obat (Append-Only, tanpa DELETE).
     */
    public function postVoidCompensation(int $originalChargeId, float $qtyRetur, string $keterangan): int
    {
        $orig = $this->db->table('billing_charges_draft')->where('charge_id', $originalChargeId)->get()->getRowArray();
        if (! $orig) {
            return 0;
        }
        $this->db->table('billing_charges_draft')->insert([
            'registrasi_id'     => (int) $orig['registrasi_id'],
            'episode_id'        => (int) $orig['episode_id'],
            'sumber_modul'      => $orig['sumber_modul'],
            'ref_id'            => (int) $orig['ref_id'],
            'tarif_id'          => $orig['tarif_id'],
            'jenis_penjamin'    => $orig['jenis_penjamin'],
            'deskripsi'         => 'VOID/RETUR: ' . $orig['deskripsi'] . ' (' . $keterangan . ')',
            'qty'               => -abs($qtyRetur),
            'harga_satuan'      => (float) $orig['harga_satuan'],
            'status'            => 'VOID',
            'void_of_charge_id' => $originalChargeId,
        ]);
        return (int) $this->db->insertID();
    }

    /**
     * Tandai tagihan siap dibayar di kasir jika episode SELESAI_PERIKSA & resep tuntas/tidak ada.
     */
    public function markReadyForCashierIfEligible(int $episodeId): bool
    {
        $ep = $this->db->table('episode_poli')->where('episode_id', $episodeId)->get()->getRowArray();
        if (! $ep || $ep['status_episode'] !== 'SELESAI_PERIKSA') {
            return false;
        }

        $pendingRx = $this->db->query("
            SELECT COUNT(*) AS cnt
            FROM resep_order ro
            LEFT JOIN farmasi_dispensing fd ON fd.resep_id = ro.resep_id
            WHERE ro.episode_id = ?
              AND ro.status_order NOT IN ('DIREVISI','BATAL')
              AND COALESCE(fd.status_dispensing, 'PENDING') NOT IN ('DISERAHKAN','DISERAHKAN_SEBAGIAN','BELI_LUAR','RETUR','BATAL','KEDALUWARSA')
        ", [$episodeId])->getRowArray();

        if ((int) ($pendingRx['cnt'] ?? 0) > 0) {
            return false;
        }

        $this->db->table('billing_charges_draft')
            ->where('episode_id', $episodeId)
            ->where('status', 'DRAFT')
            ->update(['status' => 'READY_FOR_CASHIER']);

        return true;
    }
}

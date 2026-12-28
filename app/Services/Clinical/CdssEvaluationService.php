<?php

namespace App\Services\Clinical;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class CdssEvaluationService
{
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    /**
     * Evaluasi 5 lapis CDSS otoritatif di server.
     * Data master KFT kosong wajib berstatus UNCHECKED_NO_MASTER_DATA ("TIDAK DIPERIKSA").
     */
    public function evaluate(int $episodeId, array $items): array
    {
        $ctx = $this->db->query("
            SELECT r.pasien_id, p.tgl_lahir, a.bb_kg, a.status_hamil, a.status_menyusui
            FROM episode_poli ep
            JOIN registrasi_antrean r ON r.id = ep.registrasi_id
            JOIN pasien p ON p.id = r.pasien_id
            LEFT JOIN asesmen_perawat a ON a.episode_id = ep.episode_id
            WHERE ep.episode_id = ?
        ", [$episodeId])->getRowArray();

        $usiaHari = ! empty($ctx['tgl_lahir'])
            ? max(0, (int) (new \DateTimeImmutable($ctx['tgl_lahir']))->diff(new \DateTimeImmutable('today'))->days)
            : 9125;
        $bbKg = (float) ($ctx['bb_kg'] ?? 60.0);

        $alergiRows = $this->db->table('pasien_alergi')
            ->where('pasien_id', (int) $ctx['pasien_id'])
            ->where('status', 'AKTIF')
            ->get()->getResultArray();

        $alergiZatSet    = [];
        $alergiSilangSet = [];
        foreach ($alergiRows as $al) {
            if (! empty($al['zat_aktif_id'])) {
                $alergiZatSet[(int) $al['zat_aktif_id']] = $al['deskripsi_alergen'];
            }
            if (! empty($al['kelompok_alergi_silang'])) {
                $alergiSilangSet[(string) $al['kelompok_alergi_silang']] = $al['deskripsi_alergen'];
            }
        }

        $findings      = [];
        $hasHardStop   = false;
        $atcSeen       = [];
        $allZatIds     = [];

        foreach ($items as $idx => $item) {
            $obatId = (int) $item['obat_id'];
            $zats = $this->db->query("
                SELECT oz.zat_aktif_id, oz.kadar_per_satuan, z.nama_zat, z.kode_atc,
                       z.kelompok_alergi_silang, z.kategori_hamil, z.kategori_menyusui, z.verified_by_kft
                FROM obat_zat_aktif oz
                JOIN master_zat_aktif z ON z.zat_aktif_id = oz.zat_aktif_id
                WHERE oz.obat_id = ?
            ", [$obatId])->getResultArray();

            if (empty($zats)) {
                $findings[] = [
                    'item_index' => $idx, 'obat_id' => $obatId, 'jenis_peringatan' => 'TIDAK_DIPERIKSA',
                    'status' => 'UNCHECKED_NO_MASTER_DATA', 'tingkat' => 'INFO',
                    'pesan'  => 'TIDAK DIPERIKSA — Obat belum memiliki komposisi zat aktif dari KFT.',
                ];
                continue;
            }

            foreach ($zats as $z) {
                $zid = (int) $z['zat_aktif_id'];
                $allZatIds[$zid] = $z['nama_zat'];

                // 1. Cek Alergi Langsung & Reaksi Silang
                if (isset($alergiZatSet[$zid])) {
                    $hasHardStop = true;
                    $findings[] = [
                        'item_index' => $idx, 'obat_id' => $obatId, 'jenis_peringatan' => 'ALERGI',
                        'status' => 'HARD_STOP', 'tingkat' => 'HARD_STOP',
                        'pesan'  => "ALERGI LANGSUNG: Pasien alergi {$alergiZatSet[$zid]} ({$z['nama_zat']}).",
                    ];
                } elseif (! empty($z['kelompok_alergi_silang']) && isset($alergiSilangSet[$z['kelompok_alergi_silang']])) {
                    $hasHardStop = true;
                    $findings[] = [
                        'item_index' => $idx, 'obat_id' => $obatId, 'jenis_peringatan' => 'ALERGI_SILANG',
                        'status' => 'HARD_STOP', 'tingkat' => 'HARD_STOP',
                        'pesan'  => "REAKSI SILANG ({$z['kelompok_alergi_silang']}): Riwayat alergi {$alergiSilangSet[$z['kelompok_alergi_silang']]} berisiko silang dengan {$z['nama_zat']}.",
                    ];
                }

                // 2. Cek Duplikasi Kelas Terapi (Kode ATC Level 4 = 5 karakter)
                $atcPrefix = substr((string) $z['kode_atc'], 0, 5);
                if (isset($atcSeen[$atcPrefix]) && $atcSeen[$atcPrefix] !== $idx) {
                    $findings[] = [
                        'item_index' => $idx, 'obat_id' => $obatId, 'jenis_peringatan' => 'DUPLIKASI_ATC',
                        'status' => 'WARNING', 'tingkat' => 'WARNING',
                        'pesan'  => "Duplikasi kelas terapi ATC {$atcPrefix} ({$z['nama_zat']}).",
                    ];
                }
                $atcSeen[$atcPrefix] = $idx;

                // 4. Cek Rentang Dosis (Usia & BB) — Fail-Transparent jika master kosong
                $dosisHarian = (float) ($item['dosis_per_pakai_mg'] ?? 0) * (float) ($item['frekuensi_per_hari'] ?? 0);
                $aturan = $this->db->query("
                    SELECT dosis_max_mg_kg_hari, dosis_max_absolut_hari
                    FROM master_aturan_dosis
                    WHERE zat_aktif_id = ? AND verified_by_kft IS NOT NULL
                      AND ? BETWEEN usia_min_hari AND usia_max_hari
                      AND ? BETWEEN bb_min_kg AND bb_max_kg
                    LIMIT 1
                ", [$zid, $usiaHari, $bbKg])->getRowArray();

                if (! $aturan) {
                    $findings[] = [
                        'item_index' => $idx, 'obat_id' => $obatId, 'jenis_peringatan' => 'TIDAK_DIPERIKSA',
                        'status' => 'UNCHECKED_NO_MASTER_DATA', 'tingkat' => 'INFO',
                        'pesan'  => "TIDAK DIPERIKSA — Data Master Aturan Dosis KFT untuk {$z['nama_zat']} belum tersedia.",
                    ];
                } else {
                    $maxByBb  = $aturan['dosis_max_mg_kg_hari'] !== null ? (float) $aturan['dosis_max_mg_kg_hari'] * $bbKg : INF;
                    $maxBatas = min($maxByBb, (float) $aturan['dosis_max_absolut_hari']);
                    if ($dosisHarian > $maxBatas) {
                        $hasHardStop = true;
                        $findings[] = [
                            'item_index' => $idx, 'obat_id' => $obatId, 'jenis_peringatan' => 'DOSIS',
                            'status' => 'HARD_STOP', 'tingkat' => 'HARD_STOP',
                            'pesan'  => "OVERDOSIS: Dosis harian {$z['nama_zat']} ({$dosisHarian} mg) melebihi batas aman ({$maxBatas} mg/hari).",
                        ];
                    }
                }

                // 5. Cek Risiko Hamil / Menyusui
                if (($ctx['status_hamil'] ?? 'TIDAK') === 'YA') {
                    if (empty($z['kategori_hamil'])) {
                        $findings[] = [
                            'item_index' => $idx, 'obat_id' => $obatId, 'jenis_peringatan' => 'TIDAK_DIPERIKSA',
                            'status' => 'UNCHECKED_NO_MASTER_DATA', 'tingkat' => 'INFO',
                            'pesan'  => "TIDAK DIPERIKSA — Data kategori kehamilan {$z['nama_zat']} belum tersedia.",
                        ];
                    } elseif (str_contains((string) $z['kategori_hamil'], 'KONTRAINDIKASI')) {
                        $hasHardStop = true;
                        $findings[] = [
                            'item_index' => $idx, 'obat_id' => $obatId, 'jenis_peringatan' => 'HAMIL_MENYUSUI',
                            'status' => 'HARD_STOP', 'tingkat' => 'HARD_STOP',
                            'pesan'  => "KONTRAINDIKASI HAMIL: {$z['nama_zat']} ({$z['kategori_hamil']}).",
                        ];
                    }
                }
            }
        }

        // 3. Cek Interaksi Obat Antar Pasangan Zat Aktif O(M^2)
        $zIds = array_keys($allZatIds);
        sort($zIds);
        for ($i = 0; $i < count($zIds); $i++) {
            for ($j = $i + 1; $j < count($zIds); $j++) {
                $inter = $this->db->table('master_interaksi_obat')
                    ->where('zat_aktif_a_id', $zIds[$i])
                    ->where('zat_aktif_b_id', $zIds[$j])
                    ->where('verified_by_kft IS NOT NULL', null, false)
                    ->get()->getRowArray();

                if ($inter) {
                    $isMajor = in_array($inter['tingkat_keparahan'], ['MAJOR', 'CONTRAINDICATED'], true);
                    if ($isMajor) {
                        $hasHardStop = true;
                    }
                    $findings[] = [
                        'item_index' => null, 'obat_id' => null, 'jenis_peringatan' => 'INTERAKSI',
                        'status' => $isMajor ? 'HARD_STOP' : 'WARNING', 'tingkat' => $isMajor ? 'HARD_STOP' : 'WARNING',
                        'pesan'  => "INTERAKSI {$inter['tingkat_keparahan']}: {$allZatIds[$zIds[$i]]} + {$allZatIds[$zIds[$j]]} — {$inter['ringkasan_klinis']}",
                    ];
                }
            }
        }

        return [
            'has_hard_stop' => $hasHardStop,
            'has_unchecked' => count(array_filter($findings, fn($f) => $f['status'] === 'UNCHECKED_NO_MASTER_DATA')) > 0,
            'findings'      => $findings,
        ];
    }
}

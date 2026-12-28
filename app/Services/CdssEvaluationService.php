<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Mesin CDSS Server-Side 5 Lapis (FR-RX-02) dengan Aturan Fail-Transparent Mutlak:
 * Bila data master KFT kosong/belum terverifikasi -> "TIDAK DIPERIKSA — Data Master KFT Belum Tersedia".
 */
class CdssEvaluationService
{
    private BaseConnection $db;
    private DateTimeZone $tz;

    public function __construct()
    {
        $this->db = Database::connect();
        $this->tz = new DateTimeZone('Asia/Jakarta');
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array<string, mixed>
     */
    public function evaluate(int $episodeId, array $items): array
    {
        $ep = $this->db->table('episode_poli ep')
            ->select('ep.*, r.pasien_id, ps.tgl_lahir, ps.jenis_kelamin, ap.bb_kg, ap.status_hamil, ap.status_menyusui')
            ->join('registrasi_antrean r', 'r.id = ep.kunjungan_id', 'inner')
            ->join('pasien ps', 'ps.id = r.pasien_id', 'inner')
            ->join('asesmen_perawat ap', 'ap.episode_id = ep.episode_id', 'left')
            ->where('ep.episode_id', $episodeId)
            ->get()
            ->getRowArray();

        if (! $ep) {
            return ['ok' => false, 'alerts' => [], 'unchecked' => [], 'has_hard_stop' => false];
        }

        $now      = new DateTimeImmutable('now', $this->tz);
        $usiaHari = 10950;
        if (! empty($ep['tgl_lahir'])) {
            $usiaHari = max(0, (int) (new DateTimeImmutable((string) $ep['tgl_lahir'], $this->tz))->diff($now)->days);
        }
        $bbKg           = isset($ep['bb_kg']) && $ep['bb_kg'] !== null ? (float) $ep['bb_kg'] : null;
        $isHamil        = strtoupper((string) ($ep['status_hamil'] ?? '')) === 'YA';
        $isMenyusui     = strtoupper((string) ($ep['status_menyusui'] ?? '')) === 'YA';
        $pasienAlergi   = $this->db->table('pasien_alergi')
            ->where('pasien_id', (int) $ep['pasien_id'])
            ->where('status', 'AKTIF')
            ->get()
            ->getResultArray();

        $alerts          = [];
        $unchecked       = [];
        $atcSeen         = [];
        $allZatIds       = [];
        $hasHardStop     = false;

        foreach ($items as $idx => $item) {
            $obatId = (int) ($item['obat_id'] ?? 0);
            if ($obatId <= 0) {
                continue;
            }
            $obat = $this->db->table('master_obat')->where('obat_id', $obatId)->get()->getRowArray();
            $obatNama = $obat['nama_dagang'] ?? "Obat #{$obatId}";

            $zats = $this->db->table('obat_zat_aktif oza')
                ->select('oza.kadar_per_satuan, oza.satuan_kadar, z.*')
                ->join('master_zat_aktif z', 'z.zat_aktif_id = oza.zat_aktif_id', 'inner')
                ->where('oza.obat_id', $obatId)
                ->get()
                ->getResultArray();

            if ($zats === []) {
                $unchecked[] = [
                    'item_index' => $idx,
                    'obat_id'    => $obatId,
                    'obat_nama'  => $obatNama,
                    'jenis'      => 'KOMPOSISI_ZAT_AKTIF',
                    'status'     => 'UNCHECKED_NO_MASTER_DATA',
                    'pesan'      => 'TIDAK DIPERIKSA — Data Master KFT Belum Tersedia (komposisi zat aktif kosong).',
                ];
                continue;
            }

            foreach ($zats as $z) {
                $zatId = (int) $z['zat_aktif_id'];
                $allZatIds[$zatId] = $z['nama_zat'];
                $grupAlergi = strtoupper(trim((string) ($z['kelompok_alergi_silang'] ?? '')));

                // 1. Alergi Langsung & Reaksi Silang
                foreach ($pasienAlergi as $al) {
                    $alZatId = ! empty($al['zat_aktif_id']) ? (int) $al['zat_aktif_id'] : null;
                    $alGrup  = strtoupper(trim((string) ($al['kelompok_alergi_silang'] ?? '')));
                    $matchDirect = $alZatId !== null && $alZatId === $zatId;
                    $matchCross  = $grupAlergi !== '' && $alGrup !== '' && $grupAlergi === $alGrup;

                    if ($matchDirect || $matchCross) {
                        $hasHardStop = true;
                        $alerts[] = [
                            'item_index' => $idx,
                            'obat_id'    => $obatId,
                            'obat_nama'  => $obatNama,
                            'jenis'      => $matchDirect ? 'ALERGI_LANGSUNG' : 'ALERGI_SILANG',
                            'tingkat'    => 'HARD_STOP',
                            'pesan'      => sprintf(
                                'HARD-STOP ALERGI (%s): Pasien alergi %s (%s), berisiko reaksi pada %s (%s).',
                                $matchDirect ? 'Langsung' : 'Reaksi Silang',
                                $al['deskripsi_alergen'],
                                $alGrup ?: '-',
                                $obatNama,
                                $z['nama_zat']
                            ),
                        ];
                    }
                }

                // 2. Duplikasi Kelas Terapi (ATC Level 4/5)
                $atc = strtoupper(trim((string) ($z['kode_atc'] ?? '')));
                if ($atc !== '') {
                    $atcPrefix = substr($atc, 0, 5);
                    if (isset($atcSeen[$atcPrefix]) && $atcSeen[$atcPrefix]['obat_id'] !== $obatId) {
                        $alerts[] = [
                            'item_index' => $idx,
                            'obat_id'    => $obatId,
                            'obat_nama'  => $obatNama,
                            'jenis'      => 'DUPLIKASI_ATC',
                            'tingkat'    => 'WARNING',
                            'pesan'      => "Duplikasi kelas terapi ATC ({$atcPrefix}) dengan {$atcSeen[$atcPrefix]['obat_nama']}.",
                        ];
                    } else {
                        $atcSeen[$atcPrefix] = ['obat_id' => $obatId, 'obat_nama' => $obatNama];
                    }
                }

                // 4. Rentang Dosis (Usia & BB)
                $dosisQuery = $this->db->table('master_aturan_dosis')
                    ->where('zat_aktif_id', $zatId)
                    ->where('verified_by_kft', true)
                    ->where('usia_min_hari <=', $usiaHari)
                    ->where('usia_max_hari >=', $usiaHari);
                if ($bbKg !== null) {
                    $dosisQuery->where('bb_min_kg <=', $bbKg)->where('bb_max_kg >=', $bbKg);
                }
                $aturan = $dosisQuery->get()->getRowArray();

                if (! $aturan) {
                    $unchecked[] = [
                        'item_index' => $idx,
                        'obat_id'    => $obatId,
                        'obat_nama'  => $obatNama,
                        'jenis'      => 'ATURAN_DOSIS',
                        'status'     => 'UNCHECKED_NO_MASTER_DATA',
                        'pesan'      => "TIDAK DIPERIKSA — Data Master KFT Belum Tersedia (aturan dosis {$z['nama_zat']} untuk usia {$usiaHari} hari).",
                    ];
                } else {
                    $dosisPakai = (float) ($item['dosis_per_pakai_mg'] ?? 0);
                    $frek       = max(1, (int) ($item['frekuensi_per_hari'] ?? 1));
                    $dosisHari  = $dosisPakai * $frek;
                    $maxAbs     = (float) $aturan['dosis_max_absolut_hari'];

                    if ($dosisHari > $maxAbs) {
                        $hasHardStop = true;
                        $alerts[] = [
                            'item_index' => $idx,
                            'obat_id'    => $obatId,
                            'obat_nama'  => $obatNama,
                            'jenis'      => 'OVERDOSIS_HARIAN',
                            'tingkat'    => 'HARD_STOP',
                            'pesan'      => "Dosis harian {$z['nama_zat']} ({$dosisHari} mg/hari) melebihi batas maksimal ({$maxAbs} mg/hari).",
                        ];
                    }
                }

                // 5. Peringatan Hamil & Menyusui
                if ($isHamil || $isMenyusui) {
                    $katHamil    = strtoupper(trim((string) ($z['kategori_hamil'] ?? '')));
                    $katMenyusui = strtoupper(trim((string) ($z['kategori_menyusui'] ?? '')));
                    if (($isHamil && $katHamil === '') || ($isMenyusui && $katMenyusui === '')) {
                        $unchecked[] = [
                            'item_index' => $idx,
                            'obat_id'    => $obatId,
                            'obat_nama'  => $obatNama,
                            'jenis'      => 'HAMIL_MENYUSUI',
                            'status'     => 'UNCHECKED_NO_MASTER_DATA',
                            'pesan'      => "TIDAK DIPERIKSA — Data Master KFT Belum Tersedia (kategori hamil/menyusui {$z['nama_zat']}).",
                        ];
                    } else {
                        if ($isHamil && ! in_array($katHamil, ['AMAN', 'BOLEH'], true)) {
                            $isHard = str_contains($katHamil, 'KONTRA') || str_contains($katHamil, 'HINDARI') || $katHamil === 'TIDAK_BOLEH';
                            if ($isHard) {
                                $hasHardStop = true;
                            }
                            $alerts[] = [
                                'item_index' => $idx,
                                'obat_id'    => $obatId,
                                'obat_nama'  => $obatNama,
                                'jenis'      => 'RISIKO_HAMIL',
                                'tingkat'    => $isHard ? 'HARD_STOP' : 'WARNING',
                                'pesan'      => "Peringatan Kehamilan pada {$z['nama_zat']}: {$katHamil}.",
                            ];
                        }
                        if ($isMenyusui && ! in_array($katMenyusui, ['AMAN', 'BOLEH'], true)) {
                            $alerts[] = [
                                'item_index' => $idx,
                                'obat_id'    => $obatId,
                                'obat_nama'  => $obatNama,
                                'jenis'      => 'RISIKO_MENYUSUI',
                                'tingkat'    => 'WARNING',
                                'pesan'      => "Peringatan Laktasi pada {$z['nama_zat']}: {$katMenyusui}.",
                            ];
                        }
                    }
                }
            }
        }

        // 3. Interaksi Obat (pasangan zat aktif)
        $zatList = array_keys($allZatIds);
        sort($zatList);
        if (count($zatList) >= 2) {
            for ($i = 0; $i < count($zatList); $i++) {
                for ($j = $i + 1; $j < count($zatList); $j++) {
                    $inter = $this->db->table('master_interaksi_obat')
                        ->where(['zat_aktif_a_id' => $zatList[$i], 'zat_aktif_b_id' => $zatList[$j], 'verified_by_kft' => true])
                        ->get()
                        ->getRowArray();
                    if ($inter) {
                        $lvl    = strtoupper((string) $inter['tingkat_keparahan']);
                        $isHard = in_array($lvl, ['MAJOR', 'CONTRAINDICATED'], true);
                        if ($isHard) {
                            $hasHardStop = true;
                        }
                        $alerts[] = [
                            'jenis'   => 'INTERAKSI_OBAT',
                            'tingkat' => $isHard ? 'HARD_STOP' : 'WARNING',
                            'pesan'   => "[{$lvl}] {$allZatIds[$zatList[$i]]} + {$allZatIds[$zatList[$j]]}: {$inter['ringkasan_klinis']}",
                        ];
                    }
                }
            }
        }

        return [
            'ok'            => true,
            'has_hard_stop' => $hasHardStop,
            'has_unchecked' => $unchecked !== [],
            'is_clean_safe' => ($alerts === [] && $unchecked === []),
            'alerts'        => $alerts,
            'unchecked'     => $unchecked,
        ];
    }
}

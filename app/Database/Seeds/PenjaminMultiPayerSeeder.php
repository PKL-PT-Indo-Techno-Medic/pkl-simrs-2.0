<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class PenjaminMultiPayerSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            [
                'kode_penjamin'         => 'BPJS',
                'nama_penjamin'         => 'BPJS Kesehatan (JKN)',
                'tipe_penjamin'         => 'BPJS',
                'batas_hari_daftar'     => 30,
                'wajib_bridging_vclaim' => true,
            ],
            [
                'kode_penjamin'         => 'UMUM',
                'nama_penjamin'         => 'Umum / Mandiri (Pribadi)',
                'tipe_penjamin'         => 'UMUM',
                'batas_hari_daftar'     => 5,
                'wajib_bridging_vclaim' => false,
            ],
            [
                'kode_penjamin'         => 'ASURANSI',
                'nama_penjamin'         => 'Asuransi Swasta & TPA (AdMedika / Cashless)',
                'tipe_penjamin'         => 'ASURANSI',
                'batas_hari_daftar'     => 5,
                'wajib_bridging_vclaim' => false,
            ],
            [
                'kode_penjamin'         => 'KORPORAT',
                'nama_penjamin'         => 'Jaminan Perusahaan / Instansi (Corporate B2B)',
                'tipe_penjamin'         => 'ASURANSI',
                'batas_hari_daftar'     => 5,
                'wajib_bridging_vclaim' => false,
            ],
            [
                'kode_penjamin'         => 'KECELAKAAN',
                'nama_penjamin'         => 'Asuransi Kecelakaan & Kerja (Jasa Raharja / BPJS TK)',
                'tipe_penjamin'         => 'ASURANSI',
                'batas_hari_daftar'     => 5,
                'wajib_bridging_vclaim' => false,
            ],
            [
                'kode_penjamin'         => 'SOSIAL',
                'nama_penjamin'         => 'Jaminan Pemerintah / Sosial (Jamkesda / Dinsos Mr. X)',
                'tipe_penjamin'         => 'UMUM',
                'batas_hari_daftar'     => 5,
                'wajib_bridging_vclaim' => false,
            ],
            [
                'kode_penjamin'         => 'COB',
                'nama_penjamin'         => 'Cobranding / COB (BPJS + Asuransi Swasta)',
                'tipe_penjamin'         => 'BPJS',
                'batas_hari_daftar'     => 30,
                'wajib_bridging_vclaim' => true,
            ],
        ];

        $inserted = 0;
        $updated  = 0;

        foreach ($items as $item) {
            $exists = $this->db->table('penjamin')
                ->where('kode_penjamin', $item['kode_penjamin'])
                ->get()
                ->getRowArray();

            if ($exists) {
                $this->db->table('penjamin')
                    ->where('id', (int) $exists['id'])
                    ->update($item);
                $updated++;
            } else {
                $this->db->table('penjamin')->insert($item);
                $inserted++;
            }
        }

        echo "[OK] PenjaminMultiPayerSeeder selesai: inserted={$inserted}, updated={$updated} (7 kategori penjamin siap di /admisi).\n";
    }
}

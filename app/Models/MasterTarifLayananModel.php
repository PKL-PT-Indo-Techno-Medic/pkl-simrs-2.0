<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class MasterTarifLayananModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'master_tarif_layanan';
    protected $primaryKey    = 'tarif_id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'kode_layanan',
        'nama_layanan',
        'kategori',
        'kode_icd9_ref',
        'jenis_penjamin',
        'kelas_rawat',
        'tarif_jasa_rs',
        'tarif_jasa_medis',
        'tarif_total',
        'berlaku_mulai',
        'berlaku_sampai',
        'is_active',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('master_tarif_layanan')->select('master_tarif_layanan.*');

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['master_tarif_layanan.kode_layanan', 'master_tarif_layanan.nama_layanan', 'master_tarif_layanan.kode_icd9_ref'],
            [
                'tarif_id'       => 'master_tarif_layanan.tarif_id',
                'kode_layanan'   => 'master_tarif_layanan.kode_layanan',
                'nama_layanan'   => 'master_tarif_layanan.nama_layanan',
                'kategori'       => 'master_tarif_layanan.kategori',
                'jenis_penjamin' => 'master_tarif_layanan.jenis_penjamin',
                'tarif_total'    => 'master_tarif_layanan.tarif_total',
                'is_active'      => 'master_tarif_layanan.is_active',
            ],
            [
                'kategori'       => ['column' => 'master_tarif_layanan.kategori', 'type' => 'string'],
                'jenis_penjamin' => ['column' => 'master_tarif_layanan.jenis_penjamin', 'type' => 'string'],
                'status'         => ['column' => 'master_tarif_layanan.is_active', 'type' => 'bool'],
            ],
            'kode_layanan',
            'asc'
        );

        foreach ($res['data'] as &$row) {
            $row['is_active'] = $this->parseFilterBool($row['is_active'] ?? false) ?? false;
        }
        unset($row);

        return $res;
    }
}

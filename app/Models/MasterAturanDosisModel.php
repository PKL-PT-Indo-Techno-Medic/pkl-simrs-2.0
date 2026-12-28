<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class MasterAturanDosisModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'master_aturan_dosis';
    protected $primaryKey    = 'aturan_id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'zat_aktif_id',
        'usia_min_hari',
        'usia_max_hari',
        'bb_min_kg',
        'bb_max_kg',
        'dosis_min_mg_kg_hari',
        'dosis_max_mg_kg_hari',
        'dosis_max_absolut_hari',
        'sumber_referensi',
        'versi',
        'verified_by_kft',
        'updated_at',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('master_aturan_dosis')
            ->select('master_aturan_dosis.*, master_zat_aktif.nama_zat, master_zat_aktif.kode_atc')
            ->join('master_zat_aktif', 'master_zat_aktif.zat_aktif_id = master_aturan_dosis.zat_aktif_id', 'inner');

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['master_zat_aktif.nama_zat', 'master_zat_aktif.kode_atc', 'master_aturan_dosis.sumber_referensi', 'master_aturan_dosis.versi'],
            [
                'aturan_id'              => 'master_aturan_dosis.aturan_id',
                'nama_zat'               => 'master_zat_aktif.nama_zat',
                'usia_min_hari'          => 'master_aturan_dosis.usia_min_hari',
                'dosis_max_absolut_hari' => 'master_aturan_dosis.dosis_max_absolut_hari',
                'verified_by_kft'        => 'master_aturan_dosis.verified_by_kft',
                'updated_at'             => 'master_aturan_dosis.updated_at',
            ],
            [
                'zat_aktif_id'    => ['column' => 'master_aturan_dosis.zat_aktif_id', 'type' => 'int'],
                'verified_by_kft' => ['column' => 'master_aturan_dosis.verified_by_kft', 'type' => 'bool'],
            ],
            'aturan_id',
            'desc'
        );

        foreach ($res['data'] as &$row) {
            $row['verified_by_kft'] = $this->parseFilterBool($row['verified_by_kft'] ?? false) ?? false;
        }
        unset($row);

        return $res;
    }
}

<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class MasterReferensiTtvModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'master_referensi_ttv';
    protected $primaryKey    = 'ref_ttv_id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'parameter',
        'usia_min_hari',
        'usia_max_hari',
        'kritis_rendah',
        'normal_min',
        'normal_max',
        'kritis_tinggi',
        'satuan',
        'status_aktif',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('master_referensi_ttv')->select('master_referensi_ttv.*');

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['master_referensi_ttv.parameter', 'master_referensi_ttv.satuan'],
            [
                'ref_ttv_id'    => 'master_referensi_ttv.ref_ttv_id',
                'parameter'     => 'master_referensi_ttv.parameter',
                'usia_min_hari' => 'master_referensi_ttv.usia_min_hari',
                'status_aktif'  => 'master_referensi_ttv.status_aktif',
            ],
            [
                'parameter' => ['column' => 'master_referensi_ttv.parameter', 'type' => 'string'],
                'status'    => ['column' => 'master_referensi_ttv.status_aktif', 'type' => 'bool'],
            ],
            'parameter',
            'asc'
        );

        foreach ($res['data'] as &$row) {
            $row['status_aktif'] = $this->parseFilterBool($row['status_aktif'] ?? false) ?? false;
        }
        unset($row);

        return $res;
    }
}

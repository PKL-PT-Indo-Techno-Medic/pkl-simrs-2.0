<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class MasterIcd9cmModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'master_icd9cm';
    protected $primaryKey    = 'icd9_id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'kode_icd9',
        'versi_kode',
        'is_im',
        'deskripsi',
        'is_active',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('master_icd9cm')->select('icd9_id, kode_icd9, versi_kode, is_im, deskripsi, is_active');

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['master_icd9cm.kode_icd9', 'master_icd9cm.deskripsi'],
            [
                'icd9_id'    => 'master_icd9cm.icd9_id',
                'kode_icd9'  => 'master_icd9cm.kode_icd9',
                'versi_kode' => 'master_icd9cm.versi_kode',
                'is_im'      => 'master_icd9cm.is_im',
                'is_active'  => 'master_icd9cm.is_active',
            ],
            [
                'versi_kode' => ['column' => 'master_icd9cm.versi_kode', 'type' => 'string'],
                'is_im'      => ['column' => 'master_icd9cm.is_im', 'type' => 'bool'],
                'status'     => ['column' => 'master_icd9cm.is_active', 'type' => 'bool'],
            ],
            'kode_icd9',
            'asc'
        );

        foreach ($res['data'] as &$row) {
            $row['is_im']     = $this->parseFilterBool($row['is_im'] ?? false) ?? false;
            $row['is_active'] = $this->parseFilterBool($row['is_active'] ?? false) ?? false;
        }
        unset($row);

        return $res;
    }
}

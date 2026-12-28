<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class MasterIcd10Model extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'master_icd10';
    protected $primaryKey    = 'icd10_id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'kode_icd10',
        'versi_kode',
        'is_im',
        'nama_en',
        'nama_id',
        'is_active',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('master_icd10')->select('icd10_id, kode_icd10, versi_kode, is_im, nama_en, nama_id, is_active');

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['master_icd10.kode_icd10', 'master_icd10.nama_en', 'master_icd10.nama_id'],
            [
                'icd10_id'   => 'master_icd10.icd10_id',
                'kode_icd10' => 'master_icd10.kode_icd10',
                'versi_kode' => 'master_icd10.versi_kode',
                'is_im'      => 'master_icd10.is_im',
                'is_active'  => 'master_icd10.is_active',
            ],
            [
                'versi_kode' => ['column' => 'master_icd10.versi_kode', 'type' => 'string'],
                'is_im'      => ['column' => 'master_icd10.is_im', 'type' => 'bool'],
                'status'     => ['column' => 'master_icd10.is_active', 'type' => 'bool'],
            ],
            'kode_icd10',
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

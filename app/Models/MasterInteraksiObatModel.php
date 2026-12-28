<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class MasterInteraksiObatModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'master_interaksi_obat';
    protected $primaryKey    = 'interaksi_id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'zat_aktif_a_id',
        'zat_aktif_b_id',
        'tingkat_keparahan',
        'ringkasan_klinis',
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
        $builder = $this->db->table('master_interaksi_obat')
            ->select('master_interaksi_obat.*, za.nama_zat AS nama_zat_a, zb.nama_zat AS nama_zat_b')
            ->join('master_zat_aktif AS za', 'za.zat_aktif_id = master_interaksi_obat.zat_aktif_a_id', 'inner')
            ->join('master_zat_aktif AS zb', 'zb.zat_aktif_id = master_interaksi_obat.zat_aktif_b_id', 'inner');

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['za.nama_zat', 'zb.nama_zat', 'master_interaksi_obat.ringkasan_klinis', 'master_interaksi_obat.sumber_referensi'],
            [
                'interaksi_id'      => 'master_interaksi_obat.interaksi_id',
                'tingkat_keparahan' => 'master_interaksi_obat.tingkat_keparahan',
                'verified_by_kft'   => 'master_interaksi_obat.verified_by_kft',
                'updated_at'        => 'master_interaksi_obat.updated_at',
            ],
            [
                'tingkat_keparahan' => ['column' => 'master_interaksi_obat.tingkat_keparahan', 'type' => 'string'],
                'verified_by_kft'   => ['column' => 'master_interaksi_obat.verified_by_kft', 'type' => 'bool'],
            ],
            'interaksi_id',
            'desc'
        );

        foreach ($res['data'] as &$row) {
            $row['verified_by_kft'] = $this->parseFilterBool($row['verified_by_kft'] ?? false) ?? false;
        }
        unset($row);

        return $res;
    }
}

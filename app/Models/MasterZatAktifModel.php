<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class MasterZatAktifModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'master_zat_aktif';
    protected $primaryKey    = 'zat_aktif_id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'nama_zat',
        'kode_atc',
        'kelompok_alergi_silang',
        'kategori_hamil',
        'kategori_menyusui',
        'verified_by_kft',
        'verified_by_user_id',
        'updated_at',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('master_zat_aktif')
            ->select('master_zat_aktif.*, users.nama_lengkap AS verified_by_nama')
            ->join('users', 'users.id = master_zat_aktif.verified_by_user_id', 'left');

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['master_zat_aktif.nama_zat', 'master_zat_aktif.kode_atc', 'master_zat_aktif.kelompok_alergi_silang'],
            [
                'zat_aktif_id'           => 'master_zat_aktif.zat_aktif_id',
                'nama_zat'               => 'master_zat_aktif.nama_zat',
                'kode_atc'               => 'master_zat_aktif.kode_atc',
                'kelompok_alergi_silang' => 'master_zat_aktif.kelompok_alergi_silang',
                'verified_by_kft'        => 'master_zat_aktif.verified_by_kft',
                'updated_at'             => 'master_zat_aktif.updated_at',
            ],
            [
                'verified_by_kft'        => ['column' => 'master_zat_aktif.verified_by_kft', 'type' => 'bool'],
                'kelompok_alergi_silang' => ['column' => 'master_zat_aktif.kelompok_alergi_silang', 'type' => 'string'],
            ],
            'nama_zat',
            'asc'
        );

        foreach ($res['data'] as &$row) {
            $row['verified_by_kft'] = $this->parseFilterBool($row['verified_by_kft'] ?? false) ?? false;
        }
        unset($row);

        return $res;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAllOptions(): array
    {
        return $this->select('zat_aktif_id, nama_zat, kode_atc, kelompok_alergi_silang')
            ->orderBy('nama_zat', 'ASC')
            ->findAll();
    }
}

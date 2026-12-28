<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class UserKlinisMappingModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'user_klinis_mapping';
    protected $primaryKey    = 'mapping_id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'user_id',
        'poliklinik_id',
        'dokter_id',
        'depo_id',
        'is_active',
        'created_at',
        'updated_at',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('user_klinis_mapping')
            ->select('user_klinis_mapping.*, users.username, users.nama_lengkap, roles.kode_role, poliklinik.nama_poli, dokter.nama_dokter')
            ->join('users', 'users.id = user_klinis_mapping.user_id', 'inner')
            ->join('roles', 'roles.id = users.role_id', 'inner')
            ->join('poliklinik', 'poliklinik.id = user_klinis_mapping.poliklinik_id', 'left')
            ->join('dokter', 'dokter.id = user_klinis_mapping.dokter_id', 'left');

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['users.username', 'users.nama_lengkap', 'roles.kode_role', 'poliklinik.nama_poli', 'dokter.nama_dokter'],
            [
                'mapping_id' => 'user_klinis_mapping.mapping_id',
                'username'   => 'users.username',
                'kode_role'  => 'roles.kode_role',
                'is_active'  => 'user_klinis_mapping.is_active',
            ],
            [
                'kode_role'     => ['column' => 'roles.kode_role', 'type' => 'string'],
                'poliklinik_id' => ['column' => 'user_klinis_mapping.poliklinik_id', 'type' => 'int'],
                'status'        => ['column' => 'user_klinis_mapping.is_active', 'type' => 'bool'],
            ],
            'mapping_id',
            'desc'
        );

        foreach ($res['data'] as &$row) {
            $row['is_active'] = $this->parseFilterBool($row['is_active'] ?? false) ?? false;
        }
        unset($row);

        return $res;
    }

    /**
     * Daftar akun nakes (PERAWAT, DOKTER, APOTEKER) yang tersedia untuk ditautkan.
     *
     * @return list<array<string, mixed>>
     */
    public function getNakesUserOptions(): array
    {
        return $this->db->table('users')
            ->select('users.id, users.username, users.nama_lengkap, roles.kode_role')
            ->join('roles', 'roles.id = users.role_id', 'inner')
            ->whereIn('roles.kode_role', ['PERAWAT', 'DOKTER', 'APOTEKER'])
            ->where('users.status_aktif', true)
            ->orderBy('roles.kode_role', 'ASC')
            ->orderBy('users.nama_lengkap', 'ASC')
            ->get()
            ->getResultArray();
    }
}

<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class MasterObatModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'master_obat';
    protected $primaryKey    = 'obat_id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'kode_kfa',
        'nama_generik',
        'nama_dagang',
        'bentuk_sediaan',
        'kekuatan',
        'satuan',
        'kategori_item',
        'is_fornas',
        'restriksi_fornas',
        'harga_jual',
        'is_active',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('master_obat')->select('master_obat.*');

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['master_obat.kode_kfa', 'master_obat.nama_generik', 'master_obat.nama_dagang', 'master_obat.bentuk_sediaan'],
            [
                'obat_id'       => 'master_obat.obat_id',
                'kode_kfa'      => 'master_obat.kode_kfa',
                'nama_generik'  => 'master_obat.nama_generik',
                'nama_dagang'   => 'master_obat.nama_dagang',
                'kategori_item' => 'master_obat.kategori_item',
                'harga_jual'    => 'master_obat.harga_jual',
                'is_active'     => 'master_obat.is_active',
            ],
            [
                'kategori_item' => ['column' => 'master_obat.kategori_item', 'type' => 'string'],
                'is_fornas'     => ['column' => 'master_obat.is_fornas', 'type' => 'bool'],
                'status'        => ['column' => 'master_obat.is_active', 'type' => 'bool'],
            ],
            'nama_generik',
            'asc'
        );

        foreach ($res['data'] as &$row) {
            $row['is_fornas'] = $this->parseFilterBool($row['is_fornas'] ?? false) ?? false;
            $row['is_active'] = $this->parseFilterBool($row['is_active'] ?? false) ?? false;
        }
        unset($row);

        return $res;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getKomposisi(int $obatId): array
    {
        return $this->db->table('obat_zat_aktif')
            ->select('obat_zat_aktif.*, master_zat_aktif.nama_zat, master_zat_aktif.kode_atc, master_zat_aktif.kelompok_alergi_silang')
            ->join('master_zat_aktif', 'master_zat_aktif.zat_aktif_id = obat_zat_aktif.zat_aktif_id', 'inner')
            ->where('obat_zat_aktif.obat_id', $obatId)
            ->orderBy('master_zat_aktif.nama_zat', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getActiveOptions(): array
    {
        return $this->select('obat_id, kode_kfa, nama_generik, nama_dagang, satuan, kategori_item')
            ->where('is_active', true)
            ->orderBy('nama_dagang', 'ASC')
            ->findAll();
    }
}

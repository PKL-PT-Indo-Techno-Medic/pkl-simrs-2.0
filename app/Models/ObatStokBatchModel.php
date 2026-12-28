<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class ObatStokBatchModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'obat_stok_batch';
    protected $primaryKey    = 'batch_id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'obat_id',
        'depo_id',
        'no_batch',
        'tgl_kadaluarsa',
        'stok_fisik',
        'stok_terkunci',
        'updated_at',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('obat_stok_batch')
            ->select('obat_stok_batch.*, master_obat.kode_kfa, master_obat.nama_dagang, master_obat.nama_generik, master_obat.kategori_item, master_obat.satuan')
            ->join('master_obat', 'master_obat.obat_id = obat_stok_batch.obat_id', 'inner');

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['obat_stok_batch.no_batch', 'master_obat.nama_dagang', 'master_obat.nama_generik', 'master_obat.kode_kfa'],
            [
                'batch_id'       => 'obat_stok_batch.batch_id',
                'tgl_kadaluarsa' => 'obat_stok_batch.tgl_kadaluarsa',
                'stok_fisik'     => 'obat_stok_batch.stok_fisik',
                'stok_terkunci'  => 'obat_stok_batch.stok_terkunci',
                'updated_at'     => 'obat_stok_batch.updated_at',
            ],
            [
                'obat_id'       => ['column' => 'obat_stok_batch.obat_id', 'type' => 'int'],
                'depo_id'       => ['column' => 'obat_stok_batch.depo_id', 'type' => 'int'],
                'kategori_item' => ['column' => 'master_obat.kategori_item', 'type' => 'string'],
            ],
            'tgl_kadaluarsa',
            'asc'
        );

        foreach ($res['data'] as &$row) {
            $row['stok_tersedia'] = max(0, (int) $row['stok_fisik'] - (int) $row['stok_terkunci']);
        }
        unset($row);

        return $res;
    }
}

<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\MasterObatModel;

class ClinicalOpsController extends BaseController
{
    public function klinisSla(): string
    {
        return view('admin/klinis_sla', [
            'title'       => 'Dashboard SLA 4 Segmen & Bottleneck Klinis',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'klinis_sla',
        ]);
    }

    public function kartuStok(): string
    {
        return view('admin/kartu_stok', [
            'title'       => 'Kartu Stok (mutasi_stok) & Rekonsiliasi Batch FEFO',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'kartu_stok',
            'obatList'    => (new MasterObatModel())->getActiveOptions(),
        ]);
    }

    public function billingStaging(): string
    {
        return view('admin/billing_staging', [
            'title'       => 'Preview Tagihan Staging (billing_charges_draft)',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'billing_staging',
        ]);
    }

    public function bridgingOutbox(): string
    {
        return view('admin/bridging_outbox', [
            'title'       => 'Monitor Bridging Outbox Terenkripsi (FIFO)',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'bridging_outbox',
        ]);
    }
}

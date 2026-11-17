<?php

namespace App\Modules\Maintenance\Models;

use Illuminate\Database\Eloquent\Model;

class MaintenanceWorkOrder extends Model
{
    protected $table = 'maintenance_work_orders';
    protected $guarded = ['id'];

    public function asset() {
        return $this->belongsTo(MaintenanceAsset::class, 'asset_id');
    }
}

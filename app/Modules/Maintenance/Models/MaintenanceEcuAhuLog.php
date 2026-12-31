<?php

namespace App\Modules\Maintenance\Models;

use Illuminate\Database\Eloquent\Model;

class MaintenanceEcuAhuLog extends Model
{
    protected $table = 'maintenance_ecu_ahu_logs';
    protected $guarded = ['id'];

    public function asset() {
        return $this->belongsTo(MaintenanceAsset::class, 'asset_id');
    }
}

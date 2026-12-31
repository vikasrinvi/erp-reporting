<?php

namespace App\Modules\Maintenance\Models;

use Illuminate\Database\Eloquent\Model;

class MaintenanceAsset extends Model
{
    protected $table = 'maintenance_assets';
    protected $guarded = ['id'];

    public function workOrders() {
        return $this->hasMany(MaintenanceWorkOrder::class, 'asset_id');
    }

    public function amcs() {
        return $this->hasMany(MaintenanceAmc::class, 'asset_id');
    }
}

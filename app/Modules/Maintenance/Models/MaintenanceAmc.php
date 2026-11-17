<?php

namespace App\Modules\Maintenance\Models;

use Illuminate\Database\Eloquent\Model;

class MaintenanceAmc extends Model
{
    protected $table = 'maintenance_amcs';
    protected $guarded = ['id'];

    public function asset() {
        return $this->belongsTo(MaintenanceAsset::class, 'asset_id');
    }
}

<?php

namespace App\Modules\Maintenance\Models;

use Illuminate\Database\Eloquent\Model;

class MaintenanceFuelLog extends Model
{
    protected $table = 'maintenance_daily_fuel_logs';
    protected $guarded = ['id'];
}

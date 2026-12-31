<?php

use Illuminate\Support\Facades\Route;
use App\Modules\Maintenance\Http\Controllers\MaintenanceWebController;

Route::middleware(['web'])->prefix('maintenance')->name('maintenance.')->group(function () {
    // WOM Work Orders
    Route::get('/work-orders', [MaintenanceWebController::class, 'workOrders'])->name('work-orders');
    Route::post('/work-orders/remarks', [MaintenanceWebController::class, 'saveWoRemarks'])->name('work-orders.remarks');

    // Daily Fuel Logs
    Route::get('/fuel-logs', [MaintenanceWebController::class, 'fuelLogs'])->name('fuel-logs');
    Route::post('/fuel-logs/remarks', [MaintenanceWebController::class, 'saveFuelRemarks'])->name('fuel-logs.remarks');

    // ECU / AHU Logs
    Route::get('/ecu-ahu-logs', [MaintenanceWebController::class, 'ecuAhuLogs'])->name('ecu-ahu-logs');
    Route::post('/ecu-ahu-logs/remarks', [MaintenanceWebController::class, 'saveEcuAhuRemarks'])->name('ecu-ahu-logs.remarks');
});

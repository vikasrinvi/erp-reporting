<?php

namespace App\Modules\Maintenance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Maintenance\Models\MaintenanceWorkOrder;
use App\Modules\Maintenance\Models\MaintenanceFuelLog;
use App\Modules\Maintenance\Models\MaintenanceEcuAhuLog;
use App\Modules\Maintenance\Models\MaintenanceAmc;
use App\Modules\Maintenance\Models\MaintenanceAsset;
use Illuminate\Http\Request;
use Carbon\Carbon;

class MaintenanceWebController extends Controller
{
    // 1. Work Orders (WOM) Report
    public function workOrders(Request $request)
    {
        $from = $request->input('from', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $to = $request->input('to', Carbon::now()->format('Y-m-d'));
        $search = $request->input('search');

        $query = MaintenanceWorkOrder::with('asset')
            ->whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59']);

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('wo_number', 'LIKE', "%{$search}%")
                  ->orWhere('type', 'LIKE', "%{$search}%")
                  ->orWhere('status', 'LIKE', "%{$search}%")
                  ->orWhereHas('asset', function($a) use ($search) {
                      $a->where('name', 'LIKE', "%{$search}%")
                        ->orWhere('asset_code', 'LIKE', "%{$search}%");
                  });
            });
        }

        $rows = $query->latest()->get();

        if ($request->input('export') === 'csv') {
            return $this->exportCsv($rows, 'work_orders_report.csv', ['WO Number', 'Asset', 'Type', 'Priority', 'Status', 'Remarks']);
        }

        $totals = [
            'total_wo' => $rows->count(),
            'critical_wo' => $rows->where('priority', 'critical')->count(),
            'completed_wo' => $rows->where('status', 'completed')->count(),
        ];

        return view('maintenance.work_orders', compact('rows', 'from', 'to', 'search', 'totals'));
    }

    public function saveWoRemarks(Request $request)
    {
        $request->validate(['id' => 'required|exists:maintenance_work_orders,id', 'remarks' => 'nullable|string']);
        $wo = MaintenanceWorkOrder::findOrFail($request->id);
        $wo->remarks = $request->remarks;
        $wo->save();

        return redirect()->back()->with('success', 'Work order remarks updated successfully.');
    }

    // 2. Daily Fuel Logs Report
    public function fuelLogs(Request $request)
    {
        $from = $request->input('from', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $to = $request->input('to', Carbon::now()->format('Y-m-d'));
        $search = $request->input('search');

        $query = MaintenanceFuelLog::whereBetween('log_date', [$from, $to]);

        if ($search) {
            $query->where('fuel_type', 'LIKE', "%{$search}%");
        }

        $rows = $query->orderBy('log_date', 'desc')->get();

        if ($request->input('export') === 'csv') {
            return $this->exportCsv($rows, 'fuel_logs_report.csv', ['Log Date', 'Fuel Type', 'Opening Stock', 'Received', 'Consumed', 'Closing Stock', 'Remarks']);
        }

        $totals = [
            'total_consumed' => $rows->sum('consumed'),
            'total_received' => $rows->sum('received'),
            'closing_stock' => $rows->first()->closing_stock ?? 0,
        ];

        return view('maintenance.fuel_logs', compact('rows', 'from', 'to', 'search', 'totals'));
    }

    public function saveFuelRemarks(Request $request)
    {
        $request->validate(['id' => 'required|exists:maintenance_daily_fuel_logs,id', 'remarks' => 'nullable|string']);
        $log = MaintenanceFuelLog::findOrFail($request->id);
        $log->remarks = $request->remarks;
        $log->save();

        return redirect()->back()->with('success', 'Fuel log remarks updated successfully.');
    }

    // 3. ECU / AHU Logs Report
    public function ecuAhuLogs(Request $request)
    {
        $from = $request->input('from', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $to = $request->input('to', Carbon::now()->format('Y-m-d'));
        $search = $request->input('search');

        $query = MaintenanceEcuAhuLog::with('asset')
            ->whereBetween('log_date', [$from, $to]);

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('area_section', 'LIKE', "%{$search}%")
                  ->orWhere('shift', 'LIKE', "%{$search}%")
                  ->orWhereHas('asset', function($a) use ($search) {
                      $a->where('name', 'LIKE', "%{$search}%");
                  });
            });
        }

        $rows = $query->orderBy('log_date', 'desc')->get();

        if ($request->input('export') === 'csv') {
            return $this->exportCsv($rows, 'ecu_ahu_logs.csv', ['Log Date', 'Shift', 'Unit/Asset', 'Area', 'Temp (°C)', 'Humidity (%)', 'Filter DP (Pa)', 'Status', 'Remarks']);
        }

        $totals = [
            'total_logs' => $rows->count(),
            'avg_temp' => $rows->avg('temperature') ?? 0,
            'avg_dp' => $rows->avg('filter_dp') ?? 0,
        ];

        return view('maintenance.ecu_ahu_logs', compact('rows', 'from', 'to', 'search', 'totals'));
    }

    public function saveEcuAhuRemarks(Request $request)
    {
        $request->validate(['id' => 'required|exists:maintenance_ecu_ahu_logs,id', 'remarks' => 'nullable|string']);
        $log = MaintenanceEcuAhuLog::findOrFail($request->id);
        $log->remarks = $request->remarks;
        $log->save();

        return redirect()->back()->with('success', 'ECU/AHU log remarks updated successfully.');
    }

    private function exportCsv($rows, $filename, $headers)
    {
        $callback = function() use ($rows) {
            $file = fopen('php://output', 'w');
            foreach ($rows as $row) {
                fputcsv($file, $row->toArray());
            }
            fclose($file);
        };

        return response()->stream($callback, 200, [
            "Content-Type" => "text/csv",
            "Content-Disposition" => "attachment; filename={$filename}",
        ]);
    }
}

@extends('layouts.app')

@section('content')

    <style>
        body { background: #f4f6f9; color: #212529; font-family: Inter, system-ui, sans-serif; overflow-x: hidden; }
        .container-fluid { max-width: 100%; overflow-x: hidden; }
        .page-header { background: linear-gradient(135deg, #172033, #273b63); color: white; padding: 24px 0; margin-bottom: 20px; }
        .page-title { font-size: 22px; font-weight: 700; margin-bottom: 4px; }
        .page-subtitle { color: rgba(255, 255, 255, .7); font-size: 13px; }
        .report-card { border: 0; border-radius: 12px; box-shadow: 0 3px 12px rgba(0, 0, 0, .05); }
        .filter-card { margin-top: -35px; position: relative; z-index: 2; }
        .form-label { font-size: 11px; font-weight: 700; color: #495057; text-transform: uppercase; margin-bottom: 4px; }
        .form-control, .form-select { border-radius: 6px; min-height: 38px; font-size: 13px; border-color: #dee2e6; }
        .btn-main { min-height: 38px; border-radius: 6px; font-weight: 600; font-size: 13px; }
        .summary-card { border-radius: 10px; border: 0; box-shadow: 0 2px 8px rgba(0, 0, 0, .04); }
        .summary-number { font-size: 20px; font-weight: 700; }
        .summary-label { color: #6c757d; font-size: 11px; text-transform: uppercase; font-weight: 600; }
        .table-container { width: 100%; overflow-x: hidden; border-radius: 8px; border: 1px solid #e9ecef; }
        .report-table { width: 100%; table-layout: fixed; margin-bottom: 0; font-size: 12px; }
        .report-table thead th { background: #202a3c; color: white; padding: 8px 6px; font-size: 11px; border-color: #39455c; }
        .report-table tbody td { padding: 8px 6px; vertical-align: middle; border-color: #edf0f2; }
        .report-table tbody tr:hover { background: #f8f9ff; }
        .number-cell { text-align: right; font-variant-numeric: tabular-nums; }
        .loading-overlay { display: none; position: fixed; inset: 0; background: rgba(255, 255, 255, .7); z-index: 9999; align-items: center; justify-content: center; }
        .loading-box { background: white; padding: 20px 30px; border-radius: 10px; box-shadow: 0 5px 25px rgba(0, 0, 0, .15); text-align: center; }
    </style>

    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-box">
            <div class="spinner-border text-primary mb-2" role="status"></div>
            <div class="fw-semibold small">Generating report...</div>
        </div>
    </div>

    <div class="page-header">
        <div class="container-fluid px-3 px-md-4">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="page-title"><i class="bi bi-fan me-2"></i> Daily ECU / AHU Parameter Register</div>
                    <div class="page-subtitle">Shift-wise temperature, humidity, and differential pressure tracking.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="container-fluid px-3 px-md-4">
        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show py-2 small" role="alert">{{ session('success') }}</div>
        @endif

        <div class="card report-card filter-card mb-3">
            <div class="card-body p-3 p-md-4">
                <form method="GET" action="{{ route('maintenance.ecu-ahu-logs') }}" onsubmit="document.getElementById('loadingOverlay').style.display='flex';">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label">From Date</label>
                            <input type="date" name="from" value="{{ $from }}" class="form-control" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">To Date</label>
                            <input type="date" name="to" value="{{ $to }}" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Search Section / Unit</label>
                            <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="Area section or asset name">
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-main w-100">Generate</button>
                            <button type="submit" name="export" value="csv" class="btn btn-outline-success btn-main px-2"><i class="bi bi-file-earmark-spreadsheet"></i></button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="row g-2 mb-3 summary-section">
            <div class="col-md-4">
                <div class="card summary-card h-100"><div class="card-body py-3"><div class="summary-label">Total Shift Readings</div><div class="summary-number text-primary mt-1">{{ $totals['total_logs'] }}</div></div></div>
            </div>
            <div class="col-md-4">
                <div class="card summary-card h-100"><div class="card-body py-3"><div class="summary-label">Average Temperature</div><div class="summary-number text-warning mt-1">{{ number_format($totals['avg_temp'], 1) }} °C</div></div></div>
            </div>
            <div class="col-md-4">
                <div class="card summary-card h-100"><div class="card-body py-3"><div class="summary-label">Average Filter DP</div><div class="summary-number text-info mt-1">{{ number_format($totals['avg_dp'], 1) }} Pa</div></div></div>
            </div>
        </div>

        <div class="card report-card mb-4">
            <div class="card-body p-0">
                <div class="table-container">
                    <table class="table table-hover report-table">
                        <thead>
                            <tr>
                                <th style="width: 5%; text-align: center;">S.No</th>
                                <th style="width: 10%;">Log Date</th>
                                <th style="width: 8%;">Shift</th>
                                <th style="width: 14%;">Unit / Asset</th>
                                <th style="width: 14%;">Area Section</th>
                                <th style="width: 9%; text-align: right;">Temp (°C)</th>
                                <th style="width: 9%; text-align: right;">Humidity (%)</th>
                                <th style="width: 10%; text-align: right;">Filter DP (Pa)</th>
                                <th style="width: 21%;">Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $row)
                                <tr>
                                    <td class="text-center">{{ $loop->iteration }}</td>
                                    <td>{{ $row->log_date }}</td>
                                    <td><span class="badge bg-secondary">{{ strtoupper($row->shift) }}</span></td>
                                    <td>{{ $row->asset ? $row->asset->name : 'N/A' }}</td>
                                    <td>{{ $row->area_section }}</td>
                                    <td class="number-cell">{{ number_format($row->temperature, 1) }}</td>
                                    <td class="number-cell">{{ number_format($row->humidity, 1) }}</td>
                                    <td class="number-cell fw-bold {{ $row->filter_dp > 150 ? 'text-danger' : 'text-success' }}">
                                        {{ number_format($row->filter_dp, 1) }}
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('maintenance.ecu-ahu-logs.remarks') }}" class="d-flex flex-column gap-1">
                                            @csrf
                                            <input type="hidden" name="id" value="{{ $row->id }}">
                                            <textarea name="remarks" class="form-control" placeholder="Remarks...">{{ $row->remarks }}</textarea>
                                            <button type="submit" class="btn btn-success btn-sm py-0 px-1" style="font-size: 10px; align-self: flex-end;">Save</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="text-center py-4 text-muted small">No ECU/AHU logs found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@extends('layouts.app')

@push('styles')
<style>
    .ai-page { padding: 24px; max-width: 1500px; margin: 0 auto; }
    .ai-head { background: linear-gradient(135deg, #172033, #273b63); color: #fff; border-radius: 18px; padding: 22px 28px; margin-bottom: 16px; }
    .ai-head h1 { font-size: 1.5rem; font-weight: 700; margin: 0 0 4px; }
    .ai-head p { margin: 0; opacity: .85; max-width: 80ch; }
    .ai-tabs { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 20px; }
    .ai-tabs a { padding: 9px 14px; border-radius: 10px; color: #344054; text-decoration: none; background: #fff; border: 1px solid #e4e7ec; }
    .ai-tabs a:hover { background: #eef2f8; }
    .ai-tabs a.on { background: #273b63; border-color: #273b63; color: #fff; }
    .ai-card { background: #fff; border-radius: 15px; padding: 20px; box-shadow: 0 5px 20px rgba(0,0,0,.05); height: 100%; }
    .ai-card h2 { font-size: 1.05rem; font-weight: 700; color: #172033; margin: 0 0 4px; }
    .ai-card .sub { color: #667085; font-size: .875rem; margin-bottom: 14px; }
    .ai-tile .v { font-size: 1.65rem; font-weight: 700; color: #172033; line-height: 1.2; }
    .ai-tile .l { color: #475467; }
    .ai-tile .d { color: #667085; font-size: .875rem; margin-top: 4px; }
    .ai-card table { margin: 0; }
    .ai-card th { font-size: .8rem; color: #667085; font-weight: 600; white-space: nowrap; }
    .ai-card .n { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .ai-card td a { color: #1f4e96; text-decoration: none; font-weight: 600; }
    .ai-card td a:hover { text-decoration: underline; }
    .st { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border-radius: 30px; font-size: .8rem; font-weight: 600; white-space: nowrap; background: #eef2f8; color: #344054; }
    .st-bad { background: #fceaea; color: #a32018; } .st-warn { background: #fff4de; color: #7a4a00; } .st-good { background: #e8f7ee; color: #146c43; }
    .chart { position: relative; height: 290px; }
    .key { display: flex; flex-wrap: wrap; gap: 18px; font-size: .85rem; color: #475467; margin-bottom: 8px; }
    .key i { display: inline-block; width: 20px; height: 0; border-top: 3px solid; vertical-align: middle; margin-right: 6px; }
    .key .dash { border-top-style: dashed; }
    .small-note { color: #667085; font-size: .875rem; }
    @media (max-width: 600px) { .ai-page { padding: 14px; } .ai-head { padding: 18px; } }
</style>
@endpush

@section('content')
<div class="ai-page">
    <div class="ai-head">
        <h1>@yield('heading')</h1>
        <p>@yield('intro')</p>
    </div>

    @isset($summary)
        <nav class="ai-tabs" aria-label="AI and Analytics">
            @foreach ([
                'index' => ['speedometer2', 'Overview'], 'production' => ['gear-wide-connected', 'Production plan'], 'materials' => ['basket', 'Materials'],
                'sales' => ['graph-up', 'Sales'], 'marketing' => ['people', 'Marketing'], 'assistant' => ['chat-dots', 'Ask / पूछें'],
                'accuracy' => ['bullseye', 'Accuracy'], 'check' => ['clipboard-check', 'Data check'],
            ] as $r => [$icon, $label])
                <a href="{{ route("ai.$r") }}" @class(['on' => request()->routeIs("ai.$r")])><i class="bi bi-{{ $icon }} me-1"></i>{{ $label }}</a>
            @endforeach
        </nav>
        @if (($summary['demo'] ?? '0') === '1')
            <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-2"></i><strong>Made-up data.</strong> These products, parties and figures are not real.</div>
        @elseif (($meta['complete'] ?? '1') !== '1')
            <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-2"></i>The last data refresh did not finish. These are the earlier results, for {{ \App\Services\Ai\Fmt::date($summary['calculated_for']) }}.</div>
        @endif
        @if (! empty($meta['data_note']) && ($summary['demo'] ?? '0') !== '1')
            <div class="alert alert-info"><i class="bi bi-info-circle me-2"></i>{{ $meta['data_note'] }}</div>
        @endif
        @if (! empty($summary['notes']))
            <div class="alert alert-warning">@foreach (explode("\n", $summary['notes']) as $note)<div><i class="bi bi-exclamation-triangle me-2"></i>{{ $note }}</div>@endforeach</div>
        @endif
    @endisset

    @yield('body')

    @isset($summary)
        <p class="small-note mt-3">Sales up to {{ \App\Services\Ai\Fmt::month($summary['last_month']) }} (complete months). Stock and plan as on {{ \App\Services\Ai\Fmt::date($summary['calculated_for']) }}. A person should approve every production, buying or sales decision.</p>
    @endisset
</div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/ai/chart.umd.js') }}"></script>
<script>
const AI = {
    blue: '#2a78d6', orange: '#eb6834', grey: '#98a2b3',
    num: n => Math.round(n).toLocaleString('en-IN'),
    money: n => Math.abs(n) >= 1e7 ? '₹' + (n / 1e7).toFixed(2) + ' Cr' : Math.abs(n) >= 1e5 ? '₹' + (n / 1e5).toFixed(1) + ' L' : '₹' + AI.num(n),
    month: k => new Date(k + '-01T00:00:00').toLocaleDateString('en-IN', { month: 'short', year: '2-digit' }),
    options(fmt, zero = true) {
        return {
            maintainAspectRatio: false, animation: false, interaction: { mode: 'index', intersect: false },
            plugins: { legend: { display: false }, tooltip: { filter: i => i.raw !== null && !i.dataset.quiet, callbacks: { label: c => c.dataset.label + ': ' + fmt(c.raw) } } },
            scales: {
                x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 18, color: '#667085' } },
                y: { beginAtZero: zero, border: { display: false }, grid: { color: '#eef0f4' }, ticks: { maxTicksLimit: 6, color: '#667085', callback: v => fmt(v) } },
            },
        };
    },
    line: (label, data, color, extra = {}) => ({ label, data, borderColor: color, backgroundColor: color, borderWidth: 2, pointRadius: 0, pointHoverRadius: 5, tension: 0, ...extra }),
};
</script>
@stack('charts')
@endpush

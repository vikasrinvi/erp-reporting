@extends('ai.layout')
@use('App\Services\Ai\Fmt')
@section('title', 'Accuracy')
@section('heading', 'How well does the AI work?')
@section('intro', 'Every method is tested on past months it was not allowed to see.')
@section('body')
@php($names = ['last_year' => "Last year's same month", 'average_3' => 'Average of the last 3 months', 'last_year_trend' => 'Last year with trend', 'ai' => 'AI model (machine learning)', 'best_pick' => 'Method used in this module'])
@if ($methods->isEmpty())
    <div class="ai-card">There is not enough sales history to test the forecast. At least 3 years are needed.</div>
@else
<div class="row g-3">
    <div class="col-lg-6"><div class="ai-card"><h2>Forecast error by method</h2><p class="sub">Lower is better. Weighted by sale value, last 6 months, 1 to 4 months ahead.</p>
        <table class="table"><thead><tr><th>Method</th><th class="n">Error</th><th class="n">Products using it</th></tr></thead><tbody>
        @foreach ($names as $k => $label)<tr @class(['fw-bold' => $k === 'best_pick'])><td>{{ $label }}<div style="height:6px;border-radius:3px;background:{{ $k === 'best_pick' ? '#2a78d6' : '#98a2b3' }};width:{{ round(100 * $methods[$k]->error / max(.0001, $methods->max('error'))) }}%"></div></td><td class="n">{{ Fmt::pct($methods[$k]->error, false, 1) }}</td><td class="n">{{ $k === 'best_pick' ? '' : $methods[$k]->products }}</td></tr>@endforeach
        </tbody></table>
        <p class="small-note mb-0">The best method on older months is used for every product, unless another one is clearly better for that product.</p></div></div>
    <div class="col-lg-6"><div class="ai-card"><h2>Actual against forecast</h2><p class="sub">Total sale at average prices, forecast made one month earlier.</p><div class="key"><span><i style="color:#2a78d6"></i>Actual</span><span><i class="dash" style="color:#eb6834"></i>Forecast</span></div><div class="chart"><canvas id="a" role="img" aria-label="Actual and forecast sale"></canvas></div></div></div>
    <div class="col-lg-6"><div class="ai-card"><h2>Error by months ahead</h2><p class="sub">Bias shows if the forecast is usually too high (+) or too low (−).</p><table class="table"><thead><tr><th>Months ahead</th><th class="n">Error</th><th class="n">Last year's month</th><th class="n">Bias</th></tr></thead><tbody>@foreach ($ahead as $r)<tr><td>{{ $r->months_ahead }}</td><td class="n">{{ Fmt::pct($r->best_pick, false, 1) }}</td><td class="n">{{ Fmt::pct($r->last_year, false, 1) }}</td><td class="n">{{ Fmt::pct($r->bias, true, 1) }}</td></tr>@endforeach</tbody></table></div></div>
    <div class="col-lg-6"><div class="ai-card"><h2>Where to be careful</h2><p class="sub">Low confidence: new products, irregular sales or a high past error.</p><table class="table"><thead><tr><th>Confidence</th><th class="n">Products</th><th class="n">Sale, 12 months</th></tr></thead><tbody>@foreach (['High', 'Medium', 'Low'] as $c)<tr><td>@include('ai._status', ['v' => $c])</td><td class="n">{{ $confidence[$c]->n ?? 0 }}</td><td class="n">{{ Fmt::money($confidence[$c]->v ?? 0) }}</td></tr>@endforeach</tbody></table>
        @isset($summary['auc_ai'])<p class="small-note mb-0"><strong>Parties at risk:</strong> given one party that cut its buying and one that did not, the AI ranks them correctly {{ Fmt::pct($summary['auc_ai']) }} of the time. A simple rule manages {{ Fmt::pct($summary['auc_rule']) }}. The module uses {{ $summary['risk_by'] === 'ai' ? 'the AI' : 'the simple rule' }}.</p>@endisset</div></div>
</div>
@endif
@endsection
@push('charts')
@if ($months->isNotEmpty())
<script>
(() => { const m = @json($months); new Chart(document.getElementById('a'), { type: 'line', data: { labels: m.map(r => AI.month(r.month)), datasets: [AI.line('Actual', m.map(r => r.actual), AI.blue, { pointRadius: 3 }), AI.line('Forecast', m.map(r => r.forecast), AI.orange, { borderDash: [6, 4], pointRadius: 3 })] }, options: AI.options(AI.money) }); })();
</script>
@endif
@endpush

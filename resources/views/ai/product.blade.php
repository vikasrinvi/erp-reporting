@extends('ai.layout')
@use('App\Services\Ai\Fmt')
@section('title', $p->name)
@section('heading', $p->name)
@section('intro', "$p->item · $p->category · unit $p->um")
@section('body')
@php($names = ['last_year' => "last year's same month", 'average_3' => '3-month average', 'last_year_trend' => 'last year with trend', 'ai' => 'AI model'])
<div class="row g-3 mb-3">
    @foreach ([
        ['Usable stock', Fmt::num($p->stock), $p->run_out ? 'may end about '.Fmt::date($p->run_out) : ($p->expired > 0 ? Fmt::num($p->expired).' expired, not counted' : 'enough for now')],
        ['Need, next 30 days', Fmt::num($p->need_30), Fmt::num($p->need_90).' in 90 days'],
        ['Suggested quantity', Fmt::num($p->make_qty), 'includes safety stock of '.Fmt::num($p->safety)],
        ['Past forecast error', Fmt::pct($p->error), 'method used: '.$names[$p->method]],
        ['Last 3 months', Fmt::pct($p->growth, true), 'against the same months last year'],
    ] as [$l, $v, $d])<div class="col-6 col-lg"><div class="ai-card ai-tile"><div class="l">{{ $l }}</div><div class="v">{{ $v }}</div><div class="d">{{ $d }}</div></div></div>@endforeach
</div>
<div class="ai-card mb-3" style="height:auto"><div class="d-flex gap-2 mb-1">@include('ai._status', ['v' => $p->status]) <span class="small-note">Forecast confidence:</span> @include('ai._status', ['v' => $p->confidence])</div>
    <h2>Quantity sold each month</h2><div class="key mt-2"><span><i style="color:#2a78d6"></i>Actual</span><span><i class="dash" style="color:#eb6834"></i>Forecast</span><span><i style="color:#f9d5c5;border-top-width:10px"></i>Likely range</span></div>
    <div class="chart"><canvas id="p" role="img" aria-label="Monthly quantity with forecast"></canvas></div></div>
<div class="row g-3">
    <div class="col-lg-6"><div class="ai-card"><h2>Depots</h2><p class="sub">Expected need of each depot against its own stock.</p>
        <div class="table-responsive"><table class="table"><thead><tr><th>Depot</th><th class="n">Share</th><th class="n">Need, 30 days</th><th class="n">Stock</th><th class="n">Extra / short</th></tr></thead><tbody>
        @foreach ($depots as $d)<tr><td>{{ $d->name ?? $d->div }}</td><td class="n">{{ Fmt::pct($d->share) }}</td><td class="n">{{ Fmt::num($d->need_30) }}</td><td class="n">{{ Fmt::num($d->stock) }}</td><td class="n">@if ($d->gap < 0)<strong>short {{ Fmt::num(-$d->gap) }}</strong>@else {{ Fmt::num($d->gap) }} extra @endif</td></tr>@endforeach
        </tbody></table></div></div></div>
    <div class="col-lg-6"><div class="ai-card"><h2>Materials for the suggested quantity</h2><p class="sub">Stock is shared with other products.</p>
        <div class="table-responsive"><table class="table"><thead><tr><th>Material</th><th class="n">This product</th><th class="n">All products</th><th class="n">Stock</th></tr></thead><tbody>
        @forelse ($materials as $m)<tr><td>{{ $m->name }}</td><td class="n">{{ Fmt::num($m->product_need, 1) }} {{ $m->um }}</td><td class="n">{{ Fmt::num($m->need, 1) }}</td><td class="n">{{ Fmt::num($m->stock, 1) }}</td></tr>
        @empty<tr><td colspan="4">{{ $p->has_recipe ? 'Nothing is needed: no production is suggested, or ready stock covers it.' : 'No recipe was found in the ERP for this product.' }}</td></tr>@endforelse
        </tbody></table></div>
        <p class="small-note mb-0">This financial year: {{ Fmt::num($orders->o) }} ordered, {{ Fmt::num($orders->x) }} supplied. "gr" quantity in 12 months: {{ Fmt::num($returns) }}.</p></div></div>
</div>
@endsection
@push('charts')
<script>
(() => {
    const h = @json($history), f = @json($forecast), pad = h.map(() => null);
    const range = c => ({ backgroundColor: 'rgba(235,104,52,.18)', borderWidth: 0, quiet: true, ...c });
    new Chart(document.getElementById('p'), { type: 'line', data: { labels: [...h, ...f].map(r => AI.month(r.month)), datasets: [
        AI.line('Actual', [...h.map(r => r.qty), ...f.map(() => null)], AI.blue),
        AI.line('Forecast', [...pad, ...f.map(r => r.qty)], AI.orange, { borderDash: [6, 4], pointRadius: 3 }),
        AI.line('low', [...pad, ...f.map(r => r.low)], 'transparent', range({ pointHoverRadius: 0 })),
        AI.line('high', [...pad, ...f.map(r => r.high)], 'transparent', range({ fill: '-1', pointHoverRadius: 0 })),
    ] }, options: AI.options(AI.num) });
})();
</script>
@endpush

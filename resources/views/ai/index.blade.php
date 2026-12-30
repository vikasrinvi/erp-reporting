@extends('ai.layout')
@use('App\Services\Ai\Fmt')
@section('title', 'AI & Analytics')
@section('heading', 'What needs attention')
@section('intro', 'Production, sales and marketing in one place, calculated from your own ERP data.')
@section('body')
@php($get = fn ($k) => $status[$k]->n ?? 0)
<div class="row g-3 mb-3">
    @foreach ([
        ['Sale, last 12 months', Fmt::money($last12), Fmt::pct($growth, true).' against the 12 months before', route('ai.sales')],
        ['Products to make now', $get('Make now'), $get('Make this month').' more this month', route('ai.production', ['status' => 'Make now'])],
        ['Materials short', $short, 'for the suggested production', route('ai.materials', ['short' => 1])],
        ['Parties at risk', $riskTotal->n, Fmt::money($riskTotal->v ?? 0).' usual buying in 3 months', route('ai.marketing', ['segment' => 'At risk'])],
        ['Forecast error', Fmt::pct($accuracy, false, 1), 'tested on the last 6 months', route('ai.accuracy')],
    ] as [$label, $value, $detail, $url])
        <div class="col-6 col-lg"><a href="{{ $url }}" class="text-decoration-none"><div class="ai-card ai-tile"><div class="l">{{ $label }}</div><div class="v">{{ $value }}</div><div class="d">{{ $detail }}</div></div></a></div>
    @endforeach
</div>
<div class="ai-card mb-3" style="height:auto"><h2>Monthly sale and forecast</h2><p class="sub">Sales to outside parties only. Depot transfers and company-to-company bills are left out.</p>@include('ai._saleschart')</div>
<div class="row g-3">
    <div class="col-lg-6"><div class="ai-card"><h2>Make these first</h2><p class="sub">Ordered by how soon stock ends and how much sale is at stake.</p>
        <div class="table-responsive"><table class="table"><thead><tr><th>Product</th><th>Runs out</th><th class="n">Make</th><th></th></tr></thead><tbody>
        @forelse ($urgent as $r)<tr><td><a href="{{ route('ai.product', $r->item) }}">{{ $r->name }}</a></td><td class="text-nowrap">{{ Fmt::date($r->run_out) }}</td><td class="n">{{ Fmt::num($r->make_qty) }} {{ $r->um }}</td><td>@include('ai._status', ['v' => $r->status])</td></tr>
        @empty<tr><td colspan="4">No product needs urgent production.</td></tr>@endforelse
        </tbody></table></div></div></div>
    <div class="col-lg-6"><div class="ai-card"><h2>Call these parties first</h2><p class="sub">They normally buy, but their buying is slowing.</p>
        <div class="table-responsive"><table class="table"><thead><tr><th>Party</th><th>Why</th><th class="n">Usual 3 months</th></tr></thead><tbody>
        @forelse ($risk as $r)<tr><td><a href="{{ route('ai.marketing', ['search' => $r->name]) }}">{{ $r->name }}</a></td><td>{{ $r->reason }}</td><td class="n">{{ Fmt::money($r->value_at_risk) }}</td></tr>
        @empty<tr><td colspan="3">No party is marked at risk.</td></tr>@endforelse
        </tbody></table></div></div></div>
</div>
@endsection

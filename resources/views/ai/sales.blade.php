@extends('ai.layout')
@use('App\Services\Ai\Fmt')
@section('title', 'Sales analysis')
@section('heading', 'Sales analysis')
@section('intro', 'What is growing, what is falling, and what does not look normal.')
@section('body')
<div class="ai-card mb-3" style="height:auto"><h2>Monthly sale and forecast</h2><p class="sub">Sales to outside parties only.</p>@include('ai._saleschart')</div>
<div class="row g-3 mb-3">
    <div class="col-lg-6"><div class="ai-card"><h2>Falling products</h2><p class="sub">Important products (groups A and B) with the largest fall.</p>@include('ai._growth', ['rows' => $falling, 'first' => 'Product'])</div></div>
    <div class="col-lg-6"><div class="ai-card"><h2>Growing products</h2><p class="sub">Important products growing the fastest.</p>@include('ai._growth', ['rows' => $growing, 'first' => 'Product'])</div></div>
    <div class="col-lg-6"><div class="ai-card"><h2>Depots</h2><p class="sub">Customer sales billed from each depot.</p>@include('ai._growth', ['rows' => $depots, 'first' => 'Depot'])</div></div>
    <div class="col-lg-6"><div class="ai-card"><h2>Categories</h2><p class="sub">Sale value by product category.</p>@include('ai._growth', ['rows' => $categories->take(15), 'first' => 'Category'])</div></div>
    <div class="col-lg-6"><div class="ai-card"><h2>Top products</h2><p class="sub">By sale value.</p>@include('ai._growth', ['rows' => $top, 'first' => 'Product'])</div></div>
    <div class="col-lg-6"><div class="ai-card"><h2>Not normal last month</h2><p class="sub">Sales far from the forecast. It is a reason to check, not proof of a mistake.</p>
        <div class="table-responsive"><table class="table"><thead><tr><th>Product</th><th class="n">Actual</th><th class="n">Expected</th></tr></thead><tbody>
        @forelse ($unusual as $r)<tr><td><a href="{{ route('ai.product', $r->code) }}">{{ $r->name }}</a></td><td class="n">{{ Fmt::money($r->actual) }}</td><td class="n">{{ Fmt::money($r->expected) }}</td></tr>@empty<tr><td colspan="3">Nothing unusual was found.</td></tr>@endforelse
        </tbody></table></div>
        @if ($orders->o > 0)<p class="small-note mb-0">Orders this financial year: {{ Fmt::pct($orders->x / $orders->o, false, 1) }} of the ordered quantity was supplied.</p>@endif</div></div>
</div>
<div class="ai-card" style="height:auto"><h2>Stock with no sale in 12 months ({{ $deadCount }})</h2><p class="sub">Oldest first.</p>
    <div class="table-responsive"><table class="table"><thead><tr><th>Product</th><th class="n">Stock</th><th>Last sale</th></tr></thead><tbody>
    @forelse ($dead as $r)<tr><td>{{ $r->name ?? $r->item }}</td><td class="n">{{ Fmt::num($r->stock) }} {{ $r->um }}</td><td>{{ Fmt::month($r->last_sale) }}</td></tr>@empty<tr><td colspan="3">None found.</td></tr>@endforelse
    </tbody></table></div></div>
@endsection

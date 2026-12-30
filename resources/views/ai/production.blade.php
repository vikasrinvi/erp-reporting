@extends('ai.layout')
@use('App\Services\Ai\Fmt')
@section('title', 'Production plan')
@section('heading', 'Production plan')
@section('intro', 'What to make, how much and in what order, from the sales forecast and the usable stock.')
@section('body')
<div class="ai-card">
    <form class="row g-2 mb-3" method="get">
        <div class="col-md-4"><input class="form-control" name="search" value="{{ request('search') }}" placeholder="Product name or code" aria-label="Search product"></div>
        <div class="col-md-3"><select class="form-select" name="status" aria-label="Status"><option value="">All ({{ $status->sum() }})</option>@foreach (['Make now', 'Make this month', 'Enough stock', 'Too much stock', 'No demand expected', 'Stock not available'] as $s) @if ($status->has($s))<option @selected(request('status') === $s) value="{{ $s }}">{{ $s }} ({{ $status[$s] }})</option>@endif @endforeach</select></div>
        <div class="col-md-3"><select class="form-select" name="category" aria-label="Category"><option value="">All categories</option>@foreach ($categories as $c)<option @selected(request('category') === $c)>{{ $c }}</option>@endforeach</select></div>
        <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-fill">Show</button><button class="btn btn-outline-secondary" name="export" value="csv" title="Download for Excel" aria-label="Download for Excel"><i class="bi bi-download"></i></button></div>
    </form>
    <div class="table-responsive"><table class="table table-hover">
        <thead><tr><th class="n">#</th><th>Product</th><th class="n">Usable stock</th><th class="n">Need, 30 days</th><th class="n">Need, 90 days</th><th>Runs out</th><th class="n">Suggested quantity</th><th>Status</th><th>Confidence</th></tr></thead><tbody>
        @forelse ($rows as $r)
            <tr><td class="n">{{ $r->priority }}</td><td><a href="{{ route('ai.product', $r->item) }}">{{ $r->name }}</a><div class="small-note">{{ $r->category }}@unless ($r->has_recipe) · no recipe in ERP @endunless</div></td>
                <td class="n">{{ Fmt::num($r->stock) }}</td><td class="n">{{ Fmt::num($r->need_30) }}</td><td class="n">{{ Fmt::num($r->need_90) }}</td><td class="text-nowrap">{{ Fmt::date($r->run_out) }}</td>
                <td class="n"><strong>{{ Fmt::num($r->make_qty) }}</strong> {{ $r->um }}</td><td>@include('ai._status', ['v' => $r->status])</td><td>@include('ai._status', ['v' => $r->confidence])</td></tr>
        @empty<tr><td colspan="9">No product matches these filters.</td></tr>@endforelse
        </tbody></table></div>
    {{ $rows->links('pagination::bootstrap-5') }}
    <p class="small-note mt-3 mb-0">Suggested quantity = need for the next {{ $meta['plan_days'] }} days + safety stock − usable stock. Goods already in production are not subtracted, so check them before starting a batch. Expired stock is not counted as usable.</p>
</div>
@endsection

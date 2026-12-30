@extends('ai.layout')
@use('App\Services\Ai\Fmt')
@section('title', 'Marketing')
@section('heading', 'Parties and marketing')
@section('intro', 'Whom to contact first, and what else each party may buy.')
@section('body')
<div class="row g-3 mb-3">
    @foreach (['At risk' => 'buying is slowing', 'Inactive' => 'no bill for 6 months', 'High value' => 'largest buyers', 'Growing' => 'above last year', 'Regular' => 'steady', 'New' => 'started in 6 months'] as $s => $d)
        <div class="col-6 col-lg-2"><a class="text-decoration-none" href="{{ route('ai.marketing', ['segment' => $s]) }}"><div class="ai-card ai-tile"><div class="l">{{ $s }}</div><div class="v">{{ $segments[$s]->n ?? 0 }}</div><div class="d">{{ $d }}</div></div></a></div>
    @endforeach
</div>
<div class="ai-card mb-3" style="height:auto">
    <form class="row g-2 mb-3" method="get">
        <div class="col-md-5"><input class="form-control" name="search" value="{{ request('search') }}" placeholder="Party or city" aria-label="Search party"></div>
        <div class="col-md-4"><select class="form-select" name="segment" aria-label="Group"><option value="">All parties</option>@foreach ($segments->keys() as $s)<option @selected(request('segment') === $s)>{{ $s }}</option>@endforeach</select></div>
        <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary flex-fill">Show</button><button class="btn btn-outline-secondary" name="export" value="csv" title="Download for Excel" aria-label="Download for Excel"><i class="bi bi-download"></i></button></div>
    </form>
    <div class="table-responsive"><table class="table table-hover"><thead><tr><th>Party</th><th>Group</th><th class="n">Last 12 months</th><th class="n">Growth</th><th>Why</th><th>Also suggest</th></tr></thead><tbody>
    @forelse ($rows as $r)<tr><td><strong>{{ $r->name }}</strong><div class="small-note">{{ collect([$r->city, $r->state])->filter()->implode(', ') }}</div></td><td>@include('ai._status', ['v' => $r->segment])</td><td class="n">{{ Fmt::money($r->last_12m) }}</td><td class="n">{{ Fmt::pct($r->growth, true) }}</td><td>{{ $r->reason }}</td><td>{{ ($suggest[$r->party] ?? collect())->pluck('name')->implode(', ') ?: '–' }}</td></tr>
    @empty<tr><td colspan="6">No party matches these filters.</td></tr>@endforelse
    </tbody></table></div>
    {{ $rows->links('pagination::bootstrap-5') }}
    <p class="small-note mt-3 mb-0">"Also suggest" shows products bought by similar parties. @isset($summary['hit_ai'])In a test on the last 3 months, {{ Fmt::pct($summary['hit_ai'], false, 1) }} of these suggestions were really bought, against {{ Fmt::pct($summary['hit_popular'] ?? null, false, 1) }} for simply suggesting the most popular products.@endisset</p>
</div>
<div class="ai-card" id="schemes" style="height:auto"><h2>Sales around scheme months</h2><p class="sub">Compared with the 3 months before each scheme. If sales fall in the month after, buyers may only have bought earlier. This is a link, not proof.</p>
    <div class="table-responsive"><table class="table"><thead><tr><th>Product</th><th class="n">Scheme months</th><th class="n">In the scheme month</th><th class="n">Month after</th><th class="n">Scheme sale, 12 months</th></tr></thead><tbody>
    @forelse ($schemes as $r)<tr><td><a href="{{ route('ai.product', $r->item) }}">{{ $r->name }}</a></td><td class="n">{{ $r->months }}</td><td class="n">{{ Fmt::pct($r->during, true) }}</td><td class="n">{{ Fmt::pct($r->after, true) }}</td><td class="n">{{ Fmt::money($r->scheme_value_12m) }}</td></tr>@empty<tr><td colspan="5">Not enough scheme months to compare.</td></tr>@endforelse
    </tbody></table></div></div>
@endsection

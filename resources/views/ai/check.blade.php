@extends('ai.layout')
@use('App\Services\Ai\Fmt')
@section('title', 'Data check')
@section('heading', 'Data check')
@section('intro', "Compare these totals with the ERP's own reports before anyone uses the results.")
@section('body')
<div class="row g-3">
    <div class="col-lg-8"><div class="ai-card"><h2>1. Monthly sales total</h2><p class="sub">Match "Counted as sale" with the ERP sales report for one finished month.</p>
        <div class="table-responsive"><table class="table"><thead><tr><th>Month</th><th class="n">Counted as sale</th><th class="n">Bill total</th><th class="n">Internal, left out</th><th class="n">Cancelled, left out</th><th class="n">Bill not found</th></tr></thead><tbody>
        @foreach ($months as $m)<tr><td class="text-nowrap">{{ Fmt::month($m->month) }}</td><td class="n"><strong>₹{{ Fmt::num($m->sale_value) }}</strong></td><td class="n">₹{{ Fmt::num($m->head_value) }}</td><td class="n">₹{{ Fmt::num($m->internal_value) }}</td><td class="n">₹{{ Fmt::num($m->cancelled_value) }}</td><td class="n">₹{{ Fmt::num($m->unmatched_value) }}</td></tr>@endforeach
        </tbody></table></div><p class="small-note mb-0">"Counted as sale" adds the product lines; "Bill total" adds the bill headers, so tax or freight can make them differ.</p></div></div>
    <div class="col-lg-4"><div class="ai-card"><h2>2. Rules to confirm</h2><ul class="mb-3 mt-2 ps-3">
        <li class="mb-2">Bills with FLAG = {{ implode(', ', config('ai.cancelled_flags')) ?: 'none' }} are treated as cancelled.</li>
        <li class="mb-2">Parties with the depot flag are internal, except names starting with {{ implode(', ', config('ai.external_names')) }}.</li>
        <li class="mb-2">The "gr" tables hold {{ Fmt::num($returns->q) }} units in 12 months. They are shown, but not subtracted from sales.</li>
        <li class="mb-2">Stock = opening + received − issued for the current year.</li>
        <li>{{ $noRecipe }} selling products have no recipe in the ERP.</li></ul>
        <p class="small-note mb-0">These rules can be changed in config/ai.php.</p></div></div>
    <div class="col-lg-6"><div class="ai-card"><h2>3. Stock of the top products</h2><p class="sub">Compare with the ERP stock report.</p><table class="table"><thead><tr><th>Product</th><th class="n">Usable</th><th class="n">Expired</th></tr></thead><tbody>@foreach ($stock as $r)<tr><td>{{ $r->name }}<div class="small-note">{{ $r->item }}</div></td><td class="n">{{ Fmt::num($r->stock) }} {{ $r->um }}</td><td class="n">{{ Fmt::num($r->expired) }}</td></tr>@endforeach</tbody></table></div></div>
    <div class="col-lg-6"><div class="ai-card"><h2>4. Tables and dates</h2><p class="sub">Rows with a date outside the table's own year are not used.</p>
        <div class="table-responsive"><table class="table"><thead><tr><th>Table</th><th>Year</th><th class="n">Rows in year</th><th class="n">Wrong date</th></tr></thead><tbody>@forelse ($tables as $t)<tr><td>{{ $t->tbl }}</td><td>{{ $t->year }}</td><td class="n">{{ Fmt::num($t->in_year) }}</td><td class="n">{{ Fmt::num($t->outside) }}</td></tr>@empty<tr><td colspan="4">Shown after reading the real ERP.</td></tr>@endforelse</tbody></table></div>
        @foreach ($log as $l)<div class="alert alert-{{ $l->level === 'problem' ? 'danger' : 'light' }} mb-2">{{ $l->message }}</div>@endforeach</div></div>
</div>
@endsection

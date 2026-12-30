@extends('ai.layout')
@use('App\Services\Ai\Fmt')
@section('title', 'Materials')
@section('heading', 'Herbs and packing needed')
@section('intro', 'Calculated from the ERP recipes for the suggested production. Ready semi-finished stock is used first.')
@section('body')
<div class="ai-card">
    <form class="row g-2 mb-3 align-items-center" method="get">
        <div class="col-md-5"><input class="form-control" name="search" value="{{ request('search') }}" placeholder="Material name or code" aria-label="Search material"></div>
        <div class="col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="short" value="1" @checked(request('short'))> Only short materials ({{ $short }} of {{ $total }})</label></div>
        <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary flex-fill">Show</button><button class="btn btn-outline-secondary" name="export" value="csv" title="Download for Excel" aria-label="Download for Excel"><i class="bi bi-download"></i></button></div>
    </form>
    <div class="table-responsive"><table class="table table-hover"><thead><tr><th>Material</th><th class="n">Needed</th><th class="n">Usable stock</th><th class="n">Short by</th><th>Unit</th><th class="n">Products</th><th></th></tr></thead><tbody>
        @forelse ($rows as $r)
            <tr><td>{{ $r->name }}<div class="small-note">{{ $r->item }}</div></td><td class="n">{{ Fmt::num($r->need, 1) }}</td><td class="n">{{ Fmt::num($r->stock, 1) }}</td><td class="n"><strong>{{ $r->short > 0 ? Fmt::num($r->short, 1) : '–' }}</strong></td><td>{{ $r->um }}</td><td class="n">{{ $r->products }}</td>
                <td>@if ($r->unit_check)<span class="st st-warn"><i class="bi bi-exclamation-triangle"></i>Check unit</span>@elseif ($r->short > 0)<span class="st st-bad"><i class="bi bi-exclamation-octagon"></i>Short</span>@else<span class="st st-good"><i class="bi bi-check-circle"></i>Enough</span>@endif</td></tr>
        @empty<tr><td colspan="7">No material need was calculated.</td></tr>@endforelse
    </tbody></table></div>
    {{ $rows->links('pagination::bootstrap-5') }}
</div>
@endsection

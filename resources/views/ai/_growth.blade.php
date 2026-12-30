<div class="table-responsive"><table class="table"><thead><tr><th>{{ $first }}</th><th class="n">Last 12 months</th><th class="n">Last 3 months vs last year</th></tr></thead><tbody>
@forelse ($rows as $r)<tr><td>@isset($r->item)<a href="{{ route('ai.product', $r->item) }}">{{ $r->name }}</a>@else{{ $r->name ?? $r->category ?? $r->div }}@endisset</td><td class="n">{{ \App\Services\Ai\Fmt::money($r->value_12m ?? $r->last_12m) }}</td><td class="n"><i class="bi bi-{{ ($r->growth ?? 0) < 0 ? 'arrow-down' : 'arrow-up' }}" style="color:{{ ($r->growth ?? 0) < 0 ? '#b42318' : '#18794e' }}"></i> {{ \App\Services\Ai\Fmt::pct($r->growth, true) }}</td></tr>
@empty<tr><td colspan="3">Nothing to show.</td></tr>@endforelse
</tbody></table></div>

<div class="key"><span><i style="color:#2a78d6"></i>Actual sale</span><span><i class="dash" style="color:#eb6834"></i>Forecast</span></div>
<div class="chart"><canvas id="sales" role="img" aria-label="Monthly sale value with forecast"></canvas></div>
@push('charts')
<script>
(() => {
    const m = @json($months->slice(-40)->values());
    const last = m.map(r => r.kind).lastIndexOf('actual');
    new Chart(document.getElementById('sales'), { type: 'line', data: { labels: m.map(r => AI.month(r.month)), datasets: [
        AI.line('Actual sale', m.map(r => r.kind === 'actual' ? r.value : null), AI.blue),
        AI.line('Forecast', m.map((r, i) => i > last ? r.value : null), AI.orange, { borderDash: [6, 4], pointRadius: 3 }),
    ] }, options: AI.options(AI.money) });
})();
</script>
@endpush

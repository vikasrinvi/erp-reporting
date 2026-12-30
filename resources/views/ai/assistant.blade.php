@extends('ai.layout')
@section('title', 'Ask')
@section('heading', 'Ask in Hindi or English')
@section('intro', 'हिंदी या अंग्रेज़ी में पूछें। उत्तर आपके ERP डेटा से आते हैं और डेटा इस कंप्यूटर से बाहर नहीं जाता।')
@push('styles')
<style>
    #chat { min-height: 260px; max-height: 46vh; overflow-y: auto; display: flex; flex-direction: column; gap: 14px; padding: 4px; }
    .q { align-self: flex-end; background: #273b63; color: #fff; border-radius: 14px 14px 4px 14px; padding: 10px 15px; max-width: 80%; }
    .a { align-self: flex-start; background: #f5f7fb; border-radius: 14px 14px 14px 4px; padding: 13px 16px; max-width: 95%; }
    .a table { background: #fff; margin-top: 10px; }
    .ex { display: flex; flex-wrap: wrap; gap: 8px; }
    .ex button { background: #fff; border: 1px solid #cfd6e2; border-radius: 20px; padding: 7px 14px; }
    .ex button:hover { background: #eef2f8; }
</style>
@endpush
@section('body')
<div class="ai-card">
    <div id="chat" aria-live="polite"><div class="a">Ask about production, stock, sales or parties.<br>उत्पादन, स्टॉक, बिक्री या पार्टियों के बारे में पूछें।<div class="ex mt-3">@foreach ($examples as $e)<button type="button">{{ $e }}</button>@endforeach</div></div></div>
    <form id="ask" class="d-flex gap-2 mt-3"><input class="form-control form-control-lg" name="question" maxlength="300" autocomplete="off" placeholder="अपना सवाल लिखें / Type your question" aria-label="Your question" required autofocus><button class="btn btn-primary btn-lg px-4">पूछें</button></form>
    <p class="small-note mt-2 mb-0">It answers a fixed set of about 20 kinds of questions and never guesses a number.</p>
</div>
@endsection
@push('charts')
<script>
(() => {
    const chat = document.getElementById('chat'), form = document.getElementById('ask'), input = form.question;
    const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };
    const examples = list => { const box = el('div', 'ex mt-2'); list.forEach(t => box.append(Object.assign(el('button', '', t), { type: 'button' }))); return box; };
    async function ask(q) {
        chat.append(el('div', 'q', q));
        const a = el('div', 'a', '…'); chat.append(a); chat.scrollTop = chat.scrollHeight;
        try {
            const r = await fetch(@json(route('ai.ask')), { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) }, body: JSON.stringify({ question: q }) });
            if (!r.ok) throw new Error(r.status === 419 ? 'Please reload the page and log in again.' : 'The question could not be answered. Please try again.');
            const d = await r.json(); a.textContent = ''; a.append(el('div', '', d.text));
            if (d.suggest) a.append(examples(d.suggest));
            if (d.table) {
                const w = el('div', 'table-responsive'), t = el('table', 'table table-sm mb-0'), h = t.createTHead().insertRow();
                d.table.head.forEach(x => h.append(el('th', '', x)));
                const b = t.createTBody(); d.table.rows.forEach(r => { const tr = b.insertRow(); r.forEach(c => tr.append(el('td', '', c))); });
                w.append(t); a.append(w);
            }
            const foot = el('div', 'small-note mt-2', d.source || '');
            if (d.link) { const l = el('a', 'ms-2', 'Open details / विवरण देखें'); l.href = d.link; foot.append(l); }
            a.append(foot);
        } catch (e) { a.textContent = e.message; }
        chat.scrollTop = chat.scrollHeight;
    }
    form.addEventListener('submit', e => { e.preventDefault(); const q = input.value.trim(); if (q) { input.value = ''; ask(q); } });
    chat.addEventListener('click', e => { if (e.target.matches('.ex button')) ask(e.target.textContent); });
})();
</script>
@endpush

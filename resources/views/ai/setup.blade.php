@extends('ai.layout')
@section('title', 'AI & Analytics')
@section('heading', 'AI & Analytics is not ready yet')
@section('intro', 'No results have been calculated on this computer.')
@section('body')
<div class="ai-card">
    <h2>Run one of these in the project folder</h2>
    <p class="mt-3 mb-1"><strong>Try it with made-up data:</strong></p><pre class="bg-light p-3 rounded">php artisan ai:refresh --demo</pre>
    <p class="mb-1"><strong>Use your ERP data (read only):</strong></p><pre class="bg-light p-3 rounded">php artisan ai:refresh</pre>
    <p class="small-note mb-0">The full steps are in docs/AI_SETUP.md. All data stays on this computer.</p>
</div>
@endsection

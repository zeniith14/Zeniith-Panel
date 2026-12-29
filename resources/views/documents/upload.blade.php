@extends('layouts.app')

@section('title', 'Carica documento')

@section('content')
    <a href="{{ route('documents.index') }}" class="text-sm font-medium text-brand-600">← Torna ai documenti</a>
    <h2 class="mt-4 text-xl font-light text-ink-800">Carica documento</h2>
    <p class="text-sm text-ink-500">Per file già pronti (schema funzionale, ordine di acquisto scansionato, ...). Il cliente è facoltativo: puoi associarlo più tardi da "Documenti non associati".</p>
    @if ($errors->any())<div class="mt-4 rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('documents.upload.store') }}" enctype="multipart/form-data" class="mt-6 grid gap-3 rounded-2xl border border-ink-200 bg-white p-5 shadow-sm md:grid-cols-2">
        @csrf
        <input name="title" required placeholder="Titolo del documento" value="{{ old('title') }}" class="rounded-xl border border-ink-200 p-2.5 md:col-span-2">
        <select name="type" required class="rounded-xl border border-ink-200 p-2.5">
            <option value="network_diagram">Schema funzionale</option>
            <option value="purchase_order">Ordine di acquisto</option>
            <option value="quote">Preventivo</option>
            <option value="contract">Contratto</option>
            <option value="invoice">Fattura</option>
            <option value="other">Altro</option>
        </select>
        <select name="customer_id" class="rounded-xl border border-ink-200 p-2.5">
            <option value="">Nessun cliente (associa dopo)</option>
            @foreach ($customers as $customer)
                <option value="{{ $customer->id }}" @selected(old('customer_id') == $customer->id)>{{ $customer->name }}</option>
            @endforeach
        </select>
        <input type="file" name="file" required accept="{{ collect(config('documents.extensions'))->map(fn ($extension) => '.'.$extension)->implode(',') }}" class="rounded-xl border border-ink-200 p-2.5 md:col-span-2">
        <button class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white md:col-span-2">Carica</button>
    </form>
@endsection

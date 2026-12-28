@extends('layouts.app')

@section('title', 'Documenti non associati')

@section('content')
    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-xl font-light text-ink-800">Documenti non associati</h2>
            <p class="text-sm text-ink-500">Documenti caricati senza cliente: associali qui appena sai a chi appartengono.</p>
        </div>
        <a href="{{ route('documents.upload.create') }}" class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white">Carica documento</a>
    </div>
    @if (session('status'))<div class="mt-4 rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="mt-4 rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

    <div class="mt-6 space-y-3">
        @forelse ($documents as $document)
            <form method="POST" action="{{ route('documents.associate', $document) }}" class="flex flex-wrap items-center gap-3 rounded-2xl border border-ink-200 bg-white p-4 shadow-sm">
                @csrf
                <div class="min-w-[200px] flex-1">
                    <p class="font-medium text-ink-900">{{ $document->title }}</p>
                    <p class="text-xs text-ink-500">{{ $document->type }} · caricato il {{ $document->created_at->format('d/m/Y') }}</p>
                </div>
                <select name="customer_id" required class="rounded-xl border border-ink-200 p-2.5">
                    <option value="">Associa a...</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer->id }}">{{ $customer->name }}</option>
                    @endforeach
                </select>
                <button class="rounded-lg bg-ink-800 px-3 py-2 text-sm text-white">Associa</button>
            </form>
        @empty
            <p class="rounded-2xl border border-ink-200 bg-white p-5 text-center text-sm text-ink-400">Nessun documento non associato.</p>
        @endforelse
    </div>

    <div class="mt-4">{{ $documents->links() }}</div>
@endsection

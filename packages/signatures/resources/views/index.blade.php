@extends('layouts.app')

@section('title', 'Firme elettroniche')

@section('content')
@php
    $statusColors = [
        'pending' => 'bg-warning-50 text-warning-700',
        'partially_signed' => 'bg-brand-50 text-brand-700',
        'completed' => 'bg-success-50 text-success-700',
        'declined' => 'bg-critical-50 text-critical-700',
        'cancelled' => 'bg-ink-100 text-ink-500',
        'expired' => 'bg-critical-50 text-critical-600',
    ];
@endphp
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Firme elettroniche</h1>
            <p class="mt-0.5 text-sm text-ink-500">Invia documenti dall'archivio da firmare con link pubblico sicuro, audit trail e certificato PDF.</p>
        </div>
        @can('signatures.create')
            <a href="{{ route('signatures.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                <x-icon name="plus" class="h-4 w-4" />
                Nuova richiesta di firma
            </a>
        @endcan
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif

    <div class="mb-5 grid grid-cols-3 gap-4">
        <div class="rounded-xl border border-warning-100 bg-warning-50/40 p-3">
            <p class="text-xs uppercase tracking-wide text-warning-700">In attesa</p>
            <p class="mt-1 text-lg font-semibold text-warning-900">{{ $counts['pending'] }}</p>
        </div>
        <div class="rounded-xl border border-success-100 bg-success-50/40 p-3">
            <p class="text-xs uppercase tracking-wide text-success-700">Completate</p>
            <p class="mt-1 text-lg font-semibold text-success-900">{{ $counts['completed'] }}</p>
        </div>
        <div class="rounded-xl border border-critical-100 bg-critical-50/40 p-3">
            <p class="text-xs uppercase tracking-wide text-critical-600">Rifiutate</p>
            <p class="mt-1 text-lg font-semibold text-critical-800">{{ $counts['declined'] }}</p>
        </div>
    </div>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2">
            @foreach (['' => 'Tutte', ...$statuses] as $key => $label)
                <a
                    href="{{ route('signatures.index', array_filter(['status' => $key, 'q' => $search])) }}"
                    class="rounded-full px-3 py-1.5 text-xs font-medium {{ $currentStatus === $key ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}"
                >{{ $label }}</a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('signatures.index') }}" class="flex gap-2">
            @if ($currentStatus)<input type="hidden" name="status" value="{{ $currentStatus }}" />@endif
            <input type="search" name="q" value="{{ $search }}" placeholder="Cerca codice, titolo, firmatario…" class="rounded-xl border border-ink-200 bg-white px-3 py-1.5 text-xs" />
            <button type="submit" class="rounded-xl bg-ink-100 px-3 py-1.5 text-xs font-medium text-ink-700">Cerca</button>
        </form>
    </div>

    <div class="overflow-x-auto rounded-2xl border border-ink-100 bg-white">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-400">
                <tr>
                    <th class="px-4 py-2.5">Codice</th>
                    <th class="px-4 py-2.5">Documento</th>
                    <th class="px-4 py-2.5">Firmatari</th>
                    <th class="px-4 py-2.5">Scadenza</th>
                    <th class="px-4 py-2.5">Stato</th>
                    <th class="px-4 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse ($requests as $req)
                    @php($eff = $req->effectiveStatus())
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-brand-700">
                            <a href="{{ route('signatures.show', $req) }}" class="hover:underline">{{ $req->code }}</a>
                        </td>
                        <td class="px-4 py-3">
                            <a href="{{ route('signatures.show', $req) }}" class="font-medium text-ink-900 hover:underline">{{ $req->title }}</a>
                            @if ($req->customer)
                                <span class="block text-xs text-ink-500">{{ $req->customer->name }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-ink-600">
                            {{ $req->signers->where('status', 'signed')->count() }}/{{ $req->signers->count() }} firmati
                            <span class="block text-ink-400">{{ $req->signers->pluck('name')->implode(', ') }}</span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-xs text-ink-500">{{ $req->expires_at?->toDisplayTimezone()->format('d/m/Y') ?? '—' }}</td>
                        <td class="whitespace-nowrap px-4 py-3">
                            <span class="zn-badge {{ $statusColors[$eff] ?? 'bg-ink-100 text-ink-600' }}">{{ $statuses[$eff] ?? $eff }}</span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <a href="{{ route('signatures.show', $req) }}" class="text-xs font-medium text-brand-600 hover:underline">Apri</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-sm text-ink-400">Nessuna richiesta di firma.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $requests->links() }}</div>
</div>
@endsection

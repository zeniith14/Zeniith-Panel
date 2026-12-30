@extends('layouts.app')

@section('title', 'Note Spese')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Note Spese</h1>
            <p class="text-sm text-ink-500">Trasferte, giustificativi allegati, approvazioni e rimborsi.</p>
        </div>
        <button type="button" @click="$dispatch('open-modal', 'new-expense')" class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
            <x-icon name="plus" class="h-4 w-4" />
            Nuova nota spese
        </button>
    </div>

    @include('hr::partials.nav')

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach (['' => 'Tutte', ...$statuses] as $k => $label)
            <a href="{{ route('hr.expenses.index', array_filter(['status' => $k])) }}" class="rounded-full px-3 py-1.5 text-xs font-medium {{ $currentStatus === $k ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}">{{ $label }}</a>
        @endforeach
    </div>

    <div class="overflow-x-auto rounded-2xl border border-ink-100 bg-white">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-400">
                <tr>
                    <th class="px-4 py-2.5">Codice</th>
                    <th class="px-4 py-2.5">Dipendente</th>
                    <th class="px-4 py-2.5">Titolo / Cliente</th>
                    <th class="px-4 py-2.5 text-right">Totale</th>
                    <th class="px-4 py-2.5">Stato</th>
                    <th class="px-4 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @php
                    $colors = ['draft' => 'bg-ink-100 text-ink-600', 'submitted' => 'bg-warning-50 text-warning-700', 'approved' => 'bg-brand-50 text-brand-700', 'rejected' => 'bg-critical-50 text-critical-700', 'reimbursed' => 'bg-success-50 text-success-700'];
                @endphp
                @forelse ($reports as $rep)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-brand-700">
                            <a href="{{ route('hr.expenses.show', $rep) }}" class="hover:underline">{{ $rep->code }}</a>
                        </td>
                        <td class="px-4 py-3 font-medium text-ink-900">{{ $rep->employee->fullName() }}</td>
                        <td class="px-4 py-3">
                            <a href="{{ route('hr.expenses.show', $rep) }}" class="text-ink-800 hover:underline">{{ $rep->title }}</a>
                            <span class="block text-xs text-ink-400">{{ $rep->items_count }} voci{{ $rep->customer ? " · Cliente: {$rep->customer->name}" : '' }}</span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-ink-900">€ {{ number_format((float) $rep->total_amount, 2, ',', '.') }}</td>
                        <td class="px-4 py-3"><span class="zn-badge {{ $colors[$rep->status] ?? 'bg-ink-100 text-ink-600' }}">{{ $statuses[$rep->status] ?? $rep->status }}</span></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right"><a href="{{ route('hr.expenses.show', $rep) }}" class="text-xs font-medium text-brand-600 hover:underline">Apri</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-sm text-ink-400">Nessuna nota spese.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $reports->links() }}</div>
</div>

<x-modal name="new-expense" max-width="lg">
    <form method="POST" action="{{ route('hr.expenses.store') }}">
        @csrf
        <div class="border-b border-ink-100 px-6 py-4"><h3 class="text-base font-semibold text-ink-900">Nuova nota spese</h3></div>
        <div class="space-y-3 px-6 py-5">
            @if ($employees->count() > 1 || ($canViewAll && $employees->isNotEmpty()))
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Dipendente *</label>
                    <select name="employee_id" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        @foreach ($employees as $emp)
                            <option value="{{ $emp->id }}" @selected($myEmployee?->id === $emp->id)>{{ $emp->fullName() }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label class="mb-1 block text-xs font-medium text-ink-700">Titolo *</label>
                <input type="text" name="title" required maxlength="200" placeholder="es. Trasferta cliente Milano - Giugno" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-ink-700">Cliente collegato (facoltativo, per rifatturazione)</label>
                <select name="customer_id" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                    <option value="">Nessuno (spesa interna)</option>
                    @foreach ($customers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Periodo dal</label>
                    <input type="date" name="period_from" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Periodo al</label>
                    <input type="date" name="period_to" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
            </div>
        </div>
        <div class="flex justify-end gap-2 border-t border-ink-100 px-6 py-4">
            <button type="button" @click="$dispatch('close-modal', 'new-expense')" class="rounded-xl px-4 py-2 text-sm text-ink-600">Annulla</button>
            <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Crea nota spese</button>
        </div>
    </form>
</x-modal>
@endsection

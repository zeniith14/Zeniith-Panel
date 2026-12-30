@extends('layouts.app')

@section('title', 'Ferie e Permessi')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Ferie e Permessi</h1>
            <p class="text-sm text-ink-500">Saldi residui, richieste di assenza e approvazioni.</p>
        </div>
        <button type="button" @click="$dispatch('open-modal', 'new-leave')" class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
            <x-icon name="plus" class="h-4 w-4" />
            Nuova richiesta
        </button>
    </div>

    @include('hr::partials.nav')

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    @if ($myBalances->isNotEmpty())
        <div class="mb-5 grid grid-cols-2 gap-4 sm:grid-cols-4">
            @foreach ($myBalances as $b)
                <div class="rounded-xl border border-ink-100 bg-white p-3">
                    <p class="text-xs uppercase tracking-wide text-ink-400">Mie {{ $b['type']->name }} {{ $year }}</p>
                    <p class="mt-1 text-lg font-semibold text-ink-900">{{ $b['remaining'] }} {{ $b['type']->unitLabel() }}</p>
                    <p class="text-[11px] text-ink-500">Usate: {{ $b['used'] }} · In attesa: {{ $b['pending'] }}</p>
                </div>
            @endforeach
        </div>
    @endif

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach (['' => 'Tutte', ...$statuses] as $k => $label)
            <a href="{{ route('hr.leaves.index', array_filter(['status' => $k, 'employee_id' => $currentEmployeeId])) }}" class="rounded-full px-3 py-1.5 text-xs font-medium {{ $currentStatus === $k ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}">{{ $label }}</a>
        @endforeach
    </div>

    <div class="overflow-x-auto rounded-2xl border border-ink-100 bg-white">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-400">
                <tr>
                    <th class="px-4 py-2.5">Dipendente</th>
                    <th class="px-4 py-2.5">Tipo</th>
                    <th class="px-4 py-2.5">Periodo</th>
                    <th class="px-4 py-2.5">Quantità</th>
                    <th class="px-4 py-2.5">Stato</th>
                    <th class="px-4 py-2.5 text-right">Azioni</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @php
                    $colors = ['pending' => 'bg-warning-50 text-warning-700', 'approved' => 'bg-success-50 text-success-700', 'rejected' => 'bg-critical-50 text-critical-700', 'cancelled' => 'bg-ink-100 text-ink-500'];
                @endphp
                @forelse ($requests as $lr)
                    <tr>
                        <td class="px-4 py-3 font-medium text-ink-900">
                            {{ $lr->employee->fullName() }}
                            @if ($lr->employee->department)<span class="block text-xs font-normal text-ink-400">{{ $lr->employee->department->name }}</span>@endif
                        </td>
                        <td class="px-4 py-3 text-xs text-ink-700">
                            {{ $lr->leaveType->name }}
                            @if ($lr->reason)<span class="block text-ink-400">{{ \Illuminate\Support\Str::limit($lr->reason, 60) }}</span>@endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-xs text-ink-600">{{ $lr->start_date->format('d/m/Y') }} – {{ $lr->end_date->format('d/m/Y') }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-xs font-medium text-ink-800">{{ rtrim(rtrim((string) $lr->quantity, '0'), '.') }} {{ $lr->leaveType->unitLabel() }}</td>
                        <td class="px-4 py-3">
                            <span class="zn-badge {{ $colors[$lr->status] ?? 'bg-ink-100 text-ink-600' }}">{{ $statuses[$lr->status] ?? $lr->status }}</span>
                            @if ($lr->decision_note)<span class="mt-0.5 block text-[11px] text-ink-400">{{ $lr->decision_note }}</span>@endif
                        </td>
                        <td class="space-x-2 whitespace-nowrap px-4 py-3 text-right text-xs">
                            @can('hr.approve_leaves')
                                @if ($lr->status === 'pending')
                                    <form method="POST" action="{{ route('hr.leaves.decide', $lr) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="decision" value="approved" />
                                        <button type="submit" class="font-semibold text-success-700 hover:underline">Approva</button>
                                    </form>
                                    <form method="POST" action="{{ route('hr.leaves.decide', $lr) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="decision" value="rejected" />
                                        <button type="submit" class="font-semibold text-critical-600 hover:underline">Rifiuta</button>
                                    </form>
                                @endif
                            @endcan
                            @if ($lr->status === 'pending')
                                <form method="POST" action="{{ route('hr.leaves.cancel', $lr) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="text-ink-500 hover:underline">Annulla</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-sm text-ink-400">Nessuna richiesta di assenza.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $requests->links() }}</div>
</div>

<x-modal name="new-leave" max-width="lg">
    <form method="POST" action="{{ route('hr.leaves.store') }}">
        @csrf
        <div class="border-b border-ink-100 px-6 py-4"><h3 class="text-base font-semibold text-ink-900">Richiedi ferie o permesso</h3></div>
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
                <label class="mb-1 block text-xs font-medium text-ink-700">Tipo assenza *</label>
                <select name="leave_type_id" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                    @foreach ($leaveTypes as $lt)
                        <option value="{{ $lt->id }}">{{ $lt->name }} ({{ $lt->unitLabel() }})</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Dal *</label>
                    <input type="date" name="start_date" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Al *</label>
                    <input type="date" name="end_date" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Quantità (gg/ore)</label>
                    <input type="number" step="0.5" min="0.5" name="quantity" value="{{ old('quantity') }}" placeholder="Automatica" aria-describedby="quantity-help" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
            </div>
            <p id="quantity-help" class="text-xs text-ink-500">Per le assenze a giorni, lasciando vuoto si contano i giorni lavorativi senza weekend e festività nazionali.</p>
            <div>
                <label class="mb-1 block text-xs font-medium text-ink-700">Motivo / Note</label>
                <textarea name="reason" rows="2" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm"></textarea>
            </div>
        </div>
        <div class="flex justify-end gap-2 border-t border-ink-100 px-6 py-4">
            <button type="button" @click="$dispatch('close-modal', 'new-leave')" class="rounded-xl px-4 py-2 text-sm text-ink-600">Annulla</button>
            <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Invia richiesta</button>
        </div>
    </form>
</x-modal>
@endsection

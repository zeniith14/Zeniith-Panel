@extends('layouts.app')

@section('title', 'Calendario assenze')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Calendario assenze — {{ $month->translatedFormat('F Y') }}</h1>
            <p class="text-sm text-ink-500">Panoramica mensile delle assenze approvate e in attesa di approvazione.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('hr.leaves.calendar', ['month' => $prevMonth]) }}" class="rounded-xl border border-ink-200 bg-white px-3 py-1.5 text-xs font-medium text-ink-700 hover:bg-ink-50">← Mese prec.</a>
            <a href="{{ route('hr.leaves.calendar', ['month' => $nextMonth]) }}" class="rounded-xl border border-ink-200 bg-white px-3 py-1.5 text-xs font-medium text-ink-700 hover:bg-ink-50">Mese succ. →</a>
        </div>
    </div>

    @include('hr::partials.nav')

    <div class="overflow-hidden rounded-2xl border border-ink-100 bg-white">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-400">
                <tr>
                    <th class="px-4 py-2.5">Dipendente</th>
                    <th class="px-4 py-2.5">Reparto</th>
                    <th class="px-4 py-2.5">Tipo</th>
                    <th class="px-4 py-2.5">Date</th>
                    <th class="px-4 py-2.5">Stato</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse ($leaves as $lr)
                    <tr>
                        <td class="px-4 py-3 font-medium text-ink-900">{{ $lr->employee->fullName() }}</td>
                        <td class="px-4 py-3 text-xs text-ink-500">{{ $lr->employee->department?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-xs text-ink-700">{{ $lr->leaveType->name }} ({{ $lr->quantity }} {{ $lr->leaveType->unitLabel() }})</td>
                        <td class="whitespace-nowrap px-4 py-3 text-xs text-ink-600">{{ $lr->start_date->format('d/m/Y') }} – {{ $lr->end_date->format('d/m/Y') }}</td>
                        <td class="px-4 py-3">
                            <span class="zn-badge {{ $lr->status === 'approved' ? 'bg-success-50 text-success-700' : 'bg-warning-50 text-warning-700' }}">
                                {{ \Modules\Hr\Models\LeaveRequest::STATUSES[$lr->status] ?? $lr->status }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-6 text-center text-sm text-ink-400">Nessuna assenza programmata in questo mese.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

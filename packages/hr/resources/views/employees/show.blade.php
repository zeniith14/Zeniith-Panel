@extends('layouts.app')

@section('title', "{$employee->code} — {$employee->fullName()}")

@section('content')
<div class="mx-auto max-w-5xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('hr.employees.index') }}" class="text-xs font-medium text-brand-600 hover:underline">Dipendenti</a>
            <h1 class="mt-1 text-xl font-semibold text-ink-900">{{ $employee->fullName() }} <span class="font-mono text-sm font-normal text-ink-400">({{ $employee->code }})</span></h1>
            <p class="text-sm text-ink-500">{{ $employee->job_title ?: 'Mansione non indicata' }}{{ $employee->department ? " · {$employee->department->name}" : '' }}</p>
        </div>
        <span class="zn-badge {{ $employee->status === 'active' ? 'bg-success-50 text-success-700' : 'bg-ink-100 text-ink-600' }}">{{ $statuses[$employee->status] ?? $employee->status }}</span>
    </div>

    @include('hr::partials.nav')

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
        @foreach ($balances as $b)
            <div class="rounded-2xl border border-ink-100 bg-white p-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">{{ $b['type']->name }} ({{ $year }})</p>
                <p class="mt-1 text-xl font-semibold text-ink-900">{{ $b['remaining'] }} {{ $b['type']->unitLabel() }} <span class="text-xs font-normal text-ink-500">residui su {{ $b['allocated'] }}</span></p>
                <p class="mt-0.5 text-xs text-ink-500">Usati: {{ $b['used'] }} · In attesa: {{ $b['pending'] }}</p>
            </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="rounded-2xl border border-ink-100 bg-white p-5 text-sm">
                <h2 class="mb-3 font-semibold text-ink-900">Dati anagrafici e contratto</h2>
                <dl class="grid grid-cols-2 gap-3 text-xs">
                    <div><dt class="text-ink-400">Email</dt><dd class="font-medium text-ink-800">{{ $employee->email ?? '—' }}</dd></div>
                    <div><dt class="text-ink-400">Telefono</dt><dd class="font-medium text-ink-800">{{ $employee->phone ?? '—' }}</dd></div>
                    @can('hr.manage')
                        <div><dt class="text-ink-400">Codice fiscale</dt><dd class="font-mono text-ink-800">{{ $employee->fiscal_code ?? '—' }}</dd></div>
                    @endcan
                    <div><dt class="text-ink-400">Contratto</dt><dd class="font-medium text-ink-800">{{ $contractTypes[$employee->contract_type] ?? $employee->contract_type }}</dd></div>
                    <div><dt class="text-ink-400">Assunzione</dt><dd class="text-ink-800">{{ $employee->hired_at?->format('d/m/Y') ?? '—' }}</dd></div>
                    <div><dt class="text-ink-400">Responsabile</dt><dd class="text-ink-800">{{ $employee->manager?->fullName() ?? '—' }}</dd></div>
                    @can('hr.manage')
                        <div class="col-span-2"><dt class="text-ink-400">IBAN</dt><dd class="font-mono text-ink-800">{{ $employee->iban ?? '—' }}</dd></div>
                    @endcan
                </dl>
            </div>

            <div class="rounded-2xl border border-ink-100 bg-white p-5 text-sm">
                <h2 class="mb-3 font-semibold text-ink-900">Ultime richieste ferie e permessi</h2>
                @forelse ($employee->leaveRequests->take(10) as $lr)
                    <div class="flex items-center justify-between border-t border-ink-100 py-2 text-xs">
                        <div>
                            <strong>{{ $lr->leaveType->name }}</strong>
                            <span class="ml-1 text-ink-500">{{ $lr->start_date->format('d/m/Y') }} – {{ $lr->end_date->format('d/m/Y') }} ({{ $lr->quantity }} {{ $lr->leaveType->unitLabel() }})</span>
                        </div>
                        <span class="zn-badge bg-ink-100 text-ink-700">{{ \Modules\Hr\Models\LeaveRequest::STATUSES[$lr->status] ?? $lr->status }}</span>
                    </div>
                @empty
                    <p class="text-xs text-ink-400">Nessuna richiesta.</p>
                @endforelse
            </div>
        </div>

        <div class="space-y-6">
            @can('hr.manage')
                <div class="rounded-2xl border border-ink-100 bg-white p-5">
                    <h2 class="mb-3 text-sm font-semibold text-ink-900">Imposta monte annuale</h2>
                    <form method="POST" action="{{ route('hr.employees.allocations.store', $employee) }}" class="space-y-2.5 text-xs">
                        @csrf
                        <select name="leave_type_id" required class="w-full rounded-xl border border-ink-200 px-2.5 py-2">
                            @foreach ($leaveTypes->where('deducts_balance', true) as $lt)
                                <option value="{{ $lt->id }}">{{ $lt->name }} ({{ $lt->unitLabel() }})</option>
                            @endforeach
                        </select>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="number" name="year" value="{{ $year }}" required class="rounded-xl border border-ink-200 px-2.5 py-2" />
                            <input type="number" step="0.5" min="0" name="allocated" placeholder="Quantità" required class="rounded-xl border border-ink-200 px-2.5 py-2" />
                        </div>
                        <input type="text" name="note" placeholder="Nota (es. residuo anno prec.)" class="w-full rounded-xl border border-ink-200 px-2.5 py-2" />
                        <button type="submit" class="w-full rounded-xl bg-brand-600 py-2 font-semibold text-white">Aggiorna saldo</button>
                    </form>
                </div>
            @endcan

            <div class="rounded-2xl border border-ink-100 bg-white p-5 text-xs">
                <h2 class="mb-2 text-sm font-semibold text-ink-900">Documenti collegati</h2>
                @forelse ($linkedDocuments as $doc)
                    <a href="{{ route('documents.show', $doc) }}" class="block border-t border-ink-100 py-1.5 font-medium text-brand-600 hover:underline">{{ $doc->title }}</a>
                @empty
                    <p class="text-ink-400">Nessun documento collegato (collega da Documenti con codice {{ $employee->code }}).</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

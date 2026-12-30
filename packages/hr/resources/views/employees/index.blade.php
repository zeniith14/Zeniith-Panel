@extends('layouts.app')

@section('title', 'Dipendenti e Reparti')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Risorse Umane — Dipendenti</h1>
            <p class="text-sm text-ink-500">Anagrafiche dipendenti, reparti, contratti e collegamento agli account del pannello.</p>
        </div>
        @can('hr.manage')
            <div class="flex gap-2">
                <button type="button" @click="$dispatch('open-modal', 'new-department')" class="rounded-xl border border-ink-200 bg-white px-3.5 py-2 text-sm font-medium text-ink-700 hover:bg-ink-50">Nuovo reparto</button>
                <button type="button" @click="$dispatch('open-modal', 'new-employee')" class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                    <x-icon name="plus" class="h-4 w-4" />
                    Nuovo dipendente
                </button>
            </div>
        @endcan
    </div>

    @include('hr::partials.nav')

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('hr.employees.index', array_filter(['status' => $filters['status'], 'q' => $filters['q']])) }}" class="rounded-full px-3 py-1.5 text-xs font-medium {{ ! $filters['department_id'] ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}">Tutti i reparti</a>
            @foreach ($departments as $dept)
                <a href="{{ route('hr.employees.index', array_filter(['department_id' => $dept->id, 'status' => $filters['status'], 'q' => $filters['q']])) }}" class="rounded-full px-3 py-1.5 text-xs font-medium {{ (int) $filters['department_id'] === $dept->id ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}">
                    {{ $dept->name }} ({{ $dept->employees_count }})
                </a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('hr.employees.index') }}" class="flex gap-2">
            <select name="status" class="rounded-xl border border-ink-200 bg-white px-2.5 py-1.5 text-xs">
                <option value="">Tutti gli stati</option>
                @foreach ($statuses as $k => $label)<option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $label }}</option>@endforeach
            </select>
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cerca nome, matricola, mansione…" class="rounded-xl border border-ink-200 bg-white px-3 py-1.5 text-xs" />
            <button type="submit" class="rounded-xl bg-ink-800 px-3 py-1.5 text-xs font-medium text-white">Filtra</button>
        </form>
    </div>

    <div class="overflow-x-auto rounded-2xl border border-ink-100 bg-white">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-400">
                <tr>
                    <th class="px-4 py-2.5">Matricola</th>
                    <th class="px-4 py-2.5">Dipendente</th>
                    <th class="px-4 py-2.5">Reparto / Mansione</th>
                    <th class="px-4 py-2.5">Contratto</th>
                    <th class="px-4 py-2.5">Stato</th>
                    <th class="px-4 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse ($employees as $emp)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-brand-700">{{ $emp->code }}</td>
                        <td class="px-4 py-3">
                            <a href="{{ route('hr.employees.show', $emp) }}" class="font-medium text-ink-900 hover:text-brand-700 hover:underline">{{ $emp->fullName() }}</a>
                            <span class="block text-xs text-ink-500">{{ $emp->email ?? $emp->user?->email ?? '—' }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs text-ink-700">
                            {{ $emp->department?->name ?? '—' }}
                            @if ($emp->job_title)<span class="block text-ink-400">{{ $emp->job_title }}</span>@endif
                        </td>
                        <td class="px-4 py-3 text-xs text-ink-600">
                            {{ $contractTypes[$emp->contract_type] ?? $emp->contract_type }}
                            <span class="block text-ink-400">{{ rtrim(rtrim((string) $emp->weekly_hours, '0'), '.') }} h/sett.</span>
                        </td>
                        <td class="px-4 py-3">
                            <span class="zn-badge {{ $emp->status === 'active' ? 'bg-success-50 text-success-700' : ($emp->status === 'on_leave' ? 'bg-warning-50 text-warning-700' : 'bg-ink-100 text-ink-500') }}">
                                {{ $statuses[$emp->status] ?? $emp->status }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <a href="{{ route('hr.employees.show', $emp) }}" class="text-xs font-medium text-brand-600 hover:underline">Scheda</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-sm text-ink-400">Nessun dipendente registrato.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $employees->links() }}</div>
</div>

@can('hr.manage')
    <x-modal name="new-department" max-width="md">
        <form method="POST" action="{{ route('hr.departments.store') }}">
            @csrf
            <div class="border-b border-ink-100 px-6 py-4"><h3 class="text-base font-semibold text-ink-900">Nuovo reparto</h3></div>
            <div class="space-y-3 px-6 py-5">
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">Nome *</label>
                    <input type="text" name="name" required maxlength="120" placeholder="es. Area Tecnica" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">Codice</label>
                    <input type="text" name="code" maxlength="30" placeholder="TEC" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">Descrizione</label>
                    <input type="text" name="description" maxlength="500" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-ink-100 px-6 py-4">
                <button type="button" @click="$dispatch('close-modal', 'new-department')" class="rounded-xl px-4 py-2 text-sm text-ink-600">Annulla</button>
                <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Crea reparto</button>
            </div>
        </form>
    </x-modal>

    <x-modal name="new-employee" max-width="2xl">
        <form method="POST" action="{{ route('hr.employees.store') }}">
            @csrf
            <div class="border-b border-ink-100 px-6 py-4"><h3 class="text-base font-semibold text-ink-900">Nuovo dipendente</h3></div>
            <div class="grid grid-cols-1 gap-3 px-6 py-5 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Nome *</label>
                    <input type="text" name="first_name" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Cognome *</label>
                    <input type="text" name="last_name" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Email aziendale</label>
                    <input type="email" name="email" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Telefono</label>
                    <input type="text" name="phone" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Account pannello (self-service)</label>
                    <select name="user_id" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        <option value="">Nessuno</option>
                        @foreach ($users as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->email }})</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Reparto</label>
                    <select name="department_id" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        <option value="">Nessuno</option>
                        @foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Mansione</label>
                    <input type="text" name="job_title" placeholder="es. Tecnico sistemista" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Responsabile</label>
                    <select name="manager_id" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        <option value="">Nessuno</option>
                        @foreach ($allEmployees as $m)<option value="{{ $m->id }}">{{ $m->fullName() }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Tipo contratto *</label>
                    <select name="contract_type" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        @foreach ($contractTypes as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Data assunzione</label>
                    <input type="date" name="hired_at" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Ore settimanali *</label>
                    <input type="number" step="0.5" name="weekly_hours" value="40" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Ferie annue (gg) *</label>
                    <input type="number" step="0.5" name="annual_leave_days" value="26" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">ROL annui (ore) *</label>
                    <input type="number" step="0.5" name="annual_rol_hours" value="32" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Stato *</label>
                    <select name="status" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        @foreach ($statuses as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-ink-700">IBAN rimborsi</label>
                    <input type="text" name="iban" class="w-full rounded-xl border border-ink-200 px-3 py-2 font-mono text-sm" />
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-ink-100 px-6 py-4">
                <button type="button" @click="$dispatch('close-modal', 'new-employee')" class="rounded-xl px-4 py-2 text-sm text-ink-600">Annulla</button>
                <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Salva dipendente</button>
            </div>
        </form>
    </x-modal>
@endcan
@endsection

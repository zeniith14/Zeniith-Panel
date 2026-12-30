@extends('layouts.app')

@section('title', "Nota spese {$report->code}")

@section('content')
<div class="mx-auto max-w-5xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('hr.expenses.index') }}" class="text-xs font-medium text-brand-600 hover:underline">Note Spese</a>
            <h1 class="mt-1 text-xl font-semibold text-ink-900">{{ $report->code }} — {{ $report->title }}</h1>
            <p class="text-sm text-ink-500">
                Dipendente: <strong>{{ $report->employee->fullName() }}</strong>
                @if ($report->customer) · Cliente: <a href="{{ route('clients.show', $report->customer) }}" class="text-brand-600 hover:underline">{{ $report->customer->name }}</a>@endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="zn-badge bg-ink-100 text-ink-700">{{ \Modules\Hr\Models\ExpenseReport::STATUSES[$report->status] ?? $report->status }}</span>
            @if ($report->isEditable() && $report->items->isNotEmpty())
                <form method="POST" action="{{ route('hr.expenses.submit', $report) }}">
                    @csrf
                    <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-xs font-semibold text-white hover:bg-brand-700">Invia per approvazione</button>
                </form>
            @endif
            @can('hr.approve_expenses')
                @if ($report->status === 'submitted')
                    <form method="POST" action="{{ route('hr.expenses.decide', $report) }}" class="inline">
                        @csrf
                        <input type="hidden" name="decision" value="approved" />
                        <button type="submit" class="rounded-xl bg-success-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-success-700">Approva</button>
                    </form>
                    <form method="POST" action="{{ route('hr.expenses.decide', $report) }}" class="inline">
                        @csrf
                        <input type="hidden" name="decision" value="rejected" />
                        <button type="submit" class="rounded-xl bg-critical-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-critical-700">Respingi</button>
                    </form>
                @elseif ($report->status === 'approved')
                    <form method="POST" action="{{ route('hr.expenses.reimburse', $report) }}" class="flex items-center gap-2">
                        @csrf
                        <input type="text" name="payment_reference" placeholder="Rif. bonifico / cedolino" class="rounded-xl border border-ink-200 px-2.5 py-1.5 text-xs" />
                        <button type="submit" class="rounded-xl bg-success-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-success-700">Segna rimborsata</button>
                    </form>
                @endif
            @endcan
        </div>
    </div>

    @include('hr::partials.nav')

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <div class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-ink-100 bg-white p-3.5">
            <p class="text-xs uppercase tracking-wide text-ink-400">Totale nota spese</p>
            <p class="mt-1 text-lg font-semibold text-ink-900">€ {{ number_format((float) $report->total_amount, 2, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-brand-100 bg-brand-50/40 p-3.5">
            <p class="text-xs uppercase tracking-wide text-brand-700">Da rimborsare al dipendente</p>
            <p class="mt-1 text-lg font-semibold text-brand-900">€ {{ number_format((float) $report->reimbursableTotal(), 2, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-ink-100 bg-white p-3.5">
            <p class="text-xs uppercase tracking-wide text-ink-400">Rimborso</p>
            <p class="mt-1 text-sm font-medium text-ink-800">{{ $report->reimbursed_at ? $report->reimbursed_at->toDisplayTimezone()->format('d/m/Y').($report->payment_reference ? " ({$report->payment_reference})" : '') : 'In attesa' }}</p>
        </div>
    </div>

    <div class="mb-6 overflow-x-auto rounded-2xl border border-ink-100 bg-white">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-400">
                <tr>
                    <th class="px-4 py-2.5">Data</th>
                    <th class="px-4 py-2.5">Categoria</th>
                    <th class="px-4 py-2.5">Descrizione</th>
                    <th class="px-4 py-2.5">Pagamento</th>
                    <th class="px-4 py-2.5">Ricevuta</th>
                    <th class="px-4 py-2.5 text-right">Importo</th>
                    <th class="px-4 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse ($report->items as $item)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-2.5 text-xs text-ink-600">{{ $item->expense_date->format('d/m/Y') }}</td>
                        <td class="px-4 py-2.5 text-xs text-ink-700">{{ $item->category?->name ?? '—' }}</td>
                        <td class="px-4 py-2.5 text-ink-800">{{ $item->description }}</td>
                        <td class="px-4 py-2.5 text-xs text-ink-500">{{ $item->payment_source === 'company_card' ? 'Carta aziendale' : 'Personale' }}</td>
                        <td class="px-4 py-2.5 text-xs">
                            @if ($item->receipt_path)
                                <a href="{{ route('hr.expenses.items.receipt', [$report, $item]) }}" class="font-medium text-brand-600 hover:underline">{{ $item->receipt_name ?: 'Scarica' }}</a>
                            @else
                                <span class="text-ink-400">—</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-2.5 text-right font-semibold tabular-nums text-ink-900">€ {{ number_format((float) $item->amount, 2, ',', '.') }}</td>
                        <td class="whitespace-nowrap px-4 py-2.5 text-right">
                            @if ($report->isEditable())
                                <form method="POST" action="{{ route('hr.expenses.items.destroy', [$report, $item]) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-xs text-critical-600 hover:underline">Rimuovi</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-6 text-center text-sm text-ink-400">Nessuna voce aggiunta.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($report->isEditable())
        <form method="POST" action="{{ route('hr.expenses.items.store', $report) }}" enctype="multipart/form-data" class="rounded-2xl border border-ink-100 bg-white p-5">
            @csrf
            <h2 class="mb-3 text-sm font-semibold text-ink-900">Aggiungi voce di spesa</h2>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-6">
                <input type="date" name="expense_date" value="{{ \App\Support\LocalDate::today()->format('Y-m-d') }}" required class="rounded-xl border border-ink-200 px-3 py-2 text-sm sm:col-span-2" />
                <select name="category_id" class="rounded-xl border border-ink-200 px-3 py-2 text-sm sm:col-span-2">
                    <option value="">Categoria...</option>
                    @foreach ($categories as $cat)<option value="{{ $cat->id }}">{{ $cat->name }}</option>@endforeach
                </select>
                <input type="number" step="0.01" min="0.01" name="amount" required placeholder="Importo €" class="rounded-xl border border-ink-200 px-3 py-2 text-sm sm:col-span-2" />
                <input type="text" name="description" required maxlength="255" placeholder="Descrizione spesa (es. Pranzo cliente, Pedaggio A4)" class="rounded-xl border border-ink-200 px-3 py-2 text-sm sm:col-span-3" />
                <select name="payment_source" required class="rounded-xl border border-ink-200 px-3 py-2 text-sm sm:col-span-3">
                    @foreach ($paymentSources as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                </select>
                <div class="sm:col-span-4">
                    <label class="block text-xs text-ink-500">Ricevuta / Scontrino (PDF o immagine, facoltativo)
                        <input type="file" name="receipt" class="mt-1 block w-full text-xs text-ink-600" />
                    </label>
                </div>
                <div class="flex items-end justify-end sm:col-span-2">
                    <button type="submit" class="w-full rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Aggiungi voce</button>
                </div>
            </div>
        </form>
    @endif
</div>
@endsection

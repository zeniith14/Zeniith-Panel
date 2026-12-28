@extends('layouts.app')

@section('title', 'Fatturazione')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Fatturazione</h1>
            <p class="mt-0.5 text-sm text-ink-500">
                Scadenziario interno{{ $customer ? " — {$customer->name}" : '' }}. Non sostituisce la fatturazione fiscale (Danea).
            </p>
        </div>
        @can('billing.create')
            <button type="button" @click="$dispatch('open-modal', 'new-invoice')" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700">
                <x-icon name="plus" class="h-4 w-4" />
                Nuova fattura
            </button>
        @endcan
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif

    <div class="mb-5 grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="rounded-xl border border-ink-100 p-3">
            <p class="text-xs uppercase tracking-wide text-ink-400">Da incassare</p>
            <p class="mt-1 text-lg font-semibold text-ink-900">€ {{ number_format($totalUnpaid, 0, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-critical-100 bg-critical-50/40 p-3">
            <p class="text-xs uppercase tracking-wide text-critical-500">In ritardo</p>
            <p class="mt-1 text-lg font-semibold text-critical-700">€ {{ number_format($totalOverdue, 0, ',', '.') }}</p>
        </div>
    </div>

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach (['' => 'Tutte', 'unpaid' => 'Da pagare', 'overdue' => 'In ritardo', 'paid' => 'Pagate', 'cancelled' => 'Annullate'] as $value => $label)
            <a
                href="{{ route('billing.invoices.index', array_filter(['status' => $value, 'customer_id' => $currentCustomerId])) }}"
                class="rounded-full px-3 py-1.5 text-xs font-medium {{ $currentStatus === $value ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}"
            >{{ $label }}</a>
        @endforeach
    </div>

    <div class="overflow-hidden rounded-2xl border border-ink-100">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-400">
                <tr>
                    <th class="px-4 py-2.5">Cliente</th>
                    <th class="px-4 py-2.5">Descrizione</th>
                    <th class="px-4 py-2.5">Importo</th>
                    <th class="px-4 py-2.5">Saldo</th>
                    <th class="px-4 py-2.5">Scadenza</th>
                    <th class="px-4 py-2.5">Stato</th>
                    <th class="px-4 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @php
                    $statusColors = ['unpaid' => 'bg-ink-100 text-ink-600', 'overdue' => 'bg-critical-50 text-critical-700', 'paid' => 'bg-success-50 text-success-700', 'cancelled' => 'bg-ink-50 text-ink-400'];
                    $statusLabels = ['unpaid' => 'Da pagare', 'overdue' => 'In ritardo', 'paid' => 'Pagata', 'cancelled' => 'Annullata'];
                @endphp
                @forelse ($invoices as $invoice)
                    <tr>
                        <td class="px-4 py-3">
                            <a href="{{ route('clients.show', $invoice->customer) }}" class="font-medium text-brand-600 hover:underline">{{ $invoice->customer->name }}</a>
                        </td>
                        <td class="px-4 py-3 text-ink-700">{{ $invoice->description }}</td>
                        <td class="px-4 py-3 text-ink-700">€ {{ number_format($invoice->amount, 2, ',', '.') }}</td>
                        <td class="px-4 py-3 text-ink-700">€ {{ number_format($invoice->balance(), 2, ',', '.') }}</td>
                        <td class="px-4 py-3 text-ink-500">{{ $invoice->due_date?->format('d/m/Y') ?? '-' }}</td>
                        <td class="px-4 py-3">
                            <span class="zn-badge {{ $statusColors[$invoice->displayStatus()] }}">{{ $statusLabels[$invoice->displayStatus()] }}</span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @can('billing.edit')
                                @if ($invoice->status === 'unpaid')
                                    <button type="button" @click="$dispatch('open-modal', 'pay-invoice-{{ $invoice->id }}')" class="text-xs font-medium text-brand-600 hover:underline">Registra pagamento</button>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-6 text-center text-sm text-ink-400">Nessuna fattura.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $invoices->links() }}</div>
</div>

@can('billing.edit')
    @foreach ($invoices as $invoice)
        @if ($invoice->status === 'unpaid')
            <x-modal name="pay-invoice-{{ $invoice->id }}" max-width="md">
                <form method="POST" action="{{ route('billing.invoices.payments.store', $invoice) }}">
                    @csrf
                    <div class="border-b border-ink-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-ink-900">Registra pagamento — {{ $invoice->customer->name }}</h3>
                        <p class="mt-1 text-xs text-ink-500">Saldo residuo: € {{ number_format($invoice->balance(), 2, ',', '.') }}</p>
                    </div>
                    <div class="space-y-4 px-6 py-5">
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Importo *</label>
                                <input type="number" step="0.01" name="amount" value="{{ $invoice->balance() }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Data *</label>
                                <input type="date" name="paid_at" value="{{ now()->format('Y-m-d') }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                            </div>
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-medium text-ink-700">Metodo</label>
                            <input type="text" name="method" placeholder="Bonifico, contanti, ..." class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-6 py-4">
                        <button type="button" @click="$dispatch('close-modal', 'pay-invoice-{{ $invoice->id }}')" class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50">Annulla</button>
                        <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700">Registra</button>
                    </div>
                </form>
            </x-modal>
        @endif
    @endforeach
@endcan

@can('billing.create')
    <x-modal name="new-invoice" max-width="lg">
        <form method="POST" action="{{ route('billing.invoices.store') }}">
            @csrf
            <div class="border-b border-ink-100 px-6 py-5">
                <h3 class="text-base font-semibold text-ink-900">Nuova fattura</h3>
            </div>
            <div class="space-y-4 px-6 py-5">
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Cliente *</label>
                    <select name="customer_id" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800">
                        <option value="">Seleziona...</option>
                        @foreach ($customers as $option)
                            <option value="{{ $option->id }}" @selected($currentCustomerId == $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Descrizione *</label>
                    <input type="text" name="description" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-ink-700">Importo (€) *</label>
                        <input type="number" step="0.01" name="amount" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                    </div>
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-ink-700">Scadenza</label>
                        <input type="date" name="due_date" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                    </div>
                </div>
            </div>
            <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-6 py-4">
                <button type="button" @click="$dispatch('close-modal', 'new-invoice')" class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50">Annulla</button>
                <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700">Crea</button>
            </div>
        </form>
    </x-modal>
@endcan
@endsection

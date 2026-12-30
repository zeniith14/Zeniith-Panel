@extends('layouts.app')

@section('title', 'Abbonamenti')

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-light text-ink-800">Abbonamenti</h1>
            @can('subscriptions.create')
                <a href="{{ route('subscriptions.create') }}" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Nuovo abbonamento</a>
            @endcan
        </div>

        <dl class="grid grid-cols-2 gap-3 md:grid-cols-4">
            @foreach ([
                'Ricavo mensile (MRR)' => number_format((float) $metrics['mrr'], 2, ',', '.').' €',
                'Ricavo annuo (ARR)' => number_format((float) $metrics['arr'], 2, ',', '.').' €',
                'In scadenza entro 30 giorni' => $metrics['expiring'],
                'Sospesi' => $metrics['suspended'],
            ] as $label => $value)
                <div class="rounded-2xl border border-ink-200 bg-white p-4">
                    <dt class="text-xs text-ink-500">{{ $label }}</dt>
                    <dd class="mt-1 text-lg font-semibold text-ink-900">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
        @if ($unpaid->isNotEmpty())
            <details class="rounded-2xl border border-ink-200 bg-white p-4 text-sm">
                <summary class="cursor-pointer font-semibold text-ink-900">Rinnovi non ancora pagati: {{ $unpaid->count() }}, di cui scaduti {{ $unpaid->where('overdue', true)->count() }}</summary>
                <ul class="mt-2 divide-y divide-ink-100">
                    @foreach ($unpaid as $row)
                        <li class="flex flex-wrap justify-between gap-2 py-2">
                            <a href="{{ route('subscriptions.show', $row['renewal']->subscription) }}" class="text-brand-600">{{ $row['renewal']->subscription->customer->name }} · {{ $row['renewal']->subscription->number }}</a>
                            <span>Periodo dal {{ $row['renewal']->period_start->format('d/m/Y') }} · {{ number_format((float) $row['renewal']->gross_total, 2, ',', '.') }} €
                                · <strong class="{{ $row['overdue'] ? 'text-danger-600' : 'text-ink-700' }}">{{ $row['overdue'] ? 'scaduta' : 'da incassare' }}</strong></span>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
        <p class="text-xs text-ink-500">Il ricavo ricorrente è calcolato senza IVA sui {{ $metrics['active'] }} abbonamenti attivi.</p>

        <form method="GET" class="flex flex-wrap items-center gap-2 text-sm">
            @if ($filters['customer_id'] ?? null)<input type="hidden" name="customer_id" value="{{ $filters['customer_id'] }}">@endif
            <label for="status">Stato</label>
            <select id="status" name="status" class="rounded-xl border border-ink-200 bg-white px-3 py-2" onchange="this.form.submit()">
                <option value="">Tutti</option>
                @foreach (\Modules\Subscriptions\Models\Subscription::STATUSES as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach
            </select>
        </form>

        <div class="overflow-x-auto rounded-2xl border border-ink-200 bg-white">
            @include('subscriptions::table', ['showCustomer' => true])
        </div>
        {{ $subscriptions->links() }}
    </div>
@endsection

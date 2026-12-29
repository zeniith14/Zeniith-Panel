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
        @if (session('status'))<div role="status" class="rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-800">{{ session('status') }}</div>@endif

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

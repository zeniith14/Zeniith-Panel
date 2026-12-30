@extends('layouts.app')

@section('title', $subscription->number)

@section('content')
    <div class="max-w-4xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-light text-ink-800">{{ $subscription->number }} · {{ $subscription->name }}</h1>
                <p class="text-sm text-ink-500">
                    <a href="{{ route('clients.show', $subscription->customer) }}" class="text-brand-600">{{ $subscription->customer->name }}</a>
                    @if ($subscription->site) · {{ $subscription->site->name }} @endif
                    · {{ \Modules\Subscriptions\Models\Subscription::PERIODS[$subscription->period][0] }}
                </p>
            </div>
            <span class="zn-badge bg-ink-100 text-ink-700">{{ \Modules\Subscriptions\Models\Subscription::STATUSES[$subscription->status] }}</span>
        </div>
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif
        @unless ($hasBilling)
            <p class="rounded-xl border border-ink-200 bg-ink-100 p-3 text-sm text-ink-700">Il plugin Fatturazione è spento: i rinnovi vengono registrati senza fattura.</p>
        @endunless

        <section class="rounded-2xl border border-ink-200 bg-white p-5 text-sm">
            <p>Dal {{ $subscription->start_date->format('d/m/Y') }}
                @if ($subscription->end_date) al {{ $subscription->end_date->format('d/m/Y') }} @endif
                · {{ $subscription->auto_renew ? 'si rinnova da solo' : 'un solo periodo' }}
                @if ($subscription->isOpen()) · prossimo rinnovo il {{ $subscription->next_billing_date->format('d/m/Y') }} @endif
            </p>
            <ul class="mt-3 divide-y divide-ink-100">
                @foreach ($totals->lines as $line)
                    <li class="flex justify-between gap-3 py-2"><span>{{ $line['description'] }} × {{ (float) $line['quantity'] }}</span><span>{{ number_format((float) $line['net_total'], 2, ',', '.') }} €</span></li>
                @endforeach
            </ul>
            <p class="mt-2 text-right font-semibold">Ogni periodo: {{ number_format((float) $totals->gross, 2, ',', '.') }} € con IVA</p>
            @if ($subscription->notes)<p class="mt-2 text-ink-500">{{ $subscription->notes }}</p>@endif
        </section>

        <div class="flex flex-wrap items-center gap-2">
            @can('subscriptions.edit')
                @if ($subscription->isOpen())
                    <a href="{{ route('subscriptions.edit', $subscription) }}" class="rounded-xl border border-ink-200 px-3 py-2 text-sm font-medium">Modifica</a>
                    @foreach (array_filter([
                        'pause' => $subscription->status === 'active' ? 'Metti in pausa' : null,
                        'suspend' => $subscription->status !== 'suspended' ? 'Sospendi' : null,
                        'resume' => $subscription->status !== 'active' ? 'Riattiva' : null,
                        'cancel' => 'Disdici',
                    ]) as $action => $label)
                        <form method="POST" action="{{ route('subscriptions.transition', $subscription) }}" @if ($action === 'cancel') onsubmit="return confirm('Disdire l\'abbonamento? Non si può riattivare.')" @endif>
                            @csrf
                            <input type="hidden" name="action" value="{{ $action }}">
                            <button class="rounded-xl border border-ink-200 px-3 py-2 text-sm font-medium">{{ $label }}</button>
                        </form>
                    @endforeach
                @endif
            @endcan
            @can('subscriptions.delete')
                @if ($subscription->renewals->isEmpty())
                    <form method="POST" action="{{ route('subscriptions.destroy', $subscription) }}" onsubmit="return confirm('Eliminare l\'abbonamento?')">
                        @csrf @method('DELETE')
                        <button class="text-sm font-medium text-danger-600">Elimina</button>
                    </form>
                @endif
            @endcan
        </div>

        <section class="rounded-2xl border border-ink-200 bg-white p-5 text-sm">
            <h2 class="font-semibold text-ink-900">Rinnovi</h2>
            <ul class="mt-2 divide-y divide-ink-100">
                @forelse ($subscription->renewals as $renewal)
                    <li class="flex flex-wrap justify-between gap-2 py-2">
                        <span>Dal {{ $renewal->period_start->format('d/m/Y') }} al {{ $renewal->period_end->format('d/m/Y') }}</span>
                        <span class="text-ink-500">{{ number_format((float) $renewal->gross_total, 2, ',', '.') }} € · {{ $invoices[$renewal->id] ?? 'senza fattura' }}@if (isset($unpaid[$renewal->invoice_id])) · <strong class="{{ $unpaid[$renewal->invoice_id] ? 'text-danger-600' : 'text-ink-700' }}">{{ $unpaid[$renewal->invoice_id] ? 'scaduta' : 'da incassare' }}</strong>@endif</span>
                    </li>
                @empty
                    <li class="py-2 text-ink-400">Ancora nessuno: il primo arriva alla data di partenza.</li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection

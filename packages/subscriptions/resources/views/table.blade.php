<table class="w-full min-w-[640px] text-left text-sm">
    <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
        <tr>
            <th class="px-4 py-3">Codice</th>
            @if ($showCustomer)<th class="px-4 py-3">Cliente</th>@endif
            <th class="px-4 py-3">Nome</th>
            <th class="px-4 py-3">Periodicità</th>
            <th class="px-4 py-3 text-right">Senza IVA</th>
            <th class="px-4 py-3">Prossimo rinnovo</th>
            <th class="px-4 py-3">Stato</th>
        </tr>
    </thead>
    <tbody class="divide-y divide-ink-100">
        @forelse ($subscriptions as $subscription)
            <tr>
                <td class="px-4 py-3"><a href="{{ route('subscriptions.show', $subscription) }}" class="font-medium text-brand-600">{{ $subscription->number }}</a></td>
                @if ($showCustomer)<td class="px-4 py-3">{{ $subscription->customer->name }}</td>@endif
                <td class="px-4 py-3">{{ $subscription->name }}</td>
                <td class="px-4 py-3">{{ \Modules\Subscriptions\Models\Subscription::PERIODS[$subscription->period][0] }}</td>
                <td class="px-4 py-3 text-right">{{ number_format((float) $subscription->taxSummaries->sum('taxable_total'), 2, ',', '.') }} €</td>
                <td class="px-4 py-3">{{ $subscription->isOpen() ? $subscription->next_billing_date->format('d/m/Y') : '-' }}</td>
                <td class="px-4 py-3"><span class="zn-badge bg-ink-100 text-ink-700">{{ \Modules\Subscriptions\Models\Subscription::STATUSES[$subscription->status] }}</span></td>
            </tr>
        @empty
            <tr><td colspan="7" class="px-4 py-8 text-center text-ink-400">Nessun abbonamento.</td></tr>
        @endforelse
    </tbody>
</table>

<div class="space-y-3">
    @can('subscriptions.create')
        <a href="{{ route('subscriptions.create', ['customer_id' => $customer->id]) }}" class="inline-block text-sm font-medium text-brand-600">+ Nuovo abbonamento</a>
    @endcan
    <div class="overflow-x-auto rounded-2xl border border-ink-200 bg-white">
        @include('subscriptions::table', ['showCustomer' => false])
    </div>
</div>

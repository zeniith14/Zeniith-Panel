@php
    $setting = $customer->exists ? \Modules\Sales\Models\CustomerSalesSetting::query()->where('customer_id', $customer->id)->first() : null;
    $options = [
        'customer_group_id' => ['Gruppo', \Modules\Sales\Models\CustomerGroup::query()->orderBy('name')->pluck('name', 'id')],
        'price_list_id' => ['Listino del cliente', \Modules\Sales\Models\PriceList::query()->orderBy('name')->pluck('name', 'id')],
    ];
@endphp
@foreach ($options as $name => [$label, $values])
    <div>
        <label for="customer-{{ $name }}" class="mb-1.5 block text-sm font-medium text-ink-700">{{ $label }}</label>
        <select id="customer-{{ $name }}" name="{{ $name }}" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800">
            <option value="">Nessuno</option>
            @foreach ($values as $id => $text)
                <option value="{{ $id }}" @selected((int) old($name, $setting?->{$name}) === $id)>{{ $text }}</option>
            @endforeach
        </select>
    </div>
@endforeach

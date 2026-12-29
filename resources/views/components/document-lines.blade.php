@props(['customer' => null, 'required' => false, 'lines' => []])

{{-- Righe di un documento. I totali veri li calcola il server: qui c'è solo un'anteprima. --}}
@php
    $resolver = app(\App\Contracts\PriceResolver::class);
    $catalog = \App\Models\CatalogItem::query()->where('is_active', true)->orderBy('name')->get()
        ->map(function (\App\Models\CatalogItem $item) use ($resolver, $customer): array {
            $price = $resolver->resolve($item, $customer);

            return ['id' => $item->id, 'label' => $item->sku.' · '.$item->name, 'name' => $item->name, 'unit' => $item->unit, 'price' => (float) $price['unit_price'], 'discount' => (float) $price['discount_percent'], 'rate' => $item->tax_rate_id, 'knownCustomer' => $customer !== null];
        });
    $rates = \App\Models\TaxRate::query()->where('is_active', true)->orderByDesc('is_default')->orderByDesc('rate')->get(['id', 'name', 'rate']);
    // Dopo un errore si rivede ciò che era stato scritto, altrimenti le righe già salvate.
    $initial = array_map(fn (array $line): array => array_filter($line, fn (mixed $value): bool => $value !== null), array_values((array) old('lines', $lines)));
    $input = 'w-full rounded-lg border border-ink-200 px-2 py-1.5 text-sm text-ink-800';
@endphp

<fieldset
    {{ $attributes->class(['space-y-2']) }}
    x-data="{
        catalog: @js($catalog),
        rates: @js($rates),
        rows: [],
        add(row = {}) { this.rows.push({ key: Date.now() + Math.random(), catalog_item_id: '', description: '', quantity: 1, unit: '', unit_price: '', discount_percent: '', tax_rate_id: this.rates[0]?.id ?? '', ...row }) },
        pick(row) {
            const item = this.catalog.find((entry) => entry.id == row.catalog_item_id);
            if (! item) return;
            row.description = item.name;
            row.unit = item.unit;
            row.tax_rate_id = item.rate;
            // Senza un cliente scelto il prezzo lo decide il server al salvataggio.
            row.unit_price = item.knownCustomer ? item.price : '';
            row.discount_percent = item.knownCustomer && item.discount ? item.discount : '';
        },
        net(row) {
            const item = this.catalog.find((entry) => entry.id == row.catalog_item_id);
            const price = row.unit_price === '' ? (item?.price ?? 0) : Number(row.unit_price);
            return (Number(row.quantity) || 0) * price * (1 - (Number(row.discount_percent) || 0) / 100);
        },
        get total() { return this.rows.reduce((sum, row) => sum + this.net(row) * (1 + Number(this.rates.find((rate) => rate.id == row.tax_rate_id)?.rate ?? 0) / 100), 0) },
    }"
    x-init="@js($initial).forEach((row) => add(row)); if (! rows.length && @js($required)) add()"
>
    <legend class="text-sm font-semibold text-ink-800">Righe</legend>
    <p class="text-xs text-ink-500">I prezzi sono IVA esclusa.</p>
    <template x-for="(row, index) in rows" :key="row.key">
        <div class="grid grid-cols-2 gap-2 rounded-xl border border-ink-100 p-2 md:grid-cols-6">
            <select :name="`lines[${index}][catalog_item_id]`" x-model="row.catalog_item_id" @change="pick(row)" aria-label="Voce di catalogo" class="{{ $input }} col-span-2 md:col-span-3">
                <option value="">Riga libera</option>
                <template x-for="item in catalog" :key="item.id"><option :value="item.id" x-text="item.label" :selected="item.id == row.catalog_item_id"></option></template>
            </select>
            <input :name="`lines[${index}][description]`" x-model="row.description" placeholder="Descrizione" aria-label="Descrizione" maxlength="2000" class="{{ $input }} col-span-2 md:col-span-3">
            <input type="number" step="any" min="0" :name="`lines[${index}][quantity]`" x-model="row.quantity" required aria-label="Quantità" placeholder="Quantità" class="{{ $input }}">
            <input :name="`lines[${index}][unit]`" x-model="row.unit" maxlength="20" aria-label="Unità" placeholder="Unità" class="{{ $input }}">
            <input type="number" step="any" min="0" :name="`lines[${index}][unit_price]`" x-model="row.unit_price" aria-label="Prezzo unitario senza IVA" :placeholder="row.catalog_item_id ? 'Auto' : 'Prezzo'" class="{{ $input }}">
            <input type="number" step="0.01" min="0" max="100" :name="`lines[${index}][discount_percent]`" x-model="row.discount_percent" aria-label="Sconto percentuale" placeholder="Sconto %" class="{{ $input }}">
            <select :name="`lines[${index}][tax_rate_id]`" x-model="row.tax_rate_id" aria-label="Aliquota IVA" class="{{ $input }}">
                <template x-for="rate in rates" :key="rate.id"><option :value="rate.id" x-text="rate.name" :selected="rate.id == row.tax_rate_id"></option></template>
            </select>
            <button type="button" @click="rows.splice(index, 1)" class="text-right text-xs font-medium text-danger-600">Togli riga</button>
        </div>
    </template>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <button type="button" @click="add()" class="text-sm font-medium text-brand-600">+ Aggiungi riga</button>
        <p class="text-sm text-ink-600" x-show="rows.length" aria-live="polite">Totale indicativo con IVA: <span class="font-semibold text-ink-900" x-text="total.toLocaleString('it-IT', { style: 'currency', currency: 'EUR' })"></span></p>
    </div>
</fieldset>

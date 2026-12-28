@php
    $field = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60';
@endphp
<form method="POST" action="{{ $action }}" class="space-y-3 p-6">
    @csrf
    @if ($site ?? null) @method('PUT') @endif
    <h3 class="text-base font-semibold text-ink-900">{{ ($site ?? null) ? 'Modifica sede' : 'Aggiungi sede' }}</h3>
    <input name="name" required value="{{ old('name', $site->name ?? '') }}" placeholder="Nome sede (es. Magazzino Bari)" class="{{ $field }}">
    <input name="address" value="{{ old('address', $site->address ?? '') }}" placeholder="Indirizzo" class="{{ $field }}">
    <div class="grid gap-3 sm:grid-cols-3">
        <input name="city" value="{{ old('city', $site->city ?? '') }}" placeholder="Città" class="{{ $field }}">
        <input name="province" maxlength="2" value="{{ old('province', $site->province ?? '') }}" placeholder="Prov." class="{{ $field }}">
        <input name="postal_code" value="{{ old('postal_code', $site->postal_code ?? '') }}" placeholder="CAP" class="{{ $field }}">
    </div>
    <p class="text-xs text-ink-500">La posizione sulla mappa viene calcolata automaticamente dall'indirizzo. Le sedi aggiunte a mano non vengono modificate né rimosse dalla sincronizzazione Danea.</p>
    <button class="inline-flex rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white">Salva sede</button>
</form>

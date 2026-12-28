@php
    $hasCoordinates = $site->hasCoordinates();
    $isAutomatic = $site->position_source === 'automatic';
@endphp

<article class="space-y-3 p-4">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ route('clients.show', $site->customer) }}" class="block truncate font-semibold text-ink-900">{{ $site->customer?->name ?? 'Cliente' }}</a>
            <p class="mt-0.5 truncate text-xs font-medium text-ink-600">{{ $site->name ?: 'Sede' }}</p>
            <p class="mt-1 text-xs leading-5 text-ink-500">{{ $site->fullAddress() ?? 'Indirizzo non disponibile' }}</p>
        </div>

        <span class="shrink-0 zn-badge {{ ! $hasCoordinates ? 'bg-warning-50 text-warning-700' : ($isAutomatic ? 'bg-info-50 text-info-700' : 'bg-success-50 text-success-700') }}">
            {{ ! $hasCoordinates ? 'Senza posizione' : ($isAutomatic ? 'Automatica' : 'Manuale') }}
        </span>
    </div>

    <form method="POST" action="{{ route('settings.customer-site-positions.update', $site) }}" class="grid grid-cols-2 gap-2">
        @csrf
        @method('PATCH')
        <label>
            <span class="mb-1 block text-xs font-semibold text-ink-500">Latitudine</span>
            <input type="number" step="0.0000001" name="lat" value="{{ $site->lat }}" placeholder="40.851799" class="w-full rounded-lg border border-ink-200 px-2.5 py-2 text-xs text-ink-800 outline-none focus:border-brand-400 focus:ring-2 focus:ring-brand-100">
        </label>
        <label>
            <span class="mb-1 block text-xs font-semibold text-ink-500">Longitudine</span>
            <input type="number" step="0.0000001" name="lng" value="{{ $site->lng }}" placeholder="14.268120" class="w-full rounded-lg border border-ink-200 px-2.5 py-2 text-xs text-ink-800 outline-none focus:border-brand-400 focus:ring-2 focus:ring-brand-100">
        </label>
        <button type="submit" class="col-span-2 rounded-lg bg-brand-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-brand-700">Salva coordinate manuali</button>
    </form>

    @if (! $site->hasManualCoordinates())
        <form method="POST" action="{{ route('settings.customer-site-positions.geocode', $site) }}">
            @csrf
            <button type="submit" class="w-full rounded-lg border border-ink-200 bg-white px-3 py-2 text-xs font-semibold text-ink-700 transition hover:bg-ink-50">Geolocalizza dall'indirizzo</button>
        </form>
    @endif
</article>

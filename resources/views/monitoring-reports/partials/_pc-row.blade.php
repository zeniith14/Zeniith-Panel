@php
    // Riga PC condivisa dalla tabella principale e da quella "dati
    // parziali o mancanti" (richiesto esplicitamente, 18/09/2026: stesse
    // colonne sempre - un dato reale arrivato, es. un punteggio, resta
    // visibile anche se il PC e' "parziale" per un altro motivo, solo
    // una nota sotto il nome cambia). Richiede dal chiamante $pc e le
    // closure $scoreClass/$updatesClasses/$updatesLabels/$networkClasses/
    // $formatHours definite nel @php del padre (ereditate da @include).
    $displayName = $pc['technical_hostname'] ?? 'PC sconosciuto';
    $networkStatus = data_get($pc, 'network.status', 'unknown');
    $hours = $formatHours($pc);
    $updatesStatus = data_get($pc, 'updates.status', 'unknown');
    $pendingUpdates = data_get($pc, 'updates.items', []);
    $dailyHours = data_get($pc, 'active_unlocked_hours_daily', []);
    $qualityStatus = data_get($pc, 'data_quality.status', 'complete');
    $qualityLabel = data_get($pc, 'data_quality.label', $qualityStatus === 'unavailable' ? 'Dati non disponibili' : 'Dati parziali');
    $qualityReasons = data_get($pc, 'data_quality.reasons', []);
@endphp
<tr x-data="{ updatesOpen: false, hoursOpen: false }" class="hover:bg-brand-50/70">
    <td class="px-5 py-3.5">
        <p class="font-semibold text-ink-900">{{ $displayName }}</p>
        @if (filled($pc['habitual_user'] ?? null))
            <p class="text-xs text-ink-500">Utente: {{ $pc['habitual_user'] }}</p>
        @endif
        @if ($qualityStatus !== 'complete')
            <p class="mt-1 text-xs font-medium text-warning-700">
                {{ $qualityLabel }}
                @if (count($qualityReasons) > 0)
                    &middot; {{ implode(' ', $qualityReasons) }}
                @endif
            </p>
        @endif
    </td>
    <td class="px-5 py-3.5">
        <span class="inline-flex h-8 w-8 items-center justify-center rounded-full text-sm font-bold {{ $scoreClass(isset($pc['score']) ? (int) $pc['score'] : null) }}">
            {{ $pc['score'] ?? '-' }}
        </span>
    </td>
    <td class="px-5 py-3.5">
        <span class="zn-badge {{ $updatesClasses[$updatesStatus] ?? $updatesClasses['unknown'] }}">
            {{ $updatesLabels[$updatesStatus] ?? $updatesLabels['unknown'] }}
        </span>
        @if (count($pendingUpdates) > 0)
            <button type="button" @click="updatesOpen = ! updatesOpen" class="mt-1 block text-xs font-medium text-brand-600 hover:underline">
                {{ count($pendingUpdates) }} da installare - dettagli
            </button>
            <div x-show="updatesOpen" x-cloak class="mt-2 max-w-xs rounded-xl border border-ink-100 bg-ink-50/70 p-3">
                <ul class="space-y-1.5 text-xs text-ink-600">
                    @foreach ($pendingUpdates as $update)
                        <li>
                            <p class="font-medium text-ink-800">{{ $update['title'] ?? 'Aggiornamento senza titolo' }}</p>
                            <p class="text-ink-500">{{ $update['severity'] ?? 'Facoltativo' }}</p>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </td>
    <td class="px-5 py-3.5">
        <span class="zn-badge {{ $networkClasses[$networkStatus] ?? $networkClasses['unknown'] }}">
            {{ data_get($pc, 'network.negotiated_speed', 'Dato non disponibile') }}
        </span>
        @if (filled(data_get($pc, 'network.detail')))
            <p class="mt-1 max-w-xs text-xs text-ink-500">{{ data_get($pc, 'network.detail') }}</p>
        @endif
    </td>
    <td class="px-5 py-3.5">
        @if (count($dailyHours) > 0)
            <button type="button" @click="hoursOpen = ! hoursOpen" class="font-medium text-ink-800 hover:underline">
                {{ $hours['label'] }}
            </button>
        @else
            <p class="font-medium text-ink-800">{{ $hours['label'] }}</p>
        @endif
        @if ($hours['hint'])
            <p class="mt-1 text-xs text-warning-700">{{ $hours['hint'] }}</p>
        @endif
        @if (count($dailyHours) > 0)
            <div x-show="hoursOpen" x-cloak class="mt-2 max-h-64 max-w-sm overflow-y-auto rounded-xl border border-ink-100 bg-ink-50/70 p-3">
                <table class="w-full text-xs">
                    <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                        <tr class="text-ink-500">
                            <th class="pb-1 text-left font-medium">Giorno</th>
                            <th class="pb-1 text-right font-medium">Accesso</th>
                            <th class="pb-1 text-right font-medium">Ultimo</th>
                            <th class="pb-1 text-right font-medium">Ore</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100">
                        @foreach ($dailyHours as $day)
                            <tr>
                                <td class="py-1 text-ink-700">{{ \Illuminate\Support\Carbon::parse($day['date'])->format('d/m/Y') }}</td>
                                <td class="py-1 text-right text-ink-700">{{ $day['first_access'] ?? '-' }}</td>
                                <td class="py-1 text-right text-ink-700">{{ $day['last_access'] ?? '-' }}</td>
                                <td class="py-1 text-right font-medium text-ink-800">{{ $day['hours'] }} h</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </td>
</tr>

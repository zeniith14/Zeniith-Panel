@props(['alerts'])

<section class="mt-6 overflow-hidden border border-ink-200 bg-white">
    <div class="border-b border-ink-100 px-5 py-4">
        <h2 class="text-xs font-semibold uppercase tracking-wide text-ink-700">Alert clienti da gestire</h2>
        <p class="text-xs text-ink-500">Avvisi medi e critici ancora aperti. L'attività operativa viene creata solo dopo conferma.</p>
    </div>
    <div class="divide-y divide-ink-100">
        @forelse ($alerts as $alert)
            <a href="{{ route('clients.show', $alert->customer_id) }}" class="flex flex-wrap items-center gap-3 px-5 py-4 transition hover:bg-brand-50/70">
                <span class="zn-badge {{ $alert->severity === 'critical' ? 'bg-critical-50 text-critical-700' : 'bg-warning-50 text-warning-700' }}">
                    {{ $alert->severity === 'critical' ? 'Critico' : 'Medio' }}
                </span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium text-ink-900">{{ $alert->title }}</p>
                    <p class="truncate text-xs text-ink-500">{{ $alert->customer?->name }}</p>
                </div>
                <span class="text-xs text-ink-400">{{ $alert->detected_at?->diffForHumans() }}</span>
            </a>
        @empty
            <p class="px-5 py-8 text-center text-sm text-ink-400">Nessun alert medio o critico aperto.</p>
        @endforelse
    </div>
</section>

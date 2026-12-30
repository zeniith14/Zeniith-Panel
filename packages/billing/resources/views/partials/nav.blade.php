<div class="mb-5 flex flex-wrap items-center gap-1 border-b border-ink-200 pb-2">
    <a
        href="{{ route('billing.invoices.index') }}"
        class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('billing.invoices.*') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
    >Fatture e Note di credito</a>
    <a
        href="{{ route('billing.schedule.index') }}"
        class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('billing.schedule.*') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
    >Scadenziario e Incassi</a>
    @can('billing.configure')
        <a
            href="{{ route('billing.settings.edit') }}"
            class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('billing.settings.*') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
        >Impostazioni fiscali</a>
    @endcan
</div>

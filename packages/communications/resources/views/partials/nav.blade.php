<div class="mb-4 flex flex-wrap items-center gap-1 border-b border-ink-200 pb-2">
    <a
        href="{{ route('communications.index') }}"
        class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('communications.index') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
    >Casella unica</a>
    <a
        href="{{ route('communications.phone.index') }}"
        class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('communications.phone.index') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
    >Registro chiamate</a>
    <a
        href="{{ route('communications.phone.directory') }}"
        class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('communications.phone.directory') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
    >Rubrica telefonica</a>
    <a
        href="{{ route('communications.channels.index') }}"
        class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('communications.channels.*') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
    >Canali di team</a>
    @can('communications.configure')
        <a
            href="{{ route('communications.settings') }}"
            class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('communications.settings') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
        >Caselle, Webhook e Modelli</a>
    @endcan
</div>

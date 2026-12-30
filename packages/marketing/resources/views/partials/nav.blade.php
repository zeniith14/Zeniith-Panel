<div class="mb-5 flex flex-wrap items-center gap-1 border-b border-ink-200 pb-2">
    <a
        href="{{ route('marketing.campaigns.index') }}"
        class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('marketing.campaigns.*') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
    >Campagne e Modelli</a>
    <a
        href="{{ route('marketing.lists.index') }}"
        class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('marketing.lists.*') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
    >Liste contatti</a>
    <a
        href="{{ route('marketing.automations.index') }}"
        class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('marketing.automations.*') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
    >Email automatiche</a>
</div>

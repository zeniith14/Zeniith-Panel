<div class="mb-5 flex flex-wrap items-center gap-1 border-b border-ink-200 pb-2">
    <a
        href="{{ route('hr.leaves.index') }}"
        class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('hr.leaves.index') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
    >Ferie e Permessi</a>
    @can('hr.view')
        <a
            href="{{ route('hr.leaves.calendar') }}"
            class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('hr.leaves.calendar') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
        >Calendario assenze</a>
    @endcan
    <a
        href="{{ route('hr.expenses.index') }}"
        class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('hr.expenses.*') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
    >Note Spese</a>
    @can('hr.view')
        <a
            href="{{ route('hr.employees.index') }}"
            class="rounded-lg px-3 py-1.5 text-sm font-medium transition {{ request()->routeIs('hr.employees.*') ? 'bg-brand-600 text-white' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' }}"
        >Dipendenti e Reparti</a>
    @endcan
</div>

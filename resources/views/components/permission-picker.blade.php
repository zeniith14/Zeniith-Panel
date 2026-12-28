@props(['azioni', 'modules', 'selectedIds' => [], 'isRoot' => false])

@php
    // Solo i dati che servono ad Alpine per calcolare l'anteprima lato
    // client, senza ricaricare la pagina ad ogni spunta: per ogni azione
    // solo id e i permessi che porta con sé, per ogni modulo solo chiave e
    // etichetta (PermissionCatalog::modules() ha già tutto il resto, non
    // serve duplicarlo qui).
    $azioniPayload = $azioni->map(fn ($azione) => [
        'id' => (string) $azione->id,
        'permissions' => $azione->permissions->pluck('name')->all(),
    ])->values();
    $modulesPayload = collect($modules)->map(fn (array $module, string $key) => [
        'key' => $key,
        'label' => $module['label'],
    ])->values();
@endphp

<div
    x-data="{
        isRoot: @js((bool) $isRoot),
        selected: @js(array_map('strval', $selectedIds)),
        azioni: @js($azioniPayload),
        modules: @js($modulesPayload),
        moduleVisible(moduleKey) {
            if (this.isRoot) return true;
            return this.azioni.some((azione) =>
                this.selected.includes(azione.id)
                && azione.permissions.some((permission) => permission.startsWith(moduleKey + '.'))
            );
        },
    }"
>
    <label class="flex items-start gap-3 rounded-xl border border-ink-100 bg-ink-50/40 p-3.5">
        <input
            type="checkbox" name="root" value="1"
            x-model="isRoot"
            class="mt-0.5 h-4 w-4 rounded border-ink-300 text-brand-600 focus:ring-brand-400"
        />
        <span>
            <span class="block text-sm font-medium text-ink-900">Root (superutente)</span>
            <span class="block text-xs text-ink-500">Vede e fa tutto, bypassa qualunque azione impostata sotto. Riservalo a poche persone di fiducia.</span>
        </span>
    </label>

    <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <div :class="{ 'opacity-40 pointer-events-none': isRoot }" class="transition-opacity">
            <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink-500">Azioni assegnate</p>
            @forelse ($azioni as $azione)
                <label class="flex items-center gap-2 py-1.5 text-sm text-ink-700">
                    <input
                        type="checkbox" name="azioni[]" value="{{ $azione->id }}"
                        x-model="selected"
                        class="h-4 w-4 rounded border-ink-300 text-brand-600 focus:ring-brand-400"
                    />
                    {{ $azione->name }}
                </label>
            @empty
                <p class="text-sm text-ink-400">
                    Nessuna azione ancora creata,
                    <a href="{{ route('admin.roles.create') }}" class="font-medium text-brand-600 hover:underline">creane una</a>.
                </p>
            @endforelse
        </div>

        {{-- L'anteprima "cosa vede": si aggiorna da sola ad ogni spunta,
             senza salvare né ricaricare - lo stesso elenco di moduli usato
             da "Azioni e permessi" (PermissionCatalog), qui solo per
             mostrare l'effetto complessivo invece di crearlo. --}}
        <div class="rounded-xl border border-ink-100 bg-ink-50/40 p-3.5">
            <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink-500">Questa persona vedrà</p>
            <ul class="space-y-1.5">
                <template x-for="mod in modules" :key="mod.key">
                    <li class="flex items-center gap-2 text-sm">
                        <span class="h-2 w-2 shrink-0 rounded-full" :class="moduleVisible(mod.key) ? 'bg-success-500' : 'bg-ink-300'"></span>
                        <span :class="moduleVisible(mod.key) ? 'text-ink-800' : 'text-ink-400'" x-text="mod.label"></span>
                    </li>
                </template>
            </ul>
        </div>
    </div>
</div>

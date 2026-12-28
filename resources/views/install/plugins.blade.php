<x-guest-layout wide>
    <h1 class="mb-1 text-center text-lg font-semibold text-ink-900">Scegli i plugin</h1>
    <p class="mb-6 text-center text-sm text-ink-500">Passo 2 di 3 — clienti, sedi, ordini di lavoro e documenti ci sono sempre. Il resto lo attivi solo se ti serve, anche più avanti.</p>

    @error('plugins')
        <div role="alert" class="mb-5 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $message }}</div>
    @enderror

    <form
        method="POST"
        action="{{ route('install.plugins.store') }}"
        x-data="{
            submitting: false,
            selected: @js($selected),
            requirements: @js($plugins->map(fn ($plugin) => array_values(array_diff($repository->withRequirements([$plugin->package]), [$plugin->package])))),
            names: @js($plugins->map(fn ($plugin) => $plugin->name)),
            notice: '',
            toggle(plugin, isChecked) {
                const linked = isChecked
                    ? this.requirements[plugin].filter((other) => ! this.selected.includes(other))
                    : this.selected.filter((other) => this.requirements[other].includes(plugin));
                this.selected = isChecked
                    ? [...this.selected, plugin, ...linked]
                    : this.selected.filter((other) => other !== plugin && ! linked.includes(other));
                const linkedNames = linked.map((other) => this.names[other]).join(', ');
                this.notice = linkedNames === '' ? '' : (isChecked ? 'Selezionato anche: ' : 'Tolto anche: ') + linkedNames + '.';
            },
        }"
        @pageshow.window="if ($event.persisted) submitting = false"
        @submit="if (submitting) { $event.preventDefault(); return; } submitting = true"
    >
        @csrf

        <div class="grid gap-3 sm:grid-cols-2">
            @foreach ($plugins as $plugin)
                <label
                    class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition-colors duration-150 focus-within:ring-2 focus-within:ring-accent-300 motion-reduce:transition-none"
                    :class="selected.includes(@js($plugin->package)) ? 'border-brand-600 bg-brand-50/50' : 'border-ink-200 hover:border-ink-300'"
                >
                    <x-plugin-card :plugin="$plugin" :requires="$plugins->only($plugin->requires)" />
                    <input
                        type="checkbox"
                        name="plugins[]"
                        value="{{ $plugin->package }}"
                        @checked(in_array($plugin->package, $selected, true))
                        :checked="selected.includes(@js($plugin->package))"
                        @change="toggle(@js($plugin->package), $event.target.checked)"
                        class="mt-0.5 h-4 w-4 shrink-0 rounded border-ink-300 text-brand-600 focus:ring-brand-400"
                    />
                </label>
            @endforeach
        </div>

        <p role="status" class="mt-3 min-h-5 text-xs text-ink-600" x-text="notice"></p>

        <div class="mt-3">
            <x-primary-button class="w-full" x-bind:disabled="submitting" x-bind:aria-busy="submitting">
                <span x-show="!submitting">Continua</span>
                <span x-show="submitting" x-cloak>Preparazione dei plugin…</span>
            </x-primary-button>
            <p x-show="submitting" x-cloak role="status" class="mt-2 text-center text-xs text-ink-500">Può richiedere qualche secondo: non chiudere e non ricaricare la pagina.</p>
        </div>
    </form>
</x-guest-layout>

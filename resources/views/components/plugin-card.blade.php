@props(['plugin', 'requires'])

{{-- Contenuto comune alla scheda di un plugin nel wizard e nel pannello.
     $requires: i plugin (non i pacchetti) da cui dipende. --}}
<span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700">
    <x-icon :name="$plugin->icon" class="h-5 w-5" />
</span>
<span class="min-w-0 flex-1">
    <span class="flex items-center gap-2">
        <span class="text-sm font-semibold text-ink-900">{{ $plugin->name }}</span>
        {{ $slot }}
    </span>
    <span class="mt-1 block text-xs leading-relaxed text-ink-500">{{ $plugin->description }}</span>
    @if ($requires->isNotEmpty())
        <span class="mt-1.5 block text-xs font-medium text-ink-600">Richiede: {{ $requires->pluck('name')->join(', ') }}</span>
    @endif
</span>

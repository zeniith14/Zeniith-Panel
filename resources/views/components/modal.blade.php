@props(['name', 'maxWidth' => 'md', 'show' => false])

@php
    $maxWidthClass = [
        'sm' => 'sm:max-w-sm',
        'md' => 'sm:max-w-md',
        'lg' => 'sm:max-w-lg',
        'xl' => 'sm:max-w-xl',
        '2xl' => 'sm:max-w-2xl',
    ][$maxWidth] ?? 'sm:max-w-md';
@endphp

{{--
    Modale generica riutilizzabile. Si apre da qualsiasi punto della pagina con:
        $dispatch('open-modal', '{{ $name }}')
    e si chiude con:
        $dispatch('close-modal', '{{ $name }}')

    La prop `show` (opzionale) permette di farla comparire già aperta al
    caricamento della pagina - utile per riaprirla automaticamente quando
    la pagina torna con errori di validazione (es. `:show="$errors->any()"`).
--}}
<div
    x-data="{ show: @js($show) }"
    x-show="show"
    x-cloak
    x-on:open-modal.window="if ($event.detail === '{{ $name }}') show = true"
    x-on:close-modal.window="if (!$event.detail || $event.detail === '{{ $name }}') show = false"
    x-on:keydown.escape.window="show = false"
    x-trap.inert.noscroll="show"
    class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto p-4"
    style="display: none;"
>
    {{-- Backdrop --}}
    <div
        x-show="show"
        x-transition:enter="transition-opacity ease-spring duration-300"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity ease-in duration-200"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click="show = false"
        class="fixed inset-0 bg-ink-950/60 backdrop-blur-sm"
    ></div>

    {{-- Pannello --}}
    <div
        x-show="show"
        x-transition:enter="transition ease-spring duration-300"
        x-transition:enter-start="opacity-0 scale-95 translate-y-4"
        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
        x-transition:leave-end="opacity-0 scale-95 translate-y-4"
        @click.stop
        class="relative w-full {{ $maxWidthClass }} overflow-hidden rounded-2xl bg-white shadow-2xl shadow-black/30 ring-1 ring-ink-900/5"
    >
        <button
            @click="show = false"
            type="button"
            aria-label="Chiudi finestra"
            class="absolute right-4 top-4 flex h-8 w-8 items-center justify-center rounded-lg text-ink-400 transition hover:bg-ink-100 hover:text-ink-700"
        >
            <x-icon name="x" class="h-4.5 w-4.5" />
        </button>

        <div class="p-6">
            {{ $slot }}
        </div>
    </div>
</div>

{{--
    Modulo di inserimento chiuso dietro il suo bottone, così nelle pagine di
    elenco si vede prima l'elenco. <details> è già navigabile da tastiera e non
    ha bisogno di JavaScript. Si apre da solo in modifica o dopo un errore.
--}}
@props(['title', 'open' => false])

<details @if ($open) open @endif class="group">
    <summary class="inline-flex cursor-pointer list-none items-center gap-2 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-300 [&::-webkit-details-marker]:hidden">
        <x-icon name="plus" class="h-4 w-4 transition-transform duration-150 group-open:rotate-45 motion-reduce:transition-none" />
        {{ $title }}
    </summary>

    <div class="mt-3 space-y-3">
        {{ $slot }}
    </div>
</details>

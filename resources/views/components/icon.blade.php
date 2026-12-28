@props(['name'])

@php
    // Piccolo set di icone inline (stile heroicons outline) per evitare
    // dipendenze esterne. I tracciati sono in config/icons.php, condivisi con le
    // pagine React.
    $paths = config('icons');

    $d = $paths[$name] ?? $paths['check-circle'];
@endphp

<svg {{ $attributes->merge(['class' => 'h-5 w-5', 'viewBox' => '0 0 24 24', 'fill' => 'none']) }}>
    <path d="{{ $d }}" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
</svg>

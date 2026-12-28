@props(['name'])

@php
    // Colore dalla famiglia dello stato Zammad (new / open / pending / closed),
    // riconosciuta anche dai nomi tradotti; qualsiasi altro stato resta neutro.
    $key = mb_strtolower((string) $name);
    $classes = match (true) {
        str_contains($key, 'new'), str_contains($key, 'nuov') => 'bg-brand-50 text-brand-700',
        str_contains($key, 'pending'), str_contains($key, 'sospes'), str_contains($key, 'attesa') => 'bg-violet-500/15 text-violet-500',
        str_contains($key, 'open'), str_contains($key, 'apert'), str_contains($key, 'lavoraz') => 'bg-warning-50 text-warning-700',
        str_contains($key, 'closed'), str_contains($key, 'chius'), str_contains($key, 'conclus') => 'bg-success-50 text-success-700',
        str_contains($key, 'annull'), str_contains($key, 'merged'), str_contains($key, 'removed') => 'bg-critical-50 text-critical-700',
        default => 'bg-ink-100 text-ink-600',
    };
@endphp

<span {{ $attributes->merge(['class' => 'zn-badge '.$classes]) }}>{{ ucfirst((string) $name) }}</span>

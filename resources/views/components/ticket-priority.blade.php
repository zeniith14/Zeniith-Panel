@props(['name'])

@php
    $key = mb_strtolower((string) $name);
    $isHigh = str_contains($key, 'high') || str_contains($key, 'alta') || str_contains($key, 'urgen');
    $isLow = str_contains($key, 'low') || str_contains($key, 'bassa');
    $dot = $isHigh ? 'bg-critical-500' : ($isLow ? 'bg-ink-300' : 'bg-brand-400');
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 whitespace-nowrap '.($isHigh ? 'font-medium text-critical-600' : 'text-ink-600')]) }}>
    <span class="h-2 w-2 shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>{{ ucfirst((string) $name) }}
</span>

<nav class="flex flex-wrap gap-3 text-sm" aria-label="Sezioni della contabilità">
    @foreach (['index' => 'Prima nota', 'bills' => 'Acquisti', 'reports' => 'Bilanci e IVA', 'accounts' => 'Piano dei conti'] as $route => $label)
        <a href="{{ route('accounting.'.$route) }}" @class(['font-semibold text-brand-600' => request()->routeIs('accounting.'.$route)]) @if (request()->routeIs('accounting.'.$route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>

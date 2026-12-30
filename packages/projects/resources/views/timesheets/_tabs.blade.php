<nav aria-label="Fogli ore" class="flex gap-4 border-b border-ink-200 text-sm font-semibold">
    @foreach (['timesheets.index' => 'Settimana', 'timesheets.report' => 'Report'] as $route => $label)
        <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif class="-mb-px border-b-2 py-2 {{ request()->routeIs($route) ? 'border-brand-600 text-ink-900' : 'border-transparent text-ink-500 hover:text-ink-800' }}">{{ $label }}</a>
    @endforeach
</nav>
@if (session('status'))<div role="status" class="rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
@if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

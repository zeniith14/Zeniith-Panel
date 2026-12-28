@props(['title', 'subtitle' => null, 'createRoute' => null, 'createLabel' => 'Nuovo', 'back' => null])

<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        @if ($back)
            <a href="{{ $back }}" class="mb-1 inline-block text-sm font-medium text-brand-600 hover:underline">← Torna all'elenco</a>
        @endif
        <h2 class="text-xl font-light text-ink-800">{{ $title }}</h2>
        @if ($subtitle)<p class="mt-1 text-sm text-ink-500">{{ $subtitle }}</p>@endif
    </div>
    @if ($createRoute)
        @can('network.manage')
            <a href="{{ $createRoute }}" class="inline-flex items-center gap-2 self-start rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">
                <x-icon name="plus" class="h-4 w-4" />
                {{ $createLabel }}
            </a>
        @endcan
    @endif
</div>

@if ($errors->any())
    <div class="mb-5 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">
        <ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

{{ $slot }}

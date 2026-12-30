@extends('layouts.app')

@section('title', $event->name)

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <a href="{{ route('events.index') }}" class="text-sm text-brand-600">← Eventi</a>
        @if ($event->is_published)<p class="text-sm">Pagina di iscrizione: <a class="text-brand-600" href="{{ route('event-page.show', $event->slug) }}">{{ route('event-page.show', $event->slug) }}</a></p>@endif
        <div class="{{ $card }} text-sm">
            <h2 class="font-semibold">Iscritti</h2>
            @forelse ($event->registrations as $registration)
                <div class="flex flex-wrap items-center gap-3 border-t border-ink-100 py-1">
                    <span class="mr-auto">{{ $registration->name }} <span class="text-ink-500">{{ $registration->email }} {{ $registration->phone }}</span></span>
                    @can('events.manage')
                        <form method="POST" action="{{ route('events.registrations.update', [$event->id, $registration->id]) }}" class="flex gap-2">
                            @csrf @method('PUT')
                            <select name="status" aria-label="Stato di {{ $registration->name }}" class="{{ $input }}">@foreach (\Modules\Events\Models\Registration::STATUSES as $key => $label)<option value="{{ $key }}" @selected($registration->status === $key)>{{ $label }}</option>@endforeach</select>
                            <button class="font-medium text-brand-600">Salva</button>
                        </form>
                    @else
                        <span>{{ \Modules\Events\Models\Registration::STATUSES[$registration->status] }}</span>
                    @endcan
                </div>
            @empty
                <p class="text-ink-500">Nessun iscritto.</p>
            @endforelse
        </div>
        @can('events.manage')
            <form method="POST" action="{{ route('events.update', $event->id) }}" class="grid gap-3 {{ $card }} text-sm md:grid-cols-2">
                @csrf @method('PUT')
                @include('events::_form')
                <div class="md:col-span-2"><button class="{{ $primary }}">Salva</button></div>
            </form>
        @endcan
    </div>
@endsection

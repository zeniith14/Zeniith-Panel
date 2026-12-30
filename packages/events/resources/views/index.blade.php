@extends('layouts.app')

@section('title', 'Eventi')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        @can('events.manage')
            @php $event = null; @endphp
            <x-create-panel title="Nuovo evento" :open="$errors->any()">
                <form method="POST" action="{{ route('events.store') }}" class="grid gap-3 {{ $card }} text-sm md:grid-cols-2">
                    @csrf
                    @include('events::_form')
                    <div class="md:col-span-2"><button class="{{ $primary }}">Crea</button></div>
                </form>
            </x-create-panel>
        @endcan

        <ul class="divide-y divide-ink-100 {{ $card }} text-sm">
            @forelse ($events as $event)
                <li class="flex flex-wrap gap-3 py-2">
                    <a href="{{ route('events.show', $event->id) }}" class="mr-auto font-semibold text-brand-600">{{ $event->name }}</a>
                    <span class="text-ink-500">{{ $event->starts_at->format('d/m/Y H:i') }} · {{ $event->taken_count }}{{ $event->seats ? ' / '.$event->seats : '' }} iscritti</span>
                    @unless ($event->is_published)<span class="zn-badge bg-ink-100 text-ink-500">Bozza</span>@endunless
                </li>
            @empty
                <li class="py-4 text-center text-ink-500">Nessun evento.</li>
            @endforelse
        </ul>
        {{ $events->links() }}
    </div>
@endsection

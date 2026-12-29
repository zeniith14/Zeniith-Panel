@extends('layouts.app')

@section('title', 'Comunicazioni')

@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-light text-ink-800">Comunicazioni</h1>
        @can('communications.configure')
            <a href="{{ route('communications.settings') }}" class="rounded-xl border border-ink-200 px-3.5 py-2 text-sm font-medium text-ink-700">Caselle e webhook</a>
        @endcan
    </div>
    <div id="communications-inbox" x-ignore data-config="{{ json_encode($config) }}">
        <noscript>Per usare la casella serve JavaScript attivo nel browser.</noscript>
    </div>
@endsection

@push('scripts')
    @vite('packages/communications/resources/js/main.tsx')
@endpush

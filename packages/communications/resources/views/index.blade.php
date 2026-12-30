@extends('layouts.app')

@section('title', 'Comunicazioni')

@section('content')
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Comunicazioni e Telefono</h1>
            <p class="text-sm text-ink-500">Casella unica per email, chiamate, WhatsApp/Telegram, note interne e chat di team.</p>
        </div>
    </div>
    @include('communications::partials.nav')
    <div id="communications-inbox" x-ignore data-config="{{ json_encode($config) }}">
        <noscript>Per usare la casella serve JavaScript attivo nel browser.</noscript>
    </div>
@endsection

@push('scripts')
    @vite('packages/communications/resources/js/main.tsx')
@endpush

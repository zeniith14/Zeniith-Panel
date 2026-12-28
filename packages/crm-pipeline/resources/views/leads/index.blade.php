@extends('layouts.app')

@section('title', 'Pipeline commerciale')

@section('content')
    @if (session('error'))
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ session('error') }}</div>
    @endif

    {{-- La vista è un'isola React (resources/js/main.tsx di questo plugin):
         il resto del pannello resta Blade + Alpine. x-ignore tiene Alpine
         fuori da un DOM che gestisce React. --}}
    <div id="crm-pipeline" x-ignore data-config="{{ json_encode($config) }}">
        <noscript>Per usare la pipeline serve JavaScript attivo nel browser.</noscript>
    </div>
@endsection

@push('scripts')
    @vite('packages/crm-pipeline/resources/js/main.tsx')
@endpush

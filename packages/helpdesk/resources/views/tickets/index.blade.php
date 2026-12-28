@extends('layouts.app')

@section('title', $ticket === null ? 'Ticket' : $ticket->number)

@section('content')
    {{-- Isola React (resources/js/main.tsx di questo plugin): x-ignore tiene
         Alpine fuori da un DOM che gestisce React. --}}
    <div id="helpdesk" x-ignore data-config="{{ json_encode($config) }}">
        <noscript>Per usare i ticket serve JavaScript attivo nel browser.</noscript>
    </div>
@endsection

@push('scripts')
    @vite('packages/helpdesk/resources/js/main.tsx')
@endpush

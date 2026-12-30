@extends('helpdesk::portal.layout')

@section('title', 'Le tue richieste di assistenza')

@section('content')
    <form method="POST" action="{{ route('portal.link') }}" class="space-y-3 rounded-2xl border border-ink-200 bg-white p-6">
        @csrf
        <label class="block">Il tuo indirizzo email
            <input type="email" name="email" required autocomplete="email" value="{{ old('email') }}" class="mt-1 w-full rounded-xl border border-ink-200 px-3 py-2">
        </label>
        <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 font-semibold text-white">Mandami il link</button>
    </form>
    @if (Route::has('knowledge.public.index'))
        <p><a href="{{ route('knowledge.public.index') }}" class="font-semibold text-brand-600">Guide e risposte frequenti</a></p>
    @endif
@endsection

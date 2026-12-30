@extends('helpdesk::portal.layout')

@section('title', 'Le tue richieste di assistenza')

@section('content')
    <ul class="divide-y divide-ink-100 rounded-2xl border border-ink-200 bg-white px-4">
        @forelse ($tickets as $ticket)
            <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                <a href="{{ \Modules\Helpdesk\Support\Portal::ticketUrl($ticket) }}" class="font-semibold text-brand-600">{{ $ticket->number }} · {{ $ticket->title }}</a>
                <span class="text-ink-500">{{ $ticket->stage->customerLabel() }}</span>
            </li>
        @empty
            <li class="py-4 text-ink-500">Nessuna richiesta.</li>
        @endforelse
    </ul>

    @if (Route::has('knowledge.public.index'))
        <p><a href="{{ route('knowledge.public.index') }}" class="font-semibold text-brand-600">Guarda le guide: forse la risposta c’è già</a></p>
    @endif

    @if ($storeUrl)
        <form method="POST" action="{{ $storeUrl }}" enctype="multipart/form-data" class="space-y-3 rounded-2xl border border-ink-200 bg-white p-4">
            @csrf
            <h2 class="font-semibold text-ink-900">Nuova richiesta</h2>
            <label class="block">Oggetto<input name="title" required maxlength="200" value="{{ old('title') }}" class="mt-1 w-full rounded-xl border border-ink-200 px-3 py-2"></label>
            <label class="block">Cosa succede<textarea name="body" required rows="5" maxlength="10000" class="mt-1 w-full rounded-xl border border-ink-200 px-3 py-2">{{ old('body') }}</textarea></label>
            <label class="block">Allegati (facoltativi)<input type="file" name="files[]" multiple class="mt-1 block w-full"></label>
            <button class="rounded-xl bg-brand-600 px-4 py-2 font-semibold text-white">Invia</button>
        </form>
    @endif
@endsection

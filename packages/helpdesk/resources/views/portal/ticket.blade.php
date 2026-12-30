@extends('helpdesk::portal.layout')

@section('title', $ticket->number.' · '.$ticket->title)

@section('content')
    @php $zone = config('helpdesk.timezone'); @endphp
    <p class="text-ink-600"><a href="{{ $listUrl }}" class="font-medium text-brand-600">Tutte le richieste</a> · {{ $ticket->stage->customerLabel() }}</p>

    <ol class="space-y-3">
        @foreach ($messages as $message)
            <li class="rounded-2xl border border-ink-200 p-4 {{ $message->kind === 'reply' ? 'bg-brand-50' : 'bg-white' }}">
                <p class="text-xs text-ink-500">{{ $message->kind === 'reply' ? ($message->user?->name ?? config('app.name')) : 'Tu' }} · {{ $message->created_at->timezone($zone)->format('d/m/Y H:i') }}</p>
                <p class="mt-1 whitespace-pre-line break-words text-ink-900">{{ $message->body }}</p>
                @foreach ($message->attachments as $file)
                    <a href="{{ \Modules\Helpdesk\Support\Portal::signed('portal.attachment', ['ticket' => $ticket->id, 'attachment' => $file->id]) }}" class="mt-1 block text-brand-600">{{ $file->original_name }}</a>
                @endforeach
            </li>
        @endforeach
    </ol>

    @if ($ticket->stage->category === 'done')
        <form method="POST" action="{{ $rateUrl }}" class="space-y-3 rounded-2xl border border-ink-200 bg-white p-4">
            @csrf
            <fieldset>
                <legend class="font-semibold text-ink-900">Come è andata?</legend>
                <div class="mt-2 flex flex-wrap gap-4">
                    @foreach (array_reverse(\Modules\Helpdesk\Models\Ticket::RATINGS, true) as $value => $label)
                        <label class="flex items-center gap-1.5"><input type="radio" name="rating" value="{{ $value }}" required @checked((int) old('rating', $ticket->rating) === $value)> {{ $label }}</label>
                    @endforeach
                </div>
            </fieldset>
            <label class="block">Commento (facoltativo)<textarea name="comment" rows="2" maxlength="1000" class="mt-1 w-full rounded-xl border border-ink-200 px-3 py-2">{{ old('comment', $ticket->rating_comment) }}</textarea></label>
            <button class="rounded-xl bg-brand-600 px-4 py-2 font-semibold text-white">{{ $ticket->rating ? 'Cambia il voto' : 'Invia il voto' }}</button>
        </form>
    @endif

    <form method="POST" action="{{ $replyUrl }}" enctype="multipart/form-data" class="space-y-3 rounded-2xl border border-ink-200 bg-white p-4">
        @csrf
        <label class="block">{{ $ticket->stage->isClosed() ? 'Scrivi per riaprire la richiesta' : 'La tua risposta' }}
            <textarea name="body" required rows="4" maxlength="10000" class="mt-1 w-full rounded-xl border border-ink-200 px-3 py-2">{{ old('body') }}</textarea>
        </label>
        <label class="block">Allegati (facoltativi)<input type="file" name="files[]" multiple class="mt-1 block w-full"></label>
        <button class="rounded-xl bg-brand-600 px-4 py-2 font-semibold text-white">Invia</button>
    </form>
@endsection

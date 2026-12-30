@extends('layouts.app')

@section('title', 'Forum')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <p class="text-sm"><a class="text-brand-600" href="{{ route('questions.index') }}">Apri il forum pubblico</a></p>
        @forelse ($topics as $topic)
            <article class="{{ $card }} text-sm">
                <p><strong>{{ $topic->title }}</strong> · {{ $topic->author_name }} @unless ($topic->is_approved)<span class="zn-badge bg-warning-50 text-warning-700">Da approvare</span>@endunless @if ($topic->is_closed)<span class="zn-badge bg-ink-100 text-ink-500">Chiusa</span>@endif</p>
                <p class="whitespace-pre-line">{{ $topic->body }}</p>
                <form method="POST" action="{{ route('forum.topic', $topic->id) }}" class="flex gap-3">@csrf
                    @unless ($topic->is_approved)<button name="action" value="approve" class="font-medium text-brand-600">Approva</button>@endunless
                    <button name="action" value="{{ $topic->is_closed ? 'open' : 'close' }}" class="font-medium text-brand-600">{{ $topic->is_closed ? 'Riapri' : 'Chiudi' }}</button>
                    <button name="action" value="delete" class="text-critical-600" onclick="return confirm('Eliminare la discussione?')">Elimina</button>
                </form>
                @foreach ($topic->replies as $reply)
                    <div class="ml-4 border-t border-ink-100 py-1">
                        <p>{{ $reply->author_name }} @unless ($reply->is_approved)<span class="zn-badge bg-warning-50 text-warning-700">Da approvare</span>@endunless @if ($topic->solution_id === $reply->id)<span class="zn-badge bg-ink-100 text-ink-600">Soluzione</span>@endif</p>
                        <p class="whitespace-pre-line">{{ $reply->body }}</p>
                        <form method="POST" action="{{ route('forum.reply', [$topic->id, $reply->id]) }}" class="flex gap-3">@csrf
                            @unless ($reply->is_approved)<button name="action" value="approve" class="font-medium text-brand-600">Approva</button>@endunless
                            <button name="action" value="solution" class="font-medium text-brand-600">Segna come soluzione</button>
                            <button name="action" value="delete" class="text-critical-600">Elimina</button>
                        </form>
                    </div>
                @endforeach
                <form method="POST" action="{{ route('forum.answer', $topic->id) }}" class="mt-2 flex gap-2">@csrf<input name="body" required maxlength="5000" aria-label="Risposta" placeholder="Rispondi" class="{{ $input }}"><button class="{{ $primary }}">Invia</button></form>
            </article>
        @empty
            <p class="{{ $card }} text-sm text-ink-500">Nessuna discussione.</p>
        @endforelse
        {{ $topics->links() }}
    </div>
@endsection

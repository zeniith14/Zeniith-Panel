@extends('layouts.app')

@section('title', 'Competenze e valutazioni')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <div class="{{ $card }} text-sm"><h2 class="font-semibold">Competenze</h2>
            @forelse ($levels->groupBy('person') as $person => $rows)
                <p class="border-t border-ink-100 py-1"><strong>{{ $person }}</strong>: {{ $rows->map(fn ($row) => $row->skill.' '.str_repeat('★', (int) $row->level))->implode(' · ') }}</p>
            @empty
                <p class="text-ink-500">Nessuna competenza registrata.</p>
            @endforelse
            @if ($manages)
                <form method="POST" action="{{ route('talent.levels.store') }}" class="mt-3 flex flex-wrap items-end gap-2">@csrf
                    <label>Persona<select name="user_id" class="{{ $input }}">@foreach ($users as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select></label>
                    <label>Competenza<select name="skill_id" class="{{ $input }}">@foreach ($skills as $skill)<option value="{{ $skill->id }}">{{ $skill->name }}</option>@endforeach</select></label>
                    <label>Livello<select name="level" class="{{ $input }}"><option value="1">1 · base</option><option value="2">2 · autonomo</option><option value="3">3 · esperto</option><option value="4">4 · insegna</option><option value="0">Togli</option></select></label>
                    <button class="{{ $primary }}" @disabled($skills->isEmpty())>Salva</button></form>
                <form method="POST" action="{{ route('talent.skills.store') }}" class="mt-2 flex gap-2">@csrf<input name="name" required maxlength="100" placeholder="Nuova competenza" aria-label="Nuova competenza" class="{{ $input }} max-w-xs"><button class="rounded-xl border border-ink-200 px-3 font-semibold">Aggiungi</button></form>
            @endif
        </div>
        <div class="{{ $card }} space-y-2 text-sm"><h2 class="font-semibold">Valutazioni</h2>
            @forelse ($reviews as $review)
                <details class="border-t border-ink-100 py-1">
                    <summary class="cursor-pointer">{{ $review->user->name }} · entro il {{ $review->due_on->format('d/m/Y') }} · con {{ $review->reviewer->name }} @if ($review->closed_at)<span class="zn-badge bg-ink-100 text-ink-500">Chiusa</span>@endif</summary>
                    <p class="mt-1 text-ink-500">Autovalutazione</p><p class="whitespace-pre-line">{{ $review->self_assessment ?: '—' }}</p>
                    <p class="text-ink-500">Valutazione</p><p class="whitespace-pre-line">{{ $review->feedback ?: '—' }}</p>
                    <p class="text-ink-500">Obiettivi</p><p class="whitespace-pre-line">{{ $review->goals ?: '—' }}</p>
                    @if (! $review->closed_at && $review->user_id === auth()->id())
                        <form method="POST" action="{{ route('talent.reviews.write', $review->id) }}" class="mt-2 space-y-2">@csrf @method('PUT')<textarea name="self_assessment" rows="3" required aria-label="La tua autovalutazione" class="{{ $input }}">{{ $review->self_assessment }}</textarea><button class="{{ $primary }}">Salva autovalutazione</button></form>
                    @elseif (! $review->closed_at && $review->reviewer_id === auth()->id())
                        <form method="POST" action="{{ route('talent.reviews.write', $review->id) }}" class="mt-2 space-y-2">@csrf @method('PUT')<label class="block">Valutazione<textarea name="feedback" rows="3" class="{{ $input }}">{{ $review->feedback }}</textarea></label><label class="block">Obiettivi<textarea name="goals" rows="2" class="{{ $input }}">{{ $review->goals }}</textarea></label><label class="flex items-center gap-1.5"><input type="checkbox" name="close" value="1"> Chiudi la valutazione</label><button class="{{ $primary }}">Salva</button></form>
                    @endif
                </details>
            @empty
                <p class="text-ink-500">Nessuna valutazione.</p>
            @endforelse
            @if ($manages)
                <form method="POST" action="{{ route('talent.reviews.store') }}" class="flex flex-wrap items-end gap-2 border-t border-ink-100 pt-3">@csrf
                    <label>Chi<select name="user_id" class="{{ $input }}">@foreach ($users as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select></label>
                    <label>Valuta<select name="reviewer_id" class="{{ $input }}">@foreach ($users as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select></label>
                    <label>Entro<input type="date" name="due_on" required class="{{ $input }}"></label>
                    <button class="{{ $primary }}">Programma</button></form>
            @endif
        </div>
    </div>
@endsection

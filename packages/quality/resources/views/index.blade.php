@extends('layouts.app')

@section('title', 'Qualità')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <nav class="flex gap-3 text-sm" aria-label="Filtro controlli">
            <a href="{{ route('quality.index') }}" @class(['font-semibold text-brand-600' => ! $all])>Da fare o falliti</a>
            <a href="{{ route('quality.index', ['all' => 1]) }}" @class(['font-semibold text-brand-600' => $all])>Tutti</a>
        </nav>
        <ul class="divide-y divide-ink-100 {{ $card }} text-sm">
            @forelse ($checks as $check)
                <li class="py-2">
                    <p><strong>{{ $check->reference }}</strong> · {{ $check->point->name }}
                        @if ($check->result === 'pass')<span class="zn-badge bg-ink-100 text-ink-600">Superato</span>@elseif ($check->result === 'fail')<span class="zn-badge bg-critical-50 text-critical-700">Fallito</span>@endif</p>
                    @if ($check->point->instructions)<p class="whitespace-pre-line text-ink-500">{{ $check->point->instructions }}</p>@endif
                    @if ($check->note)<p>{{ $check->note }}</p>@endif
                    @if ($check->result !== 'pass')
                        @can('quality.check')
                            <form method="POST" action="{{ route('quality.record', $check->id) }}" class="mt-1 flex flex-wrap items-end gap-2">
                                @csrf
                                <label>Nota<input name="note" maxlength="1000" class="{{ $input }}"></label>
                                <button name="result" value="pass" class="{{ $primary }}">Superato</button>
                                <button name="result" value="fail" class="rounded-xl border border-ink-200 px-3 py-2 font-semibold text-critical-600">Fallito</button>
                            </form>
                        @endcan
                    @endif
                </li>
            @empty
                <li class="py-4 text-center text-ink-500">Nessun controllo.</li>
            @endforelse
        </ul>
        {{ $checks->links() }}
        @can('quality.manage')
            <div class="{{ $card }} space-y-2 text-sm">
                <h2 class="font-semibold">Punti di controllo</h2>
                @foreach ($points as $point)
                    <details class="border-t border-ink-100 py-1"><summary class="cursor-pointer">{{ $point->name }}@unless ($point->is_active) · non attivo @endunless</summary>
                        <form method="POST" action="{{ route('quality.points.update', $point->id) }}" class="mt-2 grid gap-2 md:grid-cols-2">@csrf @method('PUT') @include('quality::_point')<div><button class="{{ $primary }}">Salva</button></div></form>
                    </details>
                @endforeach
                <form method="POST" action="{{ route('quality.points.store') }}" class="grid gap-2 border-t border-ink-100 pt-3 md:grid-cols-2">@csrf @include('quality::_point', ['point' => null])<div><button class="{{ $primary }}">Aggiungi punto</button></div></form>
            </div>
        @endcan
    </div>
@endsection

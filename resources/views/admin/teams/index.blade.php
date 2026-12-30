@extends('layouts.app')

@section('title', 'Squadre')

@section('content')
    <div class="mb-6">
        <h2 class="text-xl font-light text-ink-800">Squadre</h2>
        <p class="mt-1 text-sm text-ink-500">
            Chi ha il permesso "vedere quelli della squadra" vede il lavoro delle persone con cui condivide una squadra.
            Cosa può fare ognuno si decide in <a href="{{ route('admin.roles.index') }}" class="font-medium text-brand-600 hover:underline">Ruoli e permessi</a>.
        </p>
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <div class="space-y-4">
        @forelse ($teams as $team)
            <section class="rounded-2xl border border-ink-200 bg-white p-4 shadow-sm shadow-ink-900/5">
                <form method="POST" action="{{ route('admin.teams.update', $team) }}">
                    @csrf
                    @method('PUT')
                    @include('admin.teams._fields', ['team' => $team])
                    <button type="submit" class="mt-4 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Salva</button>
                </form>
                <form method="POST" action="{{ route('admin.teams.destroy', $team) }}" class="mt-2" onsubmit="return confirm(@js('Eliminare la squadra '.$team->name.'?'))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-xs font-semibold text-critical-600 hover:underline">Elimina squadra</button>
                </form>
            </section>
        @empty
            <p class="rounded-2xl border border-ink-200 bg-white p-5 text-sm text-ink-500">Ancora nessuna squadra.</p>
        @endforelse

        <section class="rounded-2xl border border-ink-200 bg-white p-4 shadow-sm shadow-ink-900/5">
            <h3 class="mb-3 text-sm font-semibold text-ink-900">Nuova squadra</h3>
            <form method="POST" action="{{ route('admin.teams.store') }}">
                @csrf
                @include('admin.teams._fields', ['team' => null])
                <button type="submit" class="mt-4 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Crea squadra</button>
            </form>
        </section>
    </div>
@endsection

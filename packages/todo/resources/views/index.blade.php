@extends('layouts.app')

@section('title', 'Da fare')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <form method="POST" action="{{ route('todo.store') }}" class="{{ $card }} flex flex-wrap items-end gap-2 text-sm">
            @csrf
            <label class="grow">Cosa<input name="title" required maxlength="200" autofocus class="{{ $input }}"></label>
            <label>Entro<input type="date" name="due_on" class="{{ $input }}"></label>
            <label>Per<select name="user_id" class="{{ $input }}">@foreach ($users as $user)<option value="{{ $user->id }}" @selected($user->id === auth()->id())>{{ $user->name }}</option>@endforeach</select></label>
            <label class="flex items-center gap-1.5 py-2"><input type="checkbox" name="is_important" value="1"> Importante</label>
            <button class="{{ $primary }}">Aggiungi</button>
        </form>
        <nav class="flex gap-3 text-sm" aria-label="Filtro"><a href="{{ route('todo.index') }}" @class(['font-semibold text-brand-600' => ! $done])>Da fare</a><a href="{{ route('todo.index', ['done' => 1]) }}" @class(['font-semibold text-brand-600' => $done])>Fatte</a></nav>
        <ul class="divide-y divide-ink-100 {{ $card }} text-sm">
            @forelse ($tasks as $task)
                <li class="flex items-center gap-3 py-2">
                    <form method="POST" action="{{ route('todo.toggle', $task->id) }}">@csrf<button class="h-5 w-5 rounded border border-ink-300 text-xs" aria-label="{{ $task->done_at ? 'Riapri' : 'Segna fatta' }}: {{ $task->title }}">{{ $task->done_at ? '✓' : '' }}</button></form>
                    <span class="mr-auto"><span @class(['font-semibold' => $task->is_important, 'line-through text-ink-500' => $task->done_at])>{{ $task->title }}</span>
                        <span class="block text-ink-500">@if ($task->due_on)<span @class(['text-critical-700' => ! $task->done_at && $task->due_on->lt($today)])>entro il {{ $task->due_on->format('d/m/Y') }}</span>@endif @if ($task->creator && $task->created_by_id !== auth()->id())· da {{ $task->creator->name }}@endif</span></span>
                    <form method="POST" action="{{ route('todo.destroy', $task->id) }}">@csrf @method('DELETE')<button class="text-critical-600">Elimina</button></form>
                </li>
            @empty
                <li class="py-4 text-center text-ink-500">Niente in elenco.</li>
            @endforelse
        </ul>
        {{ $tasks->links() }}
    </div>
@endsection

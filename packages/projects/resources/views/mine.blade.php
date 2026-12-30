@extends('layouts.app')

@section('title', 'Le mie attività')

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-baseline justify-between gap-3">
            <h1 class="text-xl font-light text-ink-800">Le mie attività</h1>
            <a href="{{ route('projects.index') }}" class="text-sm font-medium text-brand-600">Tutti i progetti</a>
        </div>
        <ul class="divide-y divide-ink-100 rounded-2xl border border-ink-200 bg-white text-sm">
            @forelse ($tasks as $task)
                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                    <a href="{{ route('projects.show', $task->project) }}" class="font-medium text-brand-600">{{ $task->title }}</a>
                    <span class="text-ink-500">{{ $task->project->number }} · {{ $task->project->name }} · {{ \Modules\Projects\Models\Task::STATUSES[$task->status] }}
                        @if ($task->end_date)
                            · <span @class(['font-semibold text-danger-600' => $task->end_date->toDateString() < $today])>
                                {{ $task->end_date->toDateString() < $today ? 'in ritardo dal' : 'entro il' }} {{ $task->end_date->format('d/m/Y') }}</span>
                        @endif
                    </span>
                </li>
            @empty
                <li class="px-4 py-8 text-center text-ink-400">Nessuna attività aperta assegnata a te.</li>
            @endforelse
        </ul>
        {{ $tasks->links() }}
    </div>
@endsection

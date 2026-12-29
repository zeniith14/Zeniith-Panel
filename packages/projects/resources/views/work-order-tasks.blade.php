@can('projects.view')
    @if ($linkedTasks->isNotEmpty())
        <section class="rounded-2xl border border-ink-200 bg-white p-5 text-sm">
            <h3 class="font-semibold text-ink-900">Attività di progetto</h3>
            <ul class="mt-2 divide-y divide-ink-100">
                @foreach ($linkedTasks as $task)
                    <li class="py-2"><a href="{{ route('projects.show', $task->project) }}" class="font-medium text-brand-600">{{ $task->project->number }}</a> {{ $task->title }} · {{ \Modules\Projects\Models\Task::STATUSES[$task->status] }}</li>
                @endforeach
            </ul>
        </section>
    @endif
@endcan

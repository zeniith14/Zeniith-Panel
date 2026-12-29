<div class="rounded-2xl border border-ink-200 bg-white p-5 text-sm">
    <ul class="divide-y divide-ink-100">
        @forelse ($projects as $project)
            <li class="flex justify-between gap-3 py-2">
                <span><a href="{{ route('projects.show', $project) }}" class="font-medium text-brand-600">{{ $project->number }}</a> {{ $project->name }}</span>
                <span class="text-ink-500">{{ \Modules\Projects\Models\Project::STATUSES[$project->status] }}</span>
            </li>
        @empty
            <li class="py-2 text-ink-400">Nessun progetto.</li>
        @endforelse
    </ul>
</div>

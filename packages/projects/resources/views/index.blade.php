@extends('layouts.app')

@section('title', 'Progetti')

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-baseline justify-between gap-3">
            <h1 class="text-xl font-light text-ink-800">Progetti</h1>
            <a href="{{ route('projects.mine') }}" class="text-sm font-medium text-brand-600">Le mie attività</a>
        </div>
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        @can('projects.create')
            <details class="rounded-2xl border border-ink-200 bg-white p-5" @if ($errors->any()) open @endif>
                <summary class="cursor-pointer text-sm font-semibold text-ink-900">Nuovo progetto</summary>
                <form method="POST" action="{{ route('projects.store') }}" class="mt-3 grid gap-3 md:grid-cols-3">
                    @csrf
                    @include('projects::fields', ['project' => null])
                    <div class="md:col-span-3"><button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Crea</button></div>
                </form>
            </details>
        @endcan

        <form method="GET" class="text-sm">
            <label>Stato
                <select name="status" class="rounded-xl border border-ink-200 bg-white px-3 py-2" onchange="this.form.submit()">
                    <option value="">Tutti</option>
                    @foreach (\Modules\Projects\Models\Project::STATUSES as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach
                </select>
            </label>
        </form>

        <div class="overflow-x-auto rounded-2xl border border-ink-200 bg-white">
            <table class="w-full min-w-[640px] text-left text-sm">
                <thead class="bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                    <tr><th class="px-4 py-3">Codice</th><th class="px-4 py-3">Nome</th><th class="px-4 py-3">Cliente</th><th class="px-4 py-3">Attività</th><th class="px-4 py-3">Consegna</th><th class="px-4 py-3">Stato</th></tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    @forelse ($projects as $project)
                        <tr>
                            <td class="px-4 py-3"><a href="{{ route('projects.show', $project) }}" class="font-medium text-brand-600">{{ $project->number }}</a></td>
                            <td class="px-4 py-3">{{ $project->name }}</td>
                            <td class="px-4 py-3">{{ $project->customer?->name ?? 'Interno' }}</td>
                            <td class="px-4 py-3">{{ $project->done_count }} di {{ $project->tasks_count }}</td>
                            <td class="px-4 py-3">{{ $project->due_date?->format('d/m/Y') ?? '-' }}</td>
                            <td class="px-4 py-3"><span class="zn-badge bg-ink-100 text-ink-700">{{ \Modules\Projects\Models\Project::STATUSES[$project->status] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-ink-400">Nessun progetto.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $projects->links() }}
    </div>
@endsection

@extends('layouts.app')

@section('title', $project->number)

@section('content')
    <div class="space-y-4">
        <div>
            <a href="{{ route('projects.index') }}" class="text-sm font-medium text-brand-600">Progetti</a>
            <h1 class="text-xl font-light text-ink-800">{{ $project->number }} · {{ $project->name }}</h1>
            <p class="text-sm text-ink-500">
                @if ($project->customer)<a href="{{ route('clients.show', $project->customer) }}" class="text-brand-600">{{ $project->customer->name }}</a> · @endif
                {{ \Modules\Projects\Models\Project::STATUSES[$project->status] }}
                @if ($project->document) · {{ $project->document->number }} @endif
            </p>
        </div>
        @if (session('status'))<div role="status" class="rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-800">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        @can('projects.edit')
            <details class="rounded-2xl border border-ink-200 bg-white p-5">
                <summary class="cursor-pointer text-sm font-semibold text-ink-900">Dati del progetto</summary>
                <form method="POST" action="{{ route('projects.update', $project) }}" class="mt-3 grid gap-3 md:grid-cols-3">
                    @csrf @method('PUT')
                    @include('projects::fields', ['customers' => \App\Models\Customer::query()->orderBy('name')->get(['id', 'name'])])
                    <div class="md:col-span-3"><button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Salva</button></div>
                </form>
                @can('projects.delete')
                    <form method="POST" action="{{ route('projects.destroy', $project) }}" class="mt-3" onsubmit="return confirm('Eliminare il progetto e le sue attività?')">
                        @csrf @method('DELETE')
                        <button class="text-sm font-medium text-danger-600">Elimina progetto</button>
                    </form>
                @endcan
            </details>
        @endcan

        <div id="project-board" x-ignore data-url="{{ route('projects.show', $project) }}">
            <noscript>Per usare le attività serve JavaScript attivo nel browser.</noscript>
        </div>
    </div>
@endsection

@push('scripts')
    @vite('packages/projects/resources/js/main.tsx')
@endpush

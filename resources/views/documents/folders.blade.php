@extends('layouts.app')

@section('title', 'Cartelle dei documenti')

@section('content')
    @php $input = 'rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm'; @endphp
    <div class="max-w-4xl space-y-4">
        <div>
            <a href="{{ route('documents.index') }}" class="text-sm font-medium text-brand-600">Documenti</a>
            <h1 class="text-xl font-light text-ink-800">Cartelle</h1>
        </div>
        @if (session('status'))<div role="status" class="rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-800">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        <section class="space-y-3 rounded-2xl border border-ink-200 bg-white p-5">
            @foreach ([...$paths->keys()->all(), null] as $id)
                @php $folder = $id === null ? null : $folders[$id]; @endphp
                <div class="flex flex-wrap items-center gap-2">
                    <form method="POST" action="{{ $folder ? route('document-folders.update', $folder) : route('document-folders.store') }}" class="flex flex-wrap items-center gap-2">
                        @csrf
                        @if ($folder) @method('PUT') @endif
                        <input name="name" required maxlength="100" value="{{ $folder?->name }}" placeholder="Nuova cartella" aria-label="Nome della cartella" class="{{ $input }}">
                        <select name="parent_id" aria-label="Dentro la cartella" class="{{ $input }}">
                            <option value="">Primo livello</option>
                            @foreach ($paths as $parentId => $path)<option value="{{ $parentId }}" @selected($folder?->parent_id === $parentId)>{{ $path }}</option>@endforeach
                        </select>
                        <button class="text-sm font-medium text-brand-600">{{ $folder ? 'Salva' : 'Crea' }}</button>
                    </form>
                    @if ($folder)
                        <span class="text-xs text-ink-500">{{ $folder->documents_count }} documenti</span>
                        @if (! $folder->documents_count && ! $folder->children_count)
                            <form method="POST" action="{{ route('document-folders.destroy', $folder) }}">@csrf @method('DELETE')<button class="text-xs text-danger-600">Elimina</button></form>
                        @endif
                    @endif
                </div>
            @endforeach
        </section>
    </div>
@endsection

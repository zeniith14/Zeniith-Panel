@extends('layouts.app')

@section('title', 'Listini')

@section('content')
    @php $input = 'rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm'; @endphp
    <div class="space-y-5">
        <div>
            <h1 class="text-xl font-light text-ink-800">Listini e gruppi</h1>
            <p class="mt-1 max-w-3xl text-sm text-ink-500">Per ogni voce vale il listino del cliente, poi quello del suo gruppo, poi il predefinito, poi il prezzo base del catalogo.</p>
        </div>
        @if (session('status'))<div role="status" class="rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-800">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        <section class="rounded-2xl border border-ink-200 bg-white p-5">
            <h2 class="font-semibold text-ink-900">Listini</h2>
            <ul class="mt-2 divide-y divide-ink-100 text-sm">
                @forelse ($lists as $list)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span>{{ $list->name }} @if ($list->is_default)<span class="zn-badge bg-accent-100 text-brand-700">Predefinito</span>@endif @unless ($list->is_active)<span class="zn-badge bg-ink-100 text-ink-500">Non attivo</span>@endunless</span>
                        <span class="text-ink-500">{{ $list->items_count }} voci
                            @can('price_lists.edit')<a href="{{ route('sales.price-lists.edit', $list) }}" class="ml-3 font-medium text-brand-600">Apri</a>@endcan
                        </span>
                    </li>
                @empty
                    <li class="py-2 text-ink-400">Nessun listino.</li>
                @endforelse
            </ul>
            @can('price_lists.edit')
                <form method="POST" action="{{ route('sales.price-lists.store') }}" class="mt-3 flex flex-wrap items-center gap-2">
                    @csrf
                    <input name="name" required maxlength="100" placeholder="Nome del listino" aria-label="Nome del listino" class="{{ $input }}">
                    <input type="hidden" name="is_active" value="1">
                    <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="is_default" value="1"> Predefinito</label>
                    <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Crea listino</button>
                </form>
            @endcan
        </section>

        <section class="rounded-2xl border border-ink-200 bg-white p-5">
            <h2 class="font-semibold text-ink-900">Gruppi di clienti</h2>
            <p class="mt-1 text-xs text-ink-500">Il gruppo si assegna dalla modifica del cliente.</p>
            @can('price_lists.edit')
                @foreach ([...$groups, new \Modules\Sales\Models\CustomerGroup] as $group)
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <form method="POST" action="{{ $group->exists ? route('sales.groups.update', $group) : route('sales.groups.store') }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            @if ($group->exists) @method('PUT') @endif
                            <input name="name" required maxlength="100" value="{{ $group->name }}" placeholder="Nuovo gruppo" aria-label="Nome del gruppo" class="{{ $input }}">
                            <select name="price_list_id" aria-label="Listino del gruppo" class="{{ $input }}">
                                <option value="">Nessun listino</option>
                                @foreach ($lists as $list)<option value="{{ $list->id }}" @selected($group->price_list_id === $list->id)>{{ $list->name }}</option>@endforeach
                            </select>
                            <button class="text-sm font-medium text-brand-600">{{ $group->exists ? 'Salva' : 'Aggiungi' }}</button>
                        </form>
                        @if ($group->exists)
                            <span class="text-xs text-ink-500">{{ $group->members_count }} clienti</span>
                            <form method="POST" action="{{ route('sales.groups.destroy', $group) }}">@csrf @method('DELETE')<button class="text-xs text-danger-600">Elimina</button></form>
                        @endif
                    </div>
                @endforeach
            @else
                <ul class="mt-2 text-sm">@foreach ($groups as $group)<li>{{ $group->name }} ({{ $group->members_count }} clienti)</li>@endforeach</ul>
            @endcan
        </section>
    </div>
@endsection

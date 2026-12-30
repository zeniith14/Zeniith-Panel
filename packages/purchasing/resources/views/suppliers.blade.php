@extends('layouts.app')

@section('title', 'Fornitori')

@section('content')
    @php $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm'; @endphp
    <div class="space-y-4">
        @include('purchasing::_messages')

        @can('purchases.edit')
            <x-create-panel :title="$editing ? 'Modifica fornitore' : 'Nuovo fornitore'" :open="$errors->any() || (bool) $editing">
                <form method="POST" action="{{ $editing ? route('purchasing.suppliers.update', $editing) : route('purchasing.suppliers.store') }}" class="grid gap-3 rounded-2xl border border-ink-200 bg-white p-4 md:grid-cols-2">
                    @csrf
                    @if ($editing) @method('PUT') @endif
                    <label class="text-sm">Nome<input name="name" required maxlength="150" value="{{ old('name', $editing?->name) }}" class="{{ $input }}"></label>
                    <label class="text-sm">Partita IVA<input name="vat_number" maxlength="20" value="{{ old('vat_number', $editing?->vat_number) }}" class="{{ $input }}"></label>
                    <label class="text-sm">Email<input type="email" name="email" value="{{ old('email', $editing?->email) }}" class="{{ $input }}"></label>
                    <label class="text-sm">Telefono<input name="phone" maxlength="50" value="{{ old('phone', $editing?->phone) }}" class="{{ $input }}"></label>
                    <label class="text-sm md:col-span-2">Note<textarea name="notes" rows="2" class="{{ $input }}">{{ old('notes', $editing?->notes) }}</textarea></label>
                    <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editing?->is_active ?? true))> Attivo</label>
                    <div class="md:col-span-2"><button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">{{ $editing ? 'Salva' : 'Crea' }}</button></div>
                </form>
                @if ($editing)
                    <form method="POST" action="{{ route('purchasing.suppliers.destroy', $editing) }}" onsubmit="return confirm('Eliminare il fornitore?')">
                        @csrf @method('DELETE')
                        <button class="text-sm font-medium text-danger-600">Elimina fornitore</button>
                    </form>
                @endif
            </x-create-panel>
        @endcan

        <form method="GET" class="flex gap-2">
            <input type="search" name="search" value="{{ $search }}" placeholder="Cerca un fornitore" aria-label="Cerca un fornitore" class="{{ $input }} max-w-xs">
            <button class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm font-semibold">Cerca</button>
        </form>

        <ul class="divide-y divide-ink-100 rounded-2xl border border-ink-200 bg-white px-4 text-sm">
            @forelse ($suppliers as $supplier)
                <li class="flex flex-wrap items-center gap-3 py-2">
                    <span class="mr-auto"><strong class="text-ink-900">{{ $supplier->name }}</strong>@unless ($supplier->is_active) <span class="zn-badge bg-ink-100 text-ink-500">Non attivo</span>@endunless
                        <span class="block text-ink-500">{{ collect([$supplier->email, $supplier->phone, $supplier->vat_number])->filter()->implode(' · ') }}</span></span>
                    <a href="{{ route('purchasing.orders.index', ['supplier_id' => $supplier->id]) }}" class="text-brand-600">{{ $supplier->orders_count }} ordini</a>
                    @can('purchases.edit')<a href="{{ route('purchasing.suppliers.index', ['edit' => $supplier->id]) }}" class="font-medium text-brand-600">Modifica</a>@endcan
                </li>
            @empty
                <li class="py-4 text-center text-ink-500">Nessun fornitore.</li>
            @endforelse
        </ul>
        {{ $suppliers->links() }}

    </div>
@endsection

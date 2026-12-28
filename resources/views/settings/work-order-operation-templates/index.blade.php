@extends('layouts.app')

@section('title', 'Lavorazioni tecniche')

@section('content')

    <div class="py-8"><div class="max-w-6xl mx-auto sm:px-6 lg:px-8 space-y-6">
        @if (session('status')) <div class="rounded bg-emerald-50 p-4 text-emerald-800">{{ session('status') }}</div> @endif
        <div class="bg-white p-6 shadow-sm sm:rounded-lg">
            <h3 class="text-lg font-semibold">Nuova lavorazione</h3>
            <p class="mt-1 text-sm text-gray-600">La checklist appare al tecnico quando il work order usa questa lavorazione. È un controllo registrato, non un blocco alla partenza.</p>
            <form method="POST" action="{{ route('settings.work-order-operation-templates.store') }}" class="mt-5 space-y-4">@csrf
                <div><label class="block text-sm font-medium">Nome</label><input name="name" required class="mt-1 w-full rounded border-gray-300" value="{{ old('name') }}"></div>
                <div><label class="block text-sm font-medium">Descrizione</label><textarea name="description" class="mt-1 w-full rounded border-gray-300">{{ old('description') }}</textarea></div>
                <div class="grid gap-4 md:grid-cols-2"><div><label class="block text-sm font-medium">Test fisici, uno per riga</label><textarea name="physical_tests_text" class="mt-1 w-full rounded border-gray-300"></textarea></div><div><label class="block text-sm font-medium">Test funzionali, uno per riga</label><textarea name="functional_tests_text" class="mt-1 w-full rounded border-gray-300"></textarea></div></div>
                <div><p class="text-sm font-medium">Materiali</p><div class="mt-2 grid gap-2 md:grid-cols-3"><input name="materials[0][name]" placeholder="Materiale" class="rounded border-gray-300"><input name="materials[0][quantity]" placeholder="Quantità" class="rounded border-gray-300"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="materials[0][is_required]" value="1" checked> Obbligatorio</label></div></div>
                <input type="hidden" name="requires_customer_confirmation" value="1"><input type="hidden" name="is_active" value="1"><button class="rounded bg-brand-600 px-4 py-2 font-medium text-white">Salva lavorazione</button>
            </form>
        </div>
        <div class="bg-white p-6 shadow-sm sm:rounded-lg"><h3 class="text-lg font-semibold">Lavorazioni configurate</h3><div class="mt-4 space-y-3">@forelse($templates as $template)<article class="rounded border p-4"><div class="font-semibold">{{ $template->name }}</div><p class="text-sm text-gray-600">{{ $template->description }}</p><ul class="mt-2 list-disc pl-5 text-sm">@foreach($template->materials as $material)<li>{{ $material->name }} {{ $material->quantity ? '· '.$material->quantity : '' }}</li>@endforeach</ul></article>@empty<p class="text-sm text-gray-600">Nessuna lavorazione configurata.</p>@endforelse</div></div>
    </div></div>
@endsection

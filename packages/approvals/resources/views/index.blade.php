@extends('layouts.app')

@section('title', 'Approvazioni')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <x-create-panel title="Nuova richiesta" :open="$errors->any()">
            <form method="POST" action="{{ route('approvals.store') }}" class="grid gap-3 {{ $card }} text-sm md:grid-cols-2">
                @csrf
                <label>Categoria<select name="approval_category_id" required class="{{ $input }}">@foreach ($categories->where('is_active', true) as $category)<option value="{{ $category->id }}">{{ $category->name }} ({{ $category->approver->name }})</option>@endforeach</select></label>
                <label>Importo € (se serve)<input type="number" step="0.01" min="0" name="amount" value="{{ old('amount') }}" class="{{ $input }}"></label>
                <label class="md:col-span-2">Oggetto<input name="title" required maxlength="200" value="{{ old('title') }}" class="{{ $input }}"></label>
                <label class="md:col-span-2">Dettagli<textarea name="description" rows="2" class="{{ $input }}">{{ old('description') }}</textarea></label>
                <div><button class="{{ $primary }}" @disabled($categories->where('is_active', true)->isEmpty())>Invia</button></div>
                @if ($categories->where('is_active', true)->isEmpty())<p class="text-ink-500">Serve prima una categoria.</p>@endif
            </form>
        </x-create-panel>

        @if ($toDecide->isNotEmpty())
            <div class="{{ $card }} text-sm">
                <h2 class="font-semibold">Da decidere</h2>
                @foreach ($toDecide as $row)
                    <div class="border-t border-ink-100 py-2">
                        <p><strong>{{ $row->title }}</strong> · {{ $row->requester->name }} · {{ $row->category->name }}@if ($row->amount !== null) · € {{ number_format((float) $row->amount, 2, ',', '.') }}@endif</p>
                        <p class="whitespace-pre-line text-ink-600">{{ $row->description }}</p>
                        <form method="POST" action="{{ route('approvals.decide', $row->id) }}" class="mt-1 flex flex-wrap items-end gap-2">
                            @csrf
                            <label>Risposta<input name="answer" maxlength="500" class="{{ $input }}"></label>
                            <button name="status" value="approved" class="{{ $primary }}">Approva</button>
                            <button name="status" value="refused" class="rounded-xl border border-ink-200 px-3 py-2 font-semibold text-critical-600">Rifiuta</button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif


        <ul class="divide-y divide-ink-100 {{ $card }} text-sm">
            @forelse ($requests as $row)
                <li class="flex flex-wrap items-center gap-3 py-2">
                    <span class="mr-auto"><strong>{{ $row->title }}</strong> <span class="text-ink-500">{{ $row->requester->name }} → {{ $row->approver->name }} · {{ $row->created_at->toDisplayTimezone()->format('d/m/Y') }}</span>@if ($row->answer)<span class="block text-ink-600">{{ $row->answer }}</span>@endif</span>
                    <span class="zn-badge bg-ink-100 text-ink-600">{{ \Modules\Approvals\Models\ApprovalRequest::STATUSES[$row->status] }}</span>
                    @if ($row->status === 'pending' && $row->requester_id === auth()->id())
                        <form method="POST" action="{{ route('approvals.withdraw', $row->id) }}">@csrf<button class="text-critical-600">Ritira</button></form>
                    @endif
                </li>
            @empty
                <li class="py-4 text-center text-ink-500">Nessuna richiesta.</li>
            @endforelse
        </ul>
        {{ $requests->links() }}

        @can('approvals.manage')
            <div class="{{ $card }} space-y-2 text-sm">
                <h2 class="font-semibold">Categorie</h2>
                @foreach ($categories as $category)
                    <form method="POST" action="{{ route('approvals.categories.update', $category->id) }}" class="flex flex-wrap items-end gap-2">@csrf @method('PUT') @include('approvals::_category')<button class="font-medium text-brand-600">Salva</button></form>
                @endforeach
                <form method="POST" action="{{ route('approvals.categories.store') }}" class="flex flex-wrap items-end gap-2 border-t border-ink-100 pt-3">@csrf @include('approvals::_category', ['category' => null])<button class="{{ $primary }}">Aggiungi categoria</button></form>
            </div>
        @endcan
    </div>
@endsection

@extends('layouts.app')

@section('title', 'Contratti '.$site->name)

@section('content')
    @if (\Illuminate\Support\Facades\Route::has('customer-services.index'))
        <a href="{{ route('customer-services.index', [$customer, $site]) }}" class="text-sm font-medium text-brand-600">← Torna ai servizi</a>
    @endif
    <h2 class="mt-4 text-xl font-light text-ink-800">Contratti: {{ $assignment->label }}</h2>
    <p class="text-sm text-ink-500">{{ $customer->name }} — {{ $site->name }}</p>
    @if (session('acceptance_url'))
        <div role="status" class="mt-4 rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">
            Link di accettazione creato. Copialo ora: non sarà più mostrato.
            <input readonly value="{{ session('acceptance_url') }}" aria-label="Link di accettazione" @focus="$event.target.select()" x-data class="mt-2 w-full rounded border border-success-200 bg-white px-2 py-1 font-mono text-xs">
        </div>
    @endif
    @if (session('status'))<div class="mt-4 rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="mt-4 rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

    @can('documents.create')
        <form method="POST" action="{{ route('contracts.store', [$customer, $site, $assignment]) }}" class="mt-6 grid gap-3 rounded-2xl border border-ink-200 bg-white p-5 shadow-sm md:grid-cols-3">
            @csrf
            <select name="document_template_id" required class="rounded-xl border border-ink-200 p-2.5"><option value="">Template</option>@foreach($templates as $template)<option value="{{ $template->id }}">{{ $template->name }}</option>@endforeach</select>
            <select name="work_order_id" class="rounded-xl border border-ink-200 p-2.5"><option value="">Nessun ordine di lavoro</option>@foreach($workOrders as $workOrder)<option value="{{ $workOrder->id }}">#{{ $workOrder->id }} {{ $workOrder->title }}</option>@endforeach</select>
            <select name="source_document_id" class="rounded-xl border border-ink-200 p-2.5"><option value="">Nessun preventivo di origine</option>@foreach($sourceQuotes as $quote)<option value="{{ $quote->id }}">{{ $quote->number ? "{$quote->number} · " : '' }}{{ $quote->title }}</option>@endforeach</select>
            <x-document-lines :customer="$customer" class="md:col-span-3" />
            <p class="text-xs text-ink-500 md:col-span-3">Senza righe si tengono quelle della versione precedente o del preventivo di origine.</p>
            <button class="rounded-xl bg-ink-800 px-4 py-2.5 text-sm font-medium text-white md:col-span-3">Genera contratto</button>
        </form>
    @endcan

    @foreach ($documents as $document)
        <div class="mt-6 rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="font-semibold text-ink-900">{{ $document->title }}@if ($document->archived_at) <span class="zn-badge bg-ink-100 text-ink-500">Archiviato il {{ $document->archived_at->format('d/m/Y') }}</span>@endif</h3>
                    @if ($document->sourceDocument)
                        <p class="text-xs text-ink-500">Generato dal preventivo: {{ $document->sourceDocument->title }}</p>
                    @endif
                </div>
                @can('documents.create')
                    <form method="POST" action="{{ route('documents.regenerate', $document) }}">@csrf<button class="rounded-lg border border-ink-200 px-3 py-1.5 text-sm">Rigenera</button></form>
                @endcan
            </div>
            <table class="mt-4 w-full text-left text-sm">
                <thead class="text-ink-600"><tr><th>Versione</th><th>Stato</th><th>Generata</th><th>Operatore</th><th>Ordine</th><th></th></tr></thead>
                <tbody>
                @foreach ($document->versions as $version)
                    <tr class="border-t border-ink-100">
                        <td class="py-2">v{{ $version->version_number }}</td>
                        <td>{{ $version->status->label() }}@if($version->void_reason) — {{ $version->void_reason }}@endif</td>
                        <td>{{ $version->generated_at->toDisplayTimezone()->format('d/m/Y H:i') }}</td>
                        <td>{{ $version->generatedBy?->name }}</td>
                        <td>{{ $version->workOrder ? '#'.$version->workOrder->id : '—' }}</td>
                        <td class="py-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('documents.versions.download', [$document, $version]) }}" class="text-brand-600">PDF</a>
                                @if ($version->folderItem && \Illuminate\Support\Facades\Gate::allows('view', $version->folderItem))
                                    <a href="{{ route('customer-folders.show', [$customer, $version->folderItem->parent_id]) }}" class="text-ink-500">Cartella</a>
                                @endif
                                @can('documents.create')
                                    <div x-data="{ emailing: false }">
                                        <button type="button" @click="emailing = !emailing" class="text-ink-500">Email</button>
                                        <form x-show="emailing" x-cloak method="POST" action="{{ route('documents.versions.email', [$document, $version]) }}" class="mt-1 flex gap-1">
                                            @csrf
                                            <input name="to" type="email" required value="{{ $customer->email }}" class="rounded border border-ink-200 px-2 py-1 text-xs">
                                            <button class="text-xs text-brand-600">Invia</button>
                                        </form>
                                    </div>
                                @endcan
                                @foreach (app(\App\Support\Documents\DocumentVersionActions::class)->views() as $actionView)
                                    @include($actionView)
                                @endforeach
                                @can('documents.void')
                                    @if ($version->status !== \App\Enums\DocumentVersionStatus::Voided)
                                        <form method="POST" action="{{ route('documents.versions.void', [$document, $version]) }}" class="flex gap-1">@csrf<input name="reason" required placeholder="Motivo" class="rounded border border-ink-200 px-2 py-1 text-xs"><button class="text-danger-600">Annulla</button></form>
                                    @endif
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endforeach
@endsection

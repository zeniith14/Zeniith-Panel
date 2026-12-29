@extends('layouts.app')

@section('title', 'Preventivi '.$customer->name)

@section('content')
    <a href="{{ route('clients.show', $customer) }}" class="text-sm font-medium text-brand-600">← Torna al cliente</a>
    <h2 class="mt-4 text-xl font-light text-ink-800">Preventivi: {{ $customer->name }}</h2>
    @if (session('acceptance_url'))
        <div role="status" class="mt-4 rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">
            Link di accettazione creato. Copialo ora: non sarà più mostrato.
            <input readonly value="{{ session('acceptance_url') }}" aria-label="Link di accettazione" @focus="$event.target.select()" x-data class="mt-2 w-full rounded border border-success-200 bg-white px-2 py-1 font-mono text-xs">
        </div>
    @endif
    @if (session('status'))<div class="mt-4 rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="mt-4 rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

    @can('documents.create')
        @if ($sites->isEmpty())
            <p class="mt-6 rounded-2xl border border-ink-200 bg-white p-5 text-sm text-ink-500">Nessuna sede per questo cliente: creane una prima di generare un preventivo.</p>
        @elseif ($templates->isEmpty())
            <p class="mt-6 rounded-2xl border border-ink-200 bg-white p-5 text-sm text-ink-500">Nessun template attivo: crealo da "Template documenti".</p>
        @else
            <div
                x-data="{
                    templateId: '{{ old('document_template_id', '') }}',
                    type: @js(old('document_type', 'quote')),
                    fields: {{ $templateFields->toJson() }},
                    get selectedFields() { return this.fields[this.templateId] ?? [] },
                }"
                class="mt-6 rounded-2xl border border-ink-200 bg-white p-5 shadow-sm"
            >
                <form method="POST" action="{{ route('quotes.store', $customer) }}" class="grid gap-3 md:grid-cols-3">
                    @csrf
                    <select name="customer_site_id" required class="rounded-xl border border-ink-200 p-2.5"><option value="">Sede</option>@foreach($sites as $site)<option value="{{ $site->id }}" @selected(old('customer_site_id') == $site->id)>{{ $site->name }}</option>@endforeach</select>
                    <select name="document_type" x-model="type" class="rounded-xl border border-ink-200 p-2.5">
                        <option value="quote">Preventivo</option>
                        <option value="purchase_order">Ordine di acquisto</option>
                    </select>
                    <select name="document_template_id" required x-model="templateId" class="rounded-xl border border-ink-200 p-2.5">
                        <option value="">Tipo di preventivo (template)</option>
                        @foreach($templates as $template)
                            <option value="{{ $template->id }}">{{ $template->name }}</option>
                        @endforeach
                    </select>

                    <template x-if="templateId === ''">
                        <p class="text-sm text-ink-400 md:col-span-3">Scegli un template per vedere i campi da compilare.</p>
                    </template>

                    <template x-for="field in selectedFields" :key="field.key">
                        <input
                            :name="'manual[' + field.key + ']'"
                            :placeholder="field.label + (field.required ? ' *' : '')"
                            :required="field.required"
                            class="rounded-xl border border-ink-200 p-2.5"
                        >
                    </template>

                    <input
                        name="number" maxlength="30" value="{{ old('number') }}" aria-label="Numero del preventivo"
                        x-show="type === 'quote'" :disabled="type !== 'quote'"
                        placeholder="Numero automatico: {{ $nextNumber }}"
                        class="rounded-xl border border-ink-200 p-2.5"
                    >

                    <x-document-lines :customer="$customer" class="md:col-span-3" />

                    <button class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white md:col-span-3">Genera preventivo</button>
                </form>
            </div>
        @endif
    @endcan

    <div class="mt-6 space-y-4">
        @forelse ($documents as $document)
            <div class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
                <h3 class="font-semibold text-ink-900">
                    @if ($document->number)<span class="font-mono text-sm text-ink-500">{{ $document->number }}</span>@endif
                    {{ $document->title }}
                    <span class="zn-badge bg-ink-100 text-ink-600">{{ $document->type === 'purchase_order' ? 'Ordine di acquisto' : 'Preventivo' }}</span>
                </h3>
                @if ($order = $document->generatedDocuments->firstWhere('type', 'purchase_order'))
                    <p class="text-xs text-ink-500">Convertito nell'ordine {{ $order->number }}.</p>
                @elseif ($document->type === 'quote' && $document->customer_site_id && $document->document_template_id && $document->latestVersion?->status === \App\Enums\DocumentVersionStatus::Active)
                    @can('documents.create')
                        <form method="POST" action="{{ route('quotes.order', [$customer, $document]) }}" class="mt-1">
                            @csrf
                            <button class="text-xs font-medium text-brand-600">Converti in ordine</button>
                        </form>
                    @endcan
                @endif
                @can('documents.create')
                    @if ($document->canRenumber())
                        <div x-data="{ editing: false }" class="mt-1 text-xs">
                            <button type="button" x-show="! editing" @click="editing = true; $nextTick(() => $refs.number.select())" class="font-medium text-brand-600">Cambia numero</button>
                            <form x-show="editing" x-cloak @keydown.escape="editing = false" method="POST" action="{{ route('quotes.number.update', [$customer, $document]) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                @method('PUT')
                                <input x-ref="number" name="number" required maxlength="30" value="{{ $document->number }}" aria-label="Nuovo numero del preventivo" class="rounded border border-ink-200 px-2 py-1 font-mono text-xs">
                                <button class="font-medium text-brand-600">Salva</button>
                                <button type="button" @click="editing = false" class="text-ink-500">Annulla</button>
                                <span class="text-ink-500">Il PDF viene rigenerato con il modello e i dati attuali del cliente. Dopo l'invio per email il numero non si cambia più.</span>
                            </form>
                        </div>
                    @endif
                @endcan
                @if ($offerName = $document->versions->first()?->parameters['manual_values']['offer.name'] ?? null)
                    <p class="text-sm text-ink-500">Offerta: {{ $offerName }}</p>
                @endif
                <table class="mt-4 w-full text-left text-sm">
                    <thead class="text-ink-600"><tr><th>Versione</th><th>Stato</th><th>Generato</th><th>Operatore</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($document->versions as $version)
                        <tr class="border-t border-ink-100">
                            <td class="py-2">v{{ $version->version_number }}</td>
                            <td>{{ $version->status->label() }}@if($version->void_reason) — {{ $version->void_reason }}@endif</td>
                            <td>{{ $version->generated_at->toDisplayTimezone()->format('d/m/Y H:i') }}</td>
                            <td>{{ $version->generatedBy?->name }}</td>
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
        @empty
            <p class="rounded-2xl border border-ink-200 bg-white p-5 text-center text-sm text-ink-400">Nessun preventivo generato per questo cliente.</p>
        @endforelse
    </div>
@endsection

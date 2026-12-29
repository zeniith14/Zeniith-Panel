{{-- Partial condiviso tra clients/create.blade.php e clients/edit.blade.php.
     Va incluso con @include('clients._form', ['customer' => $customer]) -
     se $customer non è passato (form di creazione), ne viene usata una vuota. --}}
@php
    $customer ??= new \App\Models\Customer();
@endphp

<div class="space-y-6">
    {{-- Anagrafica base --}}
    <div data-tour="client-form-anagrafica" class="rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
        <h3 class="mb-4 text-sm font-semibold text-ink-900">Anagrafica</h3>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Ragione sociale / Nominativo *</label>
                <input
                    type="text" name="name" required
                    value="{{ old('name', $customer->name) }}"
                    placeholder="Es. Rossi Costruzioni Srl"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                />
            </div>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Partita IVA</label>
                <input
                    type="text" name="vat_number"
                    value="{{ old('vat_number', $customer->vat_number) }}"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                />
            </div>

            <div>
                <label for="customer-fiscal_code" class="mb-1.5 block text-sm font-medium text-ink-700">Codice fiscale</label>
                <input
                    type="text" id="customer-fiscal_code" name="fiscal_code" maxlength="16"
                    value="{{ old('fiscal_code', $customer->fiscal_code) }}"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                />
            </div>

            <div>
                <label for="customer-pec" class="mb-1.5 block text-sm font-medium text-ink-700">PEC</label>
                <input
                    type="email" id="customer-pec" name="pec" maxlength="255"
                    value="{{ old('pec', $customer->pec) }}"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                />
            </div>

            <div>
                <label for="customer-sdi_code" class="mb-1.5 block text-sm font-medium text-ink-700">Codice destinatario SDI</label>
                <input
                    type="text" id="customer-sdi_code" name="sdi_code" maxlength="7"
                    value="{{ old('sdi_code', $customer->sdi_code) }}"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                />
            </div>

            <div>
                <label for="customer-code" class="mb-1.5 block text-sm font-medium text-ink-700">Codice cliente</label>
                <input
                    type="text" id="customer-code" name="code" maxlength="30"
                    value="{{ old('code', $customer->code) }}"
                    placeholder="{{ isset($nextCode) ? "Automatico: {$nextCode}" : 'Automatico' }}"
                    @error('code') aria-invalid="true" aria-describedby="customer-code-error" @enderror
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                />
                @error('code')<p id="customer-code-error" class="mt-1 text-xs text-critical-600">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Email</label>
                <input
                    type="email" name="email"
                    value="{{ old('email', $customer->email) }}"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                />
            </div>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Telefono</label>
                <input
                    type="text" name="phone"
                    value="{{ old('phone', $customer->phone) }}"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                />
            </div>

            <div class="sm:col-span-2">
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Stato</label>
                <select
                    name="status"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                >
                    @foreach (['active' => 'Attivo', 'suspended' => 'Sospeso', 'archived' => 'Archiviato'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $customer->status) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            @foreach ($extensions as $extension)
                @includeWhen($extension->formView() !== null, $extension->formView(), ['customer' => $customer])
            @endforeach
        </div>
    </div>

    @if ($customer->exists)
        <div class="rounded-2xl border border-dashed border-ink-200 bg-ink-50/50 px-6 py-4 text-sm text-ink-600">
            <x-icon name="signal" class="mr-1.5 inline h-4 w-4 text-ink-400" />
            La diagnostica di rete (Zabbix/RADIUS) si configura <strong>per singola sede</strong>, non qui: vai alla tab
            <a href="{{ route('clients.show', $customer) }}#sedi" class="font-medium text-brand-600 hover:underline">Sedi e servizi</a>
            nella scheda cliente.
        </div>
    @endif


    {{-- "Magazzino" degli indirizzi disponibili per il report mensile - la
         SCELTA di chi riceve un invio specifico si fa al momento
         dell'invio (monitoring-reports/show.blade.php, pulsante "Invia
         HTML al cliente"), non qui: qui si tiene solo l'elenco tra cui
         scegliere, oltre all'email principale (sempre disponibile,
         mostrata sotto per riferimento). --}}
    <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
        <h3 class="text-sm font-semibold text-ink-900">Email disponibili per il report</h3>
        <p class="mt-1 text-xs text-ink-500">
            L'email principale del cliente
            @if ($customer->email)
                (<span class="font-medium text-ink-700">{{ $customer->email }}</span>)
            @endif
            è sempre disponibile come destinatario. Qui aggiungi altri indirizzi che vuoi poter scegliere quando invii un report - la selezione vera e propria (quali usare per un invio specifico) si fa al momento dell'invio.
        </p>
        <div class="mt-3">
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Email aggiuntive <span class="font-normal text-ink-400">(separate da virgola)</span></label>
            <input
                type="text" name="audit_recipients"
                value="{{ old('audit_recipients', $customer->audit_recipients) }}"
                placeholder="amministrazione@cliente.it, ufficiotecnico@cliente.it"
                class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
            />
        </div>

        <div class="mt-4 max-w-xs">
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Giorno del mese predefinito <span class="font-normal text-ink-400">(facoltativo)</span></label>
            <input
                type="number" min="1" max="28" name="report_send_day_default"
                value="{{ old('report_send_day_default', $customer->report_send_day_default) }}"
                class="w-24 rounded-xl border border-ink-200 px-3 py-2 text-sm"
            />
            <p class="mt-1 text-xs text-ink-500">Precompila il campo quando approvi un report per questo cliente - l'invio automatico va comunque riautorizzato ogni mese.</p>
        </div>
    </div>

</div>

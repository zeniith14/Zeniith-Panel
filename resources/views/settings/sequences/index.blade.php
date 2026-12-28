@extends('layouts.app')

@section('title', 'Numerazioni')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 outline-none transition focus:border-brand-600 focus:ring-2 focus:ring-brand-100 disabled:bg-ink-50 disabled:text-ink-500';
        $today = \App\Models\DocumentSequence::localTime();
    @endphp

    <div class="space-y-5">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Impostazioni</p>
            <h1 class="mt-1 text-xl font-light text-ink-800">Numerazioni</h1>
            <p class="mt-1 max-w-3xl text-sm text-ink-500">
                Come si compongono i codici di ogni modulo. Le modifiche valgono solo per i codici nuovi: quelli già assegnati non cambiano, e i collegamenti tra i record non dipendono dal codice.
            </p>
        </div>

        @if (session('status'))
            <div role="status" class="rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm font-medium text-success-800">{{ session('status') }}</div>
        @endif

        <div class="rounded-2xl border border-ink-200 bg-white px-5 py-4 text-sm text-ink-600">
            <p class="font-semibold text-ink-800">Segnaposto per il formato</p>
            <dl class="mt-2 flex flex-wrap gap-x-6 gap-y-1">
                @foreach (['{PREFIX}' => 'prefisso', '{YYYY}' => 'anno, '.$today->format('Y'), '{YY}' => 'anno, '.$today->format('y'), '{MM}' => 'mese, '.$today->format('m'), '{SEQ}' => 'progressivo, con le cifre scelte sotto (anche {SEQ:4})'] as $token => $meaning)
                    <div class="flex gap-1.5"><dt class="font-mono text-xs leading-5 text-ink-800">{{ $token }}</dt><dd>{{ $meaning }}</dd></div>
                @endforeach
            </dl>
        </div>

        @foreach ($items as $key => $item)
            @php
                $definition = $item['definition'];
                $sequence = $item['sequence'];
                $bag = $errors->getBag('sequence_'.$key);
                $value = fn (string $field, mixed $saved): mixed => $bag->any() ? old($field, $saved) : $saved;
                $isLocked = $definition->isFiscal && $sequence->isUsedInCurrentPeriod();
                $state = [
                    'prefix' => (string) $value('prefix', $sequence->prefix),
                    'format' => (string) $value('pattern', $sequence->pattern),
                    'digits' => (int) $value('padding', $sequence->padding),
                    'next' => (int) $value('next_number', $sequence->upcomingNumber()),
                    'year' => $today->format('Y'),
                    'month' => $today->format('m'),
                ];
            @endphp
            <form
                method="POST" action="{{ route('settings.sequences.update', $key) }}"
                aria-labelledby="sequence-{{ $key }}-title"
                class="rounded-2xl border border-ink-200 bg-white shadow-sm"
                x-data="{
                    ...@js($state),
                    get code() {
                        const values = {
                            '{PREFIX}': this.prefix,
                            '{YYYY}': this.year,
                            '{YY}': this.year.slice(-2),
                            '{MM}': this.month,
                            '{SEQ}': String(this.next || 1).padStart(Number(this.digits) || 1, '0'),
                        };
                        return this.format.replace(/\{(PREFIX|YYYY|YY|MM|SEQ)(?::(\d))?\}/g, (token, name, size) => size ? String(this.next || 1).padStart(Number(size), '0') : values[token]);
                    },
                }"
            >
                @csrf
                @method('PUT')
                <div class="flex flex-col gap-3 border-b border-ink-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 id="sequence-{{ $key }}-title" class="font-semibold text-ink-900">{{ $definition->label }}</h2>
                        <p class="mt-0.5 text-xs text-ink-500">{{ $definition->description }}</p>
                    </div>
                    <div class="sm:text-right">
                        <p class="text-xs text-ink-500">Prossimo codice</p>
                        <output class="font-mono text-sm font-semibold text-ink-900" x-text="code">{{ $item['preview'] }}</output>
                    </div>
                </div>

                <div class="grid gap-4 px-5 py-4 sm:grid-cols-2 xl:grid-cols-[7rem_minmax(0,1fr)_5rem_10rem_8rem]">
                    <div>
                        <label for="{{ $key }}-prefix" class="mb-1.5 block text-xs font-semibold text-ink-600">Prefisso</label>
                        <input type="text" id="{{ $key }}-prefix" name="prefix" maxlength="10" x-model="prefix" value="{{ $state['prefix'] }}" class="{{ $input }} font-mono" @if ($bag->has('prefix')) aria-invalid="true" aria-describedby="{{ $key }}-errors" @endif>
                    </div>
                    <div>
                        <label for="{{ $key }}-format" class="mb-1.5 block text-xs font-semibold text-ink-600">Formato</label>
                        <input type="text" id="{{ $key }}-format" name="pattern" maxlength="60" required x-model="format" value="{{ $state['format'] }}" class="{{ $input }} font-mono" @if ($bag->has('pattern')) aria-invalid="true" aria-describedby="{{ $key }}-errors" @endif>
                    </div>
                    <div>
                        <label for="{{ $key }}-digits" class="mb-1.5 block text-xs font-semibold text-ink-600">Cifre</label>
                        <input type="number" id="{{ $key }}-digits" name="padding" min="1" max="8" required x-model="digits" value="{{ $state['digits'] }}" class="{{ $input }}" @if ($bag->has('padding')) aria-invalid="true" aria-describedby="{{ $key }}-errors" @endif>
                    </div>
                    <div>
                        <label for="{{ $key }}-reset" class="mb-1.5 block text-xs font-semibold text-ink-600">Riparte da 1</label>
                        <select id="{{ $key }}-reset" name="reset_policy" class="{{ $input }}">
                            @foreach ($resets as $reset)
                                <option value="{{ $reset->value }}" @selected($value('reset_policy', $sequence->reset_policy->value) === $reset->value)>{{ $reset->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="{{ $key }}-next" class="mb-1.5 block text-xs font-semibold text-ink-600">Prossimo numero</label>
                        <input type="number" id="{{ $key }}-next" name="next_number" min="1" max="99999999" x-model="next" value="{{ $state['next'] }}" class="{{ $input }}" @disabled($isLocked) @if ($bag->has('next_number')) aria-invalid="true" aria-describedby="{{ $key }}-errors" @endif>
                    </div>
                </div>

                <div class="flex flex-col gap-3 border-t border-ink-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="text-xs text-ink-500">
                        @if ($bag->any())
                            <p id="{{ $key }}-errors" role="alert" class="font-medium text-critical-700">{{ $bag->first() }}</p>
                        @elseif ($isLocked)
                            <p>Ultimo emesso: <span class="font-mono text-ink-700">{{ $sequence->last_code }}</span>. Il progressivo è bloccato fino al prossimo periodo.</p>
                        @elseif ($definition->isFiscal)
                            <p>Se in questo periodo hai già emesso fatture con un altro programma, imposta il numero da cui proseguire prima di emettere la prima: dopo non si potrà più spostare.</p>
                        @elseif ($sequence->last_code)
                            <p>Ultimo assegnato: <span class="font-mono text-ink-700">{{ $sequence->last_code }}</span>. I codici già usati vengono saltati.</p>
                        @else
                            <p>I codici già usati vengono saltati.</p>
                        @endif
                    </div>
                    <button type="submit" class="shrink-0 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700">Salva</button>
                </div>
            </form>
        @endforeach
    </div>
@endsection

@extends('layouts.app')

@section('title', 'Log di sistema')

@section('content')
@php
    $levelColors = [
        'emergency' => 'bg-critical-50 text-critical-700 ring-critical-600/20',
        'alert' => 'bg-critical-50 text-critical-700 ring-critical-600/20',
        'critical' => 'bg-critical-50 text-critical-700 ring-critical-600/20',
        'error' => 'bg-critical-50 text-critical-700 ring-critical-600/20',
        'warning' => 'bg-warning-50 text-warning-700 ring-warning-600/20',
        'notice' => 'bg-brand-50 text-brand-700 ring-brand-600/20',
        'info' => 'bg-brand-50 text-brand-700 ring-brand-600/20',
        'debug' => 'bg-ink-100 text-ink-600 ring-ink-600/10',
    ];
    $formatSize = function (int $bytes): string {
        if ($bytes >= 1024 * 1024) {
            return number_format($bytes / (1024 * 1024), 1, ',', '.').' MB';
        }

        return number_format($bytes / 1024, 0, ',', '.').' KB';
    };
@endphp

<div class="space-y-6">
    <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Sistema</p>
            <h1 class="mt-1 text-xl font-light text-ink-800">Log di sistema</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-500">
                Ultime righe di <code class="rounded bg-ink-100 px-1 py-0.5 text-xs">storage/logs/{{ $selectedLog }}</code>,
                le più recenti in cima. Sola lettura - utile per un primo controllo senza dover aprire un terminale.
            </p>
        </div>

        <div class="rounded-2xl bg-white p-4 text-sm border border-ink-200">
            <p class="text-xs font-medium uppercase tracking-wide text-ink-400">Dimensione file</p>
            <p class="mt-1 font-semibold text-ink-900">{{ $formatSize($fileSizeBytes) }}</p>
            @if ($truncated)
                <p class="mt-1 text-xs text-ink-400">Mostrata solo la coda del file (gli ultimi 2 MB).</p>
            @endif
        </div>
    </div>

    <form method="GET" class="flex flex-wrap items-end gap-3 rounded-2xl bg-white p-4 border border-ink-200">
        <label class="flex min-w-[220px] flex-col gap-1 text-sm text-ink-700">
            File log
            <select name="log" class="rounded-xl border border-ink-200 px-3 py-2 text-sm">
                @foreach ($logFiles as $key => $file)
                    <option value="{{ $key }}" @selected($selectedLog === $key)>{{ $file['label'] }}</option>
                @endforeach
            </select>
        </label>

        <label class="flex flex-col gap-1 text-sm text-ink-700">
            Livello
            <select name="level" class="rounded-xl border border-ink-200 px-3 py-2 text-sm">
                <option value="">Tutti</option>
                @foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'] as $option)
                    <option value="{{ $option }}" @selected($level === $option)>{{ ucfirst($option) }}</option>
                @endforeach
            </select>
        </label>

        <label class="flex flex-1 min-w-[220px] flex-col gap-1 text-sm text-ink-700">
            Cerca nel testo
            <input type="text" name="q" value="{{ $search }}" maxlength="200"
                placeholder="es. relay, exception, customer_id..."
                class="rounded-xl border border-ink-200 px-3 py-2 text-sm">
        </label>

        <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700">
            Filtra
        </button>

        @if ($selectedLog !== 'laravel.log' || $level || $search !== '')
            <a href="{{ route('system.logs.index') }}" class="text-sm font-medium text-ink-500 hover:text-ink-700">
                Azzera filtri
            </a>
        @endif
    </form>

    <div class="overflow-x-auto rounded-2xl border border-ink-200 bg-white shadow-sm shadow-ink-900/5">
        @if ($entries->isEmpty())
            <p class="px-5 py-8 text-center text-sm text-ink-500">
                Nessuna riga di log trovata{{ $level || $search !== '' ? ' con questi filtri' : '' }}.
            </p>
        @else
            <div class="divide-y divide-ink-100">
                @foreach ($entries as $entry)
                    <div class="px-5 py-3">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="font-mono text-ink-400">{{ $entry['timestamp'] }}</span>
                            <span class="rounded-full px-2 py-0.5 font-semibold uppercase tracking-wide ring-1 {{ $levelColors[$entry['level']] ?? $levelColors['debug'] }}">
                                {{ $entry['level'] }}
                            </span>
                        </div>
                        <pre class="mt-1.5 whitespace-pre-wrap break-words font-mono text-xs leading-relaxed text-ink-800">{{ $entry['message'] }}</pre>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection

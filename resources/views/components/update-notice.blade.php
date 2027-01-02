{{-- Solo per l'amministratore: l'aggiornamento si lancia sul server, non dal browser. --}}
@php
    $checker = app(\App\Support\Updates\UpdateChecker::class);
    $update = auth()->user()?->isRoot() ? $checker->available() : null;
@endphp

@if ($update)
    @php $host = app(\App\Support\Updates\HostSystem::class); @endphp
    <section
        aria-label="Aggiornamento disponibile"
        x-data="{
            latest: @js($update['version']),
            hidden: false,
            init() { this.hidden = localStorage.getItem('update-dismissed') === this.latest; },
            dismiss() { this.hidden = true; localStorage.setItem('update-dismissed', this.latest); },
        }"
        x-show="!hidden"
        class="mb-4 flex items-start gap-3 rounded-xl border border-brand-200 bg-brand-50 px-4 py-3 text-sm text-ink-800"
    >
        <div class="min-w-0 flex-1">
            <p class="font-semibold">È disponibile la versione {{ $update['version'] }} (la tua è la {{ $checker->installed() }})</p>
            <p class="mt-1">Sul server{{ $host->name() ? ' ('.$host->name().')' : '' }}, nella cartella del pannello, lancia:</p>
            @foreach ($host->updateCommands() as $command)
                <code class="mr-1 mt-1 inline-block rounded bg-white px-1.5 py-0.5 font-mono text-xs">{{ $command }}</code>
            @endforeach
            <p class="mt-1 text-ink-600">Prima di aggiornare fa da solo una copia di sicurezza.</p>
            @if ($update['notes'] !== '')
                <details class="mt-1">
                    <summary class="cursor-pointer font-medium text-brand-700">Novità</summary>
                    <p class="mt-1 whitespace-pre-line text-ink-700">{{ \Illuminate\Support\Str::limit($update['notes'], 800) }}</p>
                </details>
            @endif
            <a href="{{ $update['url'] }}" target="_blank" rel="noopener noreferrer" class="mt-1 inline-block font-medium text-brand-700 underline">Apri su GitHub</a>
        </div>
        <button type="button" @click="dismiss()" class="shrink-0 rounded-lg px-2.5 py-1.5 text-xs font-medium text-brand-700 hover:bg-white">Nascondi</button>
    </section>
@endif

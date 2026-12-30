<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Firma documento — {{ $signatureRequest->title }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-ink-50 py-8 px-4 text-ink-800">
<div class="mx-auto max-w-2xl space-y-5">
    <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-sm">
        <p class="font-mono text-xs text-ink-400">{{ $signatureRequest->code }}</p>
        <h1 class="mt-1 text-xl font-semibold text-ink-900">{{ $signatureRequest->title }}</h1>
        <p class="mt-1 text-sm text-ink-600">Firmatario: <strong>{{ $signer->name }}</strong> ({{ $signer->email }})</p>
        @if ($signatureRequest->message)
            <div class="mt-4 rounded-xl bg-ink-50 p-3.5 text-sm text-ink-700">{{ $signatureRequest->message }}</div>
        @endif

        @if ($hasDownloadableFile)
            <div class="mt-4">
                <a href="{{ route('signatures.public.download', $token) }}" class="inline-flex items-center gap-2 rounded-xl border border-brand-200 bg-brand-50 px-4 py-2 text-sm font-semibold text-brand-700 hover:bg-brand-100">
                    Scarica e visiona il documento originale
                </a>
            </div>
        @endif
    </div>

    @if (session('status'))
        <div class="rounded-2xl border border-success-200 bg-success-50 p-4 text-sm font-medium text-success-800">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="rounded-2xl border border-critical-200 bg-critical-50 p-4 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    @if ($signer->status === 'signed')
        <div class="rounded-2xl border border-success-200 bg-white p-6 text-sm">
            <h2 class="text-base font-semibold text-success-800">Documento già firmato</h2>
            <p class="mt-1 text-ink-600">Hai firmato questo documento il {{ $signer->signed_at->toDisplayTimezone()->format('d/m/Y H:i') }}.</p>
            @if ($signatureRequest->status === 'completed')
                <p class="mt-2 text-ink-500">Tutti i firmatari hanno completato la procedura: riceverai il certificato di firma via email.</p>
            @endif
        </div>
    @elseif ($signer->status === 'declined')
        <div class="rounded-2xl border border-critical-200 bg-white p-6 text-sm">
            <h2 class="text-base font-semibold text-critical-700">Firma rifiutata</h2>
            <p class="mt-1 text-ink-600">Motivo registrato: {{ $signer->decline_reason }}</p>
        </div>
    @elseif (! $signatureRequest->isOpen())
        <div class="rounded-2xl border border-ink-200 bg-white p-6 text-sm text-ink-600">
            Questa richiesta di firma non è più attiva (stato: <strong>{{ \Modules\Signatures\Models\SignatureRequest::STATUSES[$signatureRequest->effectiveStatus()] ?? $signatureRequest->effectiveStatus() }}</strong>).
        </div>
    @elseif (! $signer->canSignNow())
        <div class="rounded-2xl border border-warning-200 bg-warning-50 p-6 text-sm text-warning-900">
            La firma è in modalità sequenziale: è in attesa la firma di un firmatario precedente. Riceverai un avviso appena sarà il tuo turno.
        </div>
    @else
        <div
            class="rounded-2xl border border-ink-200 bg-white p-6 shadow-sm"
            x-data="{
                mode: 'typed',
                typedName: @js($signer->name),
                drawnData: '',
                drawing: false,
                init() {
                    const canvas = this.$refs.pad;
                    if (!canvas) return;
                    const ctx = canvas.getContext('2d');
                    ctx.lineWidth = 2.2;
                    ctx.lineCap = 'round';
                    ctx.strokeStyle = '#0f172a';
                },
                pos(e) {
                    const rect = this.$refs.pad.getBoundingClientRect();
                    const p = e.touches ? e.touches[0] : e;
                    return { x: (p.clientX - rect.left) * (this.$refs.pad.width / rect.width), y: (p.clientY - rect.top) * (this.$refs.pad.height / rect.height) };
                },
                start(e) {
                    this.drawing = true;
                    const ctx = this.$refs.pad.getContext('2d');
                    const { x, y } = this.pos(e);
                    ctx.beginPath();
                    ctx.moveTo(x, y);
                },
                move(e) {
                    if (!this.drawing) return;
                    const ctx = this.$refs.pad.getContext('2d');
                    const { x, y } = this.pos(e);
                    ctx.lineTo(x, y);
                    ctx.stroke();
                    this.drawnData = this.$refs.pad.toDataURL('image/png');
                },
                end() { this.drawing = false; },
                clear() {
                    const c = this.$refs.pad;
                    c.getContext('2d').clearRect(0, 0, c.width, c.height);
                    this.drawnData = '';
                }
            }"
        >
            <h2 class="text-base font-semibold text-ink-900">Apponi la tua firma</h2>
            <div class="mt-3 flex gap-2">
                <button type="button" @click="mode = 'typed'" :class="mode === 'typed' ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-700'" class="rounded-xl px-3.5 py-1.5 text-xs font-semibold">Firma digitata</button>
                <button type="button" @click="mode = 'drawn'" :class="mode === 'drawn' ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-700'" class="rounded-xl px-3.5 py-1.5 text-xs font-semibold">Firma a mano libera</button>
            </div>

            <form method="POST" action="{{ route('signatures.public.sign', $token) }}" class="mt-4 space-y-4">
                @csrf
                <input type="hidden" name="signature_type" :value="mode" />
                <input type="hidden" name="drawn_data" :value="drawnData" />

                <div x-show="mode === 'typed'" class="space-y-2">
                    <label class="block text-xs font-medium text-ink-600">Nome e cognome completo *</label>
                    <input type="text" name="typed_name" x-model="typedName" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                    <div class="rounded-xl border border-dashed border-ink-200 bg-ink-50 p-4 text-center font-serif text-2xl italic text-ink-900" x-text="typedName || 'Anteprima firma'"></div>
                </div>

                <div x-show="mode === 'drawn'" x-cloak class="space-y-2">
                    <p class="text-xs text-ink-500">Disegna la tua firma nel riquadro qui sotto:</p>
                    <canvas
                        x-ref="pad"
                        width="560"
                        height="160"
                        @mousedown="start($event)"
                        @mousemove="move($event)"
                        @mouseup="end()"
                        @mouseleave="end()"
                        @touchstart.prevent="start($event)"
                        @touchmove.prevent="move($event)"
                        @touchend="end()"
                        class="w-full cursor-crosshair rounded-xl border border-ink-300 bg-white touch-none"
                    ></canvas>
                    <button type="button" @click="clear()" class="text-xs font-medium text-ink-500 hover:underline">Cancella tratto</button>
                </div>

                <label class="flex items-start gap-2.5 text-xs text-ink-700">
                    <input type="checkbox" name="consent" value="1" required class="mt-0.5 rounded border-ink-300 text-brand-600" />
                    <span>Dichiaro di aver letto e compreso integralmente il documento e di accettarne il contenuto apponendo la mia firma elettronica.</span>
                </label>

                <button type="submit" class="w-full rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">
                    Conferma e firma documento
                </button>
            </form>

            <details class="mt-6 border-t border-ink-100 pt-4 text-xs">
                <summary class="cursor-pointer font-medium text-critical-600">Non intendo firmare (Rifiuta documento)</summary>
                <form method="POST" action="{{ route('signatures.public.decline', $token) }}" class="mt-3 space-y-2">
                    @csrf
                    <textarea name="reason" required minlength="3" rows="2" placeholder="Indica il motivo del rifiuto..." class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm"></textarea>
                    <button type="submit" class="rounded-xl bg-critical-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-critical-700">Conferma rifiuto</button>
                </form>
            </details>
        </div>
    @endif
</div>
</body>
</html>

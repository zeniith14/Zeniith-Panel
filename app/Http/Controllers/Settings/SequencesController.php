<?php

namespace App\Http\Controllers\Settings;

use App\Enums\SequenceReset;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSequenceRequest;
use App\Models\DocumentSequence;
use App\Support\Sequences\SequenceGenerator;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Impostazioni > Numerazioni: formato e progressivo dei codici di ogni modulo. */
class SequencesController extends Controller
{
    public function __construct(
        private readonly SequenceRegistry $registry,
        private readonly SequenceGenerator $sequences,
    ) {}

    public function index(): View
    {
        return view('settings.sequences.index', [
            'items' => collect($this->registry->all())->map(fn ($definition): array => [
                'definition' => $definition,
                'sequence' => $this->sequences->settings($definition),
                'preview' => $this->sequences->preview($definition->key),
            ]),
            'resets' => SequenceReset::cases(),
        ]);
    }

    public function update(UpdateSequenceRequest $request, string $key): RedirectResponse
    {
        $definition = $request->definition();
        $data = $request->validated();

        DB::transaction(function () use ($definition, $data, $request): void {
            $sequence = $this->sequences->locked($definition);
            $upcoming = $sequence->upcomingNumber();
            $requested = (int) ($data['next_number'] ?? $upcoming);

            if ($definition->isFiscal && $sequence->isUsedInCurrentPeriod() && $requested !== $upcoming) {
                throw ValidationException::withMessages([
                    'next_number' => "In questo periodo è già stato emesso {$sequence->last_code}: il progressivo non si può spostare, per non creare buchi o doppioni.",
                ])->errorBag($request->sequenceErrorBag());
            }

            // Anche cambiando l'azzeramento si prosegue dal numero atteso: il
            // progressivo riparte da 1 solo al prossimo cambio di periodo.
            $sequence->fill([...$data, 'prefix' => $data['prefix'] ?? '', 'next_number' => $requested]);
            $sequence->fill(DocumentSequence::periodColumns($sequence->reset_policy));
            $sequence->save();
        });

        return to_route('settings.sequences.index')
            ->with('status', "Numerazione \"{$definition->label}\" salvata. Il prossimo codice sarà {$this->sequences->preview($key)}.");
    }
}

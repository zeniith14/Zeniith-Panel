<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRecordActivityRequest;
use App\Models\Customer;
use App\Models\RecordActivity;
use App\Models\RecordNote;
use App\Models\User;
use App\Support\CustomerRecord\CustomerEvent;
use App\Support\CustomerRecord\CustomerRecordRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Cronologia, note e attività della scheda cliente. Ogni risposta contiene lo
 * stato aggiornato, così la pagina non deve ricostruirlo da sola.
 */
class CustomerRecordController extends Controller
{
    private const PAGE = 30;

    private const MAX_EVENTS = 300;

    public function __construct(private readonly CustomerRecordRegistry $registry) {}

    public function show(Request $request, Customer $customer): JsonResponse
    {
        return $this->respond($request, $customer);
    }

    public function storeNote(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate(
            ['body' => ['required', 'string', 'max:5000']],
            ['body.required' => 'Scrivi il testo della nota.', 'body.max' => 'La nota può avere al massimo 5000 caratteri.'],
        );

        $customer->notes()->create([...$data, 'user_id' => $request->user()->id]);

        return $this->respond($request, $customer);
    }

    /** Una nota la elimina chi l'ha scritta, oppure un root. */
    public function destroyNote(Request $request, Customer $customer, int $note): JsonResponse
    {
        $note = $customer->notes()->findOrFail($note);
        abort_unless($note->user_id === $request->user()->id || $request->user()->isRoot(), 403);

        $note->delete();

        return $this->respond($request, $customer);
    }

    public function storeActivity(StoreRecordActivityRequest $request, Customer $customer): JsonResponse
    {
        $customer->activities()->create([...$request->validated(), 'created_by_id' => $request->user()->id]);

        return $this->respond($request, $customer);
    }

    public function updateActivity(StoreRecordActivityRequest $request, Customer $customer, int $activity): JsonResponse
    {
        $customer->activities()->open()->findOrFail($activity)->update($request->validated());

        return $this->respond($request, $customer);
    }

    /** Segna come fatta, oppure riapre (completed = false) se era un errore. */
    public function completeActivity(Request $request, Customer $customer, int $activity): JsonResponse
    {
        $completed = $request->validate(['completed' => ['required', 'boolean']])['completed'];

        $customer->activities()->findOrFail($activity)->update([
            'completed_at' => $completed ? now() : null,
            'completed_by_id' => $completed ? $request->user()->id : null,
        ]);

        return $this->respond($request, $customer);
    }

    public function destroyActivity(Request $request, Customer $customer, int $activity): JsonResponse
    {
        $customer->activities()->open()->findOrFail($activity)->delete();

        return $this->respond($request, $customer);
    }

    private function respond(Request $request, Customer $customer): JsonResponse
    {
        $limit = min(max($request->integer('limit', self::PAGE), self::PAGE), self::MAX_EVENTS);
        $user = $request->user();

        // Una riga in più del necessario dice se ce ne sono altre da mostrare.
        $notes = $customer->notes()->with('user:id,name')->latest('id')->limit($limit + 1)->get();
        $events = $this->registry->events($customer, $user, $limit + 1);

        $notes = $this->presentNotes($notes, $user);
        $timeline = $notes->concat($events->map(fn (CustomerEvent $event): array => [...$event->toArray(), 'note_id' => null]))
            ->sortByDesc(fn (array $item): int => strtotime($item['at']))
            ->values();

        return response()->json([
            'timeline' => $timeline->take($limit)->values(),
            'has_more' => $timeline->count() > $limit && $limit < self::MAX_EVENTS,
            'notes' => $notes->take($limit)->values(),
            'notes_count' => $customer->notes()->count(),
            'activities' => $customer->activities()->open()->with('assignedTo:id,name')->orderBy('due_date')->orderBy('id')->get()
                ->map(fn (RecordActivity $activity): array => [
                    'id' => $activity->id,
                    'type' => $activity->type,
                    'summary' => $activity->summary,
                    'due_date' => $activity->due_date->toDateString(),
                    'assigned_to' => $activity->assignedTo?->only(['id', 'name']),
                ]),
        ]);
    }

    /**
     * @param  Collection<int, RecordNote>  $notes
     * @return Collection<int, array<string, mixed>>
     */
    private function presentNotes(Collection $notes, User $user): Collection
    {
        return $notes->toBase()->map(fn (RecordNote $note): array => [
            'key' => "note-{$note->id}",
            'at' => $note->created_at->toIso8601String(),
            'author' => $note->user?->name,
            'body' => $note->body,
            'note_id' => $note->id,
            'can_delete' => $user->isRoot() || $note->user_id === $user->id,
        ]);
    }
}

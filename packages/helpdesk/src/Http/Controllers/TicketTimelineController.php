<?php

namespace Modules\Helpdesk\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\RecordActivity;
use App\Models\WorkOrder;
use App\Services\WorkOrderAuditLog;
use App\Services\WorkOrderVisibilityService;
use App\Support\MailSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Helpdesk\Http\Requests\MessageRequest;
use Modules\Helpdesk\Models\Attachment;
use Modules\Helpdesk\Models\Ticket;
use Modules\Helpdesk\Support\TicketPresenter;
use Modules\Helpdesk\Support\TicketService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Quello che succede dentro un ticket: messaggi, attività e ordini di lavoro collegati. */
class TicketTimelineController extends Controller
{
    public function __construct(
        private readonly TicketService $tickets,
        private readonly TicketPresenter $presenter,
    ) {}

    public function storeMessage(MessageRequest $request, Ticket $ticket): JsonResponse
    {
        $kind = $request->validated('kind');
        $emailTo = null;

        if ($kind === 'reply' && $request->boolean('send_email')) {
            // Senza posta vera la risposta risulterebbe "inviata" senza esserlo.
            if (! MailSetup::ready()) {
                throw ValidationException::withMessages(['send_email' => MailSetup::NOT_READY.' Togli la spunta «Invia per email» per salvare la risposta solo nel ticket.']);
            }

            $emailTo = $ticket->contact_email
                ?? throw ValidationException::withMessages(['send_email' => 'Il ticket non ha un indirizzo email a cui rispondere.']);
        }

        /** @var list<UploadedFile> $files */
        $files = $request->file('files', []);
        $this->tickets->addMessage(
            $ticket,
            $request->user(),
            $kind,
            $request->validated('body'),
            $request->filled('minutes') ? $request->integer('minutes') : null,
            $files,
            $emailTo,
            $request->filled('stage_id') ? $request->integer('stage_id') : null,
        );

        return $this->respond($request, $ticket);
    }

    public function downloadAttachment(Ticket $ticket, Attachment $attachment): StreamedResponse
    {
        abort_unless($attachment->message->ticket_id === $ticket->id && Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    public function storeActivity(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(RecordActivity::TYPES))],
            'summary' => ['required', 'string', 'max:255'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'assigned_to_id' => ['nullable', 'integer', 'exists:users,id'],
        ], ['summary.required' => 'Scrivi cosa c’è da fare.', 'due_date.*' => 'Scegli una data.']);

        $ticket->activities()->create([...$data, 'created_by_id' => $request->user()->id]);

        return $this->respond($request, $ticket);
    }

    public function completeActivity(Request $request, Ticket $ticket, int $activity): JsonResponse
    {
        DB::transaction(function () use ($request, $ticket, $activity): void {
            $record = $ticket->activities()->lockForUpdate()->findOrFail($activity);
            if ($record->completed_at !== null) {
                return;
            }
            $record->update(['completed_at' => now(), 'completed_by_id' => $request->user()->id]);
            $this->tickets->event($ticket, $request->user(), 'Attività completata: '.RecordActivity::TYPES[$record->type].' · '.$record->summary);
        });

        return $this->respond($request, $ticket);
    }

    public function destroyActivity(Request $request, Ticket $ticket, int $activity): JsonResponse
    {
        $ticket->activities()->whereNull('completed_at')->findOrFail($activity)->delete();

        return $this->respond($request, $ticket);
    }

    /** Crea l'ordine di lavoro per l'intervento e lo collega al ticket. */
    public function storeWorkOrder(Request $request, Ticket $ticket, WorkOrderAuditLog $audit): JsonResponse
    {
        abort_unless($request->user()->can('work_orders.assign'), 403);

        if ($ticket->customer_site_id === null) {
            throw ValidationException::withMessages(['customer_site_id' => 'Scegli prima la sede del cliente nel ticket.']);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'scheduled_start' => ['required', 'date'],
            'scheduled_end' => ['required', 'date', 'after:scheduled_start'],
            'technician_id' => ['nullable', 'integer', 'exists:users,id'],
        ], [
            'title.required' => 'Scrivi un titolo per l’intervento.',
            'scheduled_start.*' => 'Indica l’inizio dell’intervento.',
            'scheduled_end.after' => 'La fine deve essere successiva all’inizio.',
            'scheduled_end.*' => 'Indica la fine dell’intervento.',
        ]);

        DB::transaction(function () use ($request, $ticket, $audit, $data): void {
            $order = WorkOrder::query()->create([
                ...$data,
                'customer_site_id' => $ticket->customer_site_id,
                'description' => mb_substr($ticket->description ?? (string) $ticket->messages()->where('kind', 'customer')->oldest('id')->value('body'), 0, 5000),
                'status' => 'scheduled',
                'priority' => $ticket->priority,
                'assigned_by_id' => $request->user()->id,
            ]);
            $audit->record($order, 'created', ['title' => $order->title, 'priority' => $order->priority]);
            $this->link($request, $ticket, $order, $audit);
        });

        return $this->respond($request, $ticket);
    }

    /** Collega un ordine già esistente, indicato dal suo codice. */
    public function linkWorkOrder(Request $request, Ticket $ticket, WorkOrderVisibilityService $visibility, WorkOrderAuditLog $audit): JsonResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:30']], ['code.*' => 'Scrivi il codice dell’ordine.'])['code'];
        $order = $visibility->queryFor($request->user())->whereRaw('upper(code) = ?', [mb_strtoupper(trim($code))])->first();

        if ($order === null) {
            throw ValidationException::withMessages(['code' => 'Nessun ordine di lavoro con questo codice.']);
        }
        if ($ticket->workOrders()->whereKey($order->id)->exists()) {
            throw ValidationException::withMessages(['code' => 'Questo ordine è già collegato.']);
        }

        DB::transaction(fn () => $this->link($request, $ticket, $order, $audit));

        return $this->respond($request, $ticket);
    }

    public function unlinkWorkOrder(Request $request, Ticket $ticket, int $workOrder, WorkOrderAuditLog $audit): JsonResponse
    {
        $order = $ticket->workOrders()->findOrFail($workOrder);

        DB::transaction(function () use ($request, $ticket, $order, $audit): void {
            $ticket->workOrders()->detach($order);
            $audit->record($order, 'ticket_unlinked', ['ticket' => $ticket->number]);
            $this->tickets->event($ticket, $request->user(), "Ordine di lavoro {$order->code} scollegato");
        });

        return $this->respond($request, $ticket);
    }

    private function link(Request $request, Ticket $ticket, WorkOrder $order, WorkOrderAuditLog $audit): void
    {
        $ticket->workOrders()->attach($order);
        $audit->record($order, 'ticket_linked', ['ticket' => $ticket->number]);
        $this->tickets->event($ticket, $request->user(), "Ordine di lavoro {$order->code} collegato");
    }

    private function respond(Request $request, Ticket $ticket): JsonResponse
    {
        return response()->json(['ticket' => $this->presenter->detail($ticket->fresh(), $request->user())]);
    }
}

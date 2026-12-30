<?php

namespace Modules\Helpdesk\Support;

use App\Contracts\TicketRelatedRecords;
use App\Models\Document;
use App\Models\RecordActivity;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Carbon;
use Modules\Helpdesk\Models\Attachment;
use Modules\Helpdesk\Models\Message;
use Modules\Helpdesk\Models\Ticket;

/** Forma JSON dei ticket usata dalle pagine. */
class TicketPresenter
{
    public const SUMMARY_RELATIONS = ['customer:id,name', 'assignee:id,name', 'type:id,name', 'stage', 'nextActivity'];

    /** @return array<string, mixed> */
    public function summary(Ticket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'number' => $ticket->number,
            'title' => $ticket->title,
            'priority' => $ticket->priority,
            'stage_id' => $ticket->stage_id,
            'team_id' => $ticket->team_id,
            'type' => $ticket->type?->name,
            'customer' => $ticket->customer?->name ?? $ticket->contact_name,
            'assignee' => $ticket->assignee?->only(['id', 'name']),
            'sla' => $this->sla($ticket),
            'next_activity' => $ticket->nextActivity === null ? null : [
                'summary' => $ticket->nextActivity->summary,
                'due_date' => $ticket->nextActivity->due_date->toDateString(),
            ],
            'created_at' => $ticket->created_at->toIso8601String(),
            'updated_at' => $ticket->updated_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Ticket $ticket, User $viewer): array
    {
        $ticket->loadMissing([...self::SUMMARY_RELATIONS, 'site', 'service.servicePlan', 'messages.user:id,name', 'messages.attachments', 'activities.assignedTo:id,name', 'workOrders.technician:id,name']);

        return [
            ...$this->summary($ticket),
            'description' => $ticket->description,
            'channel' => $ticket->channel,
            'portal_url' => Portal::allows($ticket) ? Portal::ticketUrl($ticket) : null,
            'type_id' => $ticket->type_id,
            'intervention_mode' => $ticket->intervention_mode,
            'customer_id' => $ticket->customer_id,
            'customer_url' => $ticket->customer_id !== null && $viewer->can('clients.view') ? route('clients.show', $ticket->customer_id) : null,
            'customer_site_id' => $ticket->customer_site_id,
            'site_assignment_id' => $ticket->site_assignment_id,
            'site' => $ticket->site?->name ?: $ticket->site?->fullAddress(),
            'service' => $ticket->service?->servicePlan?->name ?? $ticket->service?->label ?? $ticket->service?->service_type,
            'contracts' => $ticket->site_assignment_id !== null && $viewer->can('documents.view') ? $this->contracts($ticket) : [],
            // Ciò che altri moduli hanno collegato a questo ticket.
            'related' => collect(app()->tagged(TicketRelatedRecords::class))
                ->flatMap(fn (TicketRelatedRecords $records): array => $records->forTicket($ticket->id, $viewer))->values()->all(),
            'contact_name' => $ticket->contact_name,
            'contact_email' => $ticket->contact_email,
            'contact_phone' => $ticket->contact_phone,
            'logged_minutes' => (int) $ticket->messages->sum('minutes'),
            'messages' => $ticket->messages->sortBy('id')->values()->map(fn (Message $message): array => [
                'id' => $message->id,
                'kind' => $message->kind,
                'body' => $message->body,
                'author' => $message->user?->name,
                'minutes' => $message->minutes,
                'emailed_to' => $message->emailed_to,
                'emailed_from' => $message->emailed_from,
                'created_at' => $message->created_at->toIso8601String(),
                'attachments' => $message->attachments->map(fn (Attachment $file): array => [
                    'id' => $file->id,
                    'name' => $file->original_name,
                    'size' => $file->size_bytes,
                    'url' => route('tickets.attachments.download', [$ticket, $file]),
                ]),
            ]),
            'activities' => $ticket->activities->sortBy([['completed_at', 'asc'], ['due_date', 'asc'], ['id', 'asc']])->values()->map(fn (RecordActivity $activity): array => [
                'id' => $activity->id,
                'type' => $activity->type,
                'summary' => $activity->summary,
                'due_date' => $activity->due_date->toDateString(),
                'assigned_to' => $activity->assignedTo?->name,
                'completed_at' => $activity->completed_at?->toIso8601String(),
            ]),
            'work_orders' => $ticket->workOrders->map(fn (WorkOrder $order): array => [
                'id' => $order->id,
                'code' => $order->code,
                'title' => $order->title,
                'status' => $order->status,
                'scheduled_start' => $order->scheduled_start->toIso8601String(),
                'technician' => $order->technicianDisplayName(),
                'url' => $viewer->can('work_orders.view') ? route('work-orders.show', $order) : null,
            ]),
        ];
    }

    /**
     * Le due scadenze. "late" resta vero anche dopo, se il limite è stato superato.
     *
     * @return array<string, array{due_at: string, done_at: string|null, paused: bool, late: bool}|null>
     */
    private function sla(Ticket $ticket): array
    {
        $cancelled = $ticket->stage->category === 'cancelled';
        $target = fn (?Carbon $due, ?Carbon $done, ?Carbon $pausedAt): ?array => $due === null || $cancelled ? null : [
            'due_at' => $due->toIso8601String(),
            'done_at' => $done?->toIso8601String(),
            'paused' => $done === null && $pausedAt !== null,
            'late' => ($done ?? $pausedAt ?? now())->greaterThan($due),
        ];

        return [
            'first_response' => $target($ticket->first_response_due_at, $ticket->first_responded_at, null),
            'resolution' => $target($ticket->resolution_due_at, $ticket->resolved_at, $ticket->sla_paused_at),
        ];
    }

    /** @return list<array{title: string, url: string}> Contratti del servizio collegato. */
    private function contracts(Ticket $ticket): array
    {
        return Document::query()
            ->where('site_assignment_id', $ticket->site_assignment_id)
            ->where('type', 'contract')
            ->with('versions')
            ->latest('id')
            ->get()
            ->filter(fn (Document $document): bool => $document->versions->isNotEmpty())
            ->map(fn (Document $document): array => [
                'title' => $document->title,
                'url' => route('documents.versions.download', [$document, $document->versions->sortByDesc('version_number')->first()]),
            ])->values()->all();
    }
}

<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\Zammad\WorkOrderStates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Tiene allineati gli ordini di lavoro e i ticket Zammad, nei due sensi.
 * Zammad non crea mai persone nel gestionale: se il proprietario del ticket
 * non ha un utente, l'ordine ricorda chi è e viene assegnato quando l'utente nasce.
 */
class ZammadWorkOrderSync
{
    private const CREATE_LOCK = 'zammad-work-order-ticket';

    public function __construct(
        private readonly ZammadApiService $zammad,
        private readonly WorkOrderAuditLog $audit,
    ) {}

    /**
     * Ordine di lavoro creato o aggiornato da un ticket letto con i nomi (expand).
     *
     * @param  array<string, mixed>  $ticket
     */
    public function pullTicket(array $ticket): ?WorkOrder
    {
        $ticketId = (int) ($ticket['id'] ?? 0);
        if ($ticketId === 0) {
            return null;
        }

        // Un ordine creato a mano apre da sé il suo ticket: aspettiamo che ne
        // abbia salvato l'id, altrimenti il webhook ne creerebbe un doppione.
        return Cache::lock(self::CREATE_LOCK, 30)->block(15, fn () => $this->pullLocked($ticket, $ticketId));
    }

    /** @param  array<string, mixed>  $ticket */
    private function pullLocked(array $ticket, int $ticketId): WorkOrder
    {
        $workOrder = WorkOrder::query()->firstOrNew(['zammad_ticket_id' => $ticketId]);
        $isNew = ! $workOrder->exists;
        $previousStatus = $workOrder->status;

        $zammadState = (string) ($ticket['state'] ?? 'new');
        $workOrder->fill([
            'zammad_ticket_number' => $ticket['number'] ?? null,
            'title' => $ticket['title'] ?? $workOrder->title ?? 'Ticket '.$ticketId,
            'zammad_state' => $zammadState,
            'status' => WorkOrderStates::statusFor($zammadState),
            'zammad_group' => $ticket['group'] ?? null,
            'intervention_mode' => $this->mode($ticket['modalita_intervento'] ?? null),
        ]);

        if ($isNew) {
            $created = isset($ticket['created_at']) ? CarbonImmutable::parse($ticket['created_at']) : now()->toImmutable();
            $workOrder->fill([
                'customer_site_id' => $this->siteFor((int) ($ticket['organization_id'] ?? 0)),
                'scheduled_start' => $created,
                'scheduled_end' => $created->addHour(),
            ]);
        }

        $this->applyOwner($workOrder, (int) ($ticket['owner_id'] ?? 0));

        $workOrder->skipZammadPush = true;
        $workOrder->save();

        if ($isNew) {
            $this->audit->record($workOrder, 'created_from_zammad', ['ticket' => $workOrder->zammad_ticket_number]);
        } elseif ($previousStatus !== $workOrder->status) {
            $this->audit->record($workOrder, 'status_changed', ['from' => $previousStatus, 'to' => $workOrder->status]);
        }

        return $workOrder;
    }

    /** Apre su Zammad il ticket di un ordine creato nel gestionale e ne salva il collegamento. */
    public function createTicket(WorkOrder $workOrder): void
    {
        if (! $this->zammad->isConfigured() || $workOrder->zammad_ticket_id) {
            return;
        }

        $customer = $workOrder->site?->customer;
        if ($customer === null) {
            return;
        }

        $this->zammad->syncOrganization($customer);
        $customer->refresh();
        if (! $customer->zammad_organization_id) {
            return;
        }

        $email = ZammadApiService::firstValidEmail($customer->email);
        $contact = $this->zammad->firstActiveContactId((int) $customer->zammad_organization_id);
        $customerRef = $contact ?? ($email !== null ? 'guess:'.$email : null);
        if ($customerRef === null) {
            return;
        }

        $state = $workOrder->zammad_state ?: WorkOrderStates::zammadStateFor($workOrder->status);

        Cache::lock(self::CREATE_LOCK, 30)->block(15, function () use ($workOrder, $customer, $customerRef, $state): void {
            $ticket = $this->zammad->createTicket([
                'title' => $workOrder->title,
                'group' => config('services.zammad.work_order_group'),
                'customer_id' => $customerRef,
                'organization_id' => (int) $customer->zammad_organization_id,
                'priority' => match ($workOrder->priority) {
                    'urgent', 'high' => '3 high',
                    'low' => '1 low',
                    default => '2 normal',
                },
                'state' => $state,
                'article' => [
                    'subject' => $workOrder->title,
                    'body' => trim(($workOrder->description ?? '')."\n\nOrdine di lavoro ".$workOrder->code.' · cliente '.$customer->name),
                    'content_type' => 'text/plain',
                    'type' => 'note',
                    'sender' => 'Customer',
                    'internal' => false,
                ],
            ]);

            if (! isset($ticket['id'])) {
                return;
            }

            $workOrder->skipZammadPush = true;
            $workOrder->update([
                'zammad_ticket_id' => (int) $ticket['id'],
                'zammad_ticket_number' => $ticket['number'] ?? null,
                'zammad_state' => $state,
                'zammad_group' => config('services.zammad.work_order_group'),
            ]);
        });

        $workOrder->refresh();
        if ($workOrder->technician_id !== null) {
            $this->push($workOrder);
        }
    }

    /** Recupera un ticket dal suo id (webhook) e lo riflette sull'ordine. */
    public function pullTicketId(int $ticketId): ?WorkOrder
    {
        $ticket = $this->zammad->ticketExpanded($ticketId);

        return $ticket === null ? null : $this->pullTicket($ticket);
    }

    /** Scrive su Zammad stato e proprietario dell'ordine, solo se differiscono. */
    public function push(WorkOrder $workOrder): void
    {
        if (! $this->zammad->isConfigured() || ! $workOrder->zammad_ticket_id) {
            return;
        }

        $remote = $this->zammad->ticketExpanded($workOrder->zammad_ticket_id);
        if ($remote === null) {
            return;
        }

        $payload = [];
        $wanted = $workOrder->zammad_state ?: WorkOrderStates::zammadStateFor($workOrder->status);
        if (mb_strtolower((string) ($remote['state'] ?? '')) !== mb_strtolower($wanted)) {
            $payload['state'] = $wanted;
        }

        $ownerId = $this->zammadOwnerId($workOrder, (int) ($remote['group_id'] ?? 0));
        if ($ownerId !== null && (int) ($remote['owner_id'] ?? 0) !== $ownerId) {
            $payload['owner_id'] = $ownerId;
        }

        if ($payload !== []) {
            $this->zammad->updateTicket($workOrder->zammad_ticket_id, $payload);
        }
    }

    /** Assegna gli ordini rimasti in attesa di un utente che ora esiste. */
    public function assignPendingOwner(User $user): void
    {
        WorkOrder::query()->whereNull('technician_id')->where('zammad_owner_email', mb_strtolower($user->email))->each(function (WorkOrder $workOrder) use ($user): void {
            $workOrder->skipZammadPush = true;
            $workOrder->update(['technician_id' => $user->id, 'zammad_owner_name' => null, 'zammad_owner_email' => null]);
            $this->audit->record($workOrder, 'updated', ['changes' => ['technician_id' => ['from' => null, 'to' => $user->id]]]);
        });
    }

    private function applyOwner(WorkOrder $workOrder, int $ownerId): void
    {
        // Zammad usa l'utente 1 come "nessuno": non è un'assegnazione.
        if ($ownerId <= 1) {
            return;
        }

        $owner = $this->zammad->user($ownerId);
        $email = mb_strtolower(trim((string) ($owner['email'] ?? '')));
        if ($email === '') {
            return;
        }

        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();
        if ($user !== null) {
            $workOrder->fill(['technician_id' => $user->id, 'zammad_owner_name' => null, 'zammad_owner_email' => null]);

            return;
        }

        $workOrder->fill([
            'technician_id' => null,
            'zammad_owner_name' => trim(($owner['firstname'] ?? '').' '.($owner['lastname'] ?? '')) ?: $email,
            'zammad_owner_email' => $email,
        ]);
    }

    private function zammadOwnerId(WorkOrder $workOrder, int $groupId): ?int
    {
        $technician = $workOrder->technician;
        if ($technician === null) {
            return null;
        }

        $existing = $this->zammad->searchUser($technician->email);
        if ($existing !== null) {
            return $existing['id'];
        }

        [$first, $last] = array_pad(explode(' ', trim($technician->name), 2), 2, '');
        $created = $this->zammad->createUser([
            'firstname' => $first,
            'lastname' => $last,
            'email' => $technician->email,
            'login' => $technician->email,
            'roles' => ['Agent'],
            'group_ids' => $groupId > 0 ? [(string) $groupId => ['full']] : new \stdClass,
        ]);

        return isset($created['id']) ? (int) $created['id'] : null;
    }

    private function siteFor(int $organizationId): ?int
    {
        if ($organizationId === 0) {
            return null;
        }

        $customer = Customer::query()->where('zammad_organization_id', $organizationId)->first();

        return $customer?->sites()->orderBy('parent_id')->orderBy('id')->value('id');
    }

    private function mode(mixed $value): ?string
    {
        $values = array_filter((array) $value, fn ($item) => filled($item));

        return $values === [] ? null : implode(', ', $values);
    }
}

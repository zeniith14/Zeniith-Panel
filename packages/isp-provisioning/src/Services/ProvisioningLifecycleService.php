<?php

namespace Modules\IspProvisioning\Services;

use Modules\IspNetwork\Services\IpAssignmentService;
use Modules\IspProvisioning\Jobs\CreatePppoeUserJob;
use Modules\IspProvisioning\Jobs\ReactivatePppoeUserJob;
use Modules\IspProvisioning\Jobs\SuspendPppoeUserJob;
use Modules\IspProvisioning\Jobs\TerminatePppoeUserJob;
use App\Models\Document;
use Modules\IspProvisioning\Models\ProvisioningStatusHistory;
use App\Models\SiteAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProvisioningLifecycleService
{
    /** @var array<string, list<string>> */
    private const TRANSITIONS = [
        'pending' => ['validating', 'error', 'released'],
        'validating' => ['provisioning', 'error', 'released'],
        'provisioning' => ['active', 'suspended', 'error', 'released'],
        'active' => ['suspended', 'released', 'error'],
        'suspended' => ['active', 'released', 'error'],
        'error' => ['pending', 'validating', 'provisioning', 'released'],
        'released' => [],
    ];

    public function __construct(
        private readonly PppoeCredentialService $credentials,
        private readonly IpAssignmentService $ipAssignments,
    ) {}

    /** @return list<string> */
    public function allowedTransitions(string $status): array
    {
        return self::TRANSITIONS[$status] ?? [];
    }

    public function recordCreation(SiteAssignment $assignment, ?User $actor): void
    {
        ProvisioningStatusHistory::create([
            'site_assignment_id' => $assignment->id,
            'from_status' => null,
            'to_status' => $assignment->status,
            'note' => 'Servizio creato.',
            'changed_by_id' => $actor?->id,
            'changed_at' => now(),
        ]);
    }

    public function transition(SiteAssignment $assignment, string $toStatus, ?User $actor, ?string $reason = null): SiteAssignment
    {
        $updated = DB::transaction(function () use ($assignment, $toStatus, $actor, $reason): SiteAssignment {
            $assignment = SiteAssignment::query()
                ->with(['ipAssignment.site'])
                ->lockForUpdate()
                ->findOrFail($assignment->id);
            $fromStatus = $assignment->status;

            if (! in_array($toStatus, self::TRANSITIONS[$fromStatus] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => "Transizione non consentita: da {$fromStatus} a {$toStatus}.",
                ]);
            }

            if (in_array($toStatus, ['provisioning', 'active'], true)) {
                $this->assertResourcesReady($assignment);
            }

            $assignment->update([
                'status' => $toStatus,
                'activated_at' => $toStatus === 'active' ? ($assignment->activated_at ?? now()) : $assignment->activated_at,
                'updated_by_id' => $actor?->id,
            ]);

            if ($toStatus === 'released') {
                $this->ipAssignments->releaseForService($assignment);
                // Il contratto viene archiviato, non annullato: file e versioni restano consultabili.
                Document::query()->where('site_assignment_id', $assignment->id)->where('type', 'contract')
                    ->whereNull('archived_at')->update(['archived_at' => now()]);
            }

            ProvisioningStatusHistory::create([
                'site_assignment_id' => $assignment->id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'note' => $reason,
                'changed_by_id' => $actor?->id,
                'changed_at' => now(),
            ]);

            $assignment->setAttribute('_previous_status', $fromStatus);

            return $assignment;
        });

        $this->dispatchNetworkJob($updated, (string) $updated->getAttribute('_previous_status'), $toStatus);

        return $updated;
    }

    public function markError(SiteAssignment $assignment, ?string $reason): void
    {
        if ($assignment->fresh()->status === 'error') {
            return;
        }

        $this->transition($assignment, 'error', null, $reason);
    }

    private function assertResourcesReady(SiteAssignment $assignment): void
    {
        if (! $this->credentials->hasUsableCredentials($assignment->ipAssignment)) {
            throw ValidationException::withMessages([
                'status' => 'Per avviare o attivare il servizio sono richieste credenziali PPPoE attive.',
            ]);
        }
    }

    private function dispatchNetworkJob(SiteAssignment $assignment, string $fromStatus, string $toStatus): void
    {
        if (! $assignment->ipAssignment || $assignment->ipAssignment->connection_type !== 'pppoe') {
            return;
        }

        match ($toStatus) {
            'provisioning' => CreatePppoeUserJob::dispatch($assignment->id),
            'suspended' => SuspendPppoeUserJob::dispatch($assignment->id),
            'active' => $fromStatus === 'suspended'
                ? ReactivatePppoeUserJob::dispatch($assignment->id)
                : null,
            'released' => TerminatePppoeUserJob::dispatch($assignment->id),
            default => null,
        };
    }
}

<?php

namespace Modules\IspNetwork\Services;

use Modules\IspNetwork\Models\InfrastructureLink;
use Modules\IspNetwork\Models\InfrastructureNode;
use Modules\IspNetwork\Models\InfrastructureNodePort;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\InfrastructureRack;
use Modules\IspNetwork\Models\InfrastructureUplink;
use Modules\IspNetwork\Models\IpAssignment;
use Modules\IspNetwork\Models\NetworkAccessServer;
use App\Support\Network\TopologyLinkData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Garantisce che ogni modifica alla topologia fisica lasci la rete coerente:
 * porte non condivise, estremità compatibili, nessun duplicato e nessuna
 * cancellazione che lasci orfani apparati o collegamenti. Le operazioni
 * mutanti girano in transazione con lock sulle righe coinvolte, e lo stato
 * delle porte (libera/usata) è mantenuto qui, non a mano.
 */
class NetworkTopologyIntegrityService
{
    /** Tipo di link => tipi di porta che lo possono terminare (null = qualunque). */
    private const LINK_PORTS = [
        'fiber' => ['sfp', 'sfp_plus', 'qsfp', 'pon', 'uplink', 'other'],
        'pon' => ['pon', 'sfp', 'sfp_plus', 'uplink', 'other'],
        'xgspon' => ['pon', 'sfp', 'sfp_plus', 'uplink', 'other'],
        'ethernet' => ['ethernet', 'sfp', 'sfp_plus', 'uplink', 'management', 'other'],
        'radio' => ['ethernet', 'uplink', 'other'],
        'wireless_ptp' => ['ethernet', 'uplink', 'other'],
        'wireless_ptmp' => ['ethernet', 'uplink', 'other'],
    ];

    private const BLOCKING_PORT_STATUSES = ['disabled', 'fault'];

    public function createLink(TopologyLinkData $data): InfrastructureLink
    {
        return DB::transaction(function () use ($data): InfrastructureLink {
            $this->lockPorts($data);
            $resolved = $this->validatedEndpoints($data, null);
            $link = InfrastructureLink::query()->create([...$data->attributes, ...$resolved, 'link_type' => $data->linkType]);
            $this->markPorts($link, 'used');

            return $link;
        });
    }

    public function updateLink(InfrastructureLink $link, TopologyLinkData $data): InfrastructureLink
    {
        return DB::transaction(function () use ($link, $data): InfrastructureLink {
            $link = InfrastructureLink::query()->lockForUpdate()->findOrFail($link->id);
            $this->lockPorts($data);
            $resolved = $this->validatedEndpoints($data, $link);
            $previousPorts = array_filter([$link->source_port_id, $link->target_port_id]);
            $link->update([...$data->attributes, ...$resolved, 'link_type' => $data->linkType]);
            InfrastructureNodePort::query()->whereIn('id', $previousPorts)->where('status', 'used')->update(['status' => 'available']);
            $this->markPorts($link, 'used');

            return $link;
        });
    }

    /**
     * Elimina un'entità di topologia dopo aver verificato che la rete resti coerente.
     */
    public function delete(Model $model): void
    {
        DB::transaction(function () use ($model): void {
            $model = $model::query()->lockForUpdate()->findOrFail($model->getKey());

            match (true) {
                $model instanceof InfrastructurePop => $this->assertPopDeletable($model),
                $model instanceof InfrastructureRack => $this->assertRackDeletable($model),
                $model instanceof InfrastructureNode => $this->assertNodeDeletable($model),
                $model instanceof InfrastructureUplink => $this->assertUplinkDeletable($model),
                $model instanceof InfrastructureLink => $this->assertLinkDeletable($model),
                $model instanceof InfrastructureNodePort => $this->assertPortFree($model, 'eliminare'),
                $model instanceof NetworkAccessServer => $this->assertNasDeletable($model),
                default => null,
            };

            if ($model instanceof InfrastructureLink) {
                $this->markPorts($model, 'available');
            }

            $model->delete();
        });
    }

    public function assertPortChangeAllowed(InfrastructureNodePort $port, string $newStatus): void
    {
        if (in_array($newStatus, [...self::BLOCKING_PORT_STATUSES, 'maintenance'], true) && $port->isOccupied()) {
            throw $this->fail("La porta {$port->name} è collegata a un link: non può passare a «{$newStatus}».");
        }
    }

    /**
     * Valida le estremità e restituisce gli id normalizzati (nodi ricavati dalle porte).
     *
     * @return array{source_node_id: ?int, target_node_id: ?int, source_port_id: ?int, target_port_id: ?int}
     */
    private function validatedEndpoints(TopologyLinkData $data, ?InfrastructureLink $ignore): array
    {
        if (($data->sourcePortId === null) !== ($data->targetPortId === null)) {
            throw $this->fail('Indica la porta su entrambi i lati del link, oppure su nessuno.');
        }

        if ($data->sourcePortId !== null) {
            return $this->validatedPortEndpoints($data, $ignore);
        }

        if ($data->sourceNodeId === null || $data->targetNodeId === null) {
            throw $this->fail('Senza porte, indica i due apparati da collegare.');
        }
        if ($data->sourceNodeId === $data->targetNodeId) {
            throw $this->fail('Origine e destinazione del link devono essere apparati diversi.');
        }

        $duplicate = InfrastructureLink::query()
            ->whereNull('source_port_id')
            ->where('link_type', $data->linkType)
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $d) => $d->where('source_node_id', $data->sourceNodeId)->where('target_node_id', $data->targetNodeId))
                ->orWhere(fn (Builder $d) => $d->where('source_node_id', $data->targetNodeId)->where('target_node_id', $data->sourceNodeId)))
            ->when($ignore, fn (Builder $q) => $q->whereKeyNot($ignore->id))
            ->exists();
        if ($duplicate) {
            throw $this->fail('Esiste già un link dello stesso tipo tra questi due apparati (in una delle due direzioni).');
        }

        return ['source_node_id' => $data->sourceNodeId, 'target_node_id' => $data->targetNodeId, 'source_port_id' => null, 'target_port_id' => null];
    }

    /**
     * @return array{source_node_id: ?int, target_node_id: ?int, source_port_id: ?int, target_port_id: ?int}
     */
    private function validatedPortEndpoints(TopologyLinkData $data, ?InfrastructureLink $ignore): array
    {
        if ($data->sourcePortId === $data->targetPortId) {
            throw $this->fail('Le due estremità non possono usare la stessa porta.');
        }

        $source = InfrastructureNodePort::query()->findOrFail($data->sourcePortId);
        $target = InfrastructureNodePort::query()->findOrFail($data->targetPortId);

        if ($source->infra_node_id === $target->infra_node_id) {
            throw $this->fail('Le due porte appartengono allo stesso apparato.');
        }

        foreach ([[$source, $data->sourceNodeId, 'origine'], [$target, $data->targetNodeId, 'destinazione']] as [$port, $declaredNode, $side]) {
            if ($declaredNode !== null && $declaredNode !== $port->infra_node_id) {
                throw $this->fail("La porta {$port->name} ({$side}) non appartiene all'apparato indicato.");
            }
            if (in_array($port->status, self::BLOCKING_PORT_STATUSES, true)) {
                throw $this->fail("La porta {$port->name} ({$side}) è {$port->status}.");
            }
            $allowed = self::LINK_PORTS[$data->linkType] ?? null;
            if ($allowed !== null && ! in_array($port->port_type, $allowed, true)) {
                throw $this->fail("La porta {$port->name} ({$port->port_type}) non è compatibile con un link {$data->linkType}.");
            }

            $occupied = InfrastructureLink::query()
                ->where(fn (Builder $q) => $q->where('source_port_id', $port->id)->orWhere('target_port_id', $port->id))
                ->when($ignore, fn (Builder $q) => $q->whereKeyNot($ignore->id))
                ->exists();
            if ($occupied) {
                throw $this->fail("La porta {$port->name} è già occupata da un altro link.");
            }
        }

        return [
            'source_node_id' => $source->infra_node_id, 'target_node_id' => $target->infra_node_id,
            'source_port_id' => $source->id, 'target_port_id' => $target->id,
        ];
    }

    private function markPorts(InfrastructureLink $link, string $status): void
    {
        $ids = array_filter([$link->source_port_id, $link->target_port_id]);
        if ($ids === []) {
            return;
        }

        $query = InfrastructureNodePort::query()->whereIn('id', $ids);
        if ($status === 'used') {
            $query->whereIn('status', ['available', 'reserved'])->update(['status' => 'used']);
        } else {
            $query->where('status', 'used')->update(['status' => 'available']);
        }
    }

    private function assertPopDeletable(InfrastructurePop $pop): void
    {
        $blockers = array_keys(array_filter([
            'rack' => $pop->racks()->exists(),
            'apparati' => $pop->nodes()->exists(),
            'BRAS/NAS' => $pop->networkAccessServers()->exists(),
            'uplink' => $pop->outgoingUplinks()->exists() || $pop->incomingUplinks()->exists(),
        ]));
        if ($blockers !== []) {
            throw $this->fail("Il POP {$pop->name} ha ancora: ".implode(', ', $blockers).'.');
        }
    }

    private function assertRackDeletable(InfrastructureRack $rack): void
    {
        if ($rack->nodes()->exists()) {
            throw $this->fail("Il rack {$rack->name} contiene ancora degli apparati.");
        }
    }

    private function assertNodeDeletable(InfrastructureNode $node): void
    {
        $inLink = InfrastructureLink::query()->where('source_node_id', $node->id)->orWhere('target_node_id', $node->id)->exists();
        $inUplink = InfrastructureUplink::query()->where('source_node_id', $node->id)->orWhere('target_node_id', $node->id)->exists();
        if ($inLink || $inUplink) {
            throw $this->fail("L'apparato {$node->name} è usato da link o uplink: scollegalo prima di eliminarlo.");
        }
    }

    private function assertUplinkDeletable(InfrastructureUplink $uplink): void
    {
        if ($uplink->status !== 'active') {
            return;
        }

        foreach (array_filter([$uplink->sourcePop, $uplink->targetPop]) as $pop) {
            if ($this->hostsActiveNas($pop) && ! $this->hasOtherActiveConnectivity($pop, uplinkToIgnore: $uplink)) {
                throw $this->fail("L'uplink è l'unica connettività attiva del POP {$pop->name}, che ospita un BRAS/NAS attivo.");
            }
        }
    }

    private function assertLinkDeletable(InfrastructureLink $link): void
    {
        if ($link->status !== 'active') {
            return;
        }

        foreach (array_filter([$link->sourceNode?->pop, $link->targetNode?->pop]) as $pop) {
            if ($this->hostsActiveNas($pop) && ! $this->hasOtherActiveConnectivity($pop, linkToIgnore: $link)) {
                throw $this->fail("Il link è l'unica connettività attiva del POP {$pop->name}, che ospita un BRAS/NAS attivo.");
            }
        }
    }

    private function assertNasDeletable(NetworkAccessServer $nas): void
    {
        $inUse = IpAssignment::query()
            ->where('status', '!=', 'released')
            ->whereHas('ipAddress.subnet', fn ($q) => $q->where('network_access_server_id', $nas->id))
            ->exists();
        if ($inUse) {
            throw $this->fail("Il BRAS/NAS {$nas->name} ha subnet con IP assegnati a servizi attivi.");
        }
        if ($nas->subnets()->exists()) {
            throw $this->fail("Il BRAS/NAS {$nas->name} ha ancora subnet dedicate: scollegale prima.");
        }
    }

    private function assertPortFree(InfrastructureNodePort $port, string $action): void
    {
        if ($port->isOccupied()) {
            throw $this->fail("Impossibile {$action} la porta {$port->name}: è collegata a un link.");
        }
    }

    private function hostsActiveNas(InfrastructurePop $pop): bool
    {
        return $pop->networkAccessServers()->where('status', 'active')->exists();
    }

    private function hasOtherActiveConnectivity(InfrastructurePop $pop, ?InfrastructureUplink $uplinkToIgnore = null, ?InfrastructureLink $linkToIgnore = null): bool
    {
        $uplinks = InfrastructureUplink::query()->where('status', 'active')
            ->where(fn (Builder $q) => $q->where('source_pop_id', $pop->id)->orWhere('target_pop_id', $pop->id))
            ->when($uplinkToIgnore, fn (Builder $q) => $q->whereKeyNot($uplinkToIgnore->id))->exists();

        $links = InfrastructureLink::query()->where('status', 'active')
            ->where(fn (Builder $q) => $q
                ->whereHas('sourceNode', fn ($n) => $n->where('infra_pop_id', $pop->id))
                ->orWhereHas('targetNode', fn ($n) => $n->where('infra_pop_id', $pop->id)))
            ->when($linkToIgnore, fn (Builder $q) => $q->whereKeyNot($linkToIgnore->id))->exists();

        return $uplinks || $links;
    }

    private function lockPorts(TopologyLinkData $data): void
    {
        $ids = array_filter([$data->sourcePortId, $data->targetPortId]);
        if ($ids !== []) {
            // Ordine stabile per evitare deadlock tra creazioni concorrenti.
            InfrastructureNodePort::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        }
    }

    private function fail(string $message): ValidationException
    {
        return ValidationException::withMessages(['topology' => $message]);
    }
}

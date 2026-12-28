<?php

namespace Modules\IspNetwork\Services;

use Modules\IspNetwork\Models\IpAddress;
use Modules\IspNetwork\Models\IpAssignment;
use Modules\IspNetwork\Models\IpSubnet;
use App\Models\SiteAssignment;
use Modules\IspNetwork\Support\Network\Cidr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Unico punto in cui un IP o una subnet viene legato o slegato da un servizio cliente.
 * Tutto sotto lock di riga, per evitare doppie assegnazioni concorrenti:
 *  - singolo IP: l'indirizzo passa free -> assigned e torna free al rilascio;
 *  - subnet cliente: viene ricavata da una subnet operativa (blocco allineato, senza
 *    sovrapposizioni) e resta "released" nello storico quando il servizio cessa.
 */
class IpAssignmentService
{
    /** Prefisso più lungo assegnabile a un cliente come subnet. */
    public const MAX_CUSTOMER_PREFIX = 30;

    public function assign(SiteAssignment $assignment, string $connectionType, ?int $ipAddressId = null): IpAssignment
    {
        return DB::transaction(function () use ($assignment, $connectionType, $ipAddressId): IpAssignment {
            $assignment = SiteAssignment::query()->lockForUpdate()->findOrFail($assignment->id);

            $hasActiveIp = $assignment->ip_assignment_id !== null
                && IpAssignment::query()->whereKey($assignment->ip_assignment_id)->where('status', '!=', 'released')->exists();
            if ($hasActiveIp) {
                throw ValidationException::withMessages(['ip_address_id' => 'Il servizio ha già un\'assegnazione IP attiva.']);
            }

            $address = null;
            if ($ipAddressId !== null) {
                $address = IpAddress::query()->lockForUpdate()->findOrFail($ipAddressId);
                $inUse = IpAssignment::query()->where('ip_address_id', $address->id)->where('status', '!=', 'released')->exists();
                if ($address->status !== 'free' || $inUse) {
                    throw ValidationException::withMessages(['ip_address_id' => "L'indirizzo {$address->address} non è disponibile."]);
                }
            }

            $ipAssignment = IpAssignment::create([
                'assignment_type' => 'single_ip',
                'customer_site_id' => $assignment->customer_site_id,
                'site_assignment_id' => $assignment->id,
                'ip_address_id' => $address?->id,
                'connection_type' => $connectionType,
                'status' => 'active',
                'assigned_at' => now(),
            ]);

            $address?->update(['status' => 'assigned']);
            $assignment->update(['ip_assignment_id' => $ipAssignment->id]);

            return $ipAssignment;
        });
    }

    /**
     * Assegna un IP di una subnet operativa. Senza `$ip` sceglie il primo libero.
     * L'indirizzo viene registrato al momento: non serve pre-caricare le righe IP.
     */
    public function assignAddress(SiteAssignment $assignment, IpSubnet $subnet, ?string $ip, string $connectionType): IpAssignment
    {
        return DB::transaction(function () use ($assignment, $subnet, $ip, $connectionType): IpAssignment {
            $subnet = IpSubnet::query()->lockForUpdate()->findOrFail($subnet->id);
            $this->assertOperational($subnet);

            $ip ??= $this->nextFreeAddress($subnet);
            $this->assertAssignable($subnet, $ip);

            $address = IpAddress::query()->firstOrCreate(['ip_subnet_id' => $subnet->id, 'address' => $ip], ['type' => 'customer', 'status' => 'free']);

            return $this->assign($assignment, $connectionType, $address->id);
        });
    }

    /**
     * Ricava una subnet cliente da una subnet operativa e la assegna al servizio.
     * Senza `$network` sceglie il primo blocco libero e allineato della dimensione richiesta.
     */
    public function assignSubnet(SiteAssignment $assignment, IpSubnet $parent, int $prefix, ?string $network = null): IpAssignment
    {
        return DB::transaction(function () use ($assignment, $parent, $prefix, $network): IpAssignment {
            $parent = IpSubnet::query()->lockForUpdate()->findOrFail($parent->id);
            $assignment = SiteAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $this->assertOperational($parent);

            $parentCidr = $parent->cidrInfo();
            if ($prefix <= $parentCidr->prefix || $prefix > self::MAX_CUSTOMER_PREFIX) {
                throw ValidationException::withMessages(['prefix' => 'Il prefisso deve essere tra /'.($parentCidr->prefix + 1).' e /'.self::MAX_CUSTOMER_PREFIX." (subnet {$parent->cidr})."]);
            }

            $candidate = $network !== null
                ? $this->requestedBlock($parentCidr, $network, $prefix)
                : $this->firstFreeBlock($parent, $parentCidr, $prefix);

            $this->assertBlockFree($parent, $candidate);

            $child = IpSubnet::query()->create([
                'ip_block_id' => $parent->ip_block_id,
                'subnet_kind' => IpSubnet::CUSTOMER,
                'parent_subnet_id' => $parent->id,
                'network_kit_id' => $parent->network_kit_id,
                'network_access_server_id' => $parent->network_access_server_id,
                'cidr' => $candidate->toString(),
                'gateway' => $candidate->firstUsable(),
                'vlan_id' => $parent->vlan_id,
                'announcer' => $parent->announcer,
                'status' => 'assigned',
            ]);

            $ipAssignment = IpAssignment::create([
                'assignment_type' => 'subnet',
                'customer_site_id' => $assignment->customer_site_id,
                'site_assignment_id' => $assignment->id,
                'ip_subnet_id' => $child->id,
                'connection_type' => 'static_ip',
                'status' => 'active',
                'assigned_at' => now(),
            ]);

            // Il servizio può avere più subnet: ip_assignment_id resta riservato all'IP principale.

            return $ipAssignment;
        });
    }

    public function release(IpAssignment $ipAssignment): IpAssignment
    {
        return DB::transaction(function () use ($ipAssignment): IpAssignment {
            $ipAssignment = IpAssignment::query()->lockForUpdate()->findOrFail($ipAssignment->id);
            if ($ipAssignment->status === 'released') {
                return $ipAssignment;
            }

            $ipAssignment->update(['status' => 'released', 'released_at' => now()]);

            if ($ipAssignment->ip_address_id !== null) {
                IpAddress::query()->lockForUpdate()->whereKey($ipAssignment->ip_address_id)
                    ->where('status', 'assigned')->update(['status' => 'free']);
            }
            if ($ipAssignment->ip_subnet_id !== null) {
                IpSubnet::query()->whereKey($ipAssignment->ip_subnet_id)->update(['status' => 'released']);
            }

            return $ipAssignment;
        });
    }

    /**
     * Rilascia tutti gli IP e le subnet ancora attivi di un servizio (cessazione).
     */
    public function releaseForService(SiteAssignment $assignment): void
    {
        IpAssignment::query()
            ->where('site_assignment_id', $assignment->id)
            ->where('status', '!=', 'released')
            ->get()
            ->each(fn (IpAssignment $ipAssignment) => $this->release($ipAssignment));
    }

    /**
     * Primo indirizzo utilizzabile e libero della subnet operativa.
     */
    public function nextFreeAddress(IpSubnet $subnet): string
    {
        $cidr = $subnet->cidrInfo();
        $taken = IpAddress::query()->where('ip_subnet_id', $subnet->id)->where('status', '!=', 'free')->pluck('address')->flip();
        $blocks = $this->activeCustomerBlocks($subnet);
        $gateway = $subnet->gateway;

        for ($long = $cidr->firstUsableLong(); $long <= $cidr->lastUsableLong(); $long++) {
            $ip = long2ip($long);
            if ($ip === $gateway || $taken->has($ip) || $this->insideAny($blocks, $long)) {
                continue;
            }

            return $ip;
        }

        throw ValidationException::withMessages(['ip' => "Nessun indirizzo libero nella subnet {$subnet->cidr}."]);
    }

    private function assertOperational(IpSubnet $subnet): void
    {
        if ($subnet->subnet_kind !== IpSubnet::OPERATIONAL) {
            throw ValidationException::withMessages(['ip_subnet_id' => 'Si può assegnare solo da una subnet operativa.']);
        }
    }

    private function assertAssignable(IpSubnet $subnet, string $ip): void
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            throw ValidationException::withMessages(['ip' => 'Indirizzo IPv4 non valido.']);
        }
        if (! $subnet->cidrInfo()->containsUsableAddress($ip)) {
            throw ValidationException::withMessages(['ip' => "L'indirizzo {$ip} non è utilizzabile nella subnet {$subnet->cidr} (range {$subnet->cidrInfo()->firstUsable()} - {$subnet->cidrInfo()->lastUsable()})."]);
        }
        if ($ip === $subnet->gateway) {
            throw ValidationException::withMessages(['ip' => "L'indirizzo {$ip} è il gateway della subnet."]);
        }
        if ($this->insideAny($this->activeCustomerBlocks($subnet), ip2long($ip))) {
            throw ValidationException::withMessages(['ip' => "L'indirizzo {$ip} appartiene a una subnet già assegnata a un cliente."]);
        }
    }

    private function requestedBlock(Cidr $parent, string $network, int $prefix): Cidr
    {
        if (! Cidr::isValid("{$network}/{$prefix}")) {
            throw ValidationException::withMessages(['network' => 'Rete non valida.']);
        }
        $candidate = Cidr::parse("{$network}/{$prefix}");
        if ($candidate->networkAddress() !== $network) {
            throw ValidationException::withMessages(['network' => "La rete {$network}/{$prefix} non è allineata: l'indirizzo di rete corretto è {$candidate->networkAddress()}."]);
        }
        if (! $parent->contains($candidate)) {
            throw ValidationException::withMessages(['network' => "La rete {$candidate->toString()} non è contenuta nella subnet {$parent->toString()}."]);
        }

        return $candidate;
    }

    private function firstFreeBlock(IpSubnet $parent, Cidr $parentCidr, int $prefix): Cidr
    {
        $size = 2 ** (32 - $prefix);
        for ($start = $parentCidr->network; $start + $size - 1 <= $parentCidr->broadcastLong(); $start += $size) {
            $candidate = Cidr::parse(long2ip($start).'/'.$prefix);
            if ($this->blockIsFree($parent, $candidate)) {
                return $candidate;
            }
        }

        throw ValidationException::withMessages(['prefix' => "Nessun blocco /{$prefix} libero nella subnet {$parent->cidr}."]);
    }

    private function assertBlockFree(IpSubnet $parent, Cidr $candidate): void
    {
        if (! $this->blockIsFree($parent, $candidate)) {
            throw ValidationException::withMessages(['network' => "La rete {$candidate->toString()} non è libera: si sovrappone a una subnet assegnata o contiene IP in uso."]);
        }
    }

    private function blockIsFree(IpSubnet $parent, Cidr $candidate): bool
    {
        foreach ($this->activeCustomerBlocks($parent) as $block) {
            if ($block->overlaps($candidate)) {
                return false;
            }
        }

        return ! IpAddress::query()->where('ip_subnet_id', $parent->id)->where('status', '!=', 'free')->pluck('address')
            ->contains(fn (string $address) => $candidate->containsAddress($address));
    }

    /**
     * @return list<Cidr>
     */
    private function activeCustomerBlocks(IpSubnet $parent): array
    {
        return $parent->children()->where('status', 'assigned')->pluck('cidr')->map(fn (string $cidr) => Cidr::parse($cidr))->all();
    }

    /**
     * @param  list<Cidr>  $blocks
     */
    private function insideAny(array $blocks, int $long): bool
    {
        foreach ($blocks as $block) {
            if ($block->containsAddress($long)) {
                return true;
            }
        }

        return false;
    }
}

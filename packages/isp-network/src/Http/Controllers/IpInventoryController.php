<?php

namespace Modules\IspNetwork\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\IspNetwork\Http\Requests\AssignIpRequest;
use Modules\IspNetwork\Http\Requests\StoreIpBlockRequest;
use Modules\IspNetwork\Http\Requests\StoreIpSubnetRequest;
use Modules\IspNetwork\Models\IpAssignment;
use Modules\IspNetwork\Models\IpBlock;
use Modules\IspNetwork\Models\IpSubnet;
use Modules\IspNetwork\Models\NetworkAccessServer;
use Modules\IspNetwork\Models\NetworkKit;
use App\Models\SiteAssignment;
use Modules\IspNetwork\Services\IpamUsageService;
use Modules\IspNetwork\Services\IpAssignmentService;
use Modules\IspNetwork\Support\Network\Cidr;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * IP pubblici: blocchi, subnet operative e assegnazioni ai clienti (singolo IP o subnet intera).
 */
class IpInventoryController extends Controller
{
    public function index(Request $request, IpamUsageService $usage): View
    {
        $search = trim((string) $request->query('q', ''));
        $history = $request->boolean('storico');

        $assignments = fn (string $type) => IpAssignment::query()
            ->where('assignment_type', $type)
            ->when(! $history, fn (Builder $q) => $q->where('status', '!=', 'released'))
            ->when($search !== '', fn (Builder $q) => $this->applySearch($q, $search))
            ->with([
                'ipAddress.subnet.block', 'ipAddress.subnet.networkAccessServer', 'ipAddress.subnet.kit',
                'subnet.parent.networkAccessServer', 'subnet.parent.kit', 'subnet.block',
                'siteAssignment.servicePlan', 'site.customer',
            ])
            ->orderByDesc('assigned_at')->orderByDesc('id');

        $subnetUsage = $usage->operationalUsage();

        return view('isp-network::ip-inventory.index', [
            'kpis' => $usage->summary(),
            'search' => $search,
            'history' => $history,
            'blocks' => IpBlock::query()->withCount(['subnets' => fn ($q) => $q->operational()])->orderBy('name')->get(),
            'subnets' => IpSubnet::query()->operational()->with(['block:id,name', 'networkAccessServer:id,name', 'kit:id,code'])->orderBy('cidr')->get(),
            'subnetUsage' => $subnetUsage,
            'singleAssignments' => $assignments('single_ip')->paginate(25, ['*'], 'ips_page')->withQueryString(),
            'subnetAssignments' => $assignments('subnet')->paginate(25, ['*'], 'subnets_page')->withQueryString(),
        ]);
    }

    // ---- Blocchi

    public function createBlock(): View
    {
        return view('isp-network::ip-inventory.block-form', ['block' => new IpBlock(['type' => 'public', 'status' => 'active']), 'mode' => 'create']);
    }

    public function storeBlock(StoreIpBlockRequest $request): RedirectResponse
    {
        IpBlock::query()->create($this->blockData($request));

        return to_route('ip-inventory.index')->with('status', 'Blocco IP creato.');
    }

    public function editBlock(IpBlock $block): View
    {
        return view('isp-network::ip-inventory.block-form', ['block' => $block, 'mode' => 'edit']);
    }

    public function updateBlock(StoreIpBlockRequest $request, IpBlock $block): RedirectResponse
    {
        $data = $this->blockData($request);
        if ($data['cidr'] !== $block->cidr) {
            $newCidr = Cidr::parse($data['cidr']);
            $outside = $block->subnets()->pluck('cidr')->reject(fn (string $cidr) => $newCidr->contains(Cidr::parse($cidr)));
            if ($outside->isNotEmpty()) {
                throw ValidationException::withMessages(['cidr' => 'Il nuovo blocco non contiene più le subnet: '.$outside->implode(', ').'.']);
            }
        }
        $block->update($data);

        return to_route('ip-inventory.index')->with('status', 'Blocco IP aggiornato.');
    }

    public function destroyBlock(IpBlock $block): RedirectResponse
    {
        if ($block->subnets()->exists()) {
            throw ValidationException::withMessages(['ipam' => "Il blocco {$block->name} contiene ancora delle subnet: eliminale prima."]);
        }
        $block->delete();

        return to_route('ip-inventory.index')->with('status', 'Blocco IP eliminato.');
    }

    // ---- Subnet operative

    public function createSubnet(): View
    {
        return view('isp-network::ip-inventory.subnet-form', ['subnet' => new IpSubnet(['status' => 'free']), ...$this->subnetOptions(), 'mode' => 'create']);
    }

    public function storeSubnet(StoreIpSubnetRequest $request): RedirectResponse
    {
        IpSubnet::query()->create($this->subnetData($request));

        return to_route('ip-inventory.index')->with('status', 'Subnet operativa creata.');
    }

    public function editSubnet(IpSubnet $subnet): View
    {
        abort_unless($subnet->subnet_kind === IpSubnet::OPERATIONAL, 404);

        return view('isp-network::ip-inventory.subnet-form', ['subnet' => $subnet, ...$this->subnetOptions(), 'mode' => 'edit']);
    }

    public function updateSubnet(StoreIpSubnetRequest $request, IpSubnet $subnet): RedirectResponse
    {
        abort_unless($subnet->subnet_kind === IpSubnet::OPERATIONAL, 404);

        $data = $this->subnetData($request);
        if ($data['cidr'] !== $subnet->cidr) {
            $newCidr = Cidr::parse($data['cidr']);
            $addresses = $subnet->addresses()->pluck('address')->reject(fn (string $address) => $newCidr->containsAddress($address));
            $children = $subnet->children()->pluck('cidr')->reject(fn (string $cidr) => $newCidr->contains(Cidr::parse($cidr)));
            if ($addresses->isNotEmpty() || $children->isNotEmpty()) {
                throw ValidationException::withMessages(['cidr' => 'La nuova rete non contiene più: '.$addresses->concat($children)->take(5)->implode(', ').'.']);
            }
        }
        $subnet->update($data);

        return to_route('ip-inventory.index')->with('status', 'Subnet aggiornata.');
    }

    public function destroySubnet(IpSubnet $subnet): RedirectResponse
    {
        abort_unless($subnet->subnet_kind === IpSubnet::OPERATIONAL, 404);

        DB::transaction(function () use ($subnet): void {
            $subnet = IpSubnet::query()->lockForUpdate()->findOrFail($subnet->id);
            if ($subnet->children()->exists()) {
                throw ValidationException::withMessages(['ipam' => "La subnet {$subnet->cidr} ha subnet assegnate ai clienti (anche nello storico): non può essere eliminata."]);
            }
            $busy = $subnet->addresses()->where(fn ($q) => $q->where('status', '!=', 'free')->orWhereHas('activeAssignment'))->count();
            if ($busy > 0 || IpAssignment::query()->whereIn('ip_address_id', $subnet->addresses()->select('id'))->exists()) {
                throw ValidationException::withMessages(['ipam' => "La subnet {$subnet->cidr} ha indirizzi assegnati, riservati o con storico: non può essere eliminata."]);
            }
            $subnet->delete();
        });

        return to_route('ip-inventory.index')->with('status', 'Subnet eliminata.');
    }

    // ---- Assegnazioni

    public function assignForm(): View
    {
        return view('isp-network::ip-inventory.assign', [
            'subnets' => IpSubnet::query()->operational()->orderBy('cidr')->get(),
            'usage' => app(IpamUsageService::class)->operationalUsage(),
            'services' => SiteAssignment::query()->with(['site.customer:id,name'])->where('status', '!=', 'released')->orderByDesc('id')->limit(300)->get(),
        ]);
    }

    public function assign(AssignIpRequest $request, IpAssignmentService $service): RedirectResponse
    {
        $assignment = SiteAssignment::query()->findOrFail($request->integer('site_assignment_id'));
        $subnet = IpSubnet::query()->findOrFail($request->integer('ip_subnet_id'));

        if ($request->input('kind') === 'subnet') {
            $result = $service->assignSubnet($assignment, $subnet, $request->integer('prefix'), $request->input('network') ?: null);
            $message = "Subnet {$result->subnet->cidr} assegnata al servizio.";
        } else {
            $result = $service->assignAddress($assignment, $subnet, $request->input('ip') ?: null, $request->input('connection_type') ?: 'static_ip');
            $message = "Indirizzo {$result->ipAddress->address} assegnato al servizio.";
        }

        return to_route('ip-inventory.index')->with('status', $message);
    }

    public function releaseAssignment(IpAssignment $ipAssignment, IpAssignmentService $service): RedirectResponse
    {
        $service->release($ipAssignment);

        return to_route('ip-inventory.index')->with('status', 'Assegnazione rilasciata.');
    }

    /**
     * @param  Builder<IpAssignment>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $query->where(function (Builder $q) use ($like): void {
            $q->whereHas('ipAddress', fn (Builder $a) => $a->where('address', 'like', $like)
                ->orWhereHas('subnet', fn (Builder $s) => $s->where('cidr', 'like', $like)->orWhere('announcer', 'like', $like)
                    ->orWhereHas('kit', fn (Builder $k) => $k->where('code', 'like', $like))))
                ->orWhereHas('subnet', fn (Builder $s) => $s->where('cidr', 'like', $like)->orWhere('announcer', 'like', $like))
                ->orWhereHas('site.customer', fn (Builder $c) => $c->where('name', 'like', $like))
                ->orWhereHas('siteAssignment', fn (Builder $a) => $a->where('label', 'like', $like));
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function blockData(StoreIpBlockRequest $request): array
    {
        $data = $request->validated();
        $data['cidr'] = Cidr::parse($data['cidr'])->toString();
        $data['status'] ??= 'active';

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function subnetData(StoreIpSubnetRequest $request): array
    {
        $data = $request->validated();
        $cidr = Cidr::parse($data['cidr']);
        $data['cidr'] = $cidr->toString();
        $data['gateway'] = filled($data['gateway'] ?? null) ? $data['gateway'] : $cidr->firstUsable();
        $data['status'] ??= 'free';
        $data['subnet_kind'] = IpSubnet::OPERATIONAL;

        return $data;
    }

    /**
     * @return array{blocks: Collection, brasList: Collection, kits: Collection}
     */
    private function subnetOptions(): array
    {
        return [
            'blocks' => IpBlock::query()->orderBy('cidr')->get(['id', 'name', 'cidr']),
            'brasList' => NetworkAccessServer::query()->orderBy('name')->get(['id', 'name']),
            'kits' => NetworkKit::query()->orderBy('code')->get(['id', 'code', 'name']),
        ];
    }
}

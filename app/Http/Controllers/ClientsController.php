<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\RecordActivity;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Support\CustomerFolderManager;
use App\Support\CustomerRecord\CustomerRecordRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClientsController extends Controller
{
    public function __construct(
        private readonly CustomerFolderManager $folderManager,
        private readonly CustomerRecordRegistry $recordRegistry,
    ) {}

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:name,danea_code,wo'],
            'dir' => ['nullable', 'in:asc,desc'],
        ]);
        $sort = $validated['sort'] ?? 'name';
        $direction = $validated['dir'] ?? 'asc';
        $search = trim((string) ($validated['q'] ?? ''));

        $customers = Customer::query()
            ->withCount([
                'sites',
                'workOrders as open_work_orders_count' => fn (Builder $query) => $query->whereIn('work_orders.status', ['scheduled', 'in_progress']),
            ])
            ->with([
                'sites' => fn ($query) => $query->orderBy('site_type')->orderBy('name'),
                'sites.assignments.servicePlan:id,name',
                ...((new SiteAssignment)->isRelation('ipAssignment') ? ['sites.assignments.ipAssignment.ipAddress:id,address'] : []),
            ])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(function (Builder $query) use ($like): void {
                    $query
                        ->where('name', 'like', $like)
                        ->orWhere('danea_code', 'like', $like)
                        ->orWhere('vat_number', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhereHas('sites', function (Builder $query) use ($like): void {
                            $query
                                ->where('name', 'like', $like)
                                ->orWhere('address', 'like', $like)
                                ->orWhere('city', 'like', $like)
                                ->orWhere('province', 'like', $like);
                        });
                });
            })
            ->when($sort === 'wo', fn (Builder $query) => $query->orderBy('open_work_orders_count', $direction))
            ->when($sort === 'danea_code', fn (Builder $query) => $query->orderBy('danea_code', $direction))
            ->orderBy('name', $sort === 'name' ? $direction : 'asc')
            ->paginate(10)
            ->withQueryString();

        return view('clients.index', [
            'customers' => $customers,
            'search' => $search,
            'sort' => $sort,
            'direction' => $direction,
        ]);
    }

    public function show(Request $request, Customer $customer): View
    {
        $customer->load([
            'sites' => fn ($query) => $query->orderBy('site_type')->orderBy('name'),
            'sites.assignments' => fn ($query) => $query->orderBy('service_type'),
            'sites.workOrders' => fn ($query) => $query->orderByDesc('scheduled_start'),
            'sites.workOrders.interventionReport',
            ...((new CustomerSite)->isRelation('ipAssignments') ? ['sites.ipAssignments.ipAddress'] : []),
            'sites.activeAssetAssignments.asset.profile',
            'systemAlerts' => fn ($query) => $query
                ->where('title', 'Minaccia rilevata (Safety Scanner)')
                ->latest('detected_at')
                ->limit(50)
                ->with('workOrder'),
        ]);

        return view('clients.show', [
            'customer' => $customer,
            'folderRoot' => $this->folderManager->rootFor($customer),
            'counters' => $this->recordRegistry->counters($customer, $request->user()),
            'recordConfig' => [
                'baseUrl' => route('clients.record.show', $customer),
                'canWrite' => $request->user()->can('clients.notes'),
                'userId' => $request->user()->id,
                'users' => User::query()->orderBy('name')->get(['id', 'name']),
                'activityTypes' => RecordActivity::TYPES,
                'icons' => config('icons'),
            ],
        ]);
    }

    public function create(): View
    {
        return view('clients.create');
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $data = $request->validated();

        // Checkbox non selezionate non vengono inviate dal browser: senza
        // questa normalizzazione un campo non si potrebbe mai lasciare
        // disattivato in fase di creazione.
        $data['presence_tracking_enabled'] = $request->boolean('presence_tracking_enabled');
        $data['security_scan_enabled'] = $request->boolean('security_scan_enabled');

        $customer = Customer::create($data);

        return redirect()
            ->route('clients.show', $customer)
            ->with('status', 'Cliente creato correttamente.');
    }

    public function edit(Customer $customer): View
    {
        return view('clients.edit', [
            'customer' => $customer,
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $data = $request->validated();

        // Stesso motivo di store(): una checkbox deselezionata non arriva
        // nella request, va normalizzata esplicitamente a false.
        $data['presence_tracking_enabled'] = $request->boolean('presence_tracking_enabled');
        $data['security_scan_enabled'] = $request->boolean('security_scan_enabled');

        $customer->update($data);

        return redirect()
            ->route('clients.show', $customer)
            ->with('status', 'Cliente aggiornato correttamente.');
    }
}

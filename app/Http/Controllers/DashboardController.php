<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\SystemAlert;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use App\Support\LocalDate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Due home page diverse, non una sola dashboard generica per tutti (vedi
 * sezione 9 della guida): root vede la vista d'insieme dell'azienda
 * (clienti, provisioning, ordini aperti in generale); chiunque altro vede
 * subito "cosa devi fare tu", non un riepilogo pensato per chi gestisce
 * tutto. La distinzione è root/non-root - oggi non esiste un concetto di
 * "PM" distinto da "Tecnico" nei permessi reali del progetto, solo il root
 * fisso e le "azioni" personalizzate.
 */
class DashboardController extends Controller
{
    public function index(): View
    {
        return Auth::user()?->isRoot()
            ? $this->overview()
            : $this->technicianHome();
    }

    private function overview(): View
    {
        return view('dashboard', [
            'activeCustomersCount' => Customer::query()->where('status', 'active')->count(),
            'provisioningSitesCount' => CustomerSite::query()->where('status', 'provisioning')->count(),
            'activeSitesCount' => CustomerSite::query()->where('status', 'active')->count(),
            'openWorkOrdersCount' => WorkOrder::query()->whereIn('status', ['scheduled', 'in_progress'])->count(),
            // Stessa definizione di "in ritardo" già usata sulla board (vedi
            // WorkOrdersController) - non una soglia diversa inventata qui.
            'overdueWorkOrdersCount' => WorkOrder::query()
                ->whereIn('status', ['scheduled', 'in_progress'])
                ->where('scheduled_end', '<', LocalDate::wallClock())
                ->count(),
            'recentProvisioningSites' => CustomerSite::query()
                ->where('status', 'provisioning')
                ->with('customer:id,name')
                ->latest('updated_at')
                ->take(5)
                ->get(),
            'openAlerts' => $this->openAlerts(),
            'recentActivity' => $this->recentActivity(),
        ]);
    }

    /**
     * Ultime azioni sugli ordini di lavoro, per la colonna "Storico delle attività".
     *
     * @return Collection<int, WorkOrderLog>
     */
    private function recentActivity(): Collection
    {
        return WorkOrderLog::query()
            ->with(['user:id,name', 'workOrder:id,title'])
            ->latest()
            ->limit(15)
            ->get();
    }

    private function technicianHome(): View
    {
        $user = Auth::user();
        $canSeeWorkOrders = $user->can('work_orders.view');

        $myWorkOrders = collect();
        $myWorkOrdersCount = 0;
        $myOverdueCount = 0;
        $otherOpenCount = 0;

        if ($canSeeWorkOrders) {
            // Ora un vero collegamento (technician_id), non più solo un
            // confronto testuale sul nome - vedi la migration
            // add_assignment_fields_to_work_orders_table. Resta il
            // fallback per nome SOLO per gli ordini più vecchi, creati
            // prima di questa funzionalità, che hanno ancora solo
            // "technician_name" come testo libero.
            $myOpenWorkOrders = WorkOrder::query()
                ->whereIn('status', ['scheduled', 'in_progress'])
                ->where(function ($query) use ($user) {
                    $query->where('technician_id', $user->id)
                        ->orWhere(function ($legacy) use ($user) {
                            $legacy->whereNull('technician_id')
                                ->whereRaw('LOWER(technician_name) = ?', [mb_strtolower($user->name)]);
                        });
                });

            $myWorkOrdersCount = (clone $myOpenWorkOrders)->count();
            $myOverdueCount = (clone $myOpenWorkOrders)
                ->where('scheduled_end', '<', LocalDate::wallClock())
                ->count();
            $myWorkOrders = $myOpenWorkOrders
                ->with(['site.customer', 'interventionReport'])
                ->orderBy('scheduled_start')
                ->limit(10)
                ->get();

            $otherOpenCount = WorkOrder::query()
                ->whereIn('status', ['scheduled', 'in_progress'])
                ->count() - $myWorkOrdersCount;
        }

        return view('dashboard-technician', [
            'canSeeWorkOrders' => $canSeeWorkOrders,
            'myWorkOrders' => $myWorkOrders,
            'myWorkOrdersCount' => $myWorkOrdersCount,
            'myOverdueCount' => $myOverdueCount,
            'otherOpenCount' => max($otherOpenCount, 0),
            'openAlerts' => $user->can('alerts.view') ? $this->openAlerts() : collect(),
        ]);
    }

    private function openAlerts(): Collection
    {
        return SystemAlert::query()
            ->where('status', 'open')
            ->whereIn('severity', ['warning', 'critical'])
            ->with(['customer:id,name'])
            ->latest('detected_at')
            ->take(20)
            ->get();
    }
}

<?php

namespace Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\SiteAssignment;
use App\Support\Plugins\PluginRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Billing\Models\Invoice;
use Modules\CrmPipeline\Models\CrmStage;
use Modules\CrmPipeline\Models\Lead;

/**
 * Dashboard di business letta a runtime dai dati esistenti - non introduce
 * nessuna tabella propria. Le sezioni "Fatturato" e "Pipeline" dipendono
 * rispettivamente dai plugin billing e crm-pipeline: se uno dei due non è
 * attivo la relativa sezione viene semplicemente
 * saltata, non deve rompere il resto della dashboard.
 */
class AnalyticsController extends Controller
{
    public function index(PluginRepository $plugins): View
    {
        return view('analytics::dashboard.index', [
            'mrrByPlan' => $this->mrrByPlan(),
            'churn' => $this->churnApprox(),
            'billing' => $plugins->isEnabled('panel/billing') ? $this->billingSummary() : null,
            'pipeline' => $plugins->isEnabled('panel/crm-pipeline') ? $this->pipelineSummary() : null,
        ]);
    }

    /**
     * Ricavo ricorrente mensile stimato per piano: somma del canone dei
     * piani sui site assignment attivi. È quello che oggi fatturiamo "a
     * regime", non quanto incassato - per quello c'è la sezione billing.
     *
     * @return Collection<int, array{plan: string, mrr: float, count: int}>
     */
    private function mrrByPlan(): Collection
    {
        return SiteAssignment::query()
            ->where('status', 'active')
            ->whereNotNull('service_plan_id')
            ->join('service_plans', 'service_plans.id', '=', 'site_assignments.service_plan_id')
            ->selectRaw('service_plans.name as plan, service_plans.monthly_price as price, count(*) as count')
            ->groupBy('service_plans.id', 'service_plans.name', 'service_plans.monthly_price')
            ->get()
            ->map(fn ($row) => [
                'plan' => $row->plan,
                'mrr' => (float) $row->price * (int) $row->count,
                'count' => (int) $row->count,
            ])
            ->sortByDesc('mrr')
            ->values();
    }

    /**
     * Approssimazione: non teniamo uno storico di "quando un cliente è
     * diventato sospeso/archiviato", quindi usiamo updated_at come proxy.
     * Non è un vero evento di churn tracciato - se in futuro serve un dato
     * preciso, va aggiunta una colonna/tabella di storico stato cliente.
     */
    private function churnApprox(): array
    {
        $total = Customer::query()->count();
        $churnedLast90Days = Customer::query()
            ->whereIn('status', ['suspended', 'archived'])
            ->where('updated_at', '>=', now()->subDays(90))
            ->count();

        return [
            'total_customers' => $total,
            'churned_last_90_days' => $churnedLast90Days,
            'rate' => $total > 0 ? round($churnedLast90Days / $total * 100, 1) : 0.0,
        ];
    }

    private function billingSummary(): array
    {
        $months = collect(range(5, 0))->map(function (int $offset) {
            // Dal primo del mese: togliendo mesi al 31 se ne saltano alcuni.
            $month = now()->startOfMonth()->subMonths($offset);

            return [
                'label' => $month->translatedFormat('M Y'),
                'invoiced' => (float) Invoice::query()
                    ->whereYear('issued_at', $month->year)
                    ->whereMonth('issued_at', $month->month)
                    ->where('status', '!=', 'cancelled')
                    ->sum('amount'),
                'collected' => (float) DB::table('invoice_payments')
                    ->whereYear('paid_at', $month->year)
                    ->whereMonth('paid_at', $month->month)
                    ->sum('amount'),
            ];
        });

        // Da incassare è il residuo delle fatture: al netto di incassi e storni.
        $open = Invoice::query()
            ->where('document_type', Invoice::TYPE_INVOICE)
            ->where('status', 'unpaid')
            ->with(['payments', 'creditNotes'])
            ->get();
        $residual = fn (Invoice $invoice): float => (float) $invoice->outstanding();

        return [
            'months' => $months,
            'total_unpaid' => $open->sum($residual),
            'total_overdue' => $open->filter(fn (Invoice $invoice): bool => $invoice->isOverdue())->sum($residual),
        ];
    }

    private function pipelineSummary(): array
    {
        $byStage = Lead::query()
            ->selectRaw('stage, count(*) as total, sum(estimated_value) as value')
            ->groupBy('stage')
            ->get()
            ->keyBy('stage');

        $closed = Lead::query()->whereIn('stage', ['won', 'lost'])->count();
        $won = Lead::query()->where('stage', 'won')->count();

        return [
            'stages' => CrmStage::query()->ordered()->pluck('name', 'key'),
            'by_stage' => $byStage,
            'open_value' => (float) Lead::query()->whereNotIn('stage', ['won', 'lost'])->sum('estimated_value'),
            'conversion_rate' => $closed > 0 ? round($won / $closed * 100, 1) : 0.0,
            'won' => $won,
            'closed' => $closed,
        ];
    }
}

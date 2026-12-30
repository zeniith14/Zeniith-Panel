<?php

namespace Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\LocalDate;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\InvoicePayment;

/**
 * Scadenziario e registro incassi: scadenze in arrivo, aging ritardi e ultimi pagamenti.
 */
class ScheduleController extends Controller
{
    public function index(Request $request): View
    {
        $today = LocalDate::today();
        $filter = (string) $request->query('bucket', '');

        $openInvoices = Invoice::query()
            ->where('document_type', Invoice::TYPE_INVOICE)
            ->where('status', 'unpaid')
            ->with(['customer:id,name,email', 'payments', 'creditNotes', 'installments'])
            ->orderBy('due_date')
            ->get();

        $entries = collect();
        foreach ($openInvoices as $invoice) {
            foreach ($invoice->installmentSchedule() as $item) {
                if (bccomp($item['remaining'], '0', 2) <= 0) {
                    continue;
                }

                $due = $item['due_date'];
                $daysLate = $due !== null && $due->isBefore($today) ? (int) $due->diffInDays($today) : 0;
                $bucket = match (true) {
                    $due === null => 'upcoming',
                    $daysLate > 60 => 'over_60',
                    $daysLate > 30 => 'over_30',
                    $daysLate > 0 => 'over_1',
                    $due->lte($today->copy()->addDays(30)) => 'due_30',
                    default => 'upcoming',
                };

                $entries->push([
                    'invoice' => $invoice,
                    'position' => $item['position'],
                    'due_date' => $due,
                    'amount' => (float) $item['amount'],
                    'remaining' => (float) $item['remaining'],
                    'days_late' => $daysLate,
                    'bucket' => $bucket,
                    'note' => $item['note'],
                ]);
            }
        }

        $entries = $entries->sortBy(fn (array $row): string => $row['due_date']?->format('Y-m-d') ?? '9999-12-31')->values();

        $buckets = [
            'over_60' => $entries->where('bucket', 'over_60')->sum('remaining'),
            'over_30' => $entries->where('bucket', 'over_30')->sum('remaining'),
            'over_1' => $entries->where('bucket', 'over_1')->sum('remaining'),
            'due_30' => $entries->where('bucket', 'due_30')->sum('remaining'),
            'upcoming' => $entries->where('bucket', 'upcoming')->sum('remaining'),
        ];

        $filtered = $filter !== '' && array_key_exists($filter, $buckets)
            ? $entries->where('bucket', $filter)->values()
            : $entries;

        $recentPayments = InvoicePayment::query()
            ->with(['invoice.customer:id,name', 'creator:id,name'])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return view('billing::schedule.index', [
            'entries' => $filtered,
            'buckets' => $buckets,
            'currentBucket' => $filter,
            'recentPayments' => $recentPayments,
            'totalOpen' => $entries->sum('remaining'),
        ]);
    }
}

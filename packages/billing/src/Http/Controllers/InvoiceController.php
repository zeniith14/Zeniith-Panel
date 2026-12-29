<?php

namespace Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\LocalDate;
use App\Support\Sales\LineBuilder;
use App\Support\Sequences\SequenceGenerator;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;
use Modules\Billing\Http\Requests\StoreInvoiceRequest;
use Modules\Billing\Http\Requests\StorePaymentRequest;
use Modules\Billing\Models\Invoice;

/**
 * Scadenziario interno: le fatture registrate qui non vengono inviate allo
 * SDI, servono a sapere chi deve pagare cosa e quando. Una fattura nasce come
 * bozza e riceve il numero, definitivo, quando viene emessa.
 */
class InvoiceController extends Controller
{
    public function index(Request $request, SequenceRegistry $registry, SequenceGenerator $sequences): View
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:draft,unpaid,paid,overdue,cancelled'],
            'customer_id' => ['nullable', 'exists:customers,id'],
        ]);

        $status = $validated['status'] ?? '';
        $customerId = $validated['customer_id'] ?? null;

        $invoices = Invoice::query()
            ->with(['customer', 'payments', 'taxSummaries'])
            ->withExists('payments')
            ->when($customerId, fn ($query) => $query->where('customer_id', $customerId))
            ->when($status === 'overdue', fn ($query) => $query->where('status', 'unpaid')->whereDate('due_date', '<', LocalDate::today()))
            ->when($status && $status !== 'overdue', fn ($query) => $query->where('status', $status))
            ->orderByRaw("case status when 'draft' then 0 when 'unpaid' then 1 else 2 end")
            ->orderBy('due_date')
            ->paginate(20)
            ->withQueryString();

        $openInvoices = Invoice::query()->where('status', 'unpaid')->withSum('payments', 'amount')->get();
        $residual = fn (Invoice $invoice): float => (float) $invoice->amount - (float) $invoice->payments_sum_amount;

        return view('billing::invoices.index', [
            'invoices' => $invoices,
            'currentStatus' => $status,
            'currentCustomerId' => $customerId,
            'customer' => $customerId ? Customer::find($customerId) : null,
            'totalUnpaid' => $openInvoices->sum($residual),
            'totalOverdue' => $openInvoices->filter(fn (Invoice $invoice) => $invoice->isOverdue())->sum($residual),
            'nextNumber' => $sequences->preview('invoice'),
            'isFirstIssue' => $sequences->settings($registry->get('invoice'))->last_code === null,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreInvoiceRequest $request, LineBuilder $lines): RedirectResponse
    {
        $data = $request->validated();

        try {
            $totals = $lines->build($data['lines'], Customer::query()->findOrFail($data['customer_id']));
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['lines' => $exception->getMessage()])->withInput();
        }

        if (bccomp($totals->gross, '0', 2) <= 0) {
            return back()->withErrors(['lines' => 'Il totale della fattura deve essere maggiore di zero.'])->withInput();
        }

        DB::transaction(function () use ($data, $totals, $request): void {
            $invoice = Invoice::query()->create([
                'customer_id' => $data['customer_id'],
                'description' => $data['description'],
                'due_date' => $data['due_date'] ?? null,
                'amount' => $totals->gross,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);
            $invoice->saveTotals($totals);
        });

        return redirect()->route('billing.invoices.index')->with('status', 'Bozza salvata. Il numero viene assegnato quando la emetti.');
    }

    public function issue(Invoice $invoice): RedirectResponse
    {
        try {
            $invoice->issue();
        } catch (LogicException $exception) {
            abort(403, $exception->getMessage());
        }

        return redirect()->route('billing.invoices.index')->with('status', "Fattura {$invoice->number} emessa.");
    }

    public function addPayment(StorePaymentRequest $request, Invoice $invoice): RedirectResponse
    {
        abort_if($invoice->status === 'draft', 403, 'Emetti la fattura prima di registrare un pagamento.');
        abort_if($invoice->status === 'cancelled', 403, 'Questa fattura è stata annullata.');

        $data = $request->validated();
        $data['created_by'] = $request->user()->id;

        $invoice->payments()->create($data);

        // Se il totale pagato copre l'importo, la fattura passa a "paid".
        // Un pagamento parziale invece lascia lo stato a "unpaid": rimane
        // nello scadenziario con il saldo residuo (balance()).
        if (bccomp($invoice->paidTotal(), (string) $invoice->amount, 2) >= 0) {
            $invoice->update(['status' => 'paid', 'paid_at' => now()]);
        }

        return redirect()->route('billing.invoices.index')->with('status', 'Pagamento registrato.');
    }

    public function cancel(Invoice $invoice): RedirectResponse
    {
        abort_if($invoice->status === 'draft', 403, 'Una bozza non si annulla: si può eliminare.');
        abort_if($invoice->payments()->exists(), 403, 'Non puoi annullare una fattura con pagamenti già registrati.');

        $invoice->update(['status' => 'cancelled']);

        return redirect()->route('billing.invoices.index')->with('status', 'Fattura annullata.');
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        abort_if($invoice->payments()->exists(), 403, 'Non puoi eliminare una fattura con pagamenti già registrati.');
        abort_unless($invoice->isDeletable(), 403, 'Una fattura emessa non si può eliminare: annullala.');

        $invoice->delete();

        return redirect()->route('billing.invoices.index')->with('status', 'Fattura eliminata.');
    }
}

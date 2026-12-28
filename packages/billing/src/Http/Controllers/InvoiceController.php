<?php

namespace Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Billing\Http\Requests\StoreInvoiceRequest;
use Modules\Billing\Http\Requests\StorePaymentRequest;
use Modules\Billing\Models\Invoice;

/**
 * Scadenziario interno: fatture/pagamenti tracciati qui NON sono fatture
 * fiscali (niente SDI/e-fattura) - servono solo a sapere chi deve pagare
 * cosa e quando. Danea resta il sistema contabile di riferimento.
 */
class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:unpaid,paid,overdue,cancelled'],
            'customer_id' => ['nullable', 'exists:customers,id'],
        ]);

        $status = $validated['status'] ?? '';
        $customerId = $validated['customer_id'] ?? null;

        $invoices = Invoice::query()
            ->with(['customer', 'payments'])
            ->when($customerId, fn ($query) => $query->where('customer_id', $customerId))
            ->when($status === 'overdue', fn ($query) => $query->where('status', 'unpaid')->whereDate('due_date', '<', now()))
            ->when($status && $status !== 'overdue', fn ($query) => $query->where('status', $status))
            ->orderByRaw("status = 'unpaid' desc")
            ->orderBy('due_date')
            ->paginate(20)
            ->withQueryString();

        $openInvoices = Invoice::query()->where('status', 'unpaid')->get();

        return view('billing::invoices.index', [
            'invoices' => $invoices,
            'currentStatus' => $status,
            'currentCustomerId' => $customerId,
            'customer' => $customerId ? Customer::find($customerId) : null,
            'totalUnpaid' => $openInvoices->sum('amount'),
            'totalOverdue' => $openInvoices->filter(fn (Invoice $invoice) => $invoice->isOverdue())->sum('amount'),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreInvoiceRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['created_by'] = $request->user()->id;

        Invoice::query()->create($data);

        return redirect()->route('billing.invoices.index')->with('status', 'Fattura creata.');
    }

    public function addPayment(StorePaymentRequest $request, Invoice $invoice): RedirectResponse
    {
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
        abort_if($invoice->payments()->exists(), 403, 'Non puoi annullare una fattura con pagamenti già registrati.');

        $invoice->update(['status' => 'cancelled']);

        return redirect()->route('billing.invoices.index')->with('status', 'Fattura annullata.');
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        abort_if($invoice->payments()->exists(), 403, 'Non puoi eliminare una fattura con pagamenti già registrati.');

        $invoice->delete();

        return redirect()->route('billing.invoices.index')->with('status', 'Fattura eliminata.');
    }
}

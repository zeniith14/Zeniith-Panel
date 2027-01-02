<?php

namespace Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Support\Decimal;
use App\Support\LocalDate;
use App\Support\MailSetup;
use App\Support\Sales\LineBuilder;
use App\Support\Sales\LineCalculator;
use App\Support\Sequences\SequenceGenerator;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;
use Modules\Billing\Http\Requests\StoreCreditNoteRequest;
use Modules\Billing\Http\Requests\StoreInvoiceRequest;
use Modules\Billing\Http\Requests\StorePaymentRequest;
use Modules\Billing\Mail\InvoiceMail;
use Modules\Billing\Mail\InvoiceReminderMail;
use Modules\Billing\Models\BillingSetting;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\InvoicePayment;
use Modules\Billing\Support\FatturaPaXmlBuilder;
use Modules\Billing\Support\InvoicePdfGenerator;

/**
 * Gestione fatture e note di credito: bozze modificabili, emissione con numero
 * fiscale bloccato, PDF, invio email, solleciti, incassi/scadenze e XML FatturaPA.
 */
class InvoiceController extends Controller
{
    public function index(Request $request, SequenceRegistry $registry, SequenceGenerator $sequences): View
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:draft,unpaid,paid,overdue,cancelled'],
            'type' => ['nullable', 'string', 'in:invoice,credit_note'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $status = $validated['status'] ?? '';
        $type = $validated['type'] ?? '';
        $customerId = $validated['customer_id'] ?? null;
        $search = trim((string) ($validated['q'] ?? ''));

        $invoices = Invoice::query()
            ->with(['customer', 'payments', 'taxSummaries', 'creditForInvoice:id,number', 'creditNotes:id,credit_for_invoice_id,number,amount,issued_at,status'])
            ->withExists('payments')
            ->when($customerId, fn ($query) => $query->where('customer_id', $customerId))
            ->when($type, fn ($query) => $query->where('document_type', $type))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('number', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', $like));
                });
            })
            ->when($status === 'overdue', fn ($query) => $query
                ->where('document_type', Invoice::TYPE_INVOICE)
                ->where('status', 'unpaid')
                ->whereDate('due_date', '<', LocalDate::today()))
            ->when($status && $status !== 'overdue', fn ($query) => $query->where('status', $status))
            ->orderByRaw("case status when 'draft' then 0 when 'unpaid' then 1 else 2 end")
            ->orderBy('due_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $openInvoices = Invoice::query()
            ->where('document_type', Invoice::TYPE_INVOICE)
            ->where('status', 'unpaid')
            ->with(['payments', 'creditNotes'])
            ->get();
        $residual = fn (Invoice $invoice): float => max(0.0, (float) $invoice->balance());

        $totalCredited = Invoice::query()
            ->where('document_type', Invoice::TYPE_CREDIT_NOTE)
            ->whereNotNull('issued_at')
            ->where('status', '!=', 'cancelled')
            ->sum('amount');

        $totalDrafts = Invoice::query()->where('status', 'draft')->count();

        return view('billing::invoices.index', [
            'invoices' => $invoices,
            'currentStatus' => $status,
            'currentType' => $type,
            'currentCustomerId' => $customerId,
            'search' => $search,
            'customer' => $customerId ? Customer::find($customerId) : null,
            'totalUnpaid' => $openInvoices->sum($residual),
            'totalOverdue' => $openInvoices->filter(fn (Invoice $invoice) => $invoice->isOverdue())->sum($residual),
            'totalCredited' => abs((float) $totalCredited),
            'totalDrafts' => $totalDrafts,
            'nextNumber' => $sequences->preview('invoice'),
            'nextCreditNoteNumber' => $sequences->preview('credit_note'),
            'isFirstIssue' => $sequences->settings($registry->get('invoice'))->last_code === null,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            'settings' => BillingSetting::current(),
            'paymentMethods' => BillingSetting::PAYMENT_METHODS,
        ]);
    }

    public function show(Invoice $invoice, SequenceRegistry $registry, SequenceGenerator $sequences): View
    {
        $invoice->load([
            'customer',
            'creator:id,name',
            'lines',
            'taxSummaries',
            'payments.creator:id,name',
            'installments',
            'creditForInvoice',
            'creditNotes',
        ]);

        $linkedDocuments = Document::query()
            ->whereIn('id', DocumentLink::query()
                ->where('linkable_type', 'invoice')
                ->where('linkable_id', $invoice->id)
                ->select('document_id'))
            ->get(['id', 'title', 'number', 'type']);

        $snapshot = is_array($invoice->billing_snapshot) && $invoice->billing_snapshot !== []
            ? $invoice->billing_snapshot
            : Invoice::buildSnapshot($invoice->customer);

        return view('billing::invoices.show', [
            'invoice' => $invoice,
            'snapshot' => $snapshot,
            'settings' => BillingSetting::current(),
            'schedule' => $invoice->installmentSchedule(),
            'linkedDocuments' => $linkedDocuments,
            'nextNumber' => $sequences->preview($invoice->isCreditNote() ? 'credit_note' : 'invoice'),
            'isFirstIssue' => $sequences->settings($registry->get($invoice->isCreditNote() ? 'credit_note' : 'invoice'))->last_code === null,
            'sdiStatuses' => Invoice::SDI_STATUSES,
            'paymentMethods' => BillingSetting::PAYMENT_METHODS,
        ]);
    }

    public function edit(Invoice $invoice): View
    {
        abort_if($invoice->status !== 'draft', 403, 'Solo le bozze si possono modificare.');
        $invoice->load(['lines', 'installments', 'customer']);

        return view('billing::invoices.edit', [
            'invoice' => $invoice,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            'paymentMethods' => BillingSetting::PAYMENT_METHODS,
            'initialLines' => $invoice->lines->map(fn ($line): array => [
                'catalog_item_id' => $line->catalog_item_id,
                'description' => $line->description,
                'unit' => $line->unit,
                'quantity' => Decimal::plain($line->quantity),
                // La nota di credito si compila coi segni della fattura: si salva a segni invertiti.
                'unit_price' => $invoice->isCreditNote()
                    ? Decimal::plain(bcsub('0', (string) $line->unit_price, 8), 2)
                    : Decimal::plain($line->unit_price, 2),
                'discount_percent' => Decimal::plain($line->discount_percent),
                'tax_rate_id' => $line->tax_rate_id,
            ])->all(),
        ]);
    }

    public function store(StoreInvoiceRequest $request, LineBuilder $lines): RedirectResponse
    {
        $data = $request->validated();
        $isCreditNote = ($data['document_type'] ?? Invoice::TYPE_INVOICE) === Invoice::TYPE_CREDIT_NOTE;
        $lineInput = $isCreditNote ? $this->negateLinePrices($data['lines']) : $data['lines'];

        try {
            $totals = $lines->build($lineInput, Customer::query()->findOrFail($data['customer_id']));
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['lines' => $exception->getMessage()])->withInput();
        }

        if ($isCreditNote) {
            if (bccomp($totals->gross, '0', 2) >= 0) {
                return back()->withErrors(['lines' => 'Il totale della nota di credito deve essere negativo.'])->withInput();
            }
            if (bccomp(bcsub('0', $totals->gross, 2), LineCalculator::MAX_TOTAL, 2) > 0) {
                return back()->withErrors(['lines' => 'Il totale della nota di credito è troppo grande.'])->withInput();
            }
        } elseif (bccomp($totals->gross, '0', 2) <= 0) {
            return back()->withErrors(['lines' => 'Il totale della fattura deve essere maggiore di zero.'])->withInput();
        }

        $settings = BillingSetting::current();
        $installments = $data['installments'] ?? [];
        $dueDate = $data['due_date']
            ?? ($installments !== [] ? collect($installments)->max('due_date') : null);

        DB::transaction(function () use ($data, $totals, $request, $isCreditNote, $settings, $dueDate, $installments): void {
            $invoice = Invoice::query()->create([
                'customer_id' => $data['customer_id'],
                'document_type' => $isCreditNote ? Invoice::TYPE_CREDIT_NOTE : Invoice::TYPE_INVOICE,
                'description' => $data['description'],
                'notes' => $data['notes'] ?? null,
                'due_date' => $dueDate,
                'payment_method_code' => $data['payment_method_code'] ?? $settings->default_payment_method ?? 'MP05',
                'amount' => $totals->gross,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);
            $invoice->saveTotals($totals);

            if (! $isCreditNote && $installments !== []) {
                $this->syncInstallments($invoice, $installments);
            }
        });

        return redirect()->route('billing.invoices.index')->with('status', 'Bozza salvata. Il numero viene assegnato quando la emetti.');
    }

    public function update(StoreInvoiceRequest $request, Invoice $invoice, LineBuilder $lines): RedirectResponse
    {
        abort_if($invoice->status !== 'draft', 403, 'Solo le bozze si possono modificare.');

        $data = $request->validated();
        $isCreditNote = $invoice->isCreditNote();
        $lineInput = $isCreditNote ? $this->negateLinePrices($data['lines']) : $data['lines'];

        try {
            $totals = $lines->build($lineInput, Customer::query()->findOrFail($data['customer_id']));
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['lines' => $exception->getMessage()])->withInput();
        }

        if ($isCreditNote && bccomp($totals->gross, '0', 2) >= 0) {
            return back()->withErrors(['lines' => 'Il totale della nota di credito deve essere negativo.'])->withInput();
        }
        if (! $isCreditNote && bccomp($totals->gross, '0', 2) <= 0) {
            return back()->withErrors(['lines' => 'Il totale della fattura deve essere maggiore di zero.'])->withInput();
        }

        $installments = $data['installments'] ?? [];
        $dueDate = $data['due_date']
            ?? ($installments !== [] ? collect($installments)->max('due_date') : null);

        DB::transaction(function () use ($invoice, $data, $totals, $dueDate, $installments, $isCreditNote): void {
            $invoice->update([
                'customer_id' => $data['customer_id'],
                'description' => $data['description'],
                'notes' => $data['notes'] ?? null,
                'due_date' => $dueDate,
                'payment_method_code' => $data['payment_method_code'] ?? $invoice->payment_method_code,
                'amount' => $totals->gross,
            ]);
            $invoice->saveTotals($totals);

            if (! $isCreditNote) {
                $this->syncInstallments($invoice, $installments);
            }
        });

        return redirect()->route('billing.invoices.show', $invoice)->with('status', 'Bozza aggiornata.');
    }

    public function issue(Invoice $invoice): RedirectResponse
    {
        $missing = BillingSetting::current()->missingForIssue();

        if ($missing !== []) {
            return back()->withErrors(['issue' => $this->missingCompanyMessage($missing)]);
        }

        try {
            $invoice->issue();
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['issue' => $exception->getMessage()]);
        } catch (LogicException $exception) {
            abort(403, $exception->getMessage());
        }

        $label = $invoice->isCreditNote() ? "Nota di credito {$invoice->number} emessa." : "Fattura {$invoice->number} emessa.";

        return redirect()->route('billing.invoices.index')->with('status', $label);
    }

    public function createCreditNote(Invoice $invoice): View
    {
        abort_if($invoice->isCreditNote(), 403, 'Non puoi creare una nota di credito da un\'altra nota di credito.');
        abort_if($invoice->status === 'draft' || $invoice->status === 'cancelled', 403, 'Puoi stornare solo una fattura emessa e attiva.');
        $invoice->load(['customer', 'lines']);

        $initialLines = $invoice->lines->isNotEmpty()
            ? $invoice->lines->map(fn ($line): array => [
                'catalog_item_id' => $line->catalog_item_id,
                'description' => $line->description,
                'unit' => $line->unit,
                'quantity' => Decimal::plain($line->quantity),
                'unit_price' => Decimal::plain($line->unit_price, 2),
                'discount_percent' => Decimal::plain($line->discount_percent),
                'tax_rate_id' => $line->tax_rate_id,
            ])->all()
            : [[
                'description' => "Storno {$invoice->description}",
                'quantity' => '1',
                'unit_price' => (string) $invoice->amount,
                'discount_percent' => '0',
            ]];

        return view('billing::invoices.credit-note', [
            'original' => $invoice,
            'initialLines' => $initialLines,
            'paymentMethods' => BillingSetting::PAYMENT_METHODS,
        ]);
    }

    public function storeCreditNote(StoreCreditNoteRequest $request, Invoice $invoice, LineBuilder $lines): RedirectResponse
    {
        abort_if($invoice->isCreditNote(), 403, 'Non puoi creare una nota di credito da un\'altra nota di credito.');
        abort_if($invoice->status === 'draft' || $invoice->status === 'cancelled', 403, 'Puoi stornare solo una fattura emessa e attiva.');

        $data = $request->validated();
        $negated = $this->negateLinePrices($data['lines']);

        try {
            $totals = $lines->build($negated, $invoice->customer);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['lines' => $exception->getMessage()])->withInput();
        }

        if (bccomp($totals->gross, '0', 2) >= 0) {
            return back()->withErrors(['lines' => 'L\'importo della nota di credito deve essere diverso da zero.'])->withInput();
        }

        try {
            $invoice->assertCreditFits($totals->gross);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['lines' => $exception->getMessage()])->withInput();
        }

        $missing = $request->boolean('issue_now') ? BillingSetting::current()->missingForIssue() : [];

        if ($missing !== []) {
            return back()->withErrors(['issue' => $this->missingCompanyMessage($missing)])->withInput();
        }

        $creditNote = DB::transaction(function () use ($invoice, $data, $totals, $request): Invoice {
            $cn = Invoice::query()->create([
                'customer_id' => $invoice->customer_id,
                'document_type' => Invoice::TYPE_CREDIT_NOTE,
                'credit_for_invoice_id' => $invoice->id,
                'description' => $data['description'],
                'notes' => $data['notes'] ?? null,
                'payment_method_code' => $data['payment_method_code'] ?? $invoice->payment_method_code ?? 'MP05',
                'amount' => $totals->gross,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);
            $cn->saveTotals($totals);

            if ($request->boolean('issue_now')) {
                $cn->issue();
            }

            return $cn;
        });

        $message = $creditNote->issued_at !== null
            ? "Nota di credito {$creditNote->number} emessa."
            : 'Bozza di nota di credito creata.';

        return redirect()->route('billing.invoices.show', $creditNote)->with('status', $message);
    }

    public function addPayment(StorePaymentRequest $request, Invoice $invoice): RedirectResponse
    {
        abort_if($invoice->status === 'draft', 403, 'Emetti la fattura prima di registrare un pagamento.');
        abort_if($invoice->status === 'cancelled', 403, 'Questa fattura è stata annullata.');

        $data = $request->validated();
        $data['created_by'] = $request->user()->id;

        DB::transaction(function () use ($invoice, $data): void {
            // Bloccata: due incassi insieme non devono superare il residuo.
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $owed = $locked->outstanding();

            if (bccomp((string) $data['amount'], $owed, 2) > 0) {
                throw ValidationException::withMessages(['amount' => 'L’importo supera il residuo di '.number_format((float) $owed, 2, ',', '.').' €.']);
            }

            // Per una nota di credito il rimborso si salva col segno negativo, come l'importo.
            if ($locked->isCreditNote()) {
                $data['amount'] = bcsub('0', (string) $data['amount'], 2);
            }

            $locked->payments()->create($data);
            $locked->refreshPaymentStatus();
        });

        $message = $invoice->isCreditNote() ? 'Rimborso registrato.' : 'Pagamento registrato.';

        return back()->with('status', $message);
    }

    public function destroyPayment(Invoice $invoice, InvoicePayment $payment): RedirectResponse
    {
        abort_unless($payment->invoice_id === $invoice->id, 404);
        abort_if($invoice->status === 'cancelled', 403, 'Fattura annullata.');

        $payment->delete();
        $invoice->refreshPaymentStatus();

        return back()->with('status', 'Movimento di incasso eliminato.');
    }

    public function cancel(Invoice $invoice): RedirectResponse
    {
        abort_if($invoice->status === 'draft', 403, 'Una bozza non si annulla: si può eliminare.');
        abort_if($invoice->payments()->exists(), 403, 'Non puoi annullare una fattura con pagamenti già registrati.');

        $invoice->update(['status' => 'cancelled']);

        if ($invoice->isCreditNote() && $invoice->creditForInvoice !== null) {
            $invoice->creditForInvoice->refreshPaymentStatus();
        }

        return redirect()->route('billing.invoices.index')->with('status', 'Fattura annullata.');
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        abort_if($invoice->payments()->exists(), 403, 'Non puoi eliminare una fattura con pagamenti già registrati.');
        abort_unless($invoice->isDeletable(), 403, 'Una fattura emessa non si può eliminare: annullala.');

        $invoice->delete();

        return redirect()->route('billing.invoices.index')->with('status', 'Fattura eliminata.');
    }

    public function pdf(Invoice $invoice, InvoicePdfGenerator $pdfs): Response
    {
        return response($pdfs->output($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdfs->filename($invoice).'"',
        ]);
    }

    public function xml(Invoice $invoice, FatturaPaXmlBuilder $builder): Response|RedirectResponse
    {
        try {
            $result = $builder->build($invoice);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['xml' => $exception->getMessage()]);
        }

        $updates = [
            'sdi_transmission_id' => $result['transmission_id'],
            'sdi_generated_at' => now(),
        ];

        if ($invoice->sdi_status === 'not_sent') {
            $updates['sdi_status'] = 'generated';
        }

        $invoice->update($updates);

        return response($result['xml'], 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$result['filename'].'"',
        ]);
    }

    public function updateSdiStatus(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_if($invoice->issued_at === null, 403, 'Emetti prima il documento.');

        $data = $request->validate([
            'sdi_status' => ['required', Rule::in(array_keys(Invoice::SDI_STATUSES))],
        ]);

        $invoice->update(['sdi_status' => $data['sdi_status']]);

        return back()->with('status', 'Stato SDI aggiornato: '.Invoice::SDI_STATUSES[$data['sdi_status']].'.');
    }

    public function sendEmail(
        Request $request,
        Invoice $invoice,
        InvoicePdfGenerator $pdfs,
        FatturaPaXmlBuilder $xmlBuilder,
    ): RedirectResponse {
        abort_if($invoice->issued_at === null, 403, 'Emetti il documento prima di inviarlo per email.');

        if (! MailSetup::ready()) {
            return back()->withErrors(['email' => MailSetup::NOT_READY]);
        }

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:2000'],
            'attach_xml' => ['nullable', 'boolean'],
        ]);

        $xmlContent = null;
        $xmlFilename = null;

        if ($request->boolean('attach_xml')) {
            try {
                $built = $xmlBuilder->build($invoice);
                $xmlContent = $built['xml'];
                $xmlFilename = $built['filename'];
            } catch (InvalidArgumentException $exception) {
                return back()->withErrors(['email' => $exception->getMessage()])->withInput();
            }
        }

        Mail::to($data['email'])->send(new InvoiceMail(
            invoice: $invoice,
            settings: BillingSetting::current(),
            pdfBinary: $pdfs->output($invoice),
            pdfFilename: $pdfs->filename($invoice),
            customMessage: $data['message'] ?? null,
            xmlContent: $xmlContent,
            xmlFilename: $xmlFilename,
        ));

        $invoice->update([
            'sent_at' => now(),
            'sent_to' => $data['email'],
        ]);

        return back()->with('status', "{$invoice->documentLabel()} {$invoice->number} inviata a {$data['email']}.");
    }

    public function sendReminder(Request $request, Invoice $invoice, InvoicePdfGenerator $pdfs): RedirectResponse
    {
        abort_if($invoice->isCreditNote(), 403, 'Non puoi inviare un sollecito per una nota di credito.');
        abort_if($invoice->status !== 'unpaid', 403, 'Puoi sollecitare solo una fattura aperta.');

        if (! MailSetup::ready()) {
            return back()->withErrors(['email' => MailSetup::NOT_READY]);
        }

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        Mail::to($data['email'])->send(new InvoiceReminderMail(
            invoice: $invoice,
            settings: BillingSetting::current(),
            pdfBinary: $pdfs->output($invoice),
            pdfFilename: $pdfs->filename($invoice),
            customMessage: $data['message'] ?? null,
        ));

        $invoice->update([
            'reminder_sent_at' => now(),
            'reminder_count' => $invoice->reminder_count + 1,
        ]);

        return back()->with('status', "Sollecito inviato a {$data['email']}.");
    }

    /** @param list<string> $missing */
    private function missingCompanyMessage(array $missing): string
    {
        return 'Prima di emettere completa le Impostazioni fiscali (mancano: '.implode(', ', $missing).').';
    }

    /**
     * La nota di credito si salva a segni invertiti rispetto a come si compila:
     * così una riga negativa della fattura (sconto, storno di un acconto) resta
     * in senso opposto alle altre. Chi scrive tutti i prezzi già negativi li
     * trova invariati.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function negateLinePrices(array $lines): array
    {
        $hasPositive = collect($lines)->contains(
            fn (array $line): bool => filled($line['unit_price'] ?? null) && bccomp(trim((string) $line['unit_price']), '0', 8) > 0,
        );

        if (! $hasPositive) {
            return $lines;
        }

        return array_map(function (array $line): array {
            if (filled($line['unit_price'] ?? null)) {
                $line['unit_price'] = bcsub('0', trim((string) $line['unit_price']), 8);
            }

            return $line;
        }, $lines);
    }

    /** @param list<array{due_date: string, amount: string|float, note?: string|null}> $installments */
    private function syncInstallments(Invoice $invoice, array $installments): void
    {
        $invoice->installments()->delete();

        foreach (array_values($installments) as $index => $row) {
            $invoice->installments()->create([
                'position' => $index + 1,
                'due_date' => $row['due_date'],
                'amount' => $row['amount'],
                'note' => $row['note'] ?? null,
            ]);
        }
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\EmailDocumentVersionRequest;
use App\Http\Requests\GenerateContractRequest;
use App\Http\Requests\VoidDocumentVersionRequest;
use App\Mail\DocumentVersionMail;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\DocumentVersion;
use App\Models\SiteAssignment;
use App\Models\WorkOrder;
use App\Services\Documents\ContractGeneratorService;
use App\Services\Documents\MissingPlaceholderDataException;
use App\Support\DocumentFolderArchiver;
use App\Support\Documents\ContractGenerationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractController extends Controller
{
    public function index(Customer $customer, CustomerSite $site, SiteAssignment $assignment): View
    {
        $this->assertSiteBelongsToCustomer($customer, $site);

        return view('contracts.index', [
            'customer' => $customer,
            'site' => $site,
            'assignment' => $assignment,
            'documents' => Document::query()->where('site_assignment_id', $assignment->id)->where('type', 'contract')
                ->with(['template', 'versions.generatedBy', 'versions.workOrder', 'versions.folderItem', 'sourceDocument'])->get(),
            'templates' => DocumentTemplate::query()->where('is_active', true)->orderBy('name')->get(),
            'workOrders' => WorkOrder::query()->where('customer_site_id', $site->id)->latest()->limit(50)->get(),
            'sourceQuotes' => Document::query()->where('customer_id', $customer->id)->where('type', 'quote')->latest()->limit(50)->get(),
        ]);
    }

    public function store(GenerateContractRequest $request, Customer $customer, CustomerSite $site, SiteAssignment $assignment, ContractGeneratorService $generator): RedirectResponse
    {
        $this->assertSiteBelongsToCustomer($customer, $site);

        return $this->generate(
            $generator,
            new ContractGenerationRequest(
                DocumentTemplate::query()->findOrFail($request->integer('document_template_id')),
                $assignment,
                $request->user(),
                $request->filled('work_order_id') ? WorkOrder::query()->findOrFail($request->integer('work_order_id')) : null,
                $request->filled('source_document_id') ? Document::query()->findOrFail($request->integer('source_document_id')) : null,
                $request->validated('lines', []),
            ),
            $customer, $site, $assignment,
        );
    }

    public function regenerate(GenerateContractRequest $request, Document $document, ContractGeneratorService $generator): RedirectResponse
    {
        abort_if($document->type !== 'contract' || $document->document_template_id === null || $document->site_assignment_id === null, 404);

        $assignment = $document->siteAssignment()->with('site')->firstOrFail();

        return $this->generate(
            $generator,
            new ContractGenerationRequest(
                $document->template()->firstOrFail(),
                $assignment,
                $request->user(),
                $request->filled('work_order_id') ? WorkOrder::query()->findOrFail($request->integer('work_order_id')) : null,
            ),
            $assignment->site->customer, $assignment->site, $assignment,
        );
    }

    public function download(Document $document, DocumentVersion $version, DocumentFolderArchiver $archiver): StreamedResponse
    {
        abort_unless(Storage::disk($version->storageDisk())->exists($version->path), 404);

        $filename = $document->number !== null
            ? $archiver->filename($document, $version, $version->extension())
            : sprintf('%s-%d-v%d.%s', $document->type, $document->id, $version->version_number, $version->extension());

        return Storage::disk($version->storageDisk())->download($version->path, $filename, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function email(EmailDocumentVersionRequest $request, Document $document, DocumentVersion $version): RedirectResponse
    {
        abort_unless(Storage::disk($version->storageDisk())->exists($version->path), 404);

        Mail::to($request->string('to')->toString())->send(new DocumentVersionMail($version, $request->string('note')->toString() ?: null));

        // Il cliente ha ricevuto quel numero: da qui in poi non cambia più.
        if ($document->number !== null && $document->number_locked_at === null) {
            $document->update(['number_locked_at' => now()]);
        }

        return back()->with('status', "Documento inviato a {$request->input('to')}.");
    }

    public function void(VoidDocumentVersionRequest $request, Document $document, DocumentVersion $version, ContractGeneratorService $generator): RedirectResponse
    {
        try {
            $generator->void($version, $request->user(), $request->validated('reason'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['version' => $e->getMessage()]);
        }

        return back()->with('status', 'Versione annullata.');
    }

    private function generate(ContractGeneratorService $generator, ContractGenerationRequest $request, Customer $customer, CustomerSite $site, SiteAssignment $assignment): RedirectResponse
    {
        try {
            $version = $generator->generate($request);
        } catch (MissingPlaceholderDataException|InvalidArgumentException $e) {
            return back()->withErrors(['contract' => $e->getMessage()])->withInput();
        }

        return redirect()->route('contracts.index', [$customer, $site, $assignment])
            ->with('status', "Contratto generato (versione {$version->version_number}).");
    }

    private function assertSiteBelongsToCustomer(Customer $customer, CustomerSite $site): void
    {
        abort_unless($site->customer_id === $customer->id, 404);
    }
}

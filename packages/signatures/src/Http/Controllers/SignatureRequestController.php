<?php

namespace Modules\Signatures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Signatures\Mail\SignatureInvitationMail;
use Modules\Signatures\Models\SignatureRequest;
use Modules\Signatures\Models\SignatureSigner;
use Modules\Signatures\Support\SignatureCertificateGenerator;

class SignatureRequestController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(SignatureRequest::STATUSES))],
            'customer_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $status = $filters['status'] ?? '';
        $customerId = $filters['customer_id'] ?? null;
        $search = trim((string) ($filters['q'] ?? ''));

        $requests = SignatureRequest::query()
            ->with(['document:id,title,number', 'customer:id,name', 'signers', 'creator:id,name'])
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->when($status === 'expired', fn ($q) => $q->whereIn('status', ['pending', 'partially_signed'])->whereNotNull('expires_at')->where('expires_at', '<', now()))
            ->when($status !== '' && $status !== 'expired', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('code', 'like', $like)
                        ->orWhere('title', 'like', $like)
                        ->orWhereHas('signers', fn ($s) => $s->where('name', 'like', $like)->orWhere('email', 'like', $like));
                });
            })
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $counts = [
            'pending' => SignatureRequest::query()->whereIn('status', ['pending', 'partially_signed'])->count(),
            'completed' => SignatureRequest::query()->where('status', 'completed')->count(),
            'declined' => SignatureRequest::query()->where('status', 'declined')->count(),
        ];

        return view('signatures::index', [
            'requests' => $requests,
            'counts' => $counts,
            'currentStatus' => $status,
            'search' => $search,
            'statuses' => SignatureRequest::STATUSES,
        ]);
    }

    public function create(Request $request): View
    {
        $selectedDocument = $request->filled('document_id')
            ? Document::query()->with(['customer', 'latestVersion'])->find($request->integer('document_id'))
            : null;
        $selectedVersion = $request->filled('version_id')
            ? DocumentVersion::query()->find($request->integer('version_id'))
            : $selectedDocument?->latestVersion;

        $documents = Document::query()
            ->with(['customer:id,name,email', 'latestVersion:id,document_id,version_number'])
            ->whereHas('versions')
            ->latest('id')
            ->limit(150)
            ->get();

        return view('signatures::create', [
            'documents' => $documents,
            'selectedDocument' => $selectedDocument,
            'selectedVersion' => $selectedVersion,
        ]);
    }

    public function store(Request $request, SequenceGenerator $sequences): RedirectResponse
    {
        $data = $request->validate([
            'document_id' => ['required', 'exists:documents,id'],
            'document_version_id' => ['nullable', 'exists:document_versions,id'],
            'title' => ['required', 'string', 'max:200'],
            'message' => ['nullable', 'string', 'max:3000'],
            'signing_order' => ['required', Rule::in(['parallel', 'sequential'])],
            'expires_days' => ['required', 'integer', 'between:1,180'],
            'signers' => ['required', 'array', 'min:1', 'max:10'],
            'signers.*.name' => ['required', 'string', 'max:150'],
            'signers.*.email' => ['required', 'email', 'max:190'],
            'signers.*.role_label' => ['nullable', 'string', 'max:80'],
        ]);

        $document = Document::query()->with('latestVersion')->findOrFail($data['document_id']);
        $version = filled($data['document_version_id'] ?? null)
            ? DocumentVersion::query()->where('document_id', $document->id)->findOrFail($data['document_version_id'])
            : $document->latestVersion;

        $sha256 = $version?->checksum;
        if ($sha256 === null && $version !== null && filled($version->path)) {
            $disk = $version->storageDisk();
            if (Storage::disk($disk)->exists($version->path)) {
                $sha256 = hash('sha256', (string) Storage::disk($disk)->get($version->path));
            }
        }

        $generatedLinks = [];
        $invitations = [];

        $signatureRequest = DB::transaction(function () use ($data, $document, $version, $sha256, $request, $sequences, &$generatedLinks, &$invitations): SignatureRequest {
            $req = SignatureRequest::query()->create([
                'code' => $sequences->next('signature_request'),
                'document_id' => $document->id,
                'document_version_id' => $version?->id,
                'customer_id' => $document->customer_id,
                'title' => trim($data['title']),
                'message' => $data['message'] ?? null,
                'status' => 'pending',
                'signing_order' => $data['signing_order'],
                'original_sha256' => $sha256,
                'expires_at' => now()->addDays((int) $data['expires_days']),
                'created_by' => $request->user()->id,
            ]);

            $req->recordEvent('created', $request->user()->name, null, $request->ip(), $request->userAgent());

            foreach (array_values($data['signers']) as $index => $signerData) {
                $token = Str::random(48);
                $signer = $req->signers()->create([
                    'position' => $index + 1,
                    'name' => trim($signerData['name']),
                    'email' => trim($signerData['email']),
                    'role_label' => filled($signerData['role_label'] ?? null) ? trim($signerData['role_label']) : null,
                    'token_hash' => hash('sha256', $token),
                    'status' => 'pending',
                ]);

                $url = route('signatures.public.show', $token);
                $generatedLinks[] = ['name' => $signer->name, 'email' => $signer->email, 'url' => $url];

                $shouldSendNow = $req->signing_order === 'parallel' || $index === 0;
                if ($shouldSendNow) {
                    $invitations[] = ['signer' => $signer, 'url' => $url];
                }
            }

            return $req;
        });

        // Gli inviti partono a richiesta salvata: un errore di posta non lascia link già spediti e morti.
        foreach ($invitations as ['signer' => $signer, 'url' => $url]) {
            Mail::to($signer->email)->send(new SignatureInvitationMail($signatureRequest, $signer, $url));
            $signatureRequest->recordEvent('sent', $request->user()->name, $signer, $request->ip(), $request->userAgent(), ['email' => $signer->email]);
        }

        return redirect()
            ->route('signatures.show', $signatureRequest)
            ->with('status', "Richiesta {$signatureRequest->code} creata e inviata.")
            ->with('signing_links', $generatedLinks);
    }

    public function show(SignatureRequest $signatureRequest): View
    {
        $signatureRequest->load(['document', 'version', 'customer', 'certificateDocument', 'creator:id,name', 'signers', 'events.signer']);

        return view('signatures::show', [
            'signatureRequest' => $signatureRequest,
        ]);
    }

    public function remind(Request $request, SignatureRequest $signatureRequest, SignatureSigner $signer): RedirectResponse
    {
        abort_unless($signer->signature_request_id === $signatureRequest->id, 404);
        abort_unless($signatureRequest->isOpen() && $signer->status === 'pending', 403, 'Questo firmatario non è più in attesa.');

        $token = Str::random(48);
        $signer->update([
            'token_hash' => hash('sha256', $token),
            'reminded_at' => now(),
        ]);

        $url = route('signatures.public.show', $token);
        Mail::to($signer->email)->send(new SignatureInvitationMail($signatureRequest, $signer, $url, isReminder: true));
        $signatureRequest->recordEvent('reminded', $request->user()->name, $signer, $request->ip(), $request->userAgent(), ['email' => $signer->email]);

        return back()
            ->with('status', "Sollecito inviato a {$signer->email} con un nuovo link di firma.")
            ->with('signing_links', [['name' => $signer->name, 'email' => $signer->email, 'url' => $url]]);
    }

    public function cancel(Request $request, SignatureRequest $signatureRequest): RedirectResponse
    {
        abort_unless($signatureRequest->isOpen(), 403, 'Questa richiesta non è più attiva.');

        $signatureRequest->update(['status' => 'cancelled']);
        $signatureRequest->recordEvent('cancelled', $request->user()->name, null, $request->ip(), $request->userAgent());

        return back()->with('status', 'Richiesta di firma annullata.');
    }

    public function certificate(SignatureRequest $signatureRequest, SignatureCertificateGenerator $certificates): Response
    {
        abort_unless($signatureRequest->status === 'completed', 404);

        return response($certificates->output($signatureRequest), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="certificato_'.Str::slug($signatureRequest->code, '_').'.pdf"',
        ]);
    }
}

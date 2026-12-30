<?php

namespace Modules\Signatures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\PublicUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Signatures\Mail\SignatureCompletedMail;
use Modules\Signatures\Mail\SignatureInvitationMail;
use Modules\Signatures\Models\SignatureRequest;
use Modules\Signatures\Models\SignatureSigner;
use Modules\Signatures\Support\SignatureCertificateGenerator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pagina pubblica di firma protetta da token SHA-256 univoco, scadenza, CSRF e throttle.
 */
class PublicSigningController extends Controller
{
    public function show(Request $request, string $token): View
    {
        $signer = $this->resolveSigner($token);
        $sigRequest = $signer->request;
        $sigRequest->loadMissing(['document', 'version', 'signers']);

        if ($signer->canSignNow() && ! $sigRequest->events()->where('signature_signer_id', $signer->id)->where('event', 'viewed')->exists()) {
            $sigRequest->recordEvent('viewed', "{$signer->name} ({$signer->email})", $signer, $request->ip(), $request->userAgent());
        }

        return view('signatures::public.sign', [
            'signatureRequest' => $sigRequest,
            'signer' => $signer,
            'token' => $token,
            'hasDownloadableFile' => $this->hasFile($sigRequest),
        ]);
    }

    public function download(string $token): StreamedResponse
    {
        $signer = $this->resolveSigner($token);
        $sigRequest = $signer->request;
        // Chi ha firmato conserva la sua copia; gli altri solo finché la richiesta è viva o conclusa.
        abort_unless($signer->status === 'signed' || $sigRequest->isOpen() || $sigRequest->status === 'completed', 410, 'Richiesta non più attiva.');

        $version = $sigRequest->version ?? $sigRequest->document?->latestVersion;
        abort_if($version === null || blank($version->path), 404);

        $disk = $version->storageDisk();
        abort_unless(Storage::disk($disk)->exists($version->path), 404);

        return Storage::disk($disk)->download($version->path, basename($version->path));
    }

    public function sign(Request $request, string $token, SignatureCertificateGenerator $certificates): RedirectResponse
    {
        $signer = $this->resolveSigner($token);
        $sigRequest = $signer->request;

        abort_unless($signer->canSignNow(), 403, 'Non è possibile firmare questo documento in questo momento.');

        $data = $request->validate([
            'signature_type' => ['required', Rule::in(['drawn', 'typed'])],
            'drawn_data' => ['required_if:signature_type,drawn', 'nullable', 'string', 'max:500000'],
            'typed_name' => ['required_if:signature_type,typed', 'nullable', 'string', 'min:2', 'max:150'],
            'consent' => ['accepted'],
        ]);

        if ($data['signature_type'] === 'drawn') {
            $raw = (string) $data['drawn_data'];
            if (! $this->isPngDataUrl($raw)) {
                return back()->withErrors(['drawn_data' => 'Formato firma disegnata non valido.'])->withInput();
            }
            $signatureData = $raw;
        } else {
            $signatureData = trim((string) $data['typed_name']);
        }

        $consentText = 'Dichiaro di aver letto e compreso integralmente il documento e di accettarne il contenuto apponendo la mia firma elettronica.';

        $completedNow = false;
        $nextSignerInvite = null;

        DB::transaction(function () use ($signer, $data, $signatureData, $consentText, $request, &$completedNow, &$nextSignerInvite): void {
            $signer = $this->lockSigner($signer);
            $sigRequest = $signer->request;

            $signer->update([
                'status' => 'signed',
                'signature_type' => $data['signature_type'],
                'signature_data' => $signatureData,
                'signed_at' => now(),
                'signer_ip' => $request->ip(),
                'signer_user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'consent_text' => $consentText,
            ]);

            $sigRequest->recordEvent('signed', "{$signer->name} ({$signer->email})", $signer, $request->ip(), $request->userAgent(), [
                'signature_type' => $data['signature_type'],
            ]);

            $pending = $sigRequest->signers()->where('status', 'pending')->get();

            if ($pending->isEmpty()) {
                $sigRequest->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                ]);
                $completedNow = true;
            } else {
                $sigRequest->update(['status' => 'partially_signed']);

                if ($sigRequest->signing_order === 'sequential') {
                    $next = $pending->first();
                    $freshToken = Str::random(48);
                    $next->update(['token_hash' => hash('sha256', $freshToken)]);
                    $nextSignerInvite = ['signer' => $next, 'url' => PublicUrl::to(route('signatures.public.show', $freshToken, false))];
                }
            }
        });

        if ($nextSignerInvite !== null) {
            Mail::to($nextSignerInvite['signer']->email)->send(new SignatureInvitationMail(
                $sigRequest->fresh(),
                $nextSignerInvite['signer'],
                $nextSignerInvite['url'],
            ));
            $sigRequest->recordEvent('sent', 'Sistema', $nextSignerInvite['signer']);
        }

        if ($completedNow) {
            $sigRequest->refresh();
            $certDoc = $certificates->archiveInCoreDocuments($sigRequest);
            $sigRequest->update(['certificate_document_id' => $certDoc->id]);
            $sigRequest->recordEvent('completed', 'Sistema', null, null, null, ['certificate_document_id' => $certDoc->id]);

            $pdf = $certificates->output($sigRequest);
            $recipients = collect([$sigRequest->creator?->email])
                ->concat($sigRequest->signers()->pluck('email'))
                ->filter()
                ->unique();

            foreach ($recipients as $email) {
                Mail::to($email)->send(new SignatureCompletedMail($sigRequest, $pdf));
            }
        }

        return redirect()->route('signatures.public.show', $token)->with('status', 'Firma registrata correttamente. Grazie!');
    }

    public function decline(Request $request, string $token): RedirectResponse
    {
        $signer = $this->resolveSigner($token);
        $sigRequest = $signer->request;

        abort_unless($signer->canSignNow(), 403, 'Non è possibile rifiutare questa richiesta.');

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        DB::transaction(function () use ($signer, $data, $request): void {
            $signer = $this->lockSigner($signer);
            $sigRequest = $signer->request;

            $signer->update([
                'status' => 'declined',
                'declined_at' => now(),
                'decline_reason' => trim($data['reason']),
                'signer_ip' => $request->ip(),
                'signer_user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            ]);

            $sigRequest->update(['status' => 'declined']);
            $sigRequest->recordEvent('declined', "{$signer->name} ({$signer->email})", $signer, $request->ip(), $request->userAgent(), [
                'reason' => trim($data['reason']),
            ]);
        });

        return redirect()->route('signatures.public.show', $token)->with('status', 'Rifiuto registrato.');
    }

    /**
     * Blocca la richiesta e ricontrolla dentro la transazione: due invii
     * contemporanei non devono firmare (e spedire il certificato) due volte.
     */
    private function lockSigner(SignatureSigner $signer): SignatureSigner
    {
        $sigRequest = SignatureRequest::query()->lockForUpdate()->findOrFail($signer->signature_request_id);
        $fresh = SignatureSigner::query()->findOrFail($signer->id);
        $fresh->setRelation('request', $sigRequest);

        abort_unless($fresh->canSignNow(), 403, 'Non è possibile firmare questo documento in questo momento.');

        return $fresh;
    }

    /** Il disegno finisce nel certificato PDF: deve essere davvero un PNG. */
    private function isPngDataUrl(string $value): bool
    {
        $prefix = 'data:image/png;base64,';
        if (! str_starts_with($value, $prefix)) {
            return false;
        }

        $binary = base64_decode(substr($value, strlen($prefix)), true);
        if ($binary === false) {
            return false;
        }

        $size = @getimagesizefromstring($binary);

        return $size !== false && $size[2] === IMAGETYPE_PNG && $size[0] <= 2000 && $size[1] <= 1000;
    }

    private function resolveSigner(string $token): SignatureSigner
    {
        $hash = hash('sha256', $token);

        return SignatureSigner::query()->with('request')->where('token_hash', $hash)->firstOrFail();
    }

    private function hasFile($sigRequest): bool
    {
        $version = $sigRequest->version ?? $sigRequest->document?->latestVersion;
        if ($version === null || blank($version->path)) {
            return false;
        }

        return Storage::disk($version->storageDisk())->exists($version->path);
    }
}

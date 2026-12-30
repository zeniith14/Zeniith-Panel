<?php

namespace Tests\Feature;

use App\Enums\DocumentVersionStatus;
use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Modules\Signatures\Mail\SignatureCompletedMail;
use Modules\Signatures\Mail\SignatureInvitationMail;
use Modules\Signatures\Models\SignatureRequest;
use Tests\TestCase;

class SignatureFlowTest extends TestCase
{
    use RefreshDatabase;

    private function createDocumentWithVersion(?Customer $customer = null): array
    {
        Storage::fake('local');
        $pdfBytes = "%PDF-1.4\n% Documento di prova firma\n%%EOF";
        $path = 'documents/test/contratto_prova.pdf';
        Storage::disk('local')->put($path, $pdfBytes);

        $doc = Document::factory()->create([
            'customer_id' => $customer?->id,
            'title' => 'Contratto Servizi Cloud 2026',
            'type' => 'contract',
            'number' => 'CTR-2026/0010',
            'path' => $path,
        ]);

        $version = DocumentVersion::query()->create([
            'document_id' => $doc->id,
            'version_number' => 1,
            'path' => $path,
            'checksum' => hash('sha256', $pdfBytes),
            'size_bytes' => strlen($pdfBytes),
            'status' => DocumentVersionStatus::Active,
            'generated_at' => now(),
        ]);

        return [$doc, $version];
    }

    public function test_sequential_signing_completes_and_archives_pdf_certificate_in_core_documents(): void
    {
        Mail::fake();
        $this->travelTo('2026-06-22 10:00');
        $admin = User::factory()->create(['role' => 'root', 'email' => 'resp@aurora-test.example']);
        $customer = Customer::factory()->create(['name' => 'Azienda Solare S.r.l.', 'email' => 'firma@solare.example']);
        [$doc, $version] = $this->createDocumentWithVersion($customer);

        // Il pulsante "Richiedi firma" appare nella scheda del documento del core
        $this->actingAs($admin)->get(route('documents.show', $doc))
            ->assertOk()
            ->assertSee('Richiedi firma');

        $response = $this->actingAs($admin)->post(route('signatures.store'), [
            'document_id' => $doc->id,
            'document_version_id' => $version->id,
            'title' => 'Contratto Servizi Cloud 2026',
            'signing_order' => 'sequential',
            'expires_days' => 10,
            'message' => 'Si prega di firmare il contratto.',
            'signers' => [
                ['name' => 'Giulia Neri', 'email' => 'giulia@solare.example', 'role_label' => 'Cliente'],
                ['name' => 'Marco Verdi', 'email' => 'marco@aurora-test.example', 'role_label' => 'Direzione'],
            ],
        ]);

        $sigRequest = SignatureRequest::query()->sole();
        $response->assertRedirect(route('signatures.show', $sigRequest));
        $this->assertSame('SIG-2026/0001', $sigRequest->code);

        // In sequenziale solo il primo firmatario riceve l'invito iniziale
        $firstToken = null;
        Mail::assertSent(SignatureInvitationMail::class, 1);
        Mail::assertSent(SignatureInvitationMail::class, function (SignatureInvitationMail $mail) use (&$firstToken): bool {
            $firstToken = basename((string) parse_url($mail->signingUrl, PHP_URL_PATH));

            return $mail->hasTo('giulia@solare.example');
        });
        $this->assertNotNull($firstToken);

        // Il primo firmatario apre la pagina pubblica (senza login) e scarica il file
        auth()->logout();
        $this->get(route('signatures.public.show', $firstToken))->assertOk()->assertSee('Contratto Servizi Cloud 2026');
        $this->get(route('signatures.public.download', $firstToken))->assertOk();

        // Il primo firmatario firma (digitata)
        $this->post(route('signatures.public.sign', $firstToken), [
            'signature_type' => 'typed',
            'typed_name' => 'Giulia Neri',
            'consent' => '1',
        ])->assertRedirect(route('signatures.public.show', $firstToken));

        $sigRequest->refresh();
        $this->assertSame('partially_signed', $sigRequest->status);

        // Ora viene inviato l'invito al secondo firmatario
        $secondToken = null;
        Mail::assertSent(SignatureInvitationMail::class, function (SignatureInvitationMail $mail) use (&$secondToken): bool {
            if ($mail->hasTo('marco@aurora-test.example')) {
                $secondToken = basename((string) parse_url($mail->signingUrl, PHP_URL_PATH));

                return true;
            }

            return false;
        });
        $this->assertNotNull($secondToken);

        // Il secondo firmatario firma (disegnata PNG base64)
        $tinyPng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $this->post(route('signatures.public.sign', $secondToken), [
            'signature_type' => 'drawn',
            'drawn_data' => $tinyPng,
            'consent' => '1',
        ])->assertRedirect(route('signatures.public.show', $secondToken));

        $sigRequest->refresh();
        $this->assertSame('completed', $sigRequest->status);
        $this->assertNotNull($sigRequest->completed_at);
        $this->assertNotNull($sigRequest->certificate_document_id);

        // Certificato archiviato nei Documenti del core e scaricabile come PDF
        $certDoc = Document::query()->findOrFail($sigRequest->certificate_document_id);
        $this->assertSame($customer->id, $certDoc->customer_id);
        $this->assertSame($doc->id, $certDoc->source_document_id);

        Mail::assertSent(SignatureCompletedMail::class, 3);

        $pdfResp = $this->actingAs($admin)->get(route('signatures.certificate', $sigRequest));
        $pdfResp->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());

        // Appare nella scheda cliente
        $this->getJson(route('clients.record.show', $customer))
            ->assertOk()
            ->assertJsonFragment(['icon' => 'edit']);
    }

    public function test_decline_remind_cancel_and_permissions(): void
    {
        Mail::fake();
        $customer = Customer::factory()->create(['name' => 'Cartiera Valle S.r.l.']);
        [$doc, $version] = $this->createDocumentWithVersion($customer);

        $viewer = User::factory()->create();
        $viewer->givePermissionTo('signatures.view');
        $this->actingAs($viewer)->get(route('signatures.index'))->assertOk();
        $this->actingAs($viewer)->get(route('signatures.create'))->assertForbidden();

        $admin = User::factory()->create(['role' => 'root']);
        $this->actingAs($admin)->post(route('signatures.store'), [
            'document_id' => $doc->id,
            'document_version_id' => $version->id,
            'title' => 'Accordo riservatezza',
            'signing_order' => 'parallel',
            'expires_days' => 5,
            'signers' => [
                ['name' => 'Paolo Conti', 'email' => 'paolo@cartiera.example'],
            ],
        ])->assertRedirect();

        $req = SignatureRequest::query()->sole();
        $signer = $req->signers()->sole();

        // Sollecito genera un nuovo token e invia email
        $remindedToken = null;
        $this->actingAs($admin)->post(route('signatures.remind', [$req, $signer]))->assertRedirect();
        Mail::assertSent(SignatureInvitationMail::class, function (SignatureInvitationMail $mail) use (&$remindedToken): bool {
            if ($mail->isReminder) {
                $remindedToken = basename((string) parse_url($mail->signingUrl, PHP_URL_PATH));

                return true;
            }

            return false;
        });
        $this->assertNotNull($remindedToken);

        // Il firmatario rifiuta con motivazione
        auth()->logout();

        // Un "disegno" che non è un PNG viene respinto senza firmare
        $this->post(route('signatures.public.sign', $remindedToken), [
            'signature_type' => 'drawn',
            'drawn_data' => 'data:image/png;base64,'.base64_encode('non sono un png'),
            'consent' => '1',
        ])->assertSessionHasErrors('drawn_data');
        $this->assertSame('pending', $signer->fresh()->status);

        $this->post(route('signatures.public.decline', $remindedToken), [
            'reason' => 'Clausola penale da rivedere.',
        ])->assertRedirect(route('signatures.public.show', $remindedToken));

        $req->refresh();
        $this->assertSame('declined', $req->status);
        $this->assertSame('Clausola penale da rivedere.', $signer->fresh()->decline_reason);

        // A richiesta chiusa il link non serve più a scaricare il documento
        $this->get(route('signatures.public.download', $remindedToken))->assertStatus(410);
    }
}

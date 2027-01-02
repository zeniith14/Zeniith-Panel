<?php

namespace Tests\Feature;

use App\Models\CustomerSite;
use App\Models\Document;
use App\Models\InterventionReport;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InterventionReportsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_technician_can_compile_a_report_and_receives_the_generated_pdf(): void
    {
        $technician = User::factory()->create(['role' => 'user']);
        $technician->givePermissionTo('intervention_reports.create');
        $site = CustomerSite::factory()->create();
        $workOrder = WorkOrder::factory()->for($site, 'site')->create(['technician_id' => $technician->id,
            'title' => 'Sostituzione ONT',
            'status' => 'in_progress',
        ]);

        $response = $this->actingAs($technician)->post(route('intervention-reports.store', $workOrder), [
            'summary' => 'Sostituito ONT guasto, verificato segnale in uscita.',
            'details_json' => json_encode([
                ['label' => 'Potenza segnale (dBm)', 'value' => '-18'],
                ['label' => '', 'value' => 'riga vuota da scartare'],
            ]),
            'technician_signature' => 'Mario Rossi',
            'customer_signature' => 'Cliente Test',
        ]);

        $response->assertRedirect(route('intervention-reports.create', $workOrder));
        $this->get(route('intervention-reports.pdf', $workOrder))->assertOk()
            ->assertDownload("rapporto-intervento-{$workOrder->id}.pdf");

        // L'ordine di lavoro viene chiuso insieme al rapporto (stessa transazione).
        $this->assertSame('completed', $workOrder->fresh()->status);

        $report = InterventionReport::where('work_order_id', $workOrder->id)->firstOrFail();
        $this->assertSame('completed', $report->status);
        $this->assertNotNull($report->qr_payload);
        $this->assertCount(1, $report->details);
        $this->assertSame('Potenza segnale (dBm)', $report->details[0]['label']);

        // Il PDF è stato davvero salvato su disco e collegato come Document.
        $this->assertNotNull($report->document_id);
        $document = Document::findOrFail($report->document_id);
        $this->assertSame($site->customer_id, $document->customer_id);
        $this->assertSame('intervention_report', $document->type);
        $this->assertTrue(Storage::disk('local')->exists($document->path));
    }

    public function test_recompiling_a_report_reuses_the_same_document_instead_of_creating_a_new_one(): void
    {
        $technician = User::factory()->create(['role' => 'user']);
        $technician->givePermissionTo('intervention_reports.create');
        $site = CustomerSite::factory()->create();
        $workOrder = WorkOrder::factory()->for($site, 'site')->create(['technician_id' => $technician->id]);

        $payload = [
            'summary' => 'Prima compilazione.',
            'details_json' => '[]',
            'technician_signature' => 'Mario Rossi',
        ];

        $this->actingAs($technician)->post(route('intervention-reports.store', $workOrder), $payload)->assertRedirect();
        $firstDocumentId = InterventionReport::where('work_order_id', $workOrder->id)->firstOrFail()->document_id;

        $this->actingAs($technician)->post(route('intervention-reports.store', $workOrder), [
            ...$payload,
            'summary' => 'Rapporto corretto dopo un errore di battitura.',
        ])->assertRedirect();

        $report = InterventionReport::where('work_order_id', $workOrder->id)->firstOrFail();
        $this->assertSame('Rapporto corretto dopo un errore di battitura.', $report->summary);
        $this->assertSame($firstDocumentId, $report->document_id);
        $this->assertSame(1, Document::count());
    }

    public function test_technician_without_permission_cannot_compile_a_report(): void
    {
        $technician = User::factory()->create(['role' => 'user']);
        $site = CustomerSite::factory()->create();
        $workOrder = WorkOrder::factory()->for($site, 'site')->create(['technician_id' => $technician->id]);

        $response = $this->actingAs($technician)->post(route('intervention-reports.store', $workOrder), [
            'summary' => 'Tentativo non autorizzato.',
            'details_json' => '[]',
            'technician_signature' => 'Mario Rossi',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('intervention_reports', ['work_order_id' => $workOrder->id]);
    }

    public function test_the_report_keeps_the_drawn_signature_and_the_assigned_technician(): void
    {
        $technician = User::factory()->create(['name' => 'Tecnico Prova', 'role' => 'root']);
        $workOrder = WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create(['technician_id' => $technician->id, 'technician_name' => null]);
        $signature = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $payload = ['summary' => 'Fatto.', 'technician_signature' => 'Tecnico Prova'];

        $this->actingAs($technician)->get(route('intervention-reports.create', $workOrder))->assertSee('Tecnico Prova')->assertDontSee('Non assegnato');
        $this->post(route('intervention-reports.store', $workOrder), $payload + ['customer_signature_image' => $signature, 'include_notes' => '1'])->assertSessionHasNoErrors();
        // Ricompilando senza rifirmare la firma resta.
        $this->post(route('intervention-reports.store', $workOrder), $payload)->assertSessionHasNoErrors();
        $this->assertSame($signature, InterventionReport::sole()->customer_signature_image);

        $this->post(route('intervention-reports.store', $workOrder), $payload + ['customer_signature_image' => 'https://example.test/firma.png'])
            ->assertSessionHasErrors('customer_signature_image');
    }

    public function test_a_work_order_with_a_report_cannot_be_deleted(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $workOrder = WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create();
        InterventionReport::factory()->create(['work_order_id' => $workOrder->id]);

        $this->actingAs($root)->delete(route('work-orders.destroy', $workOrder))->assertSessionHas('delete_error');
        $this->assertModelExists($workOrder);
    }
}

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

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeader('Content-Disposition', "attachment; filename=\"rapporto-intervento-{$workOrder->id}.pdf\"");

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

        $this->actingAs($technician)->post(route('intervention-reports.store', $workOrder), $payload)->assertOk();
        $firstDocumentId = InterventionReport::where('work_order_id', $workOrder->id)->firstOrFail()->document_id;

        $this->actingAs($technician)->post(route('intervention-reports.store', $workOrder), [
            ...$payload,
            'summary' => 'Rapporto corretto dopo un errore di battitura.',
        ])->assertOk();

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
}

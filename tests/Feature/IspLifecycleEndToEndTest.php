<?php

namespace Tests\Feature;

use App\Enums\DocumentVersionStatus;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Document;
use App\Models\DocumentTemplate;
use Modules\IspNetwork\Models\IpAddress;
use Modules\IspNetwork\Models\IpAssignment;
use App\Models\ServicePlan;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Ciclo di vita completo di un cliente ISP attraverso i moduli sviluppati,
 * pilotato dalle rotte reali con i permessi RBAC di un operatore.
 */
class IspLifecycleEndToEndTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_customer_lifecycle_from_onboarding_to_termination(): void
    {
        Storage::fake('local');
        Queue::fake();

        $operator = User::factory()->create(['role' => 'user', 'name' => 'Operatore di rete']);
        $operator->givePermissionTo([
            'clients.create', 'clients.view', 'services.view', 'services.manage', 'services.credentials_view',
            'documents.view', 'documents.create', 'work_orders.view', 'work_orders.log', 'work_orders.assign',
        ]);
        $this->actingAs($operator);

        // 1. Cliente e sede
        $this->post(route('clients.store'), ['name' => 'Acme Fibra Srl', 'vat_number' => 'IT01234567890', 'email' => 'info@acme.test', 'status' => 'active'])->assertRedirect();
        $customer = Customer::query()->where('name', 'Acme Fibra Srl')->firstOrFail();
        $site = CustomerSite::factory()->for($customer)->create(['name' => 'Sede Napoli', 'address' => 'Via Roma 1', 'city' => 'Napoli', 'lat' => 40.85, 'lng' => 14.26]);

        // 2 + 3. Servizio PPPoE con credenziali e IP pubblico assegnato in modo atomico
        $plan = ServicePlan::factory()->create(['name' => 'Fibra 1G', 'monthly_price' => 49.90]);
        $address = IpAddress::factory()->create(['address' => '198.18.100.10', 'status' => 'free']);
        $this->post(route('customer-services.store', [$customer, $site]), [
            'service_plan_id' => $plan->id, 'connection_type' => 'pppoe', 'ip_address_id' => $address->id, 'label' => 'Fibra Napoli',
        ])->assertRedirect(route('customer-services.index', [$customer, $site]))->assertSessionHas('pppoe_credentials');

        $assignment = SiteAssignment::query()->where('customer_site_id', $site->id)->firstOrFail();
        $ip = IpAssignment::query()->findOrFail($assignment->ip_assignment_id);
        $this->assertNotNull($ip->pppoe_username);
        $this->assertSame('assigned', $address->fresh()->status);

        // Un secondo servizio non può prendere lo stesso IP
        $this->post(route('customer-services.store', [$customer, $site]), [
            'service_plan_id' => $plan->id, 'connection_type' => 'static_ip', 'ip_address_id' => $address->id,
        ])->assertSessionHasErrors('ip_address_id');
        $this->assertSame(1, SiteAssignment::query()->where('customer_site_id', $site->id)->count());

        // Attivazione (pending -> validating -> provisioning -> active)
        foreach (['validating', 'provisioning', 'active'] as $status) {
            $this->post(route('customer-services.transition', [$customer, $site, $assignment]), ['status' => $status])->assertRedirect();
        }
        $this->assertSame('active', $assignment->fresh()->status);

        // 4. Contratto PDF con i dati reali del servizio (mai la password PPPoE)
        $template = DocumentTemplate::query()->where('slug', 'contratto-connettivita')->firstOrFail();
        $this->post(route('contracts.store', [$customer, $site, $assignment]), ['document_template_id' => $template->id])->assertRedirect();
        $document = Document::query()->where('site_assignment_id', $assignment->id)->firstOrFail();
        $version = $document->versions()->firstOrFail();
        $this->assertSame(DocumentVersionStatus::Active, $version->status);
        Storage::disk('local')->assertExists($version->path);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($version->path));

        // 5. Workorder di installazione con tempi e note tecniche
        $workOrder = WorkOrder::factory()->create(['customer_site_id' => $site->id, 'status' => 'scheduled', 'technician_id' => $operator->id, 'assigned_by_id' => $operator->id]);
        $this->assertNotNull($workOrder->fresh()->code);
        $this->post(route('contracts.store', [$customer, $site, $assignment]), ['document_template_id' => $template->id, 'work_order_id' => $workOrder->id])->assertRedirect();
        $this->assertSame($workOrder->id, $document->versions()->first()->work_order_id);
        $this->assertSame(2, $document->versions()->count());

        $this->post(route('work-orders.timer.start', $workOrder))->assertRedirect();
        $this->travel(75)->minutes();
        $this->post(route('work-orders.timer.stop', $workOrder))->assertRedirect();
        $this->post(route('work-orders.notes.store', $workOrder), ['body' => 'ONT installato, link up', 'files' => [UploadedFile::fake()->create('collaudo.pdf', 30, 'application/pdf')]])->assertRedirect();
        $this->assertSame(75 * 60, $workOrder->fresh()->workedSeconds());
        $this->get(route('work-orders.show', $workOrder))->assertOk()->assertSee('ONT installato, link up');

        // 6. Cessazione: IP rilasciato, contratto archiviato con storico integro
        $this->post(route('customer-services.transition', [$customer, $site, $assignment]), ['status' => 'released', 'reason' => 'Disdetta cliente'])->assertRedirect();

        $this->assertSame('released', $ip->fresh()->status);
        $this->assertNotNull($ip->fresh()->released_at);
        $this->assertSame('free', $address->fresh()->status);
        $this->assertNotNull($document->fresh()->archived_at);
        $this->assertSame(2, $document->versions()->count());
        Storage::disk('local')->assertExists($version->path);
        $this->get(route('contracts.index', [$customer, $site, $assignment]))->assertOk()->assertSee('Archiviato il');

        // L'IP è di nuovo assegnabile a un altro servizio, il contratto cessato non si rigenera
        $second = SiteAssignment::factory()->create(['customer_site_id' => $site->id, 'ip_assignment_id' => null, 'status' => 'pending', 'service_plan_id' => $plan->id]);
        $this->post(route('customer-services.store', [$customer, $site]), ['service_plan_id' => $plan->id, 'connection_type' => 'static_ip', 'ip_address_id' => $address->id])->assertSessionHasNoErrors();
        $this->assertSame('assigned', $address->fresh()->status);
        $this->post(route('contracts.store', [$customer, $site, $assignment]), ['document_template_id' => $template->id])->assertSessionHasErrors('contract');
        $this->assertSame(2, $document->versions()->count());
        $this->assertNotNull($second->id);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderOperationMaterial;
use App\Models\WorkOrderOperationTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class TechnicianWorkOrderApiTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'zeniith-technician-upload-'.uniqid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->driveRoot);
        parent::tearDown();
    }

    public function test_technician_only_receives_assigned_work_orders(): void
    {
        $technician = User::factory()->create();
        $assigned = WorkOrder::factory()->create(['technician_id' => $technician->id]);
        WorkOrder::factory()->create();

        $this->actingAs($technician)->getJson('/api/technician/work-orders')
            ->assertOk()
            ->assertJsonPath('data.0.id', $assigned->id)
            ->assertJsonCount(1, 'data');
    }

    public function test_departure_is_not_blocked_by_the_material_checklist(): void
    {
        $technician = User::factory()->create();
        $template = WorkOrderOperationTemplate::query()->create(['name' => 'Installazione']);
        WorkOrderOperationMaterial::query()->create([
            'work_order_operation_template_id' => $template->id,
            'name' => 'Router',
            'is_required' => true,
        ]);
        $workOrder = WorkOrder::factory()->create([
            'technician_id' => $technician->id,
            'field_status' => 'destination_set',
            'work_order_operation_template_id' => $template->id,
        ]);

        $this->actingAs($technician)
            ->postJson("/api/technician/work-orders/{$workOrder->id}/events", ['type' => 'departed'])
            ->assertCreated()
            ->assertJsonPath('data.field_status', 'departed');
    }

    public function test_technician_cannot_confirm_materials_from_another_workflow(): void
    {
        $technician = User::factory()->create();
        $template = WorkOrderOperationTemplate::query()->create(['name' => 'Installazione']);
        $workOrder = WorkOrder::factory()->create(['technician_id' => $technician->id, 'work_order_operation_template_id' => $template->id]);
        $foreignMaterial = WorkOrderOperationMaterial::query()->create([
            'work_order_operation_template_id' => WorkOrderOperationTemplate::query()->create(['name' => 'Riparazione'])->id,
            'name' => 'Materiale estraneo',
        ]);

        $this->actingAs($technician)->putJson("/api/technician/work-orders/{$workOrder->id}/materials", [
            'material_ids' => [$foreignMaterial->id],
        ])->assertUnprocessable();
    }

    public function test_technician_photo_is_archived_in_the_customer_work_order_folder(): void
    {
        $technician = User::factory()->create();
        $workOrder = WorkOrder::factory()->create(['technician_id' => $technician->id]);
        $event = $workOrder->fieldEvents()->create(['type' => 'site_photo', 'occurred_at' => now()]);

        $this->actingAs($technician)->post(route('api.technician.attachments.store', $workOrder), [
            'event_id' => $event->id,
            'photo' => UploadedFile::fake()->create('cantiere.jpg', 10, 'image/jpeg'),
        ])->assertCreated();

        $attachment = $workOrder->attachments()->with('folderItem.parent')->firstOrFail();
        $this->assertNotNull($attachment->customer_folder_item_id);
        $this->assertSame('02 Cantiere', $attachment->folderItem->parent->name);
    }
}

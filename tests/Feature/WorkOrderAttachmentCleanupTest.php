<?php

namespace Tests\Feature;

use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkOrderAttachmentCleanupTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_a_work_order_removes_its_attachment_files(): void
    {
        Storage::fake('local');
        $workOrder = WorkOrder::factory()->create();
        Storage::disk('local')->put('work-orders/test-photo.jpg', 'photo');
        $workOrder->attachments()->create([
            'path' => 'work-orders/test-photo.jpg',
            'original_name' => 'test-photo.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 5,
        ]);

        $workOrder->delete();

        Storage::disk('local')->assertMissing('work-orders/test-photo.jpg');
    }
}

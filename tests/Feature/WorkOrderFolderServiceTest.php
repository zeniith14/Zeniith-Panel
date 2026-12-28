<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkOrder;
use App\Services\WorkOrderFolderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkOrderFolderServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'zeniith-work-order-folder-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->driveRoot);
        parent::tearDown();
    }

    public function test_work_order_gets_one_customer_folder_and_archives_photos_by_phase(): void
    {
        Storage::fake('local');
        $workOrder = WorkOrder::factory()->create(['title' => 'Installazione FTTH']);
        $folder = $workOrder->fresh()->folderItem;

        $this->assertNotNull($folder);
        $this->assertSame($workOrder->id, $folder->work_order_id);
        $this->assertStringContainsString($workOrder->fresh()->code, $folder->name);

        $event = $workOrder->fieldEvents()->create(['type' => 'site_photo', 'occurred_at' => now()]);
        $attachment = app(WorkOrderFolderService::class)->archivePhoto(
            $workOrder,
            UploadedFile::fake()->create('cantiere.jpg', 10, 'image/jpeg'),
            User::factory()->create(),
            $event->id,
        );

        $this->assertNotNull($attachment->customer_folder_item_id);
        $this->assertSame('02 Cantiere', $attachment->folderItem->parent->name);
        $this->assertTrue($attachment->folderItem->customer->id === $workOrder->site->customer_id);
    }
}

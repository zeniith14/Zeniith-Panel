<?php

namespace App\Services;

use App\Models\CustomerFolderItem;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderAttachment;
use App\Support\CustomerDriveDisk;
use App\Support\CustomerFolderManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class WorkOrderFolderService
{
    public function __construct(private readonly CustomerDriveDisk $drive, private readonly CustomerFolderManager $folders) {}

    public function ensure(WorkOrder $workOrder, ?User $creator = null): CustomerFolderItem
    {
        if ($workOrder->folderItem !== null) {
            return $workOrder->folderItem;
        }

        $workOrder->loadMissing('site.customer');
        $customer = $workOrder->site?->customer;
        abort_if($customer === null, 422, 'Il work order deve avere una sede cliente per creare il fascicolo.');

        $workOrdersRoot = $this->folders->resolvePath($customer, ['Work order'], $creator);
        $folder = $this->folders->resolvePathFrom($customer, $workOrdersRoot, [
            sprintf('%s - %s', $workOrder->code ?? "WO-{$workOrder->id}", Str::limit($workOrder->title, 80, '')),
        ], $creator);
        $folder->forceFill(['work_order_id' => $workOrder->id])->save();

        return $folder;
    }

    public function archivePhoto(WorkOrder $workOrder, UploadedFile $photo, User $user, ?int $fieldEventId = null): WorkOrderAttachment
    {
        $folder = $this->ensure($workOrder, $user);
        $workOrder->loadMissing('site.customer', 'fieldEvents');
        $event = $fieldEventId === null ? null : $workOrder->fieldEvents->firstWhere('id', $fieldEventId);
        $customer = $workOrder->site->customer;
        $target = $this->folders->resolvePathFrom($customer, $folder, [$this->categoryFor($event?->type)], $user);
        $stored = $this->drive->store($customer, $photo);
        $filename = sprintf('%s_%s-%s.%s', now()->format('Y-m-d_H-i-s'), Str::slug($event?->type ?? 'allegato'), $fieldEventId ?? Str::lower(Str::random(8)), $stored['extension'] ?: 'jpg');

        try {
            $item = $this->folders->createFile($customer, $target, $filename, $stored, $user);
        } catch (\Throwable $exception) {
            $this->drive->delete($customer, $stored['disk_filename']);

            throw $exception;
        }

        return $workOrder->attachments()->create([
            'work_order_field_event_id' => $fieldEventId,
            'customer_folder_item_id' => $item->id,
            'uploaded_by_id' => $user->id,
            'path' => $stored['disk_filename'],
            'original_name' => $filename,
            'mime_type' => $stored['mime_type'],
            'size_bytes' => $stored['size_bytes'],
        ]);
    }

    private function categoryFor(?string $eventType): string
    {
        return match ($eventType) {
            'check_in' => '01 Check-in',
            'site_photo' => '02 Cantiere',
            'progress_photo', 'started', 'paused', 'resumed' => '03 Lavorazione',
            'physical_test', 'functional_test', 'test_photo' => '04 Test',
            'customer_signature', 'completed' => '05 Chiusura',
            default => '06 Allegati',
        };
    }
}

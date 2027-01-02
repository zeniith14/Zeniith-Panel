<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWorkOrderNoteRequest;
use App\Http\Requests\StoreWorkOrderTimeEntryRequest;
use App\Models\CustomerSite;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderAttachment;
use App\Services\WorkOrderAuditLog;
use App\Services\WorkOrderTimeTrackingService;
use App\Services\WorkOrderVisibilityService;
use App\Support\CustomerDriveDisk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dettaglio operativo dell'ordine di lavoro: tempo lavorato e registro
 * delle note tecniche con allegati.
 */
class WorkOrderActivityController extends Controller
{
    public function __construct(private readonly WorkOrderVisibilityService $visibility, private readonly WorkOrderAuditLog $audit, private readonly CustomerDriveDisk $customerDrive) {}

    public function show(WorkOrder $workOrder): View
    {
        $this->authorizeVisibility($workOrder);

        $workOrder->load(['site.customer', 'technician', 'notes.user', 'notes.attachments', 'timeEntries.user']);

        return view('work-orders.show', [
            'workOrder' => $workOrder,
            'workedSeconds' => $workOrder->workedSeconds(),
            'logs' => $workOrder->logs()->with('user:id,name')->limit(100)->get(),
            'documentVersions' => Auth::user()->can('documents.view')
                ? DocumentVersion::query()->where('work_order_id', $workOrder->id)->with('document:id,title')->latest('id')->get()
                : collect(),
            'canMoveStatus' => Auth::user()->can('work_orders.move_status'),
            'customerSites' => Auth::user()->can('work_orders.assign')
                ? CustomerSite::query()->with('customer:id,name')->orderBy('customer_id')->orderBy('name')->get()
                : collect(),
            'assignableUsers' => Auth::user()->can('work_orders.assign') ? User::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'canComplete' => Auth::user()->can('work_orders.complete'),
            'runningEntry' => $workOrder->timeEntries->first(fn ($entry) => $entry->ended_at === null && $entry->user_id === Auth::id()),
        ]);
    }

    public function startTimer(WorkOrder $workOrder, WorkOrderTimeTrackingService $time): RedirectResponse
    {
        $this->authorizeVisibility($workOrder);
        $time->start($workOrder, Auth::user());

        return back()->with('status', 'Timer avviato.');
    }

    public function stopTimer(WorkOrder $workOrder, WorkOrderTimeTrackingService $time): RedirectResponse
    {
        $this->authorizeVisibility($workOrder);
        $time->stop($workOrder, Auth::user());

        return back()->with('status', 'Timer fermato.');
    }

    public function storeTimeEntry(StoreWorkOrderTimeEntryRequest $request, WorkOrder $workOrder, WorkOrderTimeTrackingService $time): RedirectResponse
    {
        $this->authorizeVisibility($workOrder);
        $time->logManual($workOrder, $request->user(), $request->integer('minutes'), $request->validated('note'));

        return back()->with('status', 'Ore registrate.');
    }

    public function storeNote(StoreWorkOrderNoteRequest $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->authorizeVisibility($workOrder);

        $stored = [];
        try {
            DB::transaction(function () use ($request, $workOrder, &$stored): void {
                $note = $workOrder->notes()->create(['user_id' => $request->user()->id, 'body' => $request->validated('body')]);

                foreach ($request->file('files', []) as $file) {
                    $path = $file->store("work-orders/{$workOrder->id}", 'local');
                    $stored[] = $path;
                    $note->attachments()->create([
                        'work_order_id' => $workOrder->id,
                        'uploaded_by_id' => $request->user()->id,
                        'path' => $path,
                        'original_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getClientMimeType(),
                        'size_bytes' => $file->getSize(),
                    ]);
                }
                $this->audit->record($workOrder, 'note_added', ['attachments' => count($stored)]);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($stored);

            throw $e;
        }

        return back()->with('status', 'Nota registrata.');
    }

    public function downloadAttachment(WorkOrder $workOrder, WorkOrderAttachment $attachment): StreamedResponse
    {
        $this->authorizeVisibility($workOrder);
        if ($attachment->customer_folder_item_id !== null) {
            $attachment->loadMissing('folderItem');
            abort_unless($attachment->folderItem?->disk_filename !== null && $workOrder->site?->customer !== null, 404);

            return $this->customerDrive->forCustomer($workOrder->site->customer)->download($attachment->folderItem->disk_filename, $attachment->original_name);
        }
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    private function authorizeVisibility(WorkOrder $workOrder): void
    {
        abort_unless($this->visibility->canSee(Auth::user(), $workOrder), 404);
    }
}

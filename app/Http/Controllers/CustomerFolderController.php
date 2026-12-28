<?php

namespace App\Http\Controllers;

use App\Http\Requests\RenameCustomerFolderItemRequest;
use App\Http\Requests\StoreCustomerFileRequest;
use App\Http\Requests\StoreCustomerFolderRequest;
use App\Http\Requests\UpdateCustomerFolderPermissionsRequest;
use App\Models\Customer;
use App\Models\CustomerFolderItem;
use App\Models\CustomerFolderPermission;
use App\Models\User;
use App\Support\CustomerDriveDisk;
use App\Support\CustomerFolderManager;
use App\Support\FolderPermissionResolver;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CustomerFolderController extends Controller
{
    public function __construct(
        private readonly CustomerDriveDisk $drive,
        private readonly CustomerFolderManager $manager,
        private readonly FolderPermissionResolver $resolver,
    ) {}

    public function index(Customer $customer): View
    {
        return $this->folderView($customer, $this->manager->rootFor($customer));
    }

    public function show(Customer $customer, CustomerFolderItem $folder): View
    {
        $this->assertItemBelongsToCustomer($customer, $folder);
        abort_unless($folder->isFolder(), 404);

        return $this->folderView($customer, $folder);
    }

    public function storeFolder(StoreCustomerFolderRequest $request, Customer $customer): RedirectResponse
    {
        $parent = $this->resolveParent($customer, $request->integer('parent_id'));
        Gate::authorize('createWithin', $parent);

        try {
            $this->manager->createFolder($customer, $parent, $request->string('name')->toString(), $request->user());
        } catch (QueryException $exception) {
            $this->throwDuplicateNameValidationException($exception);
        }

        return back()->with('status', 'Cartella creata.');
    }

    public function storeFile(StoreCustomerFileRequest $request, Customer $customer): RedirectResponse
    {
        $parent = $this->resolveParent($customer, $request->integer('parent_id'));
        Gate::authorize('createWithin', $parent);
        $uploadedFile = $request->file('file');
        $name = $request->filled('name') ? $request->string('name')->toString() : $uploadedFile->getClientOriginalName();

        if (mb_strlen($name) > 255 || trim($name) === '') {
            throw ValidationException::withMessages(['name' => 'Il nome del file non è valido o supera 255 caratteri.']);
        }

        $stored = $this->drive->store($customer, $uploadedFile);

        try {
            $this->manager->createFile($customer, $parent, $name, $stored, $request->user());
        } catch (Throwable $exception) {
            $this->drive->delete($customer, $stored['disk_filename']);

            if ($exception instanceof QueryException) {
                $this->throwDuplicateNameValidationException($exception);
            }

            throw $exception;
        }

        return back()->with('status', 'File caricato.');
    }

    public function download(Customer $customer, CustomerFolderItem $item): StreamedResponse
    {
        $this->assertItemBelongsToCustomer($customer, $item);
        abort_unless($item->isFile() && filled($item->disk_filename), 404);
        Gate::authorize('view', $item);
        abort_unless($this->drive->forCustomer($customer)->exists($item->disk_filename), 404);

        return $this->drive->forCustomer($customer)->download($item->disk_filename, $item->name);
    }

    public function rename(RenameCustomerFolderItemRequest $request, Customer $customer, CustomerFolderItem $item): RedirectResponse
    {
        $this->assertItemBelongsToCustomer($customer, $item);
        Gate::authorize('update', $item);

        try {
            $this->manager->rename($item, $request->string('name')->toString());
        } catch (QueryException $exception) {
            $this->throwDuplicateNameValidationException($exception);
        }

        return back()->with('status', 'Elemento rinominato.');
    }

    public function destroy(Customer $customer, CustomerFolderItem $item): RedirectResponse
    {
        $this->assertItemBelongsToCustomer($customer, $item);
        Gate::authorize('delete', $item);
        $this->manager->trash($item, request()->user());

        return redirect()->route('customer-folders.index', $customer)->with('status', 'Elemento spostato nel cestino.');
    }

    public function trash(Customer $customer): View
    {
        $root = $this->manager->rootFor($customer);
        Gate::authorize('managePermissions', $root);

        $trashedItems = CustomerFolderItem::onlyTrashed()
            ->where('customer_id', $customer->id)
            ->where('is_root', false)
            ->with(['deleter', 'parentWithTrashed'])
            ->orderByDesc('deleted_at')
            ->get();

        return view('customer-folders.trash', [
            'customer' => $customer,
            'items' => $trashedItems->filter(fn (CustomerFolderItem $item): bool => ! $item->parentWithTrashed?->trashed())->values(),
        ]);
    }

    public function restore(Customer $customer, CustomerFolderItem $item): RedirectResponse
    {
        $this->assertItemBelongsToCustomer($customer, $item);
        Gate::authorize('restore', $item);
        $this->manager->restore($item);

        return back()->with('status', 'Elemento ripristinato.');
    }

    public function forceDestroy(Customer $customer, CustomerFolderItem $item): RedirectResponse
    {
        $this->assertItemBelongsToCustomer($customer, $item);
        Gate::authorize('forceDelete', $item);
        $this->manager->forceDelete($item);

        return back()->with('status', 'Elemento eliminato definitivamente.');
    }

    public function permissions(Customer $customer, CustomerFolderItem $item): View
    {
        $this->assertItemBelongsToCustomer($customer, $item);
        Gate::authorize('managePermissions', $item);

        return view('customer-folders.permissions', [
            'customer' => $customer,
            'item' => $item,
            'users' => User::query()->where('role', '!=', 'root')->orderBy('name')->get(['id', 'name', 'email']),
            'roles' => Role::query()->orderBy('name')->get(['id', 'name']),
            'currentGrants' => $item->permissions->keyBy(fn (CustomerFolderPermission $permission): string => "{$permission->grantee_type}:{$permission->grantee_id}"),
        ]);
    }

    public function updatePermissions(UpdateCustomerFolderPermissionsRequest $request, Customer $customer, CustomerFolderItem $item): RedirectResponse
    {
        $this->assertItemBelongsToCustomer($customer, $item);
        Gate::authorize('managePermissions', $item);
        $grants = collect($request->validated('grants', []))->filter(fn (array $grant): bool => filled($grant['level'] ?? null));

        foreach ($grants as $index => $grant) {
            $exists = $grant['type'] === 'user'
                ? User::query()->whereKey($grant['id'])->where('role', '!=', 'root')->exists()
                : Role::query()->whereKey($grant['id'])->exists();

            if (! $exists) {
                throw ValidationException::withMessages(["grants.{$index}.id" => 'Utente o ruolo non valido.']);
            }
        }

        DB::transaction(function () use ($item, $grants, $request): void {
            $item->permissions()->delete();

            foreach ($grants as $grant) {
                $item->permissions()->create([
                    'grantee_type' => $grant['type'],
                    'grantee_id' => $grant['id'],
                    'level' => $grant['level'],
                    'granted_by' => $request->user()->id,
                ]);
            }
        });

        return back()->with('status', 'Permessi aggiornati.');
    }

    private function folderView(Customer $customer, CustomerFolderItem $folder): View
    {
        $this->assertItemBelongsToCustomer($customer, $folder);
        Gate::authorize('view', $folder);
        $items = $folder->children()->orderByRaw("CASE WHEN type = 'folder' THEN 0 ELSE 1 END")->orderBy('name')->get();

        if (! request()->user()->isRoot()) {
            $items = $items->filter(fn (CustomerFolderItem $item): bool => $this->resolver->can(request()->user(), $item, 'view'))->values();
        }

        return view('customer-folders.index', [
            'customer' => $customer,
            'root' => $this->manager->rootFor($customer),
            'folder' => $folder,
            'items' => $items,
            'breadcrumb' => $folder->breadcrumb(),
        ]);
    }

    private function resolveParent(Customer $customer, int $parentId): CustomerFolderItem
    {
        if ($parentId === 0) {
            return $this->manager->rootFor($customer);
        }

        $parent = CustomerFolderItem::query()->findOrFail($parentId);
        $this->manager->assertValidParent($customer, $parent);

        return $parent;
    }

    private function assertItemBelongsToCustomer(Customer $customer, CustomerFolderItem $item): void
    {
        abort_if($item->customer_id !== $customer->id, 404);
    }

    private function throwDuplicateNameValidationException(QueryException $exception): never
    {
        if (str_contains(strtolower($exception->getMessage()), 'unique')) {
            throw ValidationException::withMessages(['name' => 'Esiste già un elemento con questo nome nella cartella.']);
        }

        throw $exception;
    }
}

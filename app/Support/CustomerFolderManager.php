<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\CustomerFolderItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomerFolderManager
{
    public function __construct(private readonly CustomerDriveDisk $drive) {}

    public function rootFor(Customer $customer): CustomerFolderItem
    {
        return CustomerFolderItem::query()->firstOrCreate(
            ['customer_id' => $customer->id, 'root_marker' => true],
            [
                'parent_id' => null,
                'type' => 'folder',
                'name' => 'Cartelle',
                'is_root' => true,
            ],
        );
    }

    public function normalizedName(string $name): string
    {
        $normalizedName = Str::lower(Str::squish($name));
        abort_if($normalizedName === '' || in_array($normalizedName, ['.', '..'], true), 422, 'Nome non valido.');

        return $normalizedName;
    }

    public function assertValidParent(Customer $customer, CustomerFolderItem $parent): void
    {
        abort_if($parent->customer_id !== $customer->id || ! $parent->isFolder() || $parent->trashed(), 404);
    }

    public function createFolder(Customer $customer, CustomerFolderItem $parent, string $name, ?User $creator): CustomerFolderItem
    {
        $this->assertValidParent($customer, $parent);
        $normalizedName = $this->normalizedName($name);

        return CustomerFolderItem::query()->create([
            'customer_id' => $customer->id,
            'parent_id' => $parent->id,
            'type' => 'folder',
            'name' => Str::squish($name),
            'normalized_name' => $normalizedName,
            'active_name' => $normalizedName,
            'created_by' => $creator?->id,
        ]);
    }

    /** @param array{disk_filename: string, mime_type: string, size_bytes: int, extension: string} $stored */
    public function createFile(Customer $customer, CustomerFolderItem $parent, string $name, array $stored, ?User $creator): CustomerFolderItem
    {
        $this->assertValidParent($customer, $parent);
        $normalizedName = $this->normalizedName($name);

        return CustomerFolderItem::query()->create([
            'customer_id' => $customer->id,
            'parent_id' => $parent->id,
            'type' => 'file',
            'name' => Str::squish($name),
            'normalized_name' => $normalizedName,
            'active_name' => $normalizedName,
            'disk_filename' => $stored['disk_filename'],
            'mime_type' => $stored['mime_type'],
            'size_bytes' => $stored['size_bytes'],
            'original_extension' => $stored['extension'],
            'created_by' => $creator?->id,
        ]);
    }

    /**
     * Come resolvePath(), ma non crea nulla - torna null se la catena non
     * esiste (ancora). Usata per collegare la pagina del report al
     * documento già archiviato, senza il rischio di crearne uno vuoto solo
     * guardandolo (es. un report mai inviato non ha ancora nulla da
     * mostrare).
     *
     * @param  list<string>  $segments
     */
    public function findPath(Customer $customer, array $segments): ?CustomerFolderItem
    {
        $parent = $this->rootFor($customer);

        foreach ($segments as $segment) {
            $normalizedName = $this->normalizedName($segment);
            $parent = CustomerFolderItem::query()
                ->where('parent_id', $parent->id)
                ->where('type', 'folder')
                ->where('active_name', $normalizedName)
                ->first();

            if ($parent === null) {
                return null;
            }
        }

        return $parent;
    }

    /**
     * Trova (creando quelle mancanti) la catena di sottocartelle sotto la
     * radice del cliente - es. ['Report', 'Business Insight', '2026'].
     * Usata per predisporre il repository documentale ufficiale del
     * cliente senza che un umano debba crearlo a mano.
     *
     * @param  list<string>  $segments
     */
    public function resolvePath(Customer $customer, array $segments, ?User $creator = null): CustomerFolderItem
    {
        return $this->resolvePathFrom($customer, $this->rootFor($customer), $segments, $creator);
    }

    /** @param list<string> $segments */
    public function resolvePathFrom(Customer $customer, CustomerFolderItem $parent, array $segments, ?User $creator = null): CustomerFolderItem
    {
        $this->assertValidParent($customer, $parent);

        foreach ($segments as $segment) {
            $normalizedName = $this->normalizedName($segment);
            $existing = CustomerFolderItem::query()
                ->where('parent_id', $parent->id)
                ->where('type', 'folder')
                ->where('active_name', $normalizedName)
                ->first();

            if ($existing === null) {
                // Bug latente trovato durante il collaudo finale (10/09/2026):
                // il vincolo unico (parent_id, active_name) non distingue
                // file da cartelle - se il cliente ha già un FILE con questo
                // nome esatto nella stessa cartella, createFolder() lo
                // scopriva solo dal QueryException del database, un errore
                // 500 grezzo invece di un messaggio comprensibile. Qui il
                // controllo avviene PRIMA dell'insert.
                $this->assertNameAvailableForFolder($parent->id, $normalizedName, $segment);
            }

            $parent = $existing ?? $this->createFolder($customer, $parent, $segment, $creator);
        }

        return $parent;
    }

    /**
     * Salva un file generato automaticamente (es. l'archiviazione del
     * Business Insight Report) in una cartella. Se esiste già un file con
     * lo stesso nome, ne SOSTITUISCE il contenuto invece di crearne una
     * copia - "Non voglio copie duplicate", il repository resta unico.
     *
     * @param  array{disk_filename: string, mime_type: string, size_bytes: int, extension: string}  $stored
     */
    public function putFile(Customer $customer, CustomerFolderItem $parent, string $name, array $stored, ?User $creator = null): CustomerFolderItem
    {
        $this->assertValidParent($customer, $parent);
        $normalizedName = $this->normalizedName($name);

        $existing = CustomerFolderItem::query()
            ->where('parent_id', $parent->id)
            ->where('type', 'file')
            ->where('active_name', $normalizedName)
            ->first();

        if ($existing) {
            $oldDiskFilename = $existing->disk_filename;
            $existing->update([
                'disk_filename' => $stored['disk_filename'],
                'mime_type' => $stored['mime_type'],
                'size_bytes' => $stored['size_bytes'],
                'original_extension' => $stored['extension'],
            ]);
            if (filled($oldDiskFilename) && $oldDiskFilename !== $stored['disk_filename']) {
                $this->drive->delete($customer, $oldDiskFilename);
            }

            return $existing;
        }

        // Stesso controllo di resolvePath(): se esiste già una CARTELLA con
        // questo nome esatto, non tentare l'insert - fallirebbe comunque sul
        // vincolo unico del database, ma con un errore grezzo.
        $this->assertNameAvailableForFile($parent->id, $normalizedName, $name);

        return $this->createFile($customer, $parent, $name, $stored, $creator);
    }

    /**
     * @throws \DomainException se esiste già una cartella con questo nome
     *                          nella stessa cartella (conflitto raro ma
     *                          possibile: es. un cliente che ha creato a
     *                          mano una cartella chiamata "Report" nella
     *                          root, prima che l'archiviazione automatica
     *                          provasse a crearne una omonima).
     */
    private function assertNameAvailableForFolder(int $parentId, string $normalizedName, string $originalName): void
    {
        $conflict = CustomerFolderItem::query()
            ->where('parent_id', $parentId)
            ->where('type', 'file')
            ->where('active_name', $normalizedName)
            ->exists();

        if ($conflict) {
            throw new \DomainException("Impossibile creare la cartella \"{$originalName}\": esiste già un file con questo nome nella stessa posizione.");
        }
    }

    /**
     * @throws \DomainException se esiste già una cartella con questo nome
     *                          nella stessa cartella.
     */
    private function assertNameAvailableForFile(int $parentId, string $normalizedName, string $originalName): void
    {
        $conflict = CustomerFolderItem::query()
            ->where('parent_id', $parentId)
            ->where('type', 'folder')
            ->where('active_name', $normalizedName)
            ->exists();

        if ($conflict) {
            throw new \DomainException("Impossibile salvare il file \"{$originalName}\": esiste già una cartella con questo nome nella stessa posizione.");
        }
    }

    public function rename(CustomerFolderItem $item, string $name): void
    {
        abort_if($item->is_root, 409, 'La cartella principale non può essere rinominata.');
        $normalizedName = $this->normalizedName($name);
        $item->update([
            'name' => Str::squish($name),
            'normalized_name' => $normalizedName,
            'active_name' => $normalizedName,
        ]);
    }

    public function trash(CustomerFolderItem $item, User $user): void
    {
        abort_if($item->is_root, 409, 'La cartella principale non può essere eliminata.');
        $ids = $this->subtree($item)->pluck('id');

        DB::transaction(function () use ($ids, $user): void {
            CustomerFolderItem::query()->whereKey($ids)->update([
                'active_name' => null,
                'deleted_by' => $user->id,
                'deleted_at' => now(),
            ]);
        });
    }

    public function restore(CustomerFolderItem $item): void
    {
        abort_if($item->is_root || ! $item->trashed(), 409);
        $items = $this->subtree($item);
        $restoringIds = $items->pluck('id');

        foreach ($items as $candidate) {
            $conflict = CustomerFolderItem::query()
                ->where('parent_id', $candidate->parent_id)
                ->where('active_name', $candidate->normalized_name)
                ->whereNotIn('id', $restoringIds)
                ->exists();
            abort_if($conflict, 409, "Esiste già un elemento chiamato {$candidate->name}.");
        }

        DB::transaction(function () use ($items): void {
            foreach ($items as $candidate) {
                CustomerFolderItem::withTrashed()->whereKey($candidate->id)->update([
                    'active_name' => $candidate->normalized_name,
                    'deleted_by' => null,
                    'deleted_at' => null,
                ]);
            }
        });
    }

    public function forceDelete(CustomerFolderItem $item): void
    {
        abort_if($item->is_root, 409);
        $items = $this->subtree($item);
        $customer = $item->customer;

        foreach ($items->where('type', 'file') as $file) {
            if (filled($file->disk_filename)) {
                $this->drive->delete($customer, $file->disk_filename);
            }
        }

        $item->forceDelete();
    }

    /** @return Collection<int, CustomerFolderItem> */
    private function subtree(CustomerFolderItem $item): Collection
    {
        $items = new Collection([$item]);
        $pendingIds = [$item->id];

        while ($pendingIds !== []) {
            $children = CustomerFolderItem::withTrashed()->whereIn('parent_id', $pendingIds)->get();
            $newIds = $children->pluck('id')->diff($items->pluck('id'))->values()->all();
            $items = $items->concat($children)->unique('id')->values();
            $pendingIds = $newIds;
        }

        return $items;
    }
}

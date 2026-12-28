<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CustomerDriveDisk
{
    public function forCustomer(Customer $customer): FilesystemAdapter
    {
        $basePath = rtrim((string) config('filesystems.customer_drive_root'), '/\\');

        return Storage::build([
            'driver' => 'local',
            'root' => "{$basePath}/{$customer->id}/drive",
            'throw' => true,
        ]);
    }

    /** @return array{disk_filename: string, mime_type: string, size_bytes: int, extension: string} */
    public function store(Customer $customer, UploadedFile $file): array
    {
        $diskFilename = (string) Str::uuid();
        $stored = $this->forCustomer($customer)->putFileAs('', $file, $diskFilename);

        if ($stored === false) {
            throw new \RuntimeException('Impossibile salvare il file sul disco.');
        }

        return [
            'disk_filename' => $diskFilename,
            'mime_type' => (string) $file->getMimeType(),
            'size_bytes' => (int) $file->getSize(),
            'extension' => strtolower($file->getClientOriginalExtension()),
        ];
    }

    /**
     * Come store(), ma per contenuto generato dal codice (es. il documento
     * HTML del Business Insight Report) invece che per un file caricato
     * dall'utente - stesso nome fisico UUID, nessun percorso esterno.
     *
     * @return array{disk_filename: string, mime_type: string, size_bytes: int, extension: string}
     */
    public function putContents(Customer $customer, string $contents, string $extension, string $mimeType): array
    {
        $diskFilename = (string) Str::uuid();
        $this->forCustomer($customer)->put($diskFilename, $contents);

        return [
            'disk_filename' => $diskFilename,
            'mime_type' => $mimeType,
            'size_bytes' => strlen($contents),
            'extension' => strtolower($extension),
        ];
    }

    public function delete(Customer $customer, string $diskFilename): void
    {
        if (! Str::isUuid($diskFilename)) {
            throw new \InvalidArgumentException('Nome fisico del file non valido.');
        }

        $this->forCustomer($customer)->delete($diskFilename);
    }
}

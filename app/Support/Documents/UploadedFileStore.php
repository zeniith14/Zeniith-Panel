<?php

namespace App\Support\Documents;

use App\Enums\DocumentVersionStatus;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Salva un file caricato come nuova versione di un documento, con un nome casuale. */
final class UploadedFileStore
{
    public function addVersion(Document $document, UploadedFile $file, User $user): DocumentVersion
    {
        $contents = file_get_contents($file->getRealPath());
        $disk = (string) config('documents.disk');
        $path = sprintf('uploads/%d/%s.%s', $document->id, Str::random(40), strtolower($file->getClientOriginalExtension()));

        if (! Storage::disk($disk)->put($path, $contents)) {
            throw new RuntimeException('Il file non si è potuto salvare.');
        }

        return DB::transaction(function () use ($document, $file, $user, $contents, $disk, $path): DocumentVersion {
            $current = Document::query()->lockForUpdate()->findOrFail($document->id);
            $number = (int) $current->versions()->max('version_number');
            $current->versions()->where('status', DocumentVersionStatus::Active)->update(['status' => DocumentVersionStatus::Superseded]);

            $version = $current->versions()->create([
                'version_number' => $number + 1,
                'status' => DocumentVersionStatus::Active,
                'disk' => $disk,
                'path' => $path,
                'checksum' => hash('sha256', $contents),
                'size_bytes' => strlen($contents),
                'generated_by_id' => $user->id,
                'generated_at' => now(),
                'parameters' => ['uploaded' => true, 'original_filename' => $file->getClientOriginalName()],
            ]);
            $current->update(['path' => $path]);

            return $version;
        });
    }
}

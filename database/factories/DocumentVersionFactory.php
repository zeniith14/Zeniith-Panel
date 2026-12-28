<?php

namespace Database\Factories;

use App\Enums\DocumentVersionStatus;
use App\Models\Document;
use App\Models\DocumentVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentVersion>
 */
class DocumentVersionFactory extends Factory
{
    protected $model = DocumentVersion::class;

    public function definition(): array
    {
        return [
            'document_id' => Document::factory(),
            'version_number' => 1,
            'status' => DocumentVersionStatus::Active,
            'path' => 'contracts/test/'.fake()->uuid().'.pdf',
            'checksum' => hash('sha256', fake()->uuid()),
            'size_bytes' => 1024,
            'generated_at' => now(),
        ];
    }
}

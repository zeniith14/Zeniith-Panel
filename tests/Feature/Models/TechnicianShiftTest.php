<?php

namespace Tests\Feature\Models;

use App\Models\TechnicianShift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TechnicianShiftTest extends TestCase
{
    use RefreshDatabase;

    public function test_technician_can_start_a_shift_with_signature_and_presence_photo(): void
    {
        Storage::fake();
        $technician = User::factory()->create();

        $this->actingAs($technician)->post('/api/technician/shift/start', [
            'signature' => 'data:image/png;base64,test',
            'photo' => UploadedFile::fake()->createWithContent('presence.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScL9WQAAAABJRU5ErkJggg==')),
        ])->assertCreated();

        $this->assertDatabaseHas('technician_shifts', ['user_id' => $technician->id]);
        $this->assertNotNull(TechnicianShift::query()->first()?->presence_photo_path);
    }
}

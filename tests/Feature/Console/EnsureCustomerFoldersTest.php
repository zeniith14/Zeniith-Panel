<?php

namespace Tests\Feature\Console;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EnsureCustomerFoldersTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_a_folder_for_every_customer(): void
    {
        Storage::fake('local');
        $customers = Customer::factory()->count(3)->create();
        // Simula clienti creati prima che questa funzionalità esistesse:
        // la cartella (che l'observer avrebbe già creato) non c'è.
        foreach ($customers as $customer) {
            Storage::disk('local')->deleteDirectory("customers/{$customer->id}");
        }

        $this->artisan('customers:ensure-folders')->assertSuccessful();

        foreach ($customers as $customer) {
            Storage::disk('local')->assertExists("customers/{$customer->id}");
        }
    }
}

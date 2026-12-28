<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerObserverTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_customer_creates_its_folder(): void
    {
        Storage::fake('local');

        $customer = Customer::factory()->create();

        Storage::disk('local')->assertExists("customers/{$customer->id}");
    }
}

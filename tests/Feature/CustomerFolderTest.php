<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Support\CustomerFolder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerFolderTest extends TestCase
{
    use RefreshDatabase;

    private function folder(): CustomerFolder
    {
        return app(CustomerFolder::class);
    }

    public function test_ensure_creates_the_folder_named_after_the_customer_id(): void
    {
        Storage::fake('local');
        $customer = Customer::factory()->create();

        $this->folder()->ensure($customer);

        Storage::disk('local')->assertExists("customers/{$customer->id}");
    }

    public function test_ensure_is_safe_to_call_twice(): void
    {
        Storage::fake('local');
        $customer = Customer::factory()->create();

        $this->folder()->ensure($customer);
        $this->folder()->ensure($customer);

        Storage::disk('local')->assertExists("customers/{$customer->id}");
    }

    public function test_delete_if_empty_removes_a_folder_with_nothing_in_it(): void
    {
        Storage::fake('local');
        $customer = Customer::factory()->create();
        $this->folder()->ensure($customer);

        $this->folder()->deleteIfEmpty($customer);

        Storage::disk('local')->assertMissing("customers/{$customer->id}");
    }

    public function test_delete_if_empty_keeps_a_folder_with_a_file_inside(): void
    {
        Storage::fake('local');
        $customer = Customer::factory()->create();
        $this->folder()->ensure($customer);
        Storage::disk('local')->put("customers/{$customer->id}/contratto.pdf", 'contenuto');

        $this->folder()->deleteIfEmpty($customer);

        Storage::disk('local')->assertExists("customers/{$customer->id}/contratto.pdf");
    }

    public function test_delete_if_empty_does_nothing_when_the_folder_never_existed(): void
    {
        Storage::fake('local');
        $customer = Customer::factory()->create();

        // Non deve lanciare eccezioni anche se non è mai stata creata.
        $this->folder()->deleteIfEmpty($customer);

        $this->addToAssertionCount(1);
    }
}

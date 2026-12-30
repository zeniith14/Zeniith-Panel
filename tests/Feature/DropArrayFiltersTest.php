<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DropArrayFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_written_as_a_list_is_ignored_instead_of_breaking_the_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'root']));

        $this->get(route('documents.index').'?q[]=a')->assertOk();
        $this->get(route('store.index').'?search[]=a')->assertOk();
    }
}

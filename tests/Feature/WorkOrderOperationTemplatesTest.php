<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkOrderOperationTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_can_create_a_work_order_operation_template(): void
    {
        $this->withoutMiddleware();
        $root = User::factory()->create(['role' => 'root']);

        $this->actingAs($root)->post(route('settings.work-order-operation-templates.store'), [
            'name' => 'Installazione FTTH',
            'physical_tests' => ['Segnale ottico'],
            'functional_tests' => ['Navigazione Internet'],
            'materials' => [['name' => 'ONT', 'quantity' => '1', 'is_required' => true]],
            'requires_customer_confirmation' => true,
            'is_active' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('work_order_operation_templates', ['name' => 'Installazione FTTH']);
        $this->assertDatabaseHas('work_order_operation_materials', ['name' => 'ONT']);
    }
}

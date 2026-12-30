<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Approvals\Models\Category;
use Tests\TestCase;

class ApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_named_approver_decides_once_and_never_on_own_requests(): void
    {
        $boss = User::factory()->create(['role' => 'root']);
        $worker = User::factory()->create();
        $worker->givePermissionTo('approvals.use');
        $this->actingAs($boss)->post(route('approvals.categories.store'), ['name' => 'Acquisti', 'approver_id' => $boss->id, 'is_active' => 1]);
        $category = Category::query()->sole();
        $this->post(route('approvals.store'), ['approval_category_id' => $category->id, 'title' => 'Mia'])->assertSessionHasErrors('approval_category_id');

        $this->actingAs($worker)->post(route('approvals.store'), ['approval_category_id' => $category->id, 'title' => 'Monitor', 'amount' => '150'])->assertSessionHasNoErrors();
        $request = ApprovalRequest::query()->sole();
        $this->post(route('approvals.decide', $request->id), ['status' => 'approved'])->assertForbidden();
        $this->post(route('approvals.categories.store'), [])->assertForbidden();

        $this->actingAs($boss)->get(route('approvals.index'))->assertOk()->assertSee('Da decidere');
        $this->post(route('approvals.decide', $request->id), ['status' => 'approved', 'answer' => 'Va bene'])->assertSessionHasNoErrors();
        $this->post(route('approvals.decide', $request->id), ['status' => 'refused'])->assertSessionHasErrors('status');
        $this->actingAs($worker)->post(route('approvals.withdraw', $request->id));
        $this->assertSame('approved', $request->fresh()->status);
    }
}

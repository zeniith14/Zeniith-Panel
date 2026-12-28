<?php

namespace Tests\Feature;

use App\Models\SiteAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Modules\IspNetwork\Models\IpAddress;
use Modules\IspNetwork\Models\IpAssignment;
use Modules\IspNetwork\Services\IpAssignmentService;
use Modules\IspProvisioning\Services\ProvisioningLifecycleService;
use Tests\TestCase;

class IpAssignmentServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigning_marks_the_address_assigned_and_links_the_service(): void
    {
        $assignment = SiteAssignment::factory()->create(['ip_assignment_id' => null, 'status' => 'pending']);
        $address = IpAddress::factory()->create(['status' => 'free']);

        $ip = app(IpAssignmentService::class)->assign($assignment, 'static_ip', $address->id);

        $this->assertSame('assigned', $address->fresh()->status);
        $this->assertSame($ip->id, $assignment->fresh()->ip_assignment_id);
        $this->assertSame($assignment->id, $ip->site_assignment_id);
    }

    public function test_an_address_already_assigned_cannot_be_assigned_again(): void
    {
        $address = IpAddress::factory()->create(['status' => 'free']);
        $service = app(IpAssignmentService::class);
        $service->assign(SiteAssignment::factory()->create(['ip_assignment_id' => null]), 'static_ip', $address->id);

        $this->expectException(ValidationException::class);
        $service->assign(SiteAssignment::factory()->create(['ip_assignment_id' => null]), 'static_ip', $address->id);
    }

    public function test_a_service_cannot_hold_two_active_ips(): void
    {
        $assignment = SiteAssignment::factory()->create(['ip_assignment_id' => null]);
        $service = app(IpAssignmentService::class);
        $service->assign($assignment, 'static_ip', IpAddress::factory()->create(['status' => 'free'])->id);

        $this->expectException(ValidationException::class);
        $service->assign($assignment, 'static_ip', IpAddress::factory()->create(['status' => 'free'])->id);
    }

    public function test_release_frees_the_address_and_is_idempotent(): void
    {
        $address = IpAddress::factory()->create(['status' => 'free']);
        $service = app(IpAssignmentService::class);
        $ip = $service->assign(SiteAssignment::factory()->create(['ip_assignment_id' => null]), 'static_ip', $address->id);

        $service->release($ip);
        $service->release($ip);

        $this->assertSame('free', $address->fresh()->status);
        $this->assertSame('released', $ip->fresh()->status);
        $this->assertNotNull($ip->fresh()->released_at);
    }

    public function test_terminating_a_service_releases_its_ip_automatically(): void
    {
        Queue::fake();
        $address = IpAddress::factory()->create(['status' => 'free']);
        $assignment = SiteAssignment::factory()->create(['ip_assignment_id' => null, 'status' => 'active']);
        $ip = app(IpAssignmentService::class)->assign($assignment, 'static_ip', $address->id);

        app(ProvisioningLifecycleService::class)->transition($assignment, 'released', User::factory()->create(), 'Cessazione');

        $this->assertSame('released', $ip->fresh()->status);
        $this->assertSame('free', $address->fresh()->status);
        $this->assertSame(1, IpAssignment::query()->where('status', 'released')->count());
    }
}

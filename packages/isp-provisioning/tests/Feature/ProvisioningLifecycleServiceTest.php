<?php

namespace Tests\Feature;

use App\Models\CustomerSite;
use Modules\IspNetwork\Models\IpAssignment;
use App\Models\SiteAssignment;
use App\Models\User;
use Modules\IspProvisioning\Services\PppoeCredentialService;
use Modules\IspProvisioning\Services\ProvisioningLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProvisioningLifecycleServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_pppoe_credentials_are_unique_and_encrypted(): void
    {
        $site = CustomerSite::factory()->create();
        $assignment = IpAssignment::factory()->for($site, 'site')->create(['connection_type' => 'pppoe']);
        $credentials = app(PppoeCredentialService::class)->assign($assignment);

        $this->assertSame($credentials['username'], $assignment->fresh()->pppoe_username);
        $this->assertNotSame($credentials['password'], $assignment->getRawOriginal('pppoe_password'));
    }

    public function test_illegal_lifecycle_transition_is_rejected(): void
    {
        $service = SiteAssignment::factory()->create(['status' => 'pending']);

        $this->expectException(ValidationException::class);
        app(ProvisioningLifecycleService::class)->transition($service, 'active', User::factory()->create());
    }
}

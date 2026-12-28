<?php

namespace Tests\Feature;

use Tests\TestCase;

class TechnicianMobileCorsTest extends TestCase
{
    public function test_capacitor_android_origin_can_call_the_technician_login_api(): void
    {
        $response = $this->call('OPTIONS', '/api/technician/auth/login', [], [], [], [
            'HTTP_ORIGIN' => 'https://localhost',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type',
        ]);

        $response->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://localhost')
            ->assertHeader('Access-Control-Allow-Methods', 'POST');
    }
}

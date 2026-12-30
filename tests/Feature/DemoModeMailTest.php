<?php

namespace Tests\Feature;

use Illuminate\Support\Env;
use Tests\TestCase;

/** La demo si decide all'avvio dell'app, quindi qui la si accende prima. */
class DemoModeMailTest extends TestCase
{
    protected function setUp(): void
    {
        Env::getRepository()->set('DEMO_MODE', 'true');

        parent::setUp();
    }

    protected function tearDown(): void
    {
        Env::getRepository()->clear('DEMO_MODE');

        parent::tearDown();
    }

    public function test_the_demo_never_sends_real_email(): void
    {
        $this->assertTrue(config('demo.enabled'));
        $this->assertSame('array', config('mail.default'));
    }
}

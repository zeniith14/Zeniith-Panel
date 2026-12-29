<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Modules\Sales\Models\AcceptanceLink;
use Tests\TestCase;

class DisplayTimezoneTest extends TestCase
{
    public function test_times_are_shown_in_the_display_timezone_without_changing_the_value(): void
    {
        config(['app.display_timezone' => 'Europe/Rome']);
        $stored = Carbon::parse('2026-07-15 23:30:00', 'UTC');

        $this->assertSame('16/07/2026 01:30', $stored->toDisplayTimezone()->format('d/m/Y H:i'));
        $this->assertSame('2026-07-15 23:30:00 UTC', $stored->format('Y-m-d H:i:s T'));
    }

    public function test_the_display_timezone_can_be_changed(): void
    {
        config(['app.display_timezone' => 'UTC']);

        $this->assertSame('23:30', Carbon::parse('2026-07-15 23:30:00', 'UTC')->toDisplayTimezone()->format('H:i'));
    }

    public function test_the_acceptance_of_a_quote_is_dated_in_the_display_timezone(): void
    {
        config(['app.display_timezone' => 'Europe/Rome']);
        $link = (new AcceptanceLink)->forceFill([
            'decision' => AcceptanceLink::ACCEPTED,
            'signer_name' => 'Mario Prova',
            'decided_at' => '2026-12-28 23:10:00',
        ]);

        $this->assertSame('Accettato da Mario Prova il 29/12/2026 00:10', $link->stateLabel());
    }
}

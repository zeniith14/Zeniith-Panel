<?php

namespace Tests\Unit;

use App\Services\Documents\MissingPlaceholderDataException;
use App\Services\Documents\PlaceholderRenderer;
use App\Services\Documents\SafeFormulaEvaluator;
use App\Support\Documents\HtmlSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlaceholderRendererTest extends TestCase
{
    use RefreshDatabase;

    private function renderer(): PlaceholderRenderer
    {
        return new PlaceholderRenderer(new HtmlSanitizer, new SafeFormulaEvaluator);
    }

    public function test_it_replaces_placeholders_from_the_context_tolerating_whitespace(): void
    {
        $html = $this->renderer()->render('<p>{{customer.name}} / {{ site.name }}</p>', [
            'customer' => ['name' => 'Acme'],
            'site' => ['name' => 'Sede Nord'],
        ]);

        $this->assertSame('<p>Acme / Sede Nord</p>', $html);
    }

    public function test_values_are_html_escaped(): void
    {
        $html = $this->renderer()->render('{{customer.name}}', ['customer' => ['name' => '<script>alert(1)</script>Acme']]);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_template_html_is_sanitized_before_rendering(): void
    {
        $html = $this->renderer()->render('<p onclick="x()">Ciao</p><script>evil()</script><iframe src="x"></iframe>{{customer.name}}', ['customer' => ['name' => 'Acme']]);

        $this->assertSame('<p>Ciao</p>Acme', $html);
    }

    public function test_missing_required_data_and_unknown_tags_are_reported_together(): void
    {
        try {
            $this->renderer()->render('{{customer.name}} {{nope.tag}}', ['customer' => ['name' => '']]);
            $this->fail('Expected exception');
        } catch (MissingPlaceholderDataException $e) {
            $this->assertSame(['customer.name'], $e->missing);
            $this->assertSame(['nope.tag'], $e->unknown);
        }
    }

    public function test_optional_placeholders_render_empty_when_missing(): void
    {
        $this->assertSame('X', $this->renderer()->render('X{{customer.phone}}', ['customer' => []]));
    }
}

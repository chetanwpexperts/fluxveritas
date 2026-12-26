<?php
namespace Tests\Feature;
use Tests\TestCase;
class LandingReadinessTest extends TestCase {
    public function test_landing_matches_current_product_and_deployment(): void {
        config(['app.url'=>'https://example.test']);
        $this->get('/')->assertOk()->assertSee('OutraQHQ')->assertDontSee('Flux')->assertSee('Integrations')->assertSee('Business Intelligence')->assertSee('Business Automation')->assertSee('AI Summaries')->assertSee('MCP Integrations')->assertSee('Connect your tools.')->assertSee('Common problems with AI and automation tools, solved.')->assertSee('Every plan includes every feature')->assertDontSee('digital agencies')->assertSee('Planned native integrations')->assertSee('Paid checkout is not available')->assertSee('Illustrative preview')->assertSee('https://example.test/',false)->assertSee('noindex, nofollow')->assertSee('landing.css')->assertDontSee('No Manager Can Lie')->assertDontSee('fonts.googleapis.com')->assertDontSee('fluxveritas.com');
    }
}

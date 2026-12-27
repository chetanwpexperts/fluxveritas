<?php
namespace Tests\Feature;

use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_privacy_terms_and_deletion_pages_are_public(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('Privacy Policy')->assertSee('info@chetanbuilds.com')->assertSee('Sign in with Google or Facebook');
        $this->get('/terms')->assertOk()->assertSee('Terms of Service')->assertSee('Launch offer');
        $this->get('/data-deletion')->assertOk()->assertSee('Delete my OutraQHQ account');
        $this->get('/')->assertOk()->assertSee('/privacy', false)->assertSee('/terms', false);
        $this->get('/register')->assertOk()->assertSee('you agree to the');
    }
}

<?php
namespace Tests\Feature;

use Tests\TestCase;

class AuthDesignTest extends TestCase
{
    public function test_auth_pages_use_the_branded_layout_and_keep_their_controls(): void
    {
        config(['services.google.client_id' => 'g', 'services.google.client_secret' => 's']);
        $this->get('/login')->assertOk()->assertSee('css/auth.css', false)->assertSee('Let AI work.', false)
            ->assertSee('Sign in')->assertSee('Continue with Google')->assertSee('Forgot password?')->assertSee('Use accessible question');
        $this->get('/register')->assertOk()->assertSee('Create your workspace')->assertSee('Confirm password')->assertSee('you agree to the');
        $this->get('/forgot-password')->assertOk()->assertSee('css/auth.css', false)->assertSee('Send reset link');
        $this->get('/join')->assertOk()->assertSee('css/auth.css', false);
    }
}

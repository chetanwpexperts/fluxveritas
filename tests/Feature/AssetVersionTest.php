<?php
namespace Tests\Feature;

use App\Portal\AssetVersion;
use Tests\TestCase;

class AssetVersionTest extends TestCase
{
    public function test_public_assets_carry_a_content_version(): void
    {
        $hash = substr(md5_file(public_path('css/portal.css')), 0, 12);
        $this->assertStringEndsWith('/css/portal.css?v='.$hash, AssetVersion::url('css/portal.css'));
        $this->assertStringEndsWith('/missing.css', AssetVersion::url('missing.css'));
        $this->get('/login')->assertOk()->assertSee('/css/portal.css?v='.$hash, false);
        $this->get('/')->assertOk()->assertSee('/css/landing.css?v=', false);
    }
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

class PlatformHealthTest extends TestCase
{
    public function test_health_endpoint_returns_success(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_public_landing_page_renders_inertia(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('Welcome', false)->where('appName', config('app.name')));
    }
}


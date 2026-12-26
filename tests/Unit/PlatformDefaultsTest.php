<?php

namespace Tests\Unit;

use Tests\TestCase;

class PlatformDefaultsTest extends TestCase
{
    public function test_application_uses_utc_as_its_default_timezone(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
    }
}

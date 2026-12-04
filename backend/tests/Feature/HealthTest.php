<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_the_application_is_healthy(): void
    {
        $this->get('/up')->assertOk();
    }
}

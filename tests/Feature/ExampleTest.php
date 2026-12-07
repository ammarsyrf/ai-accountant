<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_guest_is_redirected_to_login_and_health_up_returns_ok(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/up')->assertOk();
    }
}

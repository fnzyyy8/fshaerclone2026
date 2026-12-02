<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    public function test_public_password_reset_route_is_disabled(): void
    {
        $this->get('/forgot-password')->assertNotFound();
    }
}

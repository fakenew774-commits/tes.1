<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_login_attempts_from_the_same_ip_are_throttled(): void
    {
        $credentials = [
            'email' => 'unknown@example.test',
            'password' => 'incorrect-password',
        ];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('login'), $credentials)->assertSessionHasErrors('email');
        }

        $this->post(route('login'), $credentials)->assertTooManyRequests();
    }
}

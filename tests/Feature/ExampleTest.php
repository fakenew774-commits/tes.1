<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('login'));
    }

    public function test_login_action_has_a_decorative_icon_and_visible_label(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('data-icon="login" aria-hidden="true"', false)
            ->assertSee('<span>Masuk</span>', false);
    }
}

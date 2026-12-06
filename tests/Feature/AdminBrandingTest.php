<?php

namespace Tests\Feature;

use Tests\TestCase;

class AdminBrandingTest extends TestCase
{
    public function test_platform_and_restaurant_login_pages_use_tableleaf_branding(): void
    {
        foreach (['/platform/login', '/app/login'] as $loginPath) {
            $this->get($loginPath)
                ->assertOk()
                ->assertSee('css/admin-panel.css')
                ->assertSee('images/tableleaf-mark.png')
                ->assertSee('images/tableleaf-admin-login.png')
                ->assertSee('Menu, team, and guest experience in one workspace.');
        }
    }
}

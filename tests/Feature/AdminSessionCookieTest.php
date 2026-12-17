<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The admin must keep its own, host-only session cookie so that signing in to
 * admin.poojago.com never replaces (and so logs out) a poojago.com session.
 */
class AdminSessionCookieTest extends TestCase
{
    public function test_admin_uses_its_own_host_only_session_cookie(): void
    {
        $this->assertSame('poojago_admin_session', config('session.cookie'));
        $this->assertNull(config('session.domain'));
    }

    public function test_website_session_settings_in_env_are_ignored(): void
    {
        $keys = ['SESSION_COOKIE' => 'poojago-session', 'SESSION_DOMAIN' => '.poojago.com'];

        foreach ($keys as $key => $value) {
            $_ENV[$key] = $_SERVER[$key] = $value;
        }

        try {
            $config = require config_path('session.php');
        } finally {
            foreach (array_keys($keys) as $key) {
                unset($_ENV[$key], $_SERVER[$key]);
            }
        }

        $this->assertSame('poojago_admin_session', $config['cookie']);
        $this->assertNull($config['domain']);
    }

    public function test_login_page_sets_the_admin_cookie_without_a_shared_domain(): void
    {
        $response = $this->get(route('admin.login'));

        $response->assertOk();
        $response->assertCookie('poojago_admin_session');

        foreach ($response->headers->getCookies() as $cookie) {
            $this->assertNull($cookie->getDomain(), $cookie->getName() . ' must be host-only');
        }
    }
}

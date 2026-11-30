<?php

namespace Tests\Feature\Display;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithDisplay;
use Tests\TestCase;

/**
 * UseDisplaySessionCookie: requests under /display carry their own session
 * cookie, so the display tab and the admin panel in the same browser never
 * share (or keep alive) one session.
 *
 * The test session driver is shared across requests within one test, so these
 * tests only check which cookie name each request uses, not that the two
 * sessions are really kept apart.
 */
class DisplaySessionCookieTest extends TestCase
{
    use InteractsWithDisplay, RefreshDatabase;

    private string $adminCookie;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpDisplay();
        $this->withoutVite();
        $this->adminCookie = config('session.cookie');
    }

    public function test_the_display_status_poll_uses_the_display_session_cookie(): void
    {
        $this->asDisplay()->get(route('display.status'))
            ->assertOk()
            ->assertCookie($this->adminCookie.'-display')
            ->assertCookieMissing($this->adminCookie);
    }

    public function test_the_display_page_uses_the_display_session_cookie(): void
    {
        $this->asDisplay()->get(route('display.show'))
            ->assertOk()
            ->assertCookie($this->adminCookie.'-display')
            ->assertCookieMissing($this->adminCookie);
    }

    public function test_the_pairing_page_uses_the_display_session_cookie(): void
    {
        $this->get(route('display.pair'))
            ->assertOk()
            ->assertCookie($this->adminCookie.'-display');
    }

    public function test_the_login_page_keeps_the_ordinary_session_cookie(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertCookie($this->adminCookie)
            ->assertCookieMissing($this->adminCookie.'-display');
    }

    public function test_open_display_reads_the_admin_session_not_the_display_one(): void
    {
        $this->unpairDevice();
        $this->actingAs($this->officer);

        $this->get(route('display.open'))
            ->assertRedirect(route('display.show'))
            ->assertCookieMissing($this->adminCookie.'-display');
    }

    public function test_the_suffix_is_not_added_twice_on_later_display_requests(): void
    {
        $this->asDisplay()->get(route('display.status'))->assertOk();

        $this->asDisplay()->get(route('display.status'))
            ->assertCookie($this->adminCookie.'-display')
            ->assertCookieMissing($this->adminCookie.'-display-display');
    }
}

<?php

namespace Tests\Feature\HTTP;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithDisplay;
use Tests\TestCase;

/**
 * The error layout (components/layout-error) picks the display look and the
 * "home" link. Since one browser may hold both the admin panel and the display,
 * a signed-in officer counts as the admin side, except on /display pages.
 */
class ErrorPageContextTest extends TestCase
{
    use InteractsWithDisplay, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpDisplay();
        $this->withoutVite();
    }

    public function test_a_display_without_a_signed_in_user_gets_the_display_error_page(): void
    {
        $this->asDisplay()->get('/halaman-tidak-ada')
            ->assertNotFound()
            ->assertSee('Kembali ke Beranda')
            ->assertSee('href="'.url('/display').'"', false)
            ->assertDontSee('Detail permintaan');
    }

    public function test_a_signed_in_officer_with_a_display_cookie_gets_the_admin_error_page(): void
    {
        $this->actingAs($this->officer)
            ->asDisplay()
            ->get('/halaman-tidak-ada')
            ->assertNotFound()
            ->assertSee('Kembali ke Dashboard')
            ->assertSee('href="'.url('/admin').'"', false)
            ->assertSee('Detail permintaan');
    }

    public function test_an_error_under_display_stays_on_the_display_side_even_when_signed_in(): void
    {
        $this->actingAs($this->officer)
            ->asDisplay()
            ->get('/display/halaman-tidak-ada')
            ->assertNotFound()
            ->assertSee('href="'.url('/display').'"', false)
            ->assertDontSee('Detail permintaan');
    }

    public function test_a_browser_whose_display_was_disconnected_gets_the_ordinary_error_page(): void
    {
        $this->unpairDevice();

        $this->asDisplay()->get(route('display.show'))
            ->assertForbidden()
            ->assertSee('Perangkat ini belum didaftarkan sebagai Display Device.')
            ->assertSee('href="'.url('/').'"', false);
    }
}

<?php

namespace Tests\Feature\Display;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithDisplay;
use Tests\TestCase;

/**
 * Markup for the "Layar penuh" button and the screensaver on the display
 * (revision 30 Nov). The behaviour itself lives in resources/js/app.js
 * (enterFullscreen(), watchActivity()) and has no PHP test; it was checked in a
 * browser run instead (see TESTING-REPORT.md).
 */
class DisplayScreenControlsTest extends TestCase
{
    use InteractsWithDisplay, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpDisplay();
        $this->withoutVite();
    }

    public function test_the_guest_form_has_a_fullscreen_button_wired_to_the_fullscreen_api(): void
    {
        $this->asDisplay()->get(route('display.show'))
            ->assertOk()
            ->assertSee('Layar penuh')
            ->assertSee('@click="enterFullscreen()"', false)
            ->assertSee('x-show="canFullscreen && ! fullscreen"', false);
    }

    public function test_the_fullscreen_button_sits_in_the_form_header_after_the_title(): void
    {
        $this->asDisplay()->get(route('display.show'))
            ->assertSeeInOrder(['Formulir Buku Tamu', 'Layar penuh', 'name="nama_tamu"'], false);
    }

    public function test_the_fullscreen_button_is_a_plain_button_outside_the_guest_form(): void
    {
        $html = $this->asDisplay()->get(route('display.show'))->getContent();

        $button = strpos($html, 'enterFullscreen()');
        $form = strpos($html, 'x-ref="guestForm"');

        $this->assertNotFalse($button);
        $this->assertLessThan($form, $button, 'Tombol layar penuh tidak boleh berada di dalam form, supaya tidak ikut terkirim atau dibersihkan.');
    }

    public function test_the_signature_request_screen_has_no_fullscreen_button(): void
    {
        $this->makeWaitingVisit();

        $this->asDisplay()->get(route('display.show'))
            ->assertOk()
            ->assertSee('Konfirmasi Kunjungan Tamu')
            ->assertDontSee('Layar penuh');
    }

    public function test_the_screensaver_can_still_be_woken_by_a_tap(): void
    {
        // Touch input does not wake the screensaver by moving, so the click handler must stay.
        $this->asDisplay()->get(route('display.show'))
            ->assertSee('x-show="screensaver"', false)
            ->assertSee('x-on:click="wake()"', false);
    }
}

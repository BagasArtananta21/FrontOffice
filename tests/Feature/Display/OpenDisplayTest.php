<?php

namespace Tests\Feature\Display;

use App\Models\DisplayDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\InteractsWithDisplay;
use Tests\TestCase;

/**
 * GET /open-display: a signed-in Admin FO opens the display of their own OPD in
 * this browser without a PIN (DisplayController::open()). The session is used
 * once to issue a display_token; afterwards the display runs on the token only.
 * It never takes over a slot that another browser or PC already holds.
 */
class OpenDisplayTest extends TestCase
{
    use InteractsWithDisplay, RefreshDatabase;

    private const OPEN_FAILED = 'Display tidak dapat dibuka.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpDisplay();
        $this->withoutVite();
    }

    private function open(?string $token = null): TestResponse
    {
        return $this->asDisplay($token)->get(route('display.open'));
    }

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $this->unpairDevice();

        $this->open()->assertRedirect(route('login'));

        $this->assertNull($this->deviceRow()['token_hash']);
    }

    public function test_a_super_admin_is_refused(): void
    {
        $this->unpairDevice();
        $this->actingAs($this->makeUser(null, 'super_admin'));

        $this->open()->assertForbidden();

        $this->assertNull($this->deviceRow()['token_hash']);
    }

    public function test_an_officer_claims_a_free_display_without_a_pin(): void
    {
        $this->unpairDevice();
        $this->assertNull($this->deviceRow()['pin']);
        $this->actingAs($this->officer);

        $response = $this->open()->assertRedirect(route('display.show'));

        $cookie = $response->getCookie(DisplayDevice::COOKIE);
        $token = $cookie->getValue();
        $this->assertSame(40, strlen($token));
        $this->assertSame(hash('sha256', $token), $this->deviceRow()['token_hash']);
        $this->assertGreaterThan(now()->addDays(300)->getTimestamp(), $cookie->getExpiresTime());

        $this->asDisplay($token)->get(route('display.status'))->assertOk();
    }

    public function test_the_browser_that_already_holds_the_display_goes_straight_to_it(): void
    {
        $this->actingAs($this->officer);

        $this->open(self::DISPLAY_TOKEN)
            ->assertRedirect(route('display.show'))
            ->assertCookieMissing(DisplayDevice::COOKIE);

        $this->assertSame(hash('sha256', self::DISPLAY_TOKEN), $this->deviceRow()['token_hash']);
    }

    public function test_a_display_held_by_another_browser_is_not_taken_over(): void
    {
        $this->actingAs($this->officer);

        $this->open()
            ->assertForbidden()
            ->assertSee(self::OPEN_FAILED)
            ->assertCookieMissing(DisplayDevice::COOKIE);

        $this->assertSame(hash('sha256', self::DISPLAY_TOKEN), $this->deviceRow()['token_hash']);
        $this->asDisplay()->get(route('display.status'))->assertOk();
    }

    public function test_a_deactivated_display_cannot_be_opened(): void
    {
        $this->unpairDevice();
        $this->updateDevice(['aktif' => false]);
        $this->actingAs($this->officer);

        $this->open()->assertForbidden();

        $this->assertNull($this->deviceRow()['token_hash']);
    }

    public function test_an_officer_whose_opd_has_no_display_is_refused(): void
    {
        $this->actingAs($this->makeUser($this->makeOpd('TANPA')));

        $this->open()->assertForbidden();
    }

    public function test_an_officer_of_an_inactive_opd_is_refused(): void
    {
        $this->unpairDevice();
        $this->opd->forceFill(['aktif' => false])->save();
        $this->actingAs($this->officer);

        $this->open()->assertForbidden();

        $this->assertNull($this->deviceRow()['token_hash']);
    }

    public function test_an_inactive_officer_is_refused(): void
    {
        $this->unpairDevice();
        $this->actingAs($this->makeUser($this->opd, aktif: false));

        $this->open()->assertForbidden();

        $this->assertNull($this->deviceRow()['token_hash']);
    }

    public function test_a_cookie_of_another_opds_display_does_not_count_as_holding_this_one(): void
    {
        $this->unpairDevice();
        $other = $this->makeOpd('LAIN');
        $otherDeviceId = $this->insertDisplay($other->id, 'token-opd-lain');
        $this->actingAs($this->officer);

        $token = $this->open('token-opd-lain')
            ->assertRedirect(route('display.show'))
            ->getCookie(DisplayDevice::COOKIE)
            ->getValue();

        $this->assertSame(hash('sha256', $token), $this->deviceRow()['token_hash']);
        $this->assertSame(hash('sha256', 'token-opd-lain'), $this->rawRow('display_devices', $otherDeviceId)['token_hash']);
    }

    public function test_a_cookie_of_another_opds_display_does_not_let_the_officer_into_a_held_slot(): void
    {
        $other = $this->makeOpd('LAIN');
        $this->insertDisplay($other->id, 'token-opd-lain');
        $this->actingAs($this->officer);

        $this->open('token-opd-lain')->assertForbidden();

        $this->assertSame(hash('sha256', self::DISPLAY_TOKEN), $this->deviceRow()['token_hash']);
    }

    public function test_the_display_keeps_working_after_the_officer_logs_out(): void
    {
        $this->unpairDevice();
        $this->actingAs($this->officer);
        $token = $this->open()->getCookie(DisplayDevice::COOKIE)->getValue();

        $this->post(route('filament.admin.auth.logout'))->assertRedirect();
        $this->assertGuest();

        $this->asDisplay($token)->get(route('display.status'))->assertOk();
        $this->asDisplay($token)->get(route('display.show'))->assertOk();
    }

    public function test_putuskan_display_frees_the_slot_for_the_button_again(): void
    {
        $this->unpairDevice();
        $this->actingAs($this->officer);
        $first = $this->open()->getCookie(DisplayDevice::COOKIE)->getValue();

        $this->unpairDevice();

        $this->asDisplay($first)->get(route('display.status'))->assertForbidden();
        $second = $this->open($first)->assertRedirect(route('display.show'))->getCookie(DisplayDevice::COOKIE)->getValue();
        $this->assertNotSame($first, $second);
        $this->asDisplay($second)->get(route('display.status'))->assertOk();
    }
}

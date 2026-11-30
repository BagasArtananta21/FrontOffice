<?php

namespace Tests\Feature\Display;

use App\Filament\Admin\Widgets\DisplayStatus;
use App\Models\Kunjungan;
use App\Services\KunjunganService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\InteractsWithDisplay;
use Tests\TestCase;

/**
 * A timed-out signature request is released by whichever side checks first:
 * the display poll (DisplayController::status(), every 3 s) or the panel widget
 * (DisplayStatus::checkSignatureRequest(), every 5 s). The guest should be told
 * "Waktu tanda tangan habis" either way, once, and only for a timeout.
 *
 * Every test starts the way the real display does: it has loaded the signature
 * screen for the waiting visit before anything releases it.
 */
class SignatureTimeoutRaceTest extends TestCase
{
    use InteractsWithDisplay, RefreshDatabase;

    private const TITLE = 'Waktu tanda tangan habis';

    private string $visitId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpDisplay();
        $this->withoutVite();

        $this->visitId = $this->makeWaitingVisit();
        $this->asDisplay()->get(route('display.show'))
            ->assertOk()
            ->assertViewHas('summary', fn (?array $summary) => $summary !== null)
            ->assertViewHas('notice', null);
    }

    private function assertNotice(bool $expected): void
    {
        $this->asDisplay()->get(route('display.show'))
            ->assertOk()
            ->assertViewHas('summary', null)
            ->assertViewHas('notice', fn (?array $notice) => $expected
                ? $notice !== null && $notice['title'] === self::TITLE
                : $notice === null);
    }

    private function releaseFromPanel(bool $displayConnected = true): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->officer);
        $widget = Livewire::test(DisplayStatus::class);

        $this->travel(6)->minutes();

        if ($displayConnected) {
            $this->updateDevice(['terakhir_aktif' => now()]);
        }

        $widget->call('checkSignatureRequest');
    }

    public function test_the_display_tells_the_guest_when_its_own_poll_releases_the_request(): void
    {
        $this->travel(6)->minutes();

        $this->asDisplay()->get(route('display.status'))->assertOk();

        $this->assertNotice(true);
        $this->assertNotice(false);
    }

    // F5 (fixed 30 Nov): the panel used to win the race silently, because show()
    // had no record of which visit it had shown. The display session now keeps it.
    public function test_the_display_tells_the_guest_once_when_the_panel_releases_the_request_first(): void
    {
        $this->releaseFromPanel();
        $this->assertSame(Kunjungan::REASON_TIMEOUT, $this->rawRow('kunjungan', $this->visitId)['alasan_tanpa_ttd']);

        $this->assertNotice(true);
        $this->assertNotice(false);
    }

    public function test_no_timeout_notice_when_the_officer_cancels_the_request(): void
    {
        app()->instance('current_opd_id', $this->opd->id);
        $this->assertTrue(app(KunjunganService::class)->cancelSignatureRequest(Kunjungan::REASON_GUEST_LEFT));
        app()->forgetInstance('current_opd_id');

        $this->assertNotice(false);
    }

    public function test_no_timeout_notice_after_the_guest_signed(): void
    {
        $this->submitSignature()->assertRedirect(route('display.confirmation'));

        $this->assertNotice(false);
    }

    public function test_no_timeout_notice_when_the_request_was_released_while_the_display_was_offline(): void
    {
        $this->releaseFromPanel(displayConnected: false);
        $this->assertSame(Kunjungan::REASON_DISPLAY_UNAVAILABLE, $this->rawRow('kunjungan', $this->visitId)['alasan_tanpa_ttd']);

        $this->assertNotice(false);
    }

    public function test_a_re_requested_visit_that_times_out_again_shows_the_notice_again(): void
    {
        $this->travel(6)->minutes();
        $this->asDisplay()->get(route('display.status'))->assertOk();
        $this->assertNotice(true);

        // FO asks for the signature again: the same visit waits on the display once more.
        Kunjungan::query()->withoutGlobalScope('opd')->whereKey($this->visitId)->update(['alasan_tanpa_ttd' => null, 'updated_at' => now()]);
        $this->updateDevice(['kunjungan_menunggu_id' => $this->visitId]);
        $this->asDisplay()->get(route('display.show'))->assertViewHas('notice', null);

        $this->travel(6)->minutes();
        $this->asDisplay()->get(route('display.status'))->assertOk();
        $this->assertNotice(true);
    }
}

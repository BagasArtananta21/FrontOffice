<?php

namespace Tests\Feature\Display;

use App\Filament\Admin\Resources\Kunjungans\Pages\ManageKunjungans;
use App\Models\DisplayDevice;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\InteractsWithDisplay;
use Tests\TestCase;

/**
 * The "Buka display di tab baru" header action on Tamu Hari Ini
 * (ManageKunjungans::canOpenDisplayHere()). It only hides the button; the real
 * guard is DisplayController::open() (see OpenDisplayTest).
 */
class OpenDisplayButtonTest extends TestCase
{
    use InteractsWithDisplay, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpDisplay();
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->officer);
    }

    public function test_the_button_shows_while_the_display_is_free(): void
    {
        $this->unpairDevice();

        Livewire::test(ManageKunjungans::class)->assertActionVisible('openDisplay');
    }

    public function test_the_button_shows_in_the_browser_that_holds_the_display(): void
    {
        Livewire::withCookie(DisplayDevice::COOKIE, self::DISPLAY_TOKEN)
            ->test(ManageKunjungans::class)
            ->assertActionVisible('openDisplay');
    }

    public function test_the_button_hides_while_another_browser_holds_the_display(): void
    {
        Livewire::test(ManageKunjungans::class)->assertActionHidden('openDisplay');
    }

    public function test_a_cookie_of_another_opds_display_does_not_show_the_button(): void
    {
        $other = $this->makeOpd('LAIN');
        $this->insertDisplay($other->id, 'token-opd-lain');

        Livewire::withCookie(DisplayDevice::COOKIE, 'token-opd-lain')
            ->test(ManageKunjungans::class)
            ->assertActionHidden('openDisplay');
    }

    public function test_the_button_hides_when_the_opd_has_no_active_display(): void
    {
        $this->unpairDevice();
        $this->updateDevice(['aktif' => false]);

        Livewire::test(ManageKunjungans::class)->assertActionHidden('openDisplay');
    }

    public function test_the_button_opens_open_display_in_a_new_tab(): void
    {
        $this->unpairDevice();

        Livewire::test(ManageKunjungans::class)
            ->assertActionHasUrl('openDisplay', route('display.open'))
            ->assertActionShouldOpenUrlInNewTab('openDisplay');
    }

    public function test_the_button_sits_before_input_tamu_manual(): void
    {
        $this->unpairDevice();

        $this->get('/admin/kunjungan')
            ->assertOk()
            ->assertSeeInOrder(['Buka display di tab baru', 'Input Tamu Manual']);
    }
}

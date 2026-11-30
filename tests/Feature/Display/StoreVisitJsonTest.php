<?php

namespace Tests\Feature\Display;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\Support\InteractsWithDisplay;
use Tests\TestCase;

/**
 * The display sends the guest form with fetch (Accept: application/json) and
 * shows the thank-you screen on the same page, so the Fullscreen API is not
 * ended by a page change (revision 30 Nov). The redirect flow stays as the
 * fallback and is covered by StoreVisitSuccessTest and friends.
 */
class StoreVisitJsonTest extends TestCase
{
    use InteractsWithDisplay, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpDisplay();
        $this->withoutVite();
    }

    private function submitJson(array $overrides = []): TestResponse
    {
        return $this->asDisplay()
            ->withHeader('Accept', 'application/json')
            ->post(route('display.kunjungan.store'), $this->visitPayload($overrides));
    }

    public function test_a_valid_visit_answers_ok_in_json_without_a_redirect(): void
    {
        $this->submitJson(['nama_tamu' => 'Tamu Fetch'])
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);

        $this->assertSame(1, DB::table('kunjungan')->where('nama_tamu', 'Tamu Fetch')->count());
    }

    public function test_the_json_answer_carries_no_personal_data(): void
    {
        $body = $this->submitJson(['nama_tamu' => 'Tamu Rahasia', 'no_hp' => '081234567890'])->getContent();

        $this->assertStringNotContainsString('Tamu Rahasia', $body);
        $this->assertStringNotContainsString('081234567890', $body);
    }

    public function test_invalid_input_answers_422_with_the_field_errors(): void
    {
        $this->submitJson(['nama_tamu' => '', 'tanda_tangan' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nama_tamu', 'tanda_tangan']);

        $this->assertSame(0, DB::table('kunjungan')->count());
    }

    public function test_a_waiting_signature_request_answers_409_so_the_display_reloads(): void
    {
        $this->makeWaitingVisit();

        $this->submitJson(['nama_tamu' => 'Tamu Terhalang'])
            ->assertStatus(409)
            ->assertJson(['status' => 'waiting']);

        $this->assertSame(0, DB::table('kunjungan')->where('nama_tamu', 'Tamu Terhalang')->count());
    }

    public function test_a_failed_signature_write_answers_500_with_a_plain_message(): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('put')->once()->andReturn(false);
        $disk->shouldReceive('delete')->once()->andReturn(true);
        Storage::set('local', $disk);

        $this->submitJson()
            ->assertStatus(500)
            ->assertExactJson(['message' => 'Terjadi kesalahan. Silakan coba lagi atau hubungi petugas.']);

        $this->assertSame(0, DB::table('kunjungan')->count());
    }

    public function test_an_unpaired_browser_is_refused_in_json_too(): void
    {
        $this->unpairDevice();

        $this->submitJson()->assertForbidden();

        $this->assertSame(0, DB::table('kunjungan')->count());
    }

    public function test_the_ordinary_form_post_still_redirects_to_the_confirmation_page(): void
    {
        $this->submitVisit()->assertRedirect(route('display.confirmation'));
    }

    public function test_the_display_page_carries_the_in_page_thank_you_screen(): void
    {
        $this->asDisplay()->get(route('display.show'))
            ->assertOk()
            ->assertSee('x-show="confirmed"', false)
            ->assertSee('Terima kasih')
            ->assertSee('@submit.prevent="submitVisit($event)"', false)
            ->assertViewHas('confirmationSeconds', 5);
    }

    public function test_each_field_has_a_place_for_errors_returned_by_fetch(): void
    {
        $this->asDisplay()->get(route('display.show'))
            ->assertSee('x-text="errors[\'nama_tamu\']?.[0]"', false)
            ->assertSee('x-text="errors[\'tanda_tangan\']?.[0]"', false);
    }
}

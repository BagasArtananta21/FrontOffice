<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The login error is shown above the email field (revision 30 Nov), not
 * below the submit button.
 */
class LoginErrorPlacementTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_login_error_is_rendered_above_the_email_field(): void
    {
        $this->withoutVite();

        $this->from(route('login'))
            ->post(route('login.store'), ['email' => 'tidak-ada@example.com', 'password' => 'salah-total'])
            ->assertRedirect(route('login'));

        $html = $this->get(route('login'))->assertOk()->getContent();

        $error = strpos($html, 'Email atau kata sandi salah.');
        $email = strpos($html, 'name="email"');
        $submit = strpos($html, 'type="submit"');

        $this->assertNotFalse($error);
        $this->assertLessThan($email, $error, 'Pesan galat harus berada di atas field email.');
        $this->assertLessThan($submit, $error);
    }
}

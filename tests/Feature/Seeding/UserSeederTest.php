<?php

namespace Tests\Feature\Seeding;

use App\Models\FormatNomorSurat;
use App\Models\User;
use Database\Seeders\FormatNomorSuratSeeder;
use Database\Seeders\OpdSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Mockery;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

/**
 * Outside APP_ENV=local the first super admin is created from answers typed at
 * the prompt (name, email, password) and is never overwritten afterwards.
 * Locally the convenience accounts with password "password" stay.
 */
class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    private const NAME = 'Kepala Seksi Uji';

    private const EMAIL = 'kasi.uji@bulelengkab.go.id';

    private const PASSWORD = 'abcdefghijkl';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(OpdSeeder::class);
    }

    private function command(string $name = self::NAME, string $email = self::EMAIL, ?string $password = self::PASSWORD): Command&MockInterface
    {
        $command = Mockery::mock(Command::class);
        $command->shouldReceive('ask')->with('Nama super admin', 'Super Admin')->andReturn($name);
        $command->shouldReceive('ask')->with('Email super admin')->andReturn($email);
        $command->shouldReceive('info');

        if ($password === null) {
            $command->shouldNotReceive('secret');
        } else {
            $command->shouldReceive('secret')->andReturn($password);
        }

        return $command;
    }

    private function seedWith(?Command $command): void
    {
        $seeder = new UserSeeder();

        if ($command !== null) {
            $seeder->setCommand($command);
        }

        $seeder->run();
    }

    private function makeUser(string $email, string $role): User
    {
        $user = new User();
        $user->forceFill([
            'name' => 'Sudah Ada',
            'email' => $email,
            'password' => 'kata-sandi-lama-123',
            'role' => $role,
            'opd_id' => null,
            'aktif' => true,
        ])->save();

        return $user;
    }

    public function test_outside_local_super_admin_gets_the_typed_name_email_and_password(): void
    {
        $this->seedWith($this->command());

        $superAdmin = User::where('email', self::EMAIL)->firstOrFail();

        $this->assertSame(self::NAME, $superAdmin->name);
        $this->assertTrue(Hash::check(self::PASSWORD, $superAdmin->password));
        $this->assertSame('super_admin', $superAdmin->role);
        $this->assertNull($superAdmin->opd_id);
        $this->assertTrue((bool) $superAdmin->aktif);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseMissing('users', ['email' => 'superadmin@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'adminfo@example.com']);
    }

    public function test_outside_local_the_typed_email_is_trimmed(): void
    {
        $this->seedWith($this->command(email: '  '.self::EMAIL.' '));

        $this->assertDatabaseHas('users', ['email' => self::EMAIL]);
    }

    public function test_outside_local_password_shorter_than_12_characters_is_rejected(): void
    {
        try {
            $this->seedWith($this->command(password: 'abcdefghijk'));
            $this->fail('Seeder seharusnya menolak kata sandi 11 karakter.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('users', 0);
        }
    }

    public function test_outside_local_an_invalid_email_is_rejected_before_the_password_is_asked(): void
    {
        try {
            $this->seedWith($this->command(email: 'bukan-email', password: null));
            $this->fail('Seeder seharusnya menolak email yang tidak valid.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('users', 0);
        }
    }

    public function test_outside_local_an_empty_name_is_rejected_before_the_password_is_asked(): void
    {
        try {
            $this->seedWith($this->command(name: '   ', password: null));
            $this->fail('Seeder seharusnya menolak nama kosong.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('users', 0);
        }
    }

    public function test_outside_local_an_email_already_used_by_another_user_is_rejected(): void
    {
        $officer = $this->makeUser(self::EMAIL, 'admin_fo');

        try {
            $this->seedWith($this->command(password: null));
            $this->fail('Seeder seharusnya menolak email yang sudah dipakai.');
        } catch (InvalidArgumentException) {
            $this->assertSame('admin_fo', $officer->fresh()->role);
            $this->assertTrue(Hash::check('kata-sandi-lama-123', $officer->fresh()->password));
            $this->assertDatabaseCount('users', 1);
        }
    }

    public function test_outside_local_seeding_without_a_command_is_refused(): void
    {
        $this->expectException(RuntimeException::class);

        $this->seedWith(null);
    }

    public function test_outside_local_rerun_does_not_prompt_or_overwrite_an_existing_super_admin(): void
    {
        $this->seedWith($this->command());

        $command = Mockery::mock(Command::class);
        $command->shouldNotReceive('ask');
        $command->shouldNotReceive('secret');
        $command->shouldReceive('info');
        $this->seedWith($command);

        $this->assertTrue(Hash::check(self::PASSWORD, User::where('email', self::EMAIL)->value('password')));
        $this->assertDatabaseCount('users', 1);
    }

    public function test_outside_local_any_super_admin_counts_even_one_made_in_the_panel(): void
    {
        $this->makeUser('cadangan@bulelengkab.go.id', 'super_admin');

        $command = Mockery::mock(Command::class);
        $command->shouldNotReceive('ask');
        $command->shouldNotReceive('secret');
        $command->shouldReceive('info');
        $this->seedWith($command);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_outside_local_a_seeding_without_a_command_is_fine_once_a_super_admin_exists(): void
    {
        $this->makeUser('cadangan@bulelengkab.go.id', 'super_admin');

        $this->seedWith(null);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_local_keeps_convenience_accounts(): void
    {
        $this->app['env'] = 'local';

        $this->seedWith(null);

        $hash = User::where('email', 'superadmin@example.com')->value('password');

        $this->assertTrue(Hash::check('password', $hash));
        $this->assertDatabaseHas('users', ['email' => 'adminfo@example.com']);
    }

    public function test_format_seeder_uses_any_super_admin_not_a_fixed_email(): void
    {
        $creator = $this->makeUser('pembuat@example.com', 'super_admin');

        $this->seed(FormatNomorSuratSeeder::class);

        $format = FormatNomorSurat::withoutGlobalScope('opd')->firstOrFail();

        $this->assertSame($creator->id, $format->dibuat_oleh);
    }

    public function test_format_seeder_explains_what_is_missing_when_there_is_no_super_admin(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('UserSeeder');

        $this->seed(FormatNomorSuratSeeder::class);
    }
}

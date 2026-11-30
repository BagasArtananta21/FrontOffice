<?php

namespace Database\Seeders;

use App\Models\Opd;
use App\Models\User;
use Illuminate\Database\Seeder;
use InvalidArgumentException;
use RuntimeException;

class UserSeeder extends Seeder
{
    public const MIN_PASSWORD_LENGTH = 12;

    public function run(): void
    {
        if (app()->isLocal()) {
            $this->seedLocalAccounts();

            return;
        }

        if (User::query()->where('role', 'super_admin')->exists()) {
            $this->command?->info('Super admin sudah ada, tidak dibuat ulang.');

            return;
        }

        $this->createSuperAdmin();
    }

    private function createSuperAdmin(): void
    {
        if ($this->command === null) {
            throw new RuntimeException('Seeding di luar lokal harus lewat artisan agar data super admin bisa ditanyakan.');
        }

        $name = trim((string) $this->command->ask('Nama super admin', 'Super Admin'));
        $email = trim((string) $this->command->ask('Email super admin'));

        if ($name === '') {
            throw new InvalidArgumentException('Nama super admin wajib diisi.');
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Email super admin tidak valid.');
        }

        if (User::query()->where('email', $email)->exists()) {
            throw new InvalidArgumentException('Email super admin sudah dipakai pengguna lain.');
        }

        $password = (string) $this->command->secret('Kata sandi super admin (minimal '.self::MIN_PASSWORD_LENGTH.' karakter)');

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new InvalidArgumentException('Kata sandi super admin minimal '.self::MIN_PASSWORD_LENGTH.' karakter.');
        }

        $superAdmin = new User();
        $superAdmin->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => 'super_admin',
            'opd_id' => null,
            'aktif' => true,
        ])->save();
    }

    private function seedLocalAccounts(): void
    {
        $superAdmin = User::firstOrNew(['email' => 'superadmin@example.com']);
        $superAdmin->fill(['name' => 'Super Admin', 'password' => 'password']);
        $superAdmin->role = 'super_admin';
        $superAdmin->opd_id = null;
        $superAdmin->aktif = true;
        $superAdmin->save();

        $opd = Opd::where('kode_opd', 'DISKOMINFOSANTI')->firstOrFail();

        $adminFo = User::firstOrNew(['email' => 'adminfo@example.com']);
        $adminFo->fill([
            'name' => 'Admin FO Diskominfosanti',
            'password' => 'password',
        ]);
        $adminFo->role = 'admin_fo';
        $adminFo->opd_id = $opd->id;
        $adminFo->aktif = true;
        $adminFo->save();
    }
}
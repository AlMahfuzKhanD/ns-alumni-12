<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('ns12.super_admin.email');
        $password = config('ns12.super_admin.password');

        if (! $email && ! $password) {
            $this->command?->warn('No super admin configured. Set NS12_SUPERADMIN_EMAIL and NS12_SUPERADMIN_PASSWORD, then run db:seed.');

            return;
        }

        if (! $email || ! $password) {
            throw new RuntimeException('Both NS12_SUPERADMIN_EMAIL and NS12_SUPERADMIN_PASSWORD are required.');
        }

        Validator::make(['email' => $email, 'password' => $password], [
            'email' => ['required', 'email'],
            'password' => ['required', Password::min(12)->mixedCase()->numbers()->symbols()],
        ])->validate();

        $user = User::where('email', $email)->first();
        if ($user && ! $user->hasRole('Super Admin')) {
            throw new RuntimeException('The configured super admin email already belongs to another account.');
        }

        $user ??= User::create([
            'name' => config('ns12.super_admin.name'),
            'email' => $email,
            'password' => $password,
            'status' => true,
        ]);

        $user->assignRole('Super Admin');
    }
}

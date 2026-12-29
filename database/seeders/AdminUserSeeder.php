<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! $this->command) {
            return;
        }

        $email = trim((string) $this->command->ask('New superadmin email'));
        if ($email === '') {
            $this->command->warn('No email provided. No account created.');

            return;
        }
        Validator::make(['email' => $email], ['email' => 'required|email|max:255'])->validate();

        // Never overwrite, restore or promote an existing account through a seed.
        if (User::withTrashed()->where('email', $email)->exists()) {
            $this->command->warn('An account already uses this email. No changes made.');

            return;
        }

        if (User::where('role', 'superadmin')->exists()) {
            $this->command->warn('A superadmin already exists. No changes made.');

            return;
        }

        $password = $this->command->secret('New password (16 to 72 bytes)', false);
        if (! is_string($password) || strlen($password) < 16 || strlen($password) > 72
            || $password !== $this->command->secret('Confirm password', false)) {
            throw new \RuntimeException('Passwords must match and be 16 to 72 bytes long. No account created.');
        }

        User::create([
            'email' => $email,
            'name' => 'Administrator',
            'password' => Hash::make($password),
            'role' => 'superadmin',
            'is_active' => true,
            'agreement_accepted' => true,
        ]);
        $this->command->info('Superadmin created.');
    }
}

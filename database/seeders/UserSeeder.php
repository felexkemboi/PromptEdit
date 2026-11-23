<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Seed the application's default users.
     *
     * These accounts are intended for local development and code review only.
     */
    public function run(): void
    {
        // Primary reviewer/admin account
        User::updateOrCreate(
            ['email' => 'admin@promptedit.test'],
            [
                'name' => 'Admin User',
                'password' => Hash::make('Password@123'),
                'email_verified_at' => now(),
            ]
        );

        // Regular test user (useful for testing non-admin flows)
        User::updateOrCreate(
            ['email' => 'user@promptedit.test'],
            [
                'name' => 'Test User',
                'password' => Hash::make('Password@123'),
                'email_verified_at' => now(),
            ]
        );
    }
}

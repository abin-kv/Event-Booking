<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $password = (string) config('admin.password');

        if ($password === '') {
            throw new RuntimeException('ADMIN_PASSWORD must be set in .env before seeding the admin user.');
        }

        User::firstOrCreate(
            ['email' => (string) config('admin.email')],
            [
                'name' => (string) config('admin.name'),
                'phone_number' => null,
                'place' => 'HQ',
                'role' => UserRole::Admin,
                'password' => $password,
            ]
        );
    }
}

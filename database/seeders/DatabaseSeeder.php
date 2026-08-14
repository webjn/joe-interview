<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed three accounts: one admin and two normal users.
     *
     * They all share the password "password123" so the Postman collection can log
     * in as any of them without extra setup.
     */
    public function run(): void
    {
        $accounts = [
            ['name' => 'Admin User', 'email' => 'admin@example.com', 'role' => 'admin'],
            ['name' => 'Jane Doe', 'email' => 'jane@example.com', 'role' => 'user'],
            ['name' => 'John Smith', 'email' => 'john@example.com', 'role' => 'user'],
        ];

        foreach ($accounts as $account) {
            User::factory()->create([
                ...$account,
                'password' => 'password123',
            ]);
        }

        $this->command?->table(
            ['Name', 'Email', 'Role', 'Password'],
            array_map(
                fn (array $account): array => [$account['name'], $account['email'], $account['role'], 'password123'],
                $accounts,
            ),
        );
    }
}

<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['login' => 'admin', 'name' => 'Администратор', 'password' => 'toor', 'role' => UserRole::Admin],
            ['login' => 'analyst', 'name' => 'Аналитик', 'password' => 'an@lyst-2026', 'role' => UserRole::Analyst],
        ];

        foreach ($accounts as $account) {
            $user = new User(['login' => $account['login'], 'name' => $account['name'], 'password' => $account['password']]);
            $user->role = $account['role'];   // role вне fillable → задаём явно
            $user->save();                    // пароль хешируется кастом 'hashed'
        }
    }
}

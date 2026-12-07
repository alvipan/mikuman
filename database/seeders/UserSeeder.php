<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@mikuman.test'],
            [
                'name' => 'Super Admin',
                'username' => 'ashvia',
                'password' => Hash::make('#1Ashvia'),
            ]
        );
    }
}

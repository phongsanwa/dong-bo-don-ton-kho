<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(InitialStockSeeder::class);

        $demo = config('app.demo_user');

        if ($demo['email'] && $demo['password']) {
            User::updateOrCreate(
                ['email' => $demo['email']],
                ['name' => 'Demo', 'password' => $demo['password']],
            );
        }
    }
}

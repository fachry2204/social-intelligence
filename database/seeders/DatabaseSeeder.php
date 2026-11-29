<?php

namespace Database\Seeders;

use App\Models\Role;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        foreach (['admin', 'analyst', 'viewer'] as $name) {
            Role::firstOrCreate(['name' => $name]);
        }
        if (config('intelligence.demo') && app()->environment(['local', 'testing'])) {
            $this->call(DemoSeeder::class);
        }
    }
}

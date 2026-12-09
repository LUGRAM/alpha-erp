<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::factory()->admin()->create([
            'name' => 'Admin',
            'email' => 'admin@alpha-erp.test',
        ]);

        User::factory()->create([
            'name' => 'Atelier',
            'email' => 'atelier@alpha-erp.test',
        ]);

        $this->call([
            CouleurSeeder::class,
            TailleSeeder::class,
            ParametreSeeder::class,
            BaseSeeder::class,
            EcoleSeeder::class,
        ]);
    }
}

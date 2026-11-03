<?php

namespace Database\Seeders;

use App\Models\base;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
    {
        $this->call([
            // bases::class,
            // UserSeeder::class,
            MenuSeeder::class,
            MenuUsuarioSeeder::class,
            // usuarioBase::class,
            // documentoModeloTags::class,
        ]);
    }
}

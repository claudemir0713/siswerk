<?php

namespace Database\Seeders;

use App\Models\base;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        User::truncate();
        $User=[
            [
                'name' => 'Claudemir Ivanio Conzatti',
                'email' => 'claudemir@plannersolucoes.com.br',
                'password' => bcrypt('zz5cic')
            ],
            [
                'name' => 'Felipe',
                'email' => 'feliple@plannersolucoes.com.br',
                'password' => bcrypt('123')
            ],
            [
                'name' => 'Vitoria',
                'email' => 'contato@dschmitt.com.br',
                'password' => bcrypt('123')
            ],
            [
                'name' => 'Eduarda',
                'email' => 'eduarda@dschmitt.com.br',
                'password' => bcrypt('123')
            ],
            [
                'name' => 'Dagoberto',
                'email' => 'dagoberto@dschmitt.com.br',
                'password' => bcrypt('123')
            ],
            [
                'name' => 'Viviane',
                'email' => 'contratos@dschmitt.com.br',
                'password' => bcrypt('123')
            ],
        ];
        User::insert($User);
    }
}

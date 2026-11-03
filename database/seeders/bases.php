<?php

namespace Database\Seeders;

use App\Models\base;
use Illuminate\Database\Seeder;

class bases extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        base::truncate();
        $base=[
            [
                'nome' => 'Schmitt',
                'base' => 'schmitt',
            ],
            [
                'nome' => 'DMA',
                'base' => 'dma',
            ],
            [
                'nome' => 'DSZ',
                'base' => 'dsz',
            ],
        ];
        base::insert($base);
    }
}

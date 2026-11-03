<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\usuario_base;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class usuarioBase extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        usuario_base::truncate();
        $id_useres = User::get(['id']);
        foreach($id_useres as $id_user){
            $menu = "INSERT usuario_base(usuario_id, base_id,base) (SELECT $id_user->id, id,base FROM bases)";
            DB::insert($menu);
        }
    }
}

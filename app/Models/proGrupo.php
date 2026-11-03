<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class proGrupo extends Model
{
    use HasFactory;
    public $timestamps = false;
    protected $primaryKey = 'gru_cod';
    protected $table = 'prod_grupo';

    protected $fillable= [
        'gru_cod'
        , 'gru_des'
        , 'classe'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }

}

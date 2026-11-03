<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class proSubGrupo extends Model
{
    use HasFactory;
    public $timestamps = false;
    protected $primaryKey = 'gru_cod';
    protected $table = 'prod_sub_grupo';

    protected $fillable= [
        'gru_cod'
        , 'sub_cod'
        , 'sub_des'
    ];
    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

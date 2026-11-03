<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
// use Illuminate\Database\Eloquent\SoftDeletes;


class reservas_aleteracao_servico extends Model
{
    use HasFactory;
    // use SoftDeletes;
    protected $table = 'reservas_alteracao_servico';

    protected $fillable =[
        'id'
        ,'servico'
    ];
    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

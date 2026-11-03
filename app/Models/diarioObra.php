<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class diarioObra extends Model
{
    use HasFactory;
    protected $primaryKey = 'id';
    protected $table = 'diarioObra';

    protected $fillable= [
        'id'
        , 'data'
        , 'cod_cc'
        , 'no_apto'
        , 'texto'
        , 'anexo'

    ];
    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

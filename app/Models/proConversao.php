<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class proConversao extends Model
{
    use HasFactory;
    protected $primaryKey = 'Id';
    protected $table = 'prod_conversao';
    public $timestamps = false;

    protected $fillable= [
        'Id'
        , 'id_prod'
        , 'und'
        , 'fator'
        , 'operador'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }

}

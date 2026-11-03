<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class documento_modelo_tags extends Model
{
    use HasFactory;
    protected $primaryKey = 'id';
    protected $table = 'documento_modelo_tags';
    public $timestamps      = false;

    protected $fillable= [
        'id'
        , 'uuid'
        , 'tag'
        , 'descricao'

    ];
    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }

}

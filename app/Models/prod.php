<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class prod extends Model
{
    use HasFactory;
    public $timestamps = false;
    protected $primaryKey = 'Id';
    protected $table = 'prod';

    protected $fillable= [
        'Id'
        , 'gru_cod'
        , 'sub_cod'
        , 'descricao'
        , 'und'
        , 'tipo'
        , 'mov_estoque'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }

    public function prodConversao(){
        return $this->hasMany(proConversao::class,'id_prod', 'Id');
    }

}

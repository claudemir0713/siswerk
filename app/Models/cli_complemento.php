<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class cli_complemento extends Model
{
    use HasFactory;
    public $timestamps = false;
    protected $primaryKey = 'id';
    protected $table = 'cli_complemento';

    protected $fillable= [
        'id'
        , 'cli_cod'
        , 'nome'
        , 'data_nascimento'
        , 'naturalidade'
        , 'profissao'
        , 'cpf'
        , 'ci'
        , 'cnh'
        , 'estado_civil'
    ];
    public function getConnectionName()
    {
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

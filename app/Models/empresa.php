<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class empresa extends Model
{
    use HasFactory;
    protected $primaryKey = 'id';
    protected $table = 'empresa';

    protected $fillable= [
        'id'
        , 'cnpj'
        , 'insc_est'
        , 'razao'
        , 'fantasia'
        , 'cep'
        , 'endereco'
        , 'bairro'
        , 'uf'
        , 'cidade'
        , 'pais'
        , 'telefone'
        , 'email'
        , 'perc_lucro'
        , 'logo'
        , 'representante_legal'
        , 'numero'
        , 'complemento'
        , 'cod_municipio_ibge'
        , 'cbs_aliquota'
        , 'cbs_credita'
    ];
    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

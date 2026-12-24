<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ca extends Model
{
    use HasFactory;
    protected $primaryKey = 'N';
    protected $table = 'ca';
    public $timestamps      = false;

    protected $fillable= [
        'N'
        , 'Cod'
        , 'Ca'
        , 'tipo_ca'
        , 'contrato_id'
        , 'cep'
        , 'uf'
        , 'cidade'
        , 'endereco'
        , 'bairro'
        , 'cnpj'
        , 'cnpj_ca'
        , 'nome_obra'
        , 'nome_'
        , 'incorporacao'
        , 'prev_conclusao'
        , 'nfeabi_regime'
    ];
    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

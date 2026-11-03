<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class num extends Model
{
    use HasFactory;
    protected $primaryKey = 'Codigo';
    protected $table = 'num';

    protected $fillable= [
        'Codigo'
        , 'CodConta'
        , 'CodPro'
        , 'Multa'
        , 'Juros'
        , 'Baixa'
        , 'Cidade'
        , 'Parametros'
        , 'Orcam'
        , 'DataFechamento'
        , 'MostrarCedente'
        , 'MostrarCnpj'
        , 'MostrarLanc'
        , 'ProvisaoSetor'
        , 'OrcamentoSetor'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

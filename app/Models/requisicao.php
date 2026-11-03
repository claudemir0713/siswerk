<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class requisicao extends Model
{
    use HasFactory;
    public $timestamps = false;
    protected $primaryKey = 'Id';
    protected $table = 'requis';

    protected $fillable= [
        'Id'
        , 'data'
        , 'solicitante'
        , 'Status'
        , 'Tipo'
        , 'Atualiza'
        , 'Cod_Prod'
        , 'Qtd_solicitada'
        , 'Qtd_baixada'
        , 'Valor'
        , 'Data_baixa'
        , 'Despesa'
        , 'Centro_custo'
        , 'Id_origem'
        , 'origem'
        , 'obs'
    ];
    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

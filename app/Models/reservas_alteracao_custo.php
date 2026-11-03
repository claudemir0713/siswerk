<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class reservas_alteracao_custo extends Model
{
    use HasFactory;
    protected $primarykey = 'Id';
    protected $table = 'reservas_alteracao_custo';

    protected $fillable = [
        'Id'
        ,'id_reserva_alteracao'
        , 'cod_prod'
        , 'descricao'
        , 'qtd'
        , 'und'
        , 'custo'
        , 'custos_cub'
        , 'data'
        , 'markup'
        , 'imposto'
        , 'vlr_cobrar'
        , 'cub_cobrar'
        , 'gera_fatura'
        , 'hora'
        , 'updated_at'
        , 'created_at'
    ];
    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }

}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
// use illuminate\Database\Eloquent\SoftDeletes;

class reservas extends Model
{
    use HasFactory;
    // use SoftDeletes;
    protected $primaryKey = 'Id';
    protected $table = 'reservas';

    protected $fillable = [
        'Id'
        , 'grupo_id'
        , 'centro_custo'
        , 'no_apto'
        , 'Desc_apto'
        , 'no_vagas_garagem'
        , 'vl_negociado'
        , 'vlrPermuta'
        , 'cubs'
        , 'dt_reserva'
        , 'Status'
        , 'cod_cli'
        , 'nome_cli'
        , 'm2'
        , 'm2_total'
        , 'Vlr_comissao'
        , 'arquiteto'
        , 'arquiteto_contato'
        , 'arquiteto_fone'
        , 'designer'
        , 'designer_contato'
        , 'designer_fone'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }


    public function reservasProjetos(){
        return $this->hasMany(reservas_projetos::class, 'id_reserva','Id');
    }

    public function reservasAlteracaoProjeto(){
        return $this->hasMany(reservas_projetos::class, 'id_reserva','Id');
    }

    // public function reservasAlteracaoAnexo(){
    //     return $this->hasMany(reservas_alteracao_anexo::class, 'id_reserva','Id');
    // }

    // public function reservasAlteracaoCusto(){
    //     return $this->hasMany(reservas_alteracao_custo::class, 'id_reserva','Id');
    // }

    public function reservasMovimentacao(){
        return $this->hasMany(reservas_movimentacao::class, 'id_reserva','Id');
    }

}

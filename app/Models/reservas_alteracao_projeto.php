<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class reservas_alteracao_projeto extends Model
{
    use HasFactory;
    protected $primaryKey = 'Id';
    protected $table = 'reservas_alteracao_projeto';

    protected $fillable = [
        'Id'
        ,'Tipo'
        ,'id_reserva'
        ,'data'
        ,'hora'
        ,'descricao'
        ,'status'
        ,'servico'
        ,'obs'
        ,'usuario'
        ,'data_conclusao'
        ,'solicitante'
        ,'cobranca_gerada'
        ,'id_financeiro'
        ,'hora_agendamento'
        ,'geraFinanceiro'
        ,'validadeProposta'
        ,'updated_at'
        ,'created_at'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }


    public function reservasAlteracaoAnexo(){
        return $this->hasMany(reservas_alteracao_anexo::class, 'id_reserva_alteracao','Id');
    }
    public function reservasAlteracaoCusto(){
        return $this->hasMany(reservas_alteracao_custo::class, 'id_reserva_alteracao','Id');
    }
}

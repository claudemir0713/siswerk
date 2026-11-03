<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class reservas_projetos extends Model
{
    use HasFactory;
    protected $primaryKey = 'Id';
    protected $table = 'reservas_projetos';

    protected $fillable = [
        'Id'
        , 'id_reserva'
        , 'id_reserva_alteracao_servico'
        , 'arquiteto'
        , 'designer'
        , 'data_envio'
        , 'tipo_envio'
        , 'data_recebimento'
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

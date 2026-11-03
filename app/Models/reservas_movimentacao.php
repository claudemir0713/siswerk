<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class reservas_movimentacao extends Model
{
    use HasFactory;
    protected $primaryKey = 'Id';
    protected $table = 'reservas_movimentacao';

    protected $fillable =[
        'Id'
        , 'id_reserva'
        , 'indicador'
        , 'nome_cliente'
        , 'obs'
        , 'dt_movimento'
        , 'dt_reserva'
        , 'status'
        , 'usuario'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }

}

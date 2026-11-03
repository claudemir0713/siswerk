<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class reservas_alteracao_anexo extends Model
{
    use HasFactory;
    protected $primaryKey = 'Id';
    protected $table = 'reservas_alteracao_anexo';

    protected $fillable= [
        'Id'
        , 'id_reserva_alteracao'
        , 'descricao'
        , 'anexo'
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

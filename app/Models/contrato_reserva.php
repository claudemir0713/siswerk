<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class contrato_reserva extends Model
{
    use HasFactory;
    protected $primaryKey = 'id';
    protected $table = 'contrato_reserva';

    protected $fillable= [
        'id'
        ,'contrato_id'
        ,'reserva_id'
        ,'valor_negociado'
        ,'valor_cub'
        ,'valor_moeda'
    ];
    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }

}

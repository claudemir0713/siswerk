<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReservasServicos extends Model
{
    use HasFactory;
    protected $primaryKey = 'Id';
    protected $table = 'reservas_alteracao_servico';

    protected $fillable = [
        'Id'
        ,'servico'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

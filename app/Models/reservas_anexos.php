<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class reservas_anexos extends Model
{
    use HasFactory;
    protected $primaryKey = 'id';
    protected $table = 'reservas_anexos';

    protected $fillable = [
        'id'
        ,'reserva_id'
        ,'titulo'
        ,'anexo'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

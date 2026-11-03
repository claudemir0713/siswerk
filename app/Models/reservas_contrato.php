<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class reservas_contrato extends Model
{
    use HasFactory;
    protected $primaryKey = 'id';
    protected $table = 'reservas_contrato';

    protected $fillable= [
        'id'
        ,'reserva_id'
        , 'data'
        , 'nr_contrato'
        , 'contrato'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }

    public function prodConversao(){
        return $this->hasMany(proConversao::class, 'id_prod','Id');
    }
}

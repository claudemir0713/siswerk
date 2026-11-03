<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class contrato_financeiro extends Model
{
    use HasFactory;
    protected $primaryKey = 'id';
    protected $table = 'contrato_financeiro';

    protected $fillable= [
        'id'
        ,'contrato_id'
        ,'tipo_pagamento_id'
        ,'data_compe'
        ,'data_vencimento'
        ,'valor'
        ,'valor_cub'
        ,'moeda_id'
        ,'valor_moeda'
        ,'obs'
    ];
    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

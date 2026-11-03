<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class nfc extends Model
{
    use HasFactory;
    protected $primaryKey = 'Id';
    protected $table = 'nfc';

    protected $fillable = [
        'Id'
        , 'id_fornecedor'
        , 'dt_emissao'
        , 'dt_chegada'
        , 'nr_nota'
        , 'vl_despesas'
        , 'vl_desconto'
        , 'vl_total'
        , 'id_centro_custo'
        , 'id_conta'
        , 'nr_serie'
        , 'cond_pagamento'
        , 'nf_id_origem'
        , 'tipo_nota'
        , 'dev_compensada'
    ];
    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }

    public function nfcItens(){
        return $this->hasMany(nfc_itens::class, 'id_nfc','Id');
    }
    public function fluxo(){
        return $this->hasMany(fluxo::class, 'id_nfc','Id');
    }

}

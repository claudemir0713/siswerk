<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class nfc_itens extends Model
{
    use HasFactory;
    protected $primaryKey = 'Id';
    protected $table = 'nfc_itens';
    // public $timestamps = false;
    protected $fillable = [
        'Id'
        , 'id_nfc'
        , 'id_prod'
        , 'und'
        , 'qtd'
        , 'vl_unt'
        , 'vl_total'
        , 'vl_despesa_rateada'
        , 'vl_desconto_item'
        , 'vl_custo_operacao'
        , 'id_centro_custo'
        , 'und_xml'
        , 'qtd_xml'
        , 'conversor'
        , 'nf_id_origem'
        , 'nf_itens_id_origem'
        , 'pedido_id'
        , 'pedido_item_id'

    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }

}


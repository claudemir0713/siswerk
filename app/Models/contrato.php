<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class contrato extends Model
{
    use HasFactory;
    protected $primaryKey = 'id';
    protected $table = 'contrato';

    protected $fillable= [
        'id'
        ,'nr'
        ,'ano'
        ,'cliente_id'
        ,'tipo'
        ,'cliente'
        ,'cpf_cnpj'
        ,'endereco'
        ,'estado_civil'
        ,'representante_legal'
        ,'valor_contrato'
        ,'indice_correcao_id'
        ,'cotacao'
        ,'valor_moeda'
        ,'data_contrato'
        ,'indice_correcao_entrega_id'
        ,'data_entrega'
        ,'data_assinatura'
    ];
    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

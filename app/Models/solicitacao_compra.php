<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class solicitacao_compra extends Model
{
    protected $table = 'solicitacao_compras';

    protected $fillable = [
        'nr_solicitacao', 'codigo_centro', 'sequencia_centro', 'id_centro_custo', 'id_conta', 'data_solicitacao',
        'data_necessidade', 'status', 'obs', 'usuario_id', 'enviada_em',
        'atendida_em', 'cancelada_em',
    ];

    public function itens()
    {
        return $this->hasMany(solicitacao_compra_item::class, 'solicitacao_compra_id');
    }

    public function getConnectionName()
    {
        return session()->has('base') ? session('base') : config('database.default');
    }
}

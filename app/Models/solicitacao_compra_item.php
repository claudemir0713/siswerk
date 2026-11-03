<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class solicitacao_compra_item extends Model
{
    protected $table = 'solicitacao_compra_items';

    protected $fillable = [
        'solicitacao_compra_id', 'produto_id', 'descricao', 'und', 'quantidade',
        'quantidade_atendida', 'quantidade_saldo', 'data_necessidade', 'status', 'obs',
    ];

    public function solicitacao()
    {
        return $this->belongsTo(solicitacao_compra::class, 'solicitacao_compra_id');
    }

    public function getConnectionName()
    {
        return session()->has('base') ? session('base') : config('database.default');
    }
}

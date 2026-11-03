<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class solicitacao_compra_item_anexo extends Model
{
    protected $table = 'solicitacao_compra_item_anexos';

    protected $fillable = [
        'solicitacao_compra_item_id', 'disco', 'caminho', 'nome_original', 'mime', 'tamanho', 'usuario_id',
    ];

    public function getConnectionName()
    {
        return session()->has('base') ? session('base') : config('database.default');
    }
}

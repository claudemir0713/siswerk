<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class pedido extends Model
{
    use HasFactory;

    protected $table = 'pedido';
    protected $primaryKey = 'id';


    protected $fillable = [
        'id',
        'fornecedor_id',
        'id_centro_custo',
        'id_conta',
        'nr_pedido',
        'obra',
        'etapa',
        'data_pedido',
        'data_entrega',
        'status',
        'cond_pgto',
        'subtotal_bruto',
        'desconto_total',
        'frete',
        'total',
        'obs',
    ];


    /*
    |--------------------------------------------------------------------------
    | Relacionamentos
    |--------------------------------------------------------------------------
    */

    public function itens()
    {
        return $this->hasMany(pedido_item::class, 'pedido_id');
    }


    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

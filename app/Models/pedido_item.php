<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class pedido_item extends Model
{
    use HasFactory;
    protected $table = 'pedido_items';
    protected $primaryKey = 'id';


    protected $fillable = [
        'id',
        'pedido_id',
        'produto_id',
        'descricao',
        'und',
        'quantidade',
        'valor_unitario',
        'desconto_tipo',
        'desconto_valor',
        'desconto_calculado',
        'valor_total',
        'quantidade_recebida',
        'quantidade_saldo',
        'data_entrega',
        'data_entrega_informada',
    ];


    public function pedido()
    {
        return $this->belongsTo(pedido::class, 'pedido_id');
    }

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

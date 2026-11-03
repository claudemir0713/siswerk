<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class documento_modelo extends Model
{
    use HasFactory;
    protected $primaryKey = 'id';
    protected $table = 'documento_modelo';

    protected $fillable= [
        'id'
        , 'uuid'
        , 'descricao'
        , 'tamanho'
        , 'tipo'
        , 'botaoCor'
        , 'botaoImagem'
        , 'ordem'
        , 'margin_left'
        , 'margin_rigth'
        , 'margin_top'
        , 'margin_bottom'
        , 'margin_header'
        , 'margin_footer'
        , 'informa_filial'
        , 'modelo'

    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

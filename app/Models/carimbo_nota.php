<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class carimbo_nota extends Model
{
    protected $table = 'carimbo_notas';

    protected $fillable = [
        'lote_id', 'ca_cod', 'obra', 'data_carimbo',
        'quantidade', 'quantidade_obs', 'nota', 'nota_obs', 'qualidade', 'qualidade_obs',
        'nome_original', 'arquivo_original', 'arquivo_carimbado', 'usuario_id',
    ];

    protected $casts = ['data_carimbo' => 'date'];

    const ITENS = ['quantidade' => 'Quantidade', 'nota' => 'Nota fiscal', 'qualidade' => 'Qualidade'];

    public function lote()
    {
        return $this->belongsTo(carimbo_lote::class, 'lote_id');
    }

    public function temNc()
    {
        return $this->quantidade === 'NC' || $this->nota === 'NC' || $this->qualidade === 'NC';
    }

    public function getConnectionName()
    {
        return session()->has('base') ? session('base') : config('database.default');
    }
}

<?php

namespace App\Models\Cobranca;

/** Trilha de auditoria da cobranca: toda chamada ao banco, baixa e acao do usuario (requisicao/resposta ja sanitizadas). */
class EventoCobranca extends ModeloCobranca
{
    public $timestamps = false;

    protected $table = 'cobranca_eventos';

    protected $casts = ['created_at' => 'datetime'];
}

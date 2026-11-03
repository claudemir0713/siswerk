<?php

namespace App\Models\Cobranca;

/** Pagamento informado pelo banco (webhook, consulta ou retorno CNAB). `chave` unica = o mesmo pagamento nunca baixa duas vezes. */
class RetornoCobranca extends ModeloCobranca
{
    public $timestamps = false;

    protected $table = 'cobranca_retornos';

    protected $casts = ['valor_pago' => 'float', 'data_pagamento' => 'date', 'recebido_em' => 'datetime', 'processado_em' => 'datetime'];
}

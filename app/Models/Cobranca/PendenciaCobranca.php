<?php

namespace App\Models\Cobranca;

/** Pagamento que NAO foi baixado automaticamente (valor diferente, titulo ja baixado, vinculo ausente...). Decisao humana. */
class PendenciaCobranca extends ModeloCobranca
{
    protected $table = 'cobranca_pendencias';

    protected $casts = ['valor_banco' => 'float', 'valor_financeiro' => 'float', 'data_pagamento' => 'date', 'resolvida_em' => 'datetime'];
}

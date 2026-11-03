<?php

namespace App\Models\Cobranca;

/**
 * Boleto de um titulo do financeiro (fluxo.N). Estados:
 *   rascunho -> enviando -> processando (aceito, aguardando concluir) -> registrado -> liquidado
 *   enviando -> indefinido (timeout/5xx: pode ter chegado ao banco; consultar antes de reenviar)
 *   registrado/processando -> cancelado ; recusado -> erro
 * `fluxo_ativo` (unico) = fluxo_n enquanto o boleto vale: impede dois boletos ativos para o mesmo titulo.
 */
class TituloCobranca extends ModeloCobranca
{
    public const ABERTOS = ['rascunho', 'enviando', 'processando', 'indefinido', 'registrado'];

    protected $table = 'cobranca_titulos';

    protected $casts = ['regras' => 'array', 'valor' => 'float', 'valor_pago' => 'float', 'data_emissao' => 'date', 'data_vencimento' => 'date', 'data_pagamento' => 'date',
        'ultima_tentativa_em' => 'datetime', 'registrado_em' => 'datetime', 'cancelado_em' => 'datetime'];

    /**
     * So se exclui o que o banco nunca registrou: estado encerrado ou que nao passou do envio, sem registro confirmado nem codigo devolvido
     * por ele (o nosso numero nao conta: Itau, Caixa e Bradesco o reservam localmente). Registrado, processando, enviando e indefinido ficam:
     * podem existir no banco.
     */
    public function excluivel(): bool
    {
        return in_array($this->status, ['rascunho', 'pendente_envio', 'erro', 'simulado', 'cancelado'], true)
            && ! $this->registrado_em && ! $this->codigo_externo && ! $this->pix_copia_cola;
    }

    public function configuracao()
    {
        return $this->belongsTo(ConfiguracaoCobranca::class, 'config_id');
    }
}

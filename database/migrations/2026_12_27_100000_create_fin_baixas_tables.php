<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Financeiro, Fase 4A (modo sombra): fin_baixas e fin_baixas_vinculos.
 *
 * fin_baixas é o EVENTO de baixa (o que aparece no extrato); fin_baixas_vinculos liga cada baixa a uma ou várias parcelas
 * financeiras (fin_receber_parcelas) e guarda, por parcela, principal, correção, juros, multa e desconto separados, o saldo
 * antes e depois e os títulos do fluxo envolvidos (original, pago e residual). Estorno é uma NOVA baixa (tipo ESTORNO) que aponta
 * para a original; nada é apagado.
 *
 * Só cria as tabelas (InnoDB, aditivo). Não toca no fluxo nem em nenhuma tabela existente. Sem FK para tabelas MyISAM
 * (fluxo, cli): as colunas fluxo_n_* são só referência. Modo SOMBRA: nenhuma baixa é escrita no fluxo e fin_receber_parcelas
 * (valor_quitado/saldo) continua sendo espelho do Comercial.
 * Convenção do projeto: percorre as conexões mysql, só cria onde existe fin_receber_parcelas e a tabela ainda não existe.
 */
class CreateFinBaixasTables extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            $s = Schema::connection($nome);
            if (!$s->hasTable('emp_empreendimentos') || !$s->hasTable('fin_receber_parcelas')) {
                continue;
            }
            try {
                if (!$s->hasTable('fin_baixas')) {
                    $s->create('fin_baixas', function (Blueprint $t) {
                        $t->engine = 'InnoDB';
                        $t->charset = 'utf8mb3';
                        $t->collation = 'utf8mb3_unicode_ci';
                        $t->increments('id');
                        $t->string('chave', 80)->unique('fin_baixas_chave_unico');      // chave de idempotência: repetir a operação não grava de novo
                        $t->char('hash', 64);                                           // SHA-256 do conteúdo: mesma chave com conteúdo diferente é recusada
                        $t->string('tipo', 8)->default('BAIXA');                        // BAIXA | ESTORNO
                        $t->unsignedInteger('baixa_origem_id')->nullable();             // no ESTORNO: a baixa estornada
                        $t->string('modo', 8)->default('SOMBRA');                       // SOMBRA (4A): o fluxo continua dono da baixa
                        $t->string('origem_tipo', 14)->default('MANUAL');               // MANUAL | LEGADO_FLUXO
                        $t->unsignedInteger('emp_id');
                        $t->date('data_pagamento');
                        $t->decimal('principal', 16, 2)->default(0);
                        $t->decimal('correcao', 16, 2)->default(0);
                        $t->decimal('juros', 16, 2)->default(0);
                        $t->decimal('multa', 16, 2)->default(0);
                        $t->decimal('desconto', 16, 2)->default(0);
                        $t->decimal('nao_decomposto', 16, 2)->default(0);               // recebido além do principal sem composição comprovada (captura do legado)
                        $t->decimal('valor_total', 16, 2)->default(0);                  // principal + correcao + juros + multa + nao_decomposto - desconto
                        $t->string('situacao', 10)->default('CONFIRMADA');             // CONFIRMADA | ESTORNADA
                        $t->text('justificativa')->nullable();
                        $t->unsignedInteger('versao')->default(1);
                        $t->unsignedInteger('usuario_id')->nullable();
                        $t->string('usuario', 100)->nullable();
                        $t->timestamps();
                        $t->unique('baixa_origem_id', 'fin_baixas_origem_unico');       // uma baixa só tem um estorno
                        $t->index(['emp_id', 'data_pagamento'], 'fin_baixas_emp_data');
                        $t->index(['situacao', 'tipo'], 'fin_baixas_sit_tipo');
                        $t->foreign('emp_id', 'fin_baixas_fk_emp')->references('id')->on('emp_empreendimentos');
                        $t->foreign('baixa_origem_id', 'fin_baixas_fk_origem')->references('id')->on('fin_baixas');
                    });
                }
                if (!$s->hasTable('fin_baixas_vinculos')) {
                    $s->create('fin_baixas_vinculos', function (Blueprint $t) {
                        $t->engine = 'InnoDB';
                        $t->charset = 'utf8mb3';
                        $t->collation = 'utf8mb3_unicode_ci';
                        $t->increments('id');
                        $t->unsignedInteger('baixa_id');
                        $t->unsignedInteger('parcela_id');
                        $t->string('tipo', 8)->default('BAIXA');                        // BAIXA | ESTORNO (copia o da baixa)
                        $t->decimal('principal', 16, 2)->default(0);
                        $t->decimal('correcao', 16, 2)->default(0);
                        $t->decimal('juros', 16, 2)->default(0);
                        $t->decimal('multa', 16, 2)->default(0);
                        $t->decimal('desconto', 16, 2)->default(0);
                        $t->decimal('nao_decomposto', 16, 2)->default(0);
                        $t->decimal('valor_total', 16, 2)->default(0);
                        $t->decimal('saldo_antes', 16, 2);                              // valor_devido - principal já baixado (ativo) antes deste vínculo
                        $t->decimal('saldo_depois', 16, 2);                             // saldo_antes -/+ principal (BAIXA/ESTORNO)
                        $t->unsignedInteger('fluxo_n_original')->nullable();            // título da parcela no fluxo quando a baixa foi registrada (MyISAM, sem FK)
                        $t->unsignedInteger('fluxo_n_pago')->nullable();                // linha do fluxo que recebeu o pagamento
                        $t->unsignedInteger('fluxo_n_residual')->nullable();            // linha de saldo criada pelo legado, só com origem comprovada
                        $t->unsignedTinyInteger('ativo')->nullable();                   // 1 enquanto a baixa vale; NULL depois do estorno (e nos vínculos de estorno)
                        $t->unsignedInteger('vinculo_origem_id')->nullable();           // no ESTORNO: o vínculo estornado
                        $t->timestamps();
                        $t->unique(['baixa_id', 'parcela_id'], 'fin_bx_vinc_baixa_parcela');
                        $t->unique(['fluxo_n_pago', 'ativo'], 'fin_bx_vinc_pago_ativo');         // uma linha paga pertence a um só vínculo ativo
                        $t->unique(['fluxo_n_residual', 'ativo'], 'fin_bx_vinc_resid_ativo');
                        $t->unique('vinculo_origem_id', 'fin_bx_vinc_origem_unico');
                        $t->index(['parcela_id', 'ativo'], 'fin_bx_vinc_parcela_ativo');
                        $t->foreign('baixa_id', 'fin_bx_vinc_fk_baixa')->references('id')->on('fin_baixas');
                        $t->foreign('parcela_id', 'fin_bx_vinc_fk_parcela')->references('id')->on('fin_receber_parcelas');
                        $t->foreign('vinculo_origem_id', 'fin_bx_vinc_fk_origem')->references('id')->on('fin_baixas_vinculos');
                    });
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
        // Sem desfazer automático: as tabelas passam a guardar auditoria financeira. Reverter é restaurar o backup da fase.
    }
}

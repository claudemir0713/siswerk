<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Financeiro, Fase 1 (Contas a Receber): fin_receber e fin_receber_parcelas.
 *
 * Não substituem com_contratos nem com_recebiveis: são o envelope financeiro que aponta para eles (um cabeçalho por contrato,
 * uma parcela financeira por recebível, vínculo único com a parcela original). Reajustes continuam em com_reajuste_calculos e
 * renegociações em com_renegociacoes; aqui só se espelha o que a baixa futura (fin_baixas / fin_baixas_vinculos) vai precisar:
 * valor_devido, valor_quitado, saldo, fluxo_n e versao.
 *
 * Só cria as tabelas (InnoDB). Não toca no fluxo nem em nenhuma tabela existente. Sem FK para tabelas MyISAM (fluxo, cli).
 * Convenção do projeto: percorre as conexões mysql, só cria onde existe emp_empreendimentos e a tabela ainda não existe.
 */
class CreateFinReceberTables extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            $s = Schema::connection($nome);
            if (!$s->hasTable('emp_empreendimentos') || !$s->hasTable('com_contratos') || !$s->hasTable('com_recebiveis')) {
                continue;
            }
            try {
                if (!$s->hasTable('fin_receber')) {
                    $s->create('fin_receber', function (Blueprint $t) {
                        $t->engine = 'InnoDB';
                        $t->charset = 'utf8mb3';
                        $t->collation = 'utf8mb3_unicode_ci';
                        $t->increments('id');
                        $t->string('origem_tipo', 20);                       // COM_CONTRATO | LEGADO_RESERVA | OUTRO (imutável)
                        $t->unsignedInteger('origem_id');                    // id do contrato (imutável)
                        $t->string('chave', 60)->unique('fin_receber_chave_unico'); // RC:{origem_tipo}:{origem_id}
                        $t->unsignedInteger('emp_id')->nullable();           // nulo só para carteira legada sem empreendimento (fase futura)
                        $t->unsignedInteger('contrato_id')->nullable();
                        $t->unsignedInteger('unidade_id')->nullable();
                        $t->integer('cli_cod')->nullable();                  // cli.Cod (MyISAM, sem FK)
                        $t->string('situacao', 14)->default('ATIVA');        // ATIVA | ENCERRADA | CANCELADA
                        $t->unsignedInteger('versao')->default(1);
                        $t->unsignedInteger('usuario_id')->nullable();
                        $t->string('usuario', 100)->nullable();
                        $t->timestamps();
                        $t->unique('contrato_id', 'fin_receber_contrato_unico'); // um cabeçalho por contrato; vários NULL são aceitos
                        $t->index(['emp_id', 'situacao'], 'fin_receber_emp_sit');
                        $t->foreign('emp_id', 'fin_receber_fk_emp')->references('id')->on('emp_empreendimentos');
                        $t->foreign('contrato_id', 'fin_receber_fk_contrato')->references('id')->on('com_contratos');
                        $t->foreign('unidade_id', 'fin_receber_fk_unidade')->references('id')->on('emp_unidades');
                    });
                }
                if (!$s->hasTable('fin_receber_parcelas')) {
                    $s->create('fin_receber_parcelas', function (Blueprint $t) {
                        $t->engine = 'InnoDB';
                        $t->charset = 'utf8mb3';
                        $t->collation = 'utf8mb3_unicode_ci';
                        $t->increments('id');
                        $t->unsignedInteger('receber_id');
                        $t->string('origem_tipo', 20);                       // COM_RECEBIVEL | FLUXO_LEGADO (imutável)
                        $t->unsignedInteger('origem_id');                    // com_recebiveis.id (imutável)
                        $t->string('chave', 60)->unique('fin_rec_parc_chave_unico'); // RP:{origem_tipo}:{origem_id}: trava contra título duplicado
                        $t->unsignedInteger('recebivel_id')->nullable();     // vínculo ÚNICO com a parcela original
                        $t->unsignedSmallInteger('ordem');
                        $t->string('tipo', 14);                              // espelha com_recebiveis.tipo
                        $t->date('vencimento')->nullable();
                        $t->decimal('valor_original', 16, 2);                // congelado na criação (nunca muda)
                        $t->decimal('valor_devido', 16, 2);                  // valor vigente da obrigação (espelho de com_recebiveis)
                        $t->decimal('valor_quitado', 16, 2)->default(0);     // hoje espelha com_recebiveis.valor_recebido; com fin_baixas passa a ser a soma dos vínculos
                        $t->decimal('saldo', 16, 2)->default(0);             // valor_devido - valor_quitado
                        $t->unsignedInteger('fluxo_n')->nullable();          // título aberto atual no fluxo (MyISAM, sem FK); nulo se substituída
                        $t->string('situacao', 14)->default('ABERTA');       // ABERTA | PARCIAL | QUITADA | SUBSTITUIDA | CANCELADA
                        $t->unsignedInteger('reneg_id')->nullable();         // renegociação que originou esta parcela (espelho de com_recebiveis.reneg_id)
                        $t->unsignedInteger('substituida_por')->nullable();  // fin_receber_parcelas.id que a substituiu
                        $t->unsignedInteger('versao')->default(1);
                        $t->unsignedInteger('usuario_id')->nullable();
                        $t->string('usuario', 100)->nullable();
                        $t->timestamps();
                        $t->unique('recebivel_id', 'fin_rec_parc_recebivel_unico');
                        $t->unique('fluxo_n', 'fin_rec_parc_fluxo_unico');   // um título do fluxo pertence a uma só parcela
                        $t->index(['receber_id', 'ordem'], 'fin_rec_parc_ordem');
                        $t->index(['situacao', 'vencimento'], 'fin_rec_parc_sit_venc');
                        $t->index('reneg_id', 'fin_rec_parc_reneg');
                        $t->foreign('receber_id', 'fin_rec_parc_fk_receber')->references('id')->on('fin_receber');
                        $t->foreign('recebivel_id', 'fin_rec_parc_fk_recebivel')->references('id')->on('com_recebiveis');
                        $t->foreign('substituida_por', 'fin_rec_parc_fk_subst')->references('id')->on('fin_receber_parcelas');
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

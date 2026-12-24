<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Financeiro, Fase 5: Contas a Pagar (fin_pagar e fin_pagar_parcelas) e as colunas que as baixas efetivas precisam.
 *
 * fin_pagar é a OBRIGAÇÃO (um contrato de suprimentos, uma nota de compra, um contrato de projeto) e fin_pagar_parcelas é cada parcela
 * a pagar, com chave única da origem e vínculo único com o título do fluxo (fluxo_n). Quem decide o valor continua sendo o módulo de
 * origem (sup_*, prj_*): aqui só se espelha, com valor_original congelado, e se guarda o que a baixa produz (valor_quitado, total_pago).
 * O fluxo continua dono da movimentação bancária e da conciliação.
 *
 * Também acrescenta, nas tabelas de baixa da Fase 4A (que estão vazias), a natureza (RECEBER|PAGAR), o plano de recuperação (imagem
 * anterior do fluxo, gravada ANTES de tocar o MyISAM), a conta bancária e a ligação do vínculo com a parcela a pagar.
 * Tudo aditivo: nenhuma tabela legada é alterada. Sem FK para tabelas MyISAM (fluxo, cli, bancos): as colunas são só referência.
 * Convenção do projeto: percorre as conexões mysql e só age onde existe fin_baixas_vinculos.
 */
class CreateFinPagarTables extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            $s = Schema::connection($nome);
            if (!$s->hasTable('emp_empreendimentos') || !$s->hasTable('fin_baixas') || !$s->hasTable('fin_baixas_vinculos')) {
                continue;
            }
            try {
                if (!$s->hasTable('fin_pagar')) {
                    $s->create('fin_pagar', function (Blueprint $t) {
                        $t->engine = 'InnoDB';
                        $t->charset = 'utf8mb3';
                        $t->collation = 'utf8mb3_unicode_ci';
                        $t->increments('id');
                        $t->unsignedInteger('emp_id');
                        $t->string('origem_tipo', 14);                                  // SUP_CONTRATO | SUP_NOTA | PRJ_CONTRATO
                        $t->unsignedInteger('origem_id');
                        $t->string('chave', 80)->unique('fin_pagar_chave_unico');       // PG:{origem_tipo}:{origem_id}
                        $t->unsignedInteger('fornecedor_cli')->nullable();               // cli.Cod (MyISAM, sem FK)
                        $t->string('descricao', 200)->nullable();
                        $t->string('situacao', 10)->default('ABERTA');                  // ABERTA | QUITADA | CANCELADA
                        $t->unsignedInteger('versao')->default(1);
                        $t->unsignedInteger('usuario_id')->nullable();
                        $t->string('usuario', 100)->nullable();
                        $t->timestamps();
                        $t->unique(['origem_tipo', 'origem_id'], 'fin_pagar_origem_unico');
                        $t->index(['emp_id', 'situacao'], 'fin_pagar_emp_sit');
                        $t->foreign('emp_id', 'fin_pagar_fk_emp')->references('id')->on('emp_empreendimentos');
                    });
                }
                if (!$s->hasTable('fin_pagar_parcelas')) {
                    $s->create('fin_pagar_parcelas', function (Blueprint $t) {
                        $t->engine = 'InnoDB';
                        $t->charset = 'utf8mb3';
                        $t->collation = 'utf8mb3_unicode_ci';
                        $t->increments('id');
                        $t->unsignedInteger('pagar_id');
                        $t->string('origem_tipo', 16);                                  // SUP_PARCELA | SUP_RETENCAO | SUP_NOTA | PRJ_ETAPA | PRJ_ADITIVO
                        $t->string('origem_chave', 70);                                  // chave que o módulo de origem já usa (SC12-3, RL12-1...)
                        $t->string('chave', 90)->unique('fin_pagar_parc_chave_unico');  // PP:{origem_tipo}:{origem_chave}: uma parcela financeira por fato gerador
                        $t->unsignedInteger('ordem')->default(1);
                        $t->string('tipo', 10)->default('PARCELA');
                        $t->string('descricao', 200)->nullable();
                        $t->date('vencimento')->nullable();
                        $t->decimal('valor_original', 16, 2);                           // congelado na criação: o título lançado no fluxo (líquido de retenção)
                        $t->decimal('valor_devido', 16, 2);                             // vale o original, salvo ajuste do módulo de origem
                        $t->decimal('valor_bruto', 16, 2)->nullable();                  // valor da parcela do cronograma, antes da retenção
                        $t->decimal('retencao', 16, 2)->nullable();
                        $t->decimal('valor_quitado', 16, 2)->default(0);                // principal baixado (baixas ativas)
                        $t->decimal('total_pago', 16, 2)->default(0);                   // dinheiro que saiu: principal + correção + juros + multa - desconto
                        $t->decimal('saldo', 16, 2)->default(0);                        // valor_devido - valor_quitado
                        $t->unsignedInteger('fluxo_n')->nullable()->unique('fin_pagar_parc_fluxo_unico'); // título atual no fluxo (o saldo em aberto; o pago, se quitada)
                        $t->unsignedInteger('fluxo_n_origem')->nullable();              // título que nasceu com a parcela
                        $t->unsignedInteger('fornecedor_cli')->nullable();
                        $t->unsignedInteger('conta_id')->nullable();                    // fluxo.Desp
                        $t->string('situacao', 10)->default('ABERTA');                  // ABERTA | PARCIAL | QUITADA | CANCELADA
                        $t->unsignedInteger('versao')->default(1);
                        $t->unsignedInteger('usuario_id')->nullable();
                        $t->string('usuario', 100)->nullable();
                        $t->timestamps();
                        $t->index(['pagar_id', 'situacao'], 'fin_pagar_parc_pagar_sit');
                        $t->index(['vencimento', 'situacao'], 'fin_pagar_parc_venc');
                        $t->foreign('pagar_id', 'fin_pagar_parc_fk_pagar')->references('id')->on('fin_pagar');
                    });
                }
                if (!$s->hasColumn('fin_baixas', 'natureza')) {
                    $s->table('fin_baixas', function (Blueprint $t) {
                        $t->string('natureza', 7)->default('RECEBER')->after('tipo');   // RECEBER | PAGAR
                        $t->mediumText('plano')->nullable();                             // imagem anterior do fluxo (recuperação), gravada antes de tocar o MyISAM
                        $t->string('erro', 500)->nullable();
                        $t->unsignedInteger('conta_banco')->nullable();                  // fluxo.CodBancoMov
                        $t->timestamp('confirmada_em')->nullable();
                        $t->index(['natureza', 'situacao'], 'fin_baixas_nat_sit');
                    });
                }
                if (!$s->hasColumn('fin_baixas_vinculos', 'parcela_pagar_id')) {
                    $conn = $s->getConnection();
                    $conn->statement('ALTER TABLE fin_baixas_vinculos MODIFY parcela_id INT UNSIGNED NULL');
                    $s->table('fin_baixas_vinculos', function (Blueprint $t) {
                        $t->unsignedInteger('parcela_pagar_id')->nullable()->after('parcela_id');
                        $t->unique(['baixa_id', 'parcela_pagar_id'], 'fin_bx_vinc_baixa_parcela_pagar');
                        $t->index(['parcela_pagar_id', 'ativo'], 'fin_bx_vinc_pagar_ativo');
                        $t->foreign('parcela_pagar_id', 'fin_bx_vinc_fk_parcela_pagar')->references('id')->on('fin_pagar_parcelas');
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

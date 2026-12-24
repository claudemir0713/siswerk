<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suprimentos, etapa 4: recebimento de mercadoria e nota fiscal de compra próprios (sup_*), com FKs desde a criação.
 *  - sup_recebimentos / sup_recebimento_itens: o que chegou, contra os itens do pedido (saldo, excesso, divergência de preço);
 *  - sup_notas / sup_nota_itens / sup_nota_parcelas: a nota fiscal de compra (manual ou XML da NF-e), seus itens ligados ao pedido
 *    e as parcelas que viram títulos a pagar pela ponte financeira;
 *  - sup_pedido_itens.quantidade_recebida e sup_pedidos.recebimento (+ encerramento): estado denormalizado, sempre recalculado
 *    a partir dos recebimentos registrados.
 * Só cria tabelas e colunas sup_*; nenhuma tabela legada é alterada.
 */
class SuprimentosRecebimentoENotas extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('sup_pedidos') || !$s->hasTable('sup_pedido_itens') || !$s->hasTable('sup_sequencias')) {
                    continue;
                }
                $this->aplicar($s);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function aplicar($s): void
    {
        if (!$s->hasColumn('sup_pedido_itens', 'quantidade_recebida')) {
            $s->table('sup_pedido_itens', function (Blueprint $t) {
                $t->decimal('quantidade_recebida', 16, 4)->default(0);
            });
        }
        if (!$s->hasColumn('sup_pedidos', 'recebimento')) {
            $s->table('sup_pedidos', function (Blueprint $t) {
                $t->string('recebimento', 10)->default('NENHUM')->index();     // NENHUM | PARCIAL | TOTAL | DIVERGENTE | ENCERRADO
                $t->dateTime('encerrado_em')->nullable();
                $t->string('encerrado_por', 100)->nullable();
                $t->text('encerramento_motivo')->nullable();
            });
        }

        if (!$s->hasTable('sup_notas')) {
            $s->create('sup_notas', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('emp_id')->index();
                $t->string('numero', 20);
                $t->string('serie', 5)->nullable();
                $t->char('chave_acesso', 44)->nullable()->unique();
                $t->unsignedInteger('fornecedor_cli');
                $t->string('fornecedor_nome', 150);
                $t->date('emissao');
                $t->date('entrada');
                $t->decimal('valor_produtos', 16, 2)->default(0);
                $t->decimal('frete', 16, 2)->default(0);
                $t->decimal('outras_despesas', 16, 2)->default(0);
                $t->decimal('desconto', 16, 2)->default(0);
                $t->decimal('valor_total', 16, 2)->default(0);
                $t->unsignedInteger('conta_id');
                $t->unsignedInteger('ca_cod');
                $t->string('origem', 8)->default('MANUAL');                    // MANUAL | XML
                $t->string('situacao', 10)->default('LANCADA');                // LANCADA | CANCELADA
                $t->string('xml_caminho', 255)->nullable();
                $t->char('xml_hash', 64)->nullable();
                $t->unsignedInteger('nfc_id')->nullable();                      // nfc.Id (cópia no cadastro antigo, legado: sem FK)
                $t->text('observacao')->nullable();
                $t->text('motivo_cancelamento')->nullable();
                $t->dateTime('cancelada_em')->nullable();
                $t->unsignedInteger('versao')->default(1);
                $t->unsignedInteger('usuario_id')->nullable();
                $t->string('usuario', 100)->nullable();
                $t->timestamps();
                $t->index(['fornecedor_cli', 'numero', 'serie'], 'sup_notas_forn_num');
                $t->foreign('emp_id', 'fk_sup_notas_emp_id')->references('id')->on('emp_empreendimentos')->onDelete('restrict')->onUpdate('restrict');
            });
        }
        if (!$s->hasTable('sup_recebimentos')) {
            $s->create('sup_recebimentos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('emp_id')->index();
                $t->unsignedInteger('pedido_id')->index();
                $t->string('numero', 30)->unique();
                $t->date('data_recebimento');
                $t->string('situacao', 10)->default('REGISTRADO');             // REGISTRADO | CANCELADO
                $t->string('origem', 8)->default('MODULO');                    // MODULO | LEGADO (recebimento adotado do cadastro antigo; um por pedido)
                $t->unsignedInteger('nota_id')->nullable()->index();           // preenchido quando a nota fiscal chega
                $t->string('recebido_por', 100)->nullable();
                $t->string('observacao', 500)->nullable();
                $t->text('motivo_cancelamento')->nullable();
                $t->unsignedInteger('versao')->default(1);
                $t->unsignedInteger('usuario_id')->nullable();
                $t->string('usuario', 100)->nullable();
                $t->timestamps();
                $t->foreign('emp_id', 'fk_sup_receb_emp_id')->references('id')->on('emp_empreendimentos')->onDelete('restrict')->onUpdate('restrict');
                $t->foreign('pedido_id', 'fk_sup_receb_pedido_id')->references('id')->on('sup_pedidos')->onDelete('restrict')->onUpdate('restrict');
                $t->foreign('nota_id', 'fk_sup_receb_nota_id')->references('id')->on('sup_notas')->onDelete('restrict')->onUpdate('restrict');
            });
        }
        if (!$s->hasTable('sup_recebimento_itens')) {
            $s->create('sup_recebimento_itens', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('recebimento_id')->index();
                $t->unsignedInteger('pedido_item_id')->index();
                $t->decimal('quantidade', 16, 4);
                $t->decimal('saldo_anterior', 16, 4)->default(0);
                $t->decimal('saldo_posterior', 16, 4)->default(0);
                $t->decimal('excesso', 16, 4)->default(0);
                $t->decimal('valor_unit_pedido', 16, 4)->default(0);
                $t->decimal('valor_unit_nota', 16, 4)->nullable();
                $t->tinyInteger('divergencia_preco')->default(0);
                $t->text('justificativa')->nullable();
                $t->foreign('recebimento_id', 'fk_sup_recebit_receb_id')->references('id')->on('sup_recebimentos')->onDelete('restrict')->onUpdate('restrict');
                $t->foreign('pedido_item_id', 'fk_sup_recebit_pedit_id')->references('id')->on('sup_pedido_itens')->onDelete('restrict')->onUpdate('restrict');
            });
        }
        if (!$s->hasTable('sup_nota_itens')) {
            $s->create('sup_nota_itens', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('nota_id')->index();
                $t->unsignedInteger('pedido_item_id')->index();
                $t->unsignedInteger('prod_id')->nullable();
                $t->string('descricao', 200);
                $t->string('unidade', 10);
                $t->decimal('quantidade', 16, 4);                              // na unidade do pedido
                $t->decimal('vlr_unit', 16, 4);
                $t->decimal('valor_total', 16, 2);
                $t->decimal('desconto', 16, 2)->default(0);
                $t->decimal('despesa_rateada', 16, 2)->default(0);
                $t->string('und_xml', 10)->nullable();
                $t->decimal('qtd_xml', 16, 4)->nullable();
                $t->decimal('conversor', 16, 6)->nullable();
                $t->string('ncm', 10)->nullable();
                $t->string('cfop', 6)->nullable();
                $t->foreign('nota_id', 'fk_sup_notait_nota_id')->references('id')->on('sup_notas')->onDelete('restrict')->onUpdate('restrict');
                $t->foreign('pedido_item_id', 'fk_sup_notait_pedit_id')->references('id')->on('sup_pedido_itens')->onDelete('restrict')->onUpdate('restrict');
            });
        }
        if (!$s->hasTable('sup_nota_parcelas')) {
            $s->create('sup_nota_parcelas', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('nota_id')->index();
                $t->unsignedSmallInteger('ordem');
                $t->date('vencimento');
                $t->decimal('valor', 16, 2);
                $t->string('chave', 40)->unique();                              // N{nota}-{ordem}
                $t->unsignedInteger('fluxo_n')->nullable();                     // fluxo.N (pela ponte financeira)
                $t->string('situacao', 10)->default('ABERTA');                  // ABERTA | PAGA | CANCELADA
                $t->date('pago_em')->nullable();
                $t->decimal('valor_pago', 16, 2)->nullable();
                $t->foreign('nota_id', 'fk_sup_notapar_nota_id')->references('id')->on('sup_notas')->onDelete('restrict')->onUpdate('restrict');
            });
        }
    }

    public function down()
    {
    }
}

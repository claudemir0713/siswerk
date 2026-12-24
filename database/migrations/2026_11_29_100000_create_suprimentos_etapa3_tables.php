<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suprimentos e Contratos, etapa 3: pedidos de compra a partir da cotação adjudicada, com controle orçamentário (comprometido x
 * orçado por item) e aprovação de estouro por alçada. O pedido emitido é gravado no cadastro legado (pedido e pedido_items), de
 * onde segue o recebimento e a entrada de nota já existentes. Só cria tabelas sup_* (InnoDB). Nada legado é alterado ou excluído.
 */
class CreateSuprimentosEtapa3Tables extends Migration
{
    private function conexoes(): array
    {
        $lista = [];
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') === 'mysql') {
                $lista[] = $nome;
            }
        }
        return $lista;
    }

    public function up()
    {
        foreach ($this->conexoes() as $nome) {
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('sup_cotacoes')) {
                    continue;
                }
                $this->criar($s);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function tabela($s, string $nome, callable $def): void
    {
        if (!$s->hasTable($nome)) {
            $s->create($nome, function (Blueprint $t) use ($def) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $def($t);
            });
        }
    }

    private function criar($s): void
    {
        $this->tabela($s, 'sup_pedidos', function (Blueprint $t) {
            $t->string('numero', 24)->unique();                                // SUPP-{emp}-{seq}
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('cotacao_id')->index();
            $t->unsignedInteger('cotacao_fornecedor_id');
            $t->unsignedInteger('fornecedor_cli');
            $t->string('fornecedor_nome', 150);
            $t->unsignedInteger('sup_solicitacao_id')->index();
            $t->string('situacao', 18)->default('GERADO')->index();           // GERADO | AGUARDA_APROVACAO | APROVADO | EMITIDO | CANCELADO
            $t->unsignedInteger('conta_id');
            $t->string('cond_pgto', 100)->nullable();
            $t->date('data_entrega')->nullable();
            $t->decimal('valor_itens', 16, 2)->default(0);
            $t->decimal('frete', 16, 2)->default(0);
            $t->decimal('total', 16, 2)->default(0);
            $t->decimal('estouro_valor', 16, 2)->default(0);                   // quanto passa do orçado dos itens, no momento da geração
            $t->decimal('estouro_aprovado', 16, 2)->default(0);
            $t->unsignedInteger('pedido_id')->nullable()->unique();            // pedido.id (legado), preenchido na emissão
            $t->string('nr_pedido', 50)->nullable();
            $t->text('motivo')->nullable();
            $t->text('parecer')->nullable();
            $t->unsignedInteger('decidido_por_id')->nullable();
            $t->string('decidido_por', 100)->nullable();
            $t->dateTime('decidido_em')->nullable();
            $t->dateTime('emitido_em')->nullable();
            $t->string('emitido_por', 100)->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->unsignedInteger('criado_por_id')->nullable();
            $t->string('criado_por', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'sup_pedido_itens', function (Blueprint $t) {
            $t->unsignedInteger('pedido_id')->index();
            $t->unsignedInteger('cotacao_item_id')->index();
            $t->unsignedInteger('sol_item_id')->index();                       // sup_solicitacao_itens.id
            $t->string('chave', 40)->index();                                  // item do plano (controle orçamentário)
            $t->string('descricao', 200);
            $t->string('unidade', 10);
            $t->decimal('quantidade', 16, 4);
            $t->decimal('vlr_unit', 16, 4);                                    // unitário efetivo (com desconto e IPI)
            $t->decimal('valor_total', 16, 2);
            $t->decimal('orcado_valor', 16, 2)->default(0);                    // orçado do item (quantidade x orçado unitário)
            $t->unsignedInteger('pedido_item_id')->nullable();                 // pedido_items.id (legado)
        });
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

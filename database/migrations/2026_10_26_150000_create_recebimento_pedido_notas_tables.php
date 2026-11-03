<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Varias notas por pedido (recebimento por item).
 *  - pedido_recebimentos: um registro por item de NF vinculado a item de pedido (quantidades, preco, justificativa).
 *    A fonte da verdade do saldo continua sendo nfc_itens (pedido_item_id); esta tabela guarda o "porque" e o instantaneo.
 *  - pedido_historico: linha do tempo do pedido (notas vinculadas, editadas, excluidas, encerramento...).
 *  - nfc_anexos: PDFs/DANFEs por nota (nao substituem o XML fiscal, que fica em nfc_xml).
 * Idempotente e por base: so cria onde a base tem pedido e nfc.
 */
class CreateRecebimentoPedidoNotasTables extends Migration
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
                if (!$s->hasTable('pedido') || !$s->hasTable('nfc')) {
                    continue;
                }
                if (!$s->hasTable('pedido_recebimentos')) {
                    $s->create('pedido_recebimentos', function (Blueprint $t) {
                        $t->bigIncrements('id');
                        $t->unsignedBigInteger('pedido_id')->index();
                        $t->unsignedBigInteger('pedido_item_id')->index();
                        $t->unsignedInteger('nfc_id')->index();
                        $t->unsignedInteger('nfc_item_id')->nullable()->index();
                        $t->decimal('qtd_pedida', 15, 3)->default(0);
                        $t->decimal('qtd_saldo_anterior', 15, 3)->default(0);
                        $t->decimal('qtd_nota', 15, 3)->default(0);       // quantidade na unidade de estoque (a mesma do pedido)
                        $t->decimal('qtd_saldo_posterior', 15, 3)->default(0);
                        $t->decimal('qtd_excesso', 15, 3)->default(0);
                        $t->decimal('valor_unit_pedido', 15, 4)->default(0);
                        $t->decimal('valor_unit_nota', 15, 4)->default(0);
                        $t->boolean('divergencia_preco')->default(false);
                        $t->text('justificativa')->nullable();
                        $t->unsignedInteger('usuario_id')->nullable();
                        $t->timestamp('created_at')->nullable();
                        $t->timestamp('updated_at')->nullable();
                    });
                }
                if (!$s->hasTable('pedido_historico')) {
                    $s->create('pedido_historico', function (Blueprint $t) {
                        $t->bigIncrements('id');
                        $t->unsignedBigInteger('pedido_id')->index();
                        $t->unsignedInteger('nfc_id')->nullable()->index();
                        $t->string('evento', 40);
                        $t->text('descricao')->nullable();
                        $t->string('status_anterior', 20)->nullable();
                        $t->string('status_novo', 20)->nullable();
                        $t->unsignedInteger('usuario_id')->nullable();
                        $t->timestamp('created_at')->nullable();
                    });
                }
                if (!$s->hasTable('nfc_anexos')) {
                    $s->create('nfc_anexos', function (Blueprint $t) {
                        $t->bigIncrements('id');
                        $t->unsignedInteger('nfc_id')->index();
                        $t->string('tipo', 20)->default('DANFE_PDF');
                        $t->string('nome_original', 200);
                        $t->string('caminho', 255);
                        $t->string('hash_sha256', 64);
                        $t->unsignedInteger('tamanho')->default(0);
                        $t->unsignedInteger('usuario_id')->nullable();
                        $t->timestamp('created_at')->nullable();
                    });
                }
            } catch (\Throwable $e) {
                // base inacessivel neste ambiente: segue para as demais
            }
        }
    }

    public function down()
    {
        // intencionalmente vazio: historico e anexos fiscais nao devem ser descartados por rollback
    }
}

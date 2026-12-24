<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nota fiscal do Suprimentos com item FORA DO PEDIDO: o item da NF-e que não existe no pedido é lançado como item avulso,
 * ligado direto a um produto do cadastro (prod). Por isso sup_nota_itens.pedido_item_id passa a aceitar nulo e ganha
 * as colunas fora_pedido (marca) e justificativa (motivo informado na tela). Nada é apagado nem reescrito: notas antigas ficam com fora_pedido = 0.
 * Só mexe nas bases que já têm sup_nota_itens; idempotente.
 */
class AddForaPedidoToSupNotaItens extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('sup_nota_itens')) {
                    continue;
                }
                if (!$s->hasColumn('sup_nota_itens', 'fora_pedido')) {
                    $s->table('sup_nota_itens', function (Blueprint $t) {
                        $t->unsignedTinyInteger('fora_pedido')->default(0)->after('pedido_item_id');
                        $t->string('justificativa', 255)->nullable()->after('fora_pedido');
                    });
                }
                DB::connection($nome)->statement('ALTER TABLE sup_nota_itens MODIFY pedido_item_id INT UNSIGNED NULL');
            } catch (\Throwable $e) {
                // base inacessivel ou sem permissao: segue para a proxima
            }
        }
    }

    public function down()
    {
    }
}

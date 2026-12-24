<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Link publico para o fornecedor preencher a cotacao. So cria a tabela nova, nas bases que ja tem solicitacao de compra. */
class CreateSolicitacaoCotacaoLinksTable extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            $s = Schema::connection($nome);
            if (!$s->hasTable('solicitacao_compras') || $s->hasTable('solicitacao_cotacao_links')) {
                continue;
            }
            $s->create('solicitacao_cotacao_links', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->string('solicitacao_ids', 200);
                $t->unsignedBigInteger('fornecedor_id')->nullable();
                $t->string('fornecedor_nome', 150)->nullable();
                $t->string('token_hash', 64)->unique();
                $t->longText('precos')->nullable();
                $t->string('prazo_entrega', 100)->nullable();
                $t->string('cond_pagamento', 100)->nullable();
                $t->string('obs', 500)->nullable();
                $t->timestamp('respondido_em')->nullable();
                $t->timestamp('expira_em')->nullable();
                $t->unsignedBigInteger('usuario_id')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down()
    {
    }
}

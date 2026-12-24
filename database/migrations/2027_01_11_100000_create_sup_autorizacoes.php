<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Autorização de pagamento da nota fiscal de compra do Suprimentos (sup_notas), pelo diretor:
 *  - sup_autorizacoes: um pedido de autorização por nota (PENDENTE → APROVADA / RECUSADA / CANCELADA), com quem decidiu, quando, por onde (LINK ou SISTEMA) e de qual IP.
 *    notas pedidas juntas dividem o mesmo lote_hash (SHA-256 do segredo do link; o segredo em si nunca é gravado).
 *  - sup_parametros: parâmetros da empresa (chave/valor); aqui "exigir_autorizacao_pagamento" (bloqueia a baixa de título sem aprovação digital).
 * Só cria tabelas novas nas bases que já têm sup_notas; idempotente; não altera nada existente.
 */
class CreateSupAutorizacoes extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('sup_notas')) {
                    continue;
                }
                if (!$s->hasTable('sup_autorizacoes')) {
                    $s->create('sup_autorizacoes', function (Blueprint $t) {
                        $t->bigIncrements('id');
                        $t->unsignedBigInteger('emp_id')->index();
                        $t->unsignedBigInteger('nota_id')->index();
                        $t->string('situacao', 12)->default('PENDENTE')->index();
                        $t->char('lote_hash', 64)->index();
                        $t->unsignedBigInteger('destinatario_id')->nullable();
                        $t->string('destinatario_nome', 120)->nullable();
                        $t->string('destinatario_email', 150)->nullable();
                        $t->dateTime('expira_em');
                        $t->unsignedBigInteger('solicitada_por_id')->nullable();
                        $t->string('solicitada_por', 120)->nullable();
                        $t->dateTime('solicitada_em');
                        $t->unsignedBigInteger('decidida_por_id')->nullable();
                        $t->string('decidida_por', 120)->nullable();
                        $t->dateTime('decidida_em')->nullable();
                        $t->string('decidida_ip', 45)->nullable();
                        $t->string('decidida_via', 10)->nullable();
                        $t->string('motivo', 255)->nullable();
                        $t->string('codigo', 12)->nullable();
                        $t->timestamps();
                    });
                }
                if (!$s->hasTable('sup_parametros')) {
                    $s->create('sup_parametros', function (Blueprint $t) {
                        $t->string('chave', 60)->primary();
                        $t->string('valor', 255)->nullable();
                        $t->timestamps();
                    });
                }
            } catch (\Throwable $e) {
                // base inacessivel ou sem permissao: segue para a proxima
            }
        }
    }

    public function down()
    {
    }
}

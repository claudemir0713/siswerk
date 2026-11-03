<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auditoria da rotina "Criar nova base" (banco central de acesso).
 * `operacao` e o identificador unico da solicitacao: impede reprocessamento.
 */
class CreateBaseCriacoesTable extends Migration
{
    public function up()
    {
        Schema::create('base_criacoes', function (Blueprint $table) {
            $table->id();
            $table->string('operacao', 36)->unique();
            $table->unsignedBigInteger('usuario_id');
            $table->string('ip', 45)->nullable();
            $table->string('base_modelo', 64);
            $table->string('nome_exibicao', 120);
            $table->string('codigo', 20);
            $table->string('banco_novo', 64)->index();
            $table->text('opcoes')->nullable();
            $table->text('usuarios')->nullable();
            $table->text('backups')->nullable();
            $table->text('etapas')->nullable();
            $table->mediumText('relatorio')->nullable();
            $table->string('status', 20)->default('pendente')->index();
            $table->text('mensagem_tecnica')->nullable();
            $table->unsignedBigInteger('base_id')->nullable();
            $table->dateTime('iniciado_em')->nullable();
            $table->dateTime('finalizado_em')->nullable();
            $table->unsignedInteger('duracao_ms')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('base_criacoes');
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Numeracao da solicitacao de compra por centro de custo (formato 2004/0004).
 * `nr_solicitacao` continua sendo o numero formatado exibido em todo o sistema;
 * o codigo do centro e a sequencia ficam gravados a parte. Solicitacoes antigas
 * mantem o numero que tinham (codigo_centro e sequencia_centro ficam nulos).
 * A tabela de sequencias guarda o ultimo numero de cada centro, para que
 * exclusao ou cancelamento nunca liberem um numero ja usado.
 */
class NumeracaoSolicitacaoCompraPorCentro extends Migration
{
    public function up()
    {
        Schema::table('solicitacao_compras', function (Blueprint $table) {
            $table->string('codigo_centro', 20)->nullable()->after('nr_solicitacao');
            $table->unsignedInteger('sequencia_centro')->nullable()->after('codigo_centro');
            $table->unique(['codigo_centro', 'sequencia_centro'], 'uq_sc_centro_sequencia');
        });

        Schema::create('solicitacao_compra_sequencias', function (Blueprint $table) {
            $table->string('codigo_centro', 20)->primary();
            $table->unsignedInteger('ultima_sequencia')->default(0);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('solicitacao_compra_sequencias');

        Schema::table('solicitacao_compras', function (Blueprint $table) {
            $table->dropUnique('uq_sc_centro_sequencia');
            $table->dropColumn(['codigo_centro', 'sequencia_centro']);
        });
    }
}

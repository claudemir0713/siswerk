<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modelo de texto do contrato (editável por tela), um para todos os tipos ('TODOS') e, se quiser, um por tipo de contrato.
 * Cada gravação cria uma versão nova; só a última ativa vale. A minuta gerada guarda o texto usado, então mudar o modelo
 * não altera contratos já gerados. Só cria a tabela sup_contrato_modelos nas conexões que já têm o módulo.
 */
class CreateSupContratoModelos extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('sup_pedidos') || $s->hasTable('sup_contrato_modelos')) {
                    continue;
                }
                $s->create('sup_contrato_modelos', function (Blueprint $t) {
                    $t->engine = 'InnoDB';
                    $t->increments('id');
                    $t->string('tipo', 14)->default('TODOS');                  // TODOS | EMPREITADA | SERVICO | FORNECIMENTO
                    $t->unsignedInteger('versao')->default(1);
                    $t->longText('conteudo');
                    $t->boolean('ativo')->default(true);
                    $t->unsignedInteger('usuario_id')->nullable();
                    $t->string('usuario', 100)->nullable();
                    $t->timestamps();
                    $t->index(['tipo', 'ativo'], 'sup_ct_mod_tipo');
                });
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modelo de texto do documento da proposta (editável e versionado). Só cria com_proposta_modelos nas bases que já têm com_propostas.
 */
class CreateComPropostaModelos extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') { continue; }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('com_propostas') || $s->hasTable('com_proposta_modelos')) { continue; }
                $s->create('com_proposta_modelos', function (Blueprint $t) {
                    $t->engine = 'InnoDB';
                    $t->increments('id');
                    $t->unsignedSmallInteger('versao');
                    $t->mediumText('conteudo');
                    $t->boolean('ativo')->default(true);
                    $t->unsignedInteger('usuario_id')->nullable();
                    $t->string('usuario', 100)->nullable();
                    $t->timestamps();
                });
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
        // Intencionalmente nao apaga dados.
    }
}

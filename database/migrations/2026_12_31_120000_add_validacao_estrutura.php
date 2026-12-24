<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Só acrescenta colunas: área computável por pavimento e a marca de "estrutura validada" (diferente de apenas gerada). */
class AddValidacaoEstrutura extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            $s = Schema::connection($nome);
            if (!$s->hasTable('emp_estrutura') || !$s->hasTable('emp_empreendimentos')) {
                continue;
            }
            if (!$s->hasColumn('emp_estrutura', 'area_computavel')) {
                $s->table('emp_estrutura', function (Blueprint $t) {
                    $t->decimal('area_computavel', 14, 2)->nullable();
                });
            }
            if (!$s->hasColumn('emp_empreendimentos', 'estrutura_validada_hash')) {
                $s->table('emp_empreendimentos', function (Blueprint $t) {
                    $t->timestamp('estrutura_validada_em')->nullable();
                    $t->string('estrutura_validada_por', 100)->nullable();
                    $t->string('estrutura_validada_hash', 64)->nullable();
                });
            }
        }
    }

    public function down()
    {
    }
}

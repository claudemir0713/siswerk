<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Areas de parecer cadastraveis por empresa. Semeia as areas padrao. Idempotente. */
class CreateTerrenoParecerAreasTable extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('terreno_oportunidades')) {
                    continue;
                }
                if (!$s->hasTable('terreno_parecer_areas')) {
                    $s->create('terreno_parecer_areas', function (Blueprint $t) {
                        $t->engine = 'InnoDB';
                        $t->increments('id');
                        $t->string('chave', 15)->unique();
                        $t->string('nome', 60);
                        $t->boolean('obrigatoria')->default(true);   // exigida antes de enviar para aprovacao
                        $t->boolean('ativa')->default(true);
                        $t->unsignedSmallInteger('ordem')->default(0);
                        $t->timestamps();
                    });
                }
                $db = DB::connection($nome);
                if (!$db->table('terreno_parecer_areas')->exists()) {
                    $ordem = 10;
                    foreach (config('terreno.pareceres_areas') as $chave => $rotulo) {
                        $db->table('terreno_parecer_areas')->insert(['chave' => $chave, 'nome' => $rotulo, 'obrigatoria' => 1, 'ativa' => 1, 'ordem' => $ordem, 'created_at' => now(), 'updated_at' => now()]);
                        $ordem += 10;
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
    }
}

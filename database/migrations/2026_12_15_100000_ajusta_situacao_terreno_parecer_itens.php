<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Documentos de parecer passam a usar as fases do parecer: Pendente, Favoravel, Favoravel com ressalva, Desfavoravel. */
class AjustaSituacaoTerrenoParecerItens extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('terreno_parecer_itens')) {
                    continue;
                }
                $s->table('terreno_parecer_itens', function ($t) {
                    $t->string('situacao', 30)->default('Pendente')->change();
                });
                $db = DB::connection($nome);
                $db->table('terreno_parecer_itens')->where('situacao', 'Conferido')->update(['situacao' => 'Favorável']);
                $db->table('terreno_parecer_itens')->where('situacao', 'Dispensado')->update(['situacao' => 'Favorável com ressalva']);
                $db->table('terreno_parecer_itens')->where('situacao', 'Anexado')->update(['situacao' => 'Pendente']);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
    }
}

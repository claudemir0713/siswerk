<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nota de consulta gerada pela medição de um contrato (origem CONTRATO): guarda de qual contrato e parcela veio.
 * Só altera conexões que já têm o módulo (sup_notas).
 */
class AddContratoToSupNotas extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') { continue; }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('sup_notas') || $s->hasColumn('sup_notas', 'contrato_id')) { continue; }
                $s->table('sup_notas', function (Blueprint $t) {
                    $t->unsignedInteger('contrato_id')->nullable();
                    $t->unsignedSmallInteger('parcela_ordem')->nullable();
                });
            } catch (\Throwable $e) {
                // conexão sem acesso: ignora
            }
        }
    }

    public function down()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') { continue; }
            try {
                $s = Schema::connection($nome);
                if ($s->hasTable('sup_notas') && $s->hasColumn('sup_notas', 'contrato_id')) { $s->table('sup_notas', function (Blueprint $t) { $t->dropColumn(['contrato_id', 'parcela_ordem']); }); }
            } catch (\Throwable $e) {
            }
        }
    }
}

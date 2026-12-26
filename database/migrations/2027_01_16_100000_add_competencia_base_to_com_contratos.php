<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data-base (competência AAAA-MM) do índice de correção informada nas formas de pagamento do contrato.
 * Só altera as bases que já têm com_contratos.
 */
class AddCompetenciaBaseToComContratos extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') { continue; }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('com_contratos') || $s->hasColumn('com_contratos', 'competencia_base')) { continue; }
                $s->table('com_contratos', function (Blueprint $t) {
                    $t->string('competencia_base', 7)->nullable();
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

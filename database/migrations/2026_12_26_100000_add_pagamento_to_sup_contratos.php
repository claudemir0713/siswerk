<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Forma de pagamento do contrato: CRONOGRAMA (parcelas com percentual) ou MEDICAO (sem parcelas fixas: cada medição
 * entregue com documento/nota fiscal vira uma parcela na hora de liberar o pagamento). Só altera conexões com o módulo.
 */
class AddPagamentoToSupContratos extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') { continue; }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('sup_contratos') || $s->hasColumn('sup_contratos', 'pagamento')) { continue; }
                $s->table('sup_contratos', function (Blueprint $t) { $t->string('pagamento', 10)->default('CRONOGRAMA'); });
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
                if ($s->hasTable('sup_contratos') && $s->hasColumn('sup_contratos', 'pagamento')) { $s->table('sup_contratos', function (Blueprint $t) { $t->dropColumn('pagamento'); }); }
            } catch (\Throwable $e) {
            }
        }
    }
}

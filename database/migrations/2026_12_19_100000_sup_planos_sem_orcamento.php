<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Suprimentos: o plano de compras pode existir sem orçamento aprovado (itens digitados), então o vínculo passa a ser opcional. */
class SupPlanosSemOrcamento extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                if (!Schema::connection($nome)->hasTable('sup_planos')) {
                    continue;
                }
                DB::connection($nome)->statement('ALTER TABLE `sup_planos` MODIFY `orc_id` INT UNSIGNED NULL, MODIFY `orc_versao` INT UNSIGNED NULL');
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
    }
}

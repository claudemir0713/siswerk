<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Aquisição de terreno: parte (ou todo) o preço pago em apartamentos do empreendimento (permuta), na proposta e no contrato. */
class TerrenoPermutaApartamentos extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                foreach (['terreno_propostas', 'terreno_contratos'] as $tabela) {
                    if ($s->hasTable($tabela) && !$s->hasColumn($tabela, 'permuta')) {
                        $s->table($tabela, function (Blueprint $t) {
                            $t->decimal('permuta', 16, 2)->default(0)->after('entrada');
                            $t->string('permuta_descricao', 255)->nullable()->after('permuta');
                        });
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

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NFS-e: a liberacao da emissao em PRODUCAO passa a ser feita na tela de Configuracao do prestador (por configuracao),
 * em vez de variavel do .env. Padrao bloqueado. Idempotente.
 */
class AddProducaoLiberadaNfseConfiguracoes extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if ($s->hasTable('nfse_configuracoes') && !$s->hasColumn('nfse_configuracoes', 'producao_liberada')) {
                    $s->table('nfse_configuracoes', function (Blueprint $t) {
                        $t->boolean('producao_liberada')->default(false)->after('ativo');
                    });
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

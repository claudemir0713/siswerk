<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Registro de abertura do link de cotacao pelo fornecedor: primeira, ultima e quantas vezes. So acrescenta colunas, nas bases que ja tem a tabela. */
class AddAberturaToSolicitacaoCotacaoLinksTable extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('solicitacao_cotacao_links')) {
                    continue;
                }
                if (!$s->hasColumn('solicitacao_cotacao_links', 'aberto_vezes')) {
                    $s->table('solicitacao_cotacao_links', function (Blueprint $t) {
                        $t->timestamp('aberto_primeira_em')->nullable();
                        $t->timestamp('aberto_ultima_em')->nullable();
                        $t->unsignedInteger('aberto_vezes')->default(0);
                    });
                }
            } catch (\Throwable $e) {
                // base inacessivel: segue para a proxima
            }
        }
    }

    public function down()
    {
    }
}

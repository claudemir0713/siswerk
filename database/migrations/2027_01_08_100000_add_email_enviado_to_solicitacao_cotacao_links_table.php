<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Registro do envio do link de cotacao por e-mail: quando, para quem e quantas vezes. So acrescenta colunas, nas bases que ja tem a tabela. */
class AddEmailEnviadoToSolicitacaoCotacaoLinksTable extends Migration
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
                if (!$s->hasColumn('solicitacao_cotacao_links', 'email_enviado_vezes')) {
                    $s->table('solicitacao_cotacao_links', function (Blueprint $t) {
                        $t->timestamp('email_enviado_em')->nullable();
                        $t->string('email_enviado_para', 150)->nullable();
                        $t->unsignedInteger('email_enviado_vezes')->default(0);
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

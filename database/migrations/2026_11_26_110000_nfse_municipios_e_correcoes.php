<?php

use App\Services\Nfse\MunicipiosIbge;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Apoio a auditoria do cadastro de clientes para a NFS-e:
 *  - nfse_municipios: 5.570 municipios com codigo IBGE (database/data/ibge_municipios.csv). O cadastro cli so tem nome e UF; a DPS exige o IBGE.
 *  - nfse_cadastro_correcoes: trilha de cada correcao feita no cadastro de cliente pela tela (antes/depois), porque altera dado mestre.
 * Idempotente e por base: so cria onde a base tem a tabela cli.
 */
class NfseMunicipiosECorrecoes extends Migration
{
    private function conexoes(): array
    {
        $lista = [];
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') === 'mysql') {
                $lista[] = $nome;
            }
        }
        return $lista;
    }

    /** Cria as tabelas que faltam e carrega os municipios (usado tambem pelos testes, em SQLite). */
    public static function criar($conexao): void
    {
        $s = $conexao->getSchemaBuilder();
        if (!$s->hasTable('nfse_municipios')) {
            $s->create('nfse_municipios', function (Blueprint $t) {
                $t->string('codigo', 7)->primary();
                $t->string('uf', 2);
                $t->string('nome', 80);
                $t->string('nome_busca', 80);
                $t->index(['nome_busca', 'uf'], 'nfse_mun_busca');
            });
        }
        if (!$s->hasTable('nfse_cadastro_correcoes')) {
            $s->create('nfse_cadastro_correcoes', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('cli_cod')->index();
                $t->unsignedInteger('usuario_id')->nullable();
                $t->text('antes');
                $t->text('depois');
                $t->timestamp('created_at')->nullable();
            });
        }
        if ($conexao->table('nfse_municipios')->count() === 0) {
            MunicipiosIbge::carregar($conexao);
        }
    }

    public function up()
    {
        foreach ($this->conexoes() as $nome) {
            try {
                $c = \Illuminate\Support\Facades\DB::connection($nome);
                if (!$c->getSchemaBuilder()->hasTable('cli')) {
                    continue;
                }
                self::criar($c);
            } catch (\Throwable $e) {
                // base inacessivel neste ambiente: segue para as demais
            }
        }
    }

    public function down()
    {
        // intencionalmente vazio: a trilha de correcoes do cadastro nao pode ser perdida por rollback
    }
}

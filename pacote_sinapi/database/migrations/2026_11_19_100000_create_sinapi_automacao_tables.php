<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Automacao mensal do SINAPI: tabelas sinapi_* (InnoDB) e colunas de revisao/publicacao nas tabelas orc_sinapi_* e em orc_orcamentos.
 * Idempotente e por base: so onde existe orc_sinapi_importacoes (modulo Orcamento Executivo). Nao apaga nem renomeia dados;
 * as colunas novas tem padrao que preserva o comportamento atual (revisao 0, publicada 1). O down() e vazio de proposito.
 */
class CreateSinapiAutomacaoTables extends Migration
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

    public function up()
    {
        $falhas = [];
        foreach ($this->conexoes() as $nome) {
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('orc_sinapi_importacoes')) {
                    continue;
                }
                $this->criar($s);
            } catch (\Throwable $e) {
                report($e);
                $falhas[] = $nome . ': ' . $e->getMessage();
            }
        }
        if ($falhas) {
            // nao engole o erro: a migration nao e registrada e, sendo idempotente, pode ser repetida depois de corrigir
            throw new \RuntimeException('Automacao SINAPI: falha em ' . implode(' | ', $falhas));
        }
    }

    /** Schema::hasColumn consulta colunas geradas e quebra em MySQL/MariaDB antigos; SHOW COLUMNS funciona em todos (SQLite usa o padrao). */
    private function temColuna($s, string $tabela, string $coluna): bool
    {
        $c = $s->getConnection();
        if ($c->getDriverName() === 'mysql') {
            return count($c->select('SHOW COLUMNS FROM `' . str_replace('`', '', $tabela) . '` LIKE ' . $c->getPdo()->quote($coluna))) > 0;
        }
        return $s->hasColumn($tabela, $coluna);
    }

    private function tabela($s, string $nome, callable $def): void
    {
        if (!$s->hasTable($nome)) {
            $s->create($nome, function (Blueprint $t) use ($def) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $def($t);
            });
        }
    }

    public function criar($s): void
    {
        $this->tabela($s, 'sinapi_config', function (Blueprint $t) {
            $t->string('chave', 60)->unique();
            $t->text('valor')->nullable();
            $t->timestamps();
        });

        $this->tabela($s, 'sinapi_publicacoes', function (Blueprint $t) {
            $t->string('competencia', 7);
            $t->unsignedSmallInteger('revisao')->default(0);
            $t->unsignedInteger('revisao_de_id')->nullable();
            $t->string('estado', 30)->index();
            $t->unsignedTinyInteger('retificacao')->default(0);
            $t->string('origem', 12)->default('AUTOMATICA');       // AUTOMATICA | MANUAL
            $t->string('arquivo_nome', 200)->nullable();
            $t->string('url_origem', 500)->nullable();
            $t->unsignedBigInteger('tamanho')->nullable();
            $t->string('mime', 100)->nullable();
            $t->string('hash_sha256', 64)->nullable()->index();
            $t->string('uf', 2)->default('SC');
            $t->string('regimes', 60)->nullable();
            $t->string('caminho_original', 255)->nullable();
            $t->string('caminho_extraido', 255)->nullable();
            $t->string('caminho_validacao', 255)->nullable();
            $t->string('caminho_resumo', 255)->nullable();
            $t->text('resumo')->nullable();                           // JSON: contagens e comparacao
            $t->text('erro')->nullable();
            $t->unsignedTinyInteger('tentativa')->default(0);
            $t->unsignedTinyInteger('progresso')->default(0);
            $t->timestamp('detectada_em')->nullable();
            $t->timestamp('baixada_em')->nullable();
            $t->timestamp('validada_em')->nullable();
            $t->timestamp('preparada_em')->nullable();
            $t->timestamp('aprovada_em')->nullable();
            $t->timestamp('importada_em')->nullable();
            $t->timestamp('publicada_em')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
            $t->unique(['competencia', 'revisao'], 'sinapi_pub_chave');
        });

        $this->tabela($s, 'sinapi_execucoes', function (Blueprint $t) {
            $t->unsignedInteger('publicacao_id')->nullable()->index();
            $t->string('job', 60);
            $t->string('fila', 20)->default('sinapi');
            $t->string('estado', 12)->default('EXECUTANDO');        // EXECUTANDO | SUCESSO | FALHA
            $t->unsignedTinyInteger('tentativa')->default(1);
            $t->unsignedTinyInteger('progresso')->default(0);
            $t->text('mensagem')->nullable();
            $t->timestamp('inicio')->nullable();
            $t->timestamp('fim')->nullable();
            $t->timestamps();
        });

        $this->tabela($s, 'sinapi_logs', function (Blueprint $t) {
            $t->unsignedInteger('publicacao_id')->nullable()->index();
            $t->string('nivel', 6)->default('INFO');                // INFO | OK | WARN | ERRO
            $t->string('mensagem', 500);
            $t->text('contexto')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        $this->tabela($s, 'sinapi_validacoes', function (Blueprint $t) {
            $t->unsignedInteger('publicacao_id')->index();
            $t->string('chave', 40);
            $t->string('titulo', 200);
            $t->string('status', 6);                                // OK | ALERTA | ERRO
            $t->text('detalhe')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        $this->tabela($s, 'sinapi_stg_itens', function (Blueprint $t) {
            $t->unsignedInteger('publicacao_id');
            $t->string('regime', 15);
            $t->string('tipo', 12);
            $t->string('codigo', 20);
            $t->string('descricao', 300);
            $t->string('unidade', 12)->nullable();
            $t->string('classe', 60)->nullable();
            $t->decimal('preco', 16, 4)->default(0);
            $t->index(['publicacao_id', 'regime', 'tipo', 'codigo'], 'sinapi_stg_it_busca');
        });

        $this->tabela($s, 'sinapi_stg_coef', function (Blueprint $t) {
            $t->unsignedInteger('publicacao_id');
            $t->string('regime', 15);
            $t->string('comp_codigo', 20);
            $t->string('item_tipo', 12);
            $t->string('item_codigo', 20);
            $t->decimal('coeficiente', 16, 6)->default(0);
            $t->index(['publicacao_id', 'regime', 'comp_codigo'], 'sinapi_stg_co_busca');
        });

        $this->tabela($s, 'sinapi_diferencas', function (Blueprint $t) {
            $t->unsignedInteger('publicacao_id');
            $t->string('regime', 15);
            $t->string('tipo', 20);                                 // PRECO NOVO REMOVIDO UNIDADE SEM_COMPONENTES DIVERGENCIA_TOTAL COEFICIENTE
            $t->string('item_tipo', 12)->nullable();
            $t->string('codigo', 20);
            $t->string('descricao', 300)->nullable();
            $t->decimal('anterior', 16, 4)->nullable();
            $t->decimal('novo', 16, 4)->nullable();
            $t->string('unidade_anterior', 12)->nullable();
            $t->string('unidade_nova', 12)->nullable();
            $t->decimal('variacao_pct', 10, 2)->nullable();
            $t->unsignedInteger('impacto')->default(0);
            $t->unsignedTinyInteger('alerta')->default(0);
            $t->string('detalhe', 255)->nullable();
            $t->index(['publicacao_id', 'tipo', 'alerta'], 'sinapi_dif_busca');
        });

        $this->tabela($s, 'sinapi_aprovacoes', function (Blueprint $t) {
            $t->unsignedInteger('publicacao_id')->index();
            $t->string('decisao', 12);                              // APROVADA | CANCELADA
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->text('justificativa')->nullable();
            $t->string('hash_sha256', 64)->nullable();
            $t->unsignedTinyInteger('ciencia_variacoes')->default(0);
            $t->unsignedInteger('variacoes_alerta')->default(0);
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        // ---- revisao e publicacao nas tabelas SINAPI do Orcamento (defaults preservam o que ja existe) ----
        if (!$this->temColuna($s, 'orc_sinapi_importacoes', 'revisao')) {
            $s->table('orc_sinapi_importacoes', function (Blueprint $t) {
                $t->unsignedSmallInteger('revisao')->default(0);
                $t->unsignedTinyInteger('publicada')->default(1);
                $t->unsignedInteger('publicacao_id')->nullable()->index();
            });
            $s->table('orc_sinapi_importacoes', function (Blueprint $t) {
                $t->dropUnique('orc_sin_imp_chave');
            });
            $s->table('orc_sinapi_importacoes', function (Blueprint $t) {
                $t->unique(['competencia', 'uf', 'regime', 'tipo_arquivo', 'revisao'], 'orc_sin_imp_chave2');
            });
        }
        foreach (['orc_sinapi_itens' => 'orc_sin_it_rev', 'orc_sinapi_coef' => 'orc_sin_co_rev'] as $tab => $idx) {
            if ($s->hasTable($tab) && !$this->temColuna($s, $tab, 'revisao')) {
                $s->table($tab, function (Blueprint $t) {
                    $t->unsignedSmallInteger('revisao')->default(0);
                });
                $s->table($tab, function (Blueprint $t) use ($tab, $idx) {
                    $t->index($tab === 'orc_sinapi_itens' ? ['competencia', 'uf', 'regime', 'revisao', 'tipo', 'codigo'] : ['competencia', 'uf', 'regime', 'revisao', 'comp_codigo'], $idx);
                });
            }
        }
        if ($s->hasTable('orc_orcamentos') && !$this->temColuna($s, 'orc_orcamentos', 'sinapi_revisao')) {
            $s->table('orc_orcamentos', function (Blueprint $t) {
                $t->unsignedSmallInteger('sinapi_revisao')->default(0);
            });
        }
    }

    public function down()
    {
        // intencionalmente vazio: nunca remove dados de importacao ja realizados
    }
}

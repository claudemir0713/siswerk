<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Orcamento Executivo e Planejamento: cria as tabelas orc_* (InnoDB). Idempotente e por base: so onde existe prj_pacotes
 * (modulo de Projetos). NAO altera, exclui, renomeia ou sobrescreve nenhuma tabela ou dado existente.
 */
class CreateOrcamentoExecutivoTables extends Migration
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
        foreach ($this->conexoes() as $nome) {
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('prj_pacotes') || !$s->hasTable('emp_empreendimentos')) {
                    continue;
                }
                $this->criar($s);
            } catch (\Throwable $e) {
                report($e);
            }
        }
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

    private function criar($s): void
    {
        // ---- versoes do orcamento (imutaveis apos submetidas) ----
        $this->tabela($s, 'orc_orcamentos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedSmallInteger('versao');
            $t->unsignedInteger('pacote_id')->index();               // pacote executivo congelado (somente leitura)
            $t->string('pacote_hash', 64)->nullable();
            $t->string('situacao', 15)->default('RASCUNHO');
            $t->date('data_base')->nullable();
            $t->string('competencia', 7)->nullable();                // SINAPI: AAAA-MM
            $t->string('uf', 2)->default('SC');
            $t->string('regime', 15)->default('NAO_DESONERADO');
            $t->decimal('bdi', 7, 2)->default(0);
            $t->decimal('encargos_pct', 7, 2)->default(0);           // sobre a mao de obra propria
            $t->unsignedSmallInteger('cond_pgto_dias')->default(30);
            $t->decimal('retencao_pct', 5, 2)->default(0);
            $t->tinyInteger('exige_vinculo')->default(1);
            $t->text('justificativa')->nullable();                   // motivo da revisao
            $t->text('justificativa_viabilidade')->nullable();
            $t->decimal('total', 16, 2)->default(0);
            $t->decimal('area_ref', 14, 2)->default(0);
            $t->unsignedInteger('base_id')->nullable();              // versao de origem (revisao)
            $t->dateTime('dados_em')->nullable();                    // ultima alteracao de EAP/quantitativo/preco
            $t->dateTime('fisico_fechado_em')->nullable();
            $t->dateTime('financeiro_fechado_em')->nullable();
            $t->dateTime('compras_geradas_em')->nullable();
            $t->string('hash_conteudo', 64)->nullable();
            $t->longText('linha_base')->nullable();
            $t->string('submetido_por', 100)->nullable();
            $t->unsignedInteger('submetido_por_id')->nullable();
            $t->dateTime('submetido_em')->nullable();
            $t->string('aprovado_por', 100)->nullable();
            $t->dateTime('aprovado_em')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
            $t->unique(['emp_id', 'versao'], 'orc_orc_emp_versao');
        });
        $this->tabela($s, 'orc_aprovacoes', function (Blueprint $t) {
            $t->unsignedInteger('orc_id')->index();
            $t->string('acao', 20);
            $t->decimal('valor', 16, 2)->nullable();
            $t->text('justificativa')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        // ---- EAP e quantitativos ----
        $this->tabela($s, 'orc_eap', function (Blueprint $t) {
            $t->unsignedInteger('orc_id')->index();
            $t->unsignedInteger('pai_id')->nullable()->index();
            $t->string('tipo', 20);
            $t->string('codigo', 30);
            $t->string('nome', 150);
            $t->unsignedInteger('ordem')->default(0);
            $t->unsignedInteger('estrutura_id')->nullable();         // emp_estrutura
            $t->unsignedInteger('unidade_id')->nullable();           // emp_unidades
            $t->string('und', 10)->nullable();
            $t->timestamps();
            $t->unique(['orc_id', 'codigo'], 'orc_eap_codigo');
        });
        $this->tabela($s, 'orc_quantitativos', function (Blueprint $t) {
            $t->unsignedInteger('orc_id')->index();
            $t->unsignedInteger('eap_id')->index();
            $t->string('descricao', 150);
            $t->string('und', 10);
            $t->decimal('quantidade', 16, 4);
            $t->string('origem', 20);
            $t->string('referencia', 20)->nullable();
            $t->text('memoria')->nullable();
            $t->string('localizacao', 150)->nullable();
            $t->unsignedInteger('projeto_id')->nullable();            // emp_projetos
            $t->unsignedInteger('versao_id')->nullable();             // emp_projeto_versoes
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });

        // ---- SINAPI (base imutavel; nada e atualizado depois de importado) ----
        $this->tabela($s, 'orc_sinapi_importacoes', function (Blueprint $t) {
            $t->string('competencia', 7);
            $t->string('uf', 2);
            $t->string('regime', 15);
            $t->string('tipo_arquivo', 15);
            $t->string('arquivo', 200);
            $t->string('caminho', 255);
            $t->string('hash_sha256', 64)->index();
            $t->unsignedInteger('linhas')->default(0);
            $t->unsignedInteger('rejeitadas')->default(0);
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['competencia', 'uf', 'regime', 'tipo_arquivo'], 'orc_sin_imp_chave');
        });
        $this->tabela($s, 'orc_sinapi_itens', function (Blueprint $t) {
            $t->unsignedInteger('importacao_id')->index();
            $t->string('competencia', 7);
            $t->string('uf', 2);
            $t->string('regime', 15);
            $t->string('tipo', 12);
            $t->string('codigo', 20);
            $t->string('descricao', 300);
            $t->string('unidade', 12)->nullable();
            $t->string('classe', 60)->nullable();
            $t->decimal('preco', 16, 4)->default(0);
            $t->index(['competencia', 'uf', 'regime', 'tipo', 'codigo'], 'orc_sin_it_busca');
        });
        $this->tabela($s, 'orc_sinapi_coef', function (Blueprint $t) {
            $t->unsignedInteger('importacao_id')->index();
            $t->string('competencia', 7);
            $t->string('uf', 2);
            $t->string('regime', 15);
            $t->string('comp_codigo', 20);
            $t->string('item_tipo', 12);
            $t->string('item_codigo', 20);
            $t->decimal('coeficiente', 16, 6)->default(0);
            $t->index(['competencia', 'uf', 'regime', 'comp_codigo'], 'orc_sin_co_busca');
        });
        $this->tabela($s, 'orc_vinculos', function (Blueprint $t) {
            $t->string('sinapi_tipo', 12);
            $t->string('sinapi_codigo', 20);
            $t->string('tipo_interno', 10)->default('PRODUTO');       // PRODUTO | SERVICO | UNIDADE
            $t->unsignedInteger('prod_id')->nullable();               // prod
            $t->string('unidade_interna', 10)->nullable();
            $t->decimal('fator', 16, 6)->default(1);                  // SINAPI -> unidade interna
            $t->tinyInteger('dispensado')->default(0);
            $t->string('observacao', 200)->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
            $t->unique(['sinapi_tipo', 'sinapi_codigo'], 'orc_vinc_sinapi');
        });

        // ---- composicoes proprias versionadas ----
        $this->tabela($s, 'orc_composicoes', function (Blueprint $t) {
            $t->string('codigo', 20);
            $t->unsignedSmallInteger('versao');
            $t->string('nome', 200);
            $t->string('unidade', 10);
            $t->string('origem', 12)->default('PROPRIA');             // PROPRIA | SINAPI_COPIA
            $t->string('sinapi_codigo', 20)->nullable();
            $t->string('sinapi_competencia', 7)->nullable();
            $t->string('situacao', 10)->default('RASCUNHO');
            $t->decimal('produtividade', 12, 4)->nullable();          // unidades por hora-equipe (informativo)
            $t->text('memoria')->nullable();
            $t->string('justificativa', 255)->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
            $t->unique(['codigo', 'versao'], 'orc_comp_cod_ver');
        });
        $this->tabela($s, 'orc_composicao_itens', function (Blueprint $t) {
            $t->unsignedInteger('composicao_id')->index();
            $t->string('categoria', 12);
            $t->string('descricao', 200);
            $t->string('unidade', 10);
            $t->decimal('coeficiente', 16, 6);
            $t->decimal('perda_pct', 7, 2)->default(0);
            $t->string('fonte_preco', 10)->default('SINAPI');
            $t->string('sinapi_tipo', 12)->nullable();
            $t->string('sinapi_codigo', 20)->nullable();
            $t->unsignedInteger('prod_id')->nullable();
            $t->decimal('preco_manual', 16, 4)->nullable();
            $t->unsignedInteger('ordem')->default(0);
        });

        // ---- precificacao do orcamento (um registro por servico da EAP) ----
        $this->tabela($s, 'orc_itens', function (Blueprint $t) {
            $t->unsignedInteger('orc_id')->index();
            $t->unsignedInteger('eap_id')->unique();
            $t->string('fonte', 10)->default('PROPRIA');
            $t->unsignedInteger('composicao_id')->nullable();
            $t->string('sinapi_codigo', 20)->nullable();
            $t->unsignedInteger('prod_id')->nullable();
            $t->decimal('preco_manual', 16, 4)->nullable();
            $t->decimal('bdi_pct', 7, 2)->nullable();
            $t->string('justificativa', 255)->nullable();
            $t->decimal('preco_sinapi', 16, 4)->nullable();
            $t->decimal('preco_propria', 16, 4)->nullable();
            $t->decimal('preco_compra', 16, 4)->nullable();
            $t->decimal('preco_adotado', 16, 4)->nullable();
            $t->decimal('custo_material', 16, 4)->default(0);
            $t->decimal('custo_mao_obra', 16, 4)->default(0);
            $t->decimal('custo_equipamento', 16, 4)->default(0);
            $t->decimal('custo_servico', 16, 4)->default(0);
            $t->decimal('custo_perdas', 16, 4)->default(0);
            $t->decimal('custo_encargos', 16, 4)->default(0);
            $t->decimal('custo_bdi', 16, 4)->default(0);
            $t->decimal('preco_unit', 16, 4)->default(0);             // com BDI
            $t->decimal('quantidade', 16, 4)->default(0);
            $t->decimal('total', 16, 2)->default(0);
            $t->timestamps();
        });

        // ---- cronogramas e plano de compras ----
        $this->tabela($s, 'orc_cron_fisico', function (Blueprint $t) {
            $t->unsignedInteger('orc_id')->index();
            $t->unsignedInteger('eap_id');
            $t->date('inicio');
            $t->date('fim');
            $t->string('observacao', 200)->nullable();
            $t->timestamps();
            $t->unique(['orc_id', 'eap_id'], 'orc_cf_eap');
        });
        $this->tabela($s, 'orc_cron_financeiro', function (Blueprint $t) {
            $t->unsignedInteger('orc_id')->index();
            $t->string('mes', 7);
            $t->decimal('valor_fisico', 16, 2)->default(0);
            $t->decimal('valor_pagamento', 16, 2)->default(0);
            $t->decimal('acum_fisico', 16, 2)->default(0);
            $t->decimal('acum_pagamento', 16, 2)->default(0);
            $t->unique(['orc_id', 'mes'], 'orc_cfin_mes');
        });
        $this->tabela($s, 'orc_compras', function (Blueprint $t) {
            $t->unsignedInteger('orc_id')->index();
            $t->string('tipo', 12);                                    // MATERIAL | CONTRATACAO
            $t->unsignedInteger('prod_id')->nullable();
            $t->string('descricao', 200);
            $t->string('unidade', 10);
            $t->string('mes', 7);
            $t->decimal('qtd_bruta', 16, 4)->default(0);
            $t->decimal('qtd_estoque', 16, 4)->default(0);
            $t->decimal('qtd_pedidos', 16, 4)->default(0);            // emitidos (informativo)
            $t->decimal('qtd_receber', 16, 4)->default(0);
            $t->decimal('qtd_ajuste', 16, 4)->default(0);             // estoque/reserva informado
            $t->decimal('qtd_liquida', 16, 4)->default(0);
            $t->decimal('valor_estimado', 16, 2)->default(0);
            $t->tinyInteger('sem_produto')->default(0);
        });

        // ---- permissoes, acesso por empreendimento e historico ----
        $this->tabela($s, 'orc_permissoes', function (Blueprint $t) {
            $t->unsignedInteger('usuario_id');
            $t->string('acao', 30);
            $t->decimal('valor_limite', 16, 2)->nullable();
            $t->timestamps();
            $t->unique(['usuario_id', 'acao'], 'orc_permissoes_acao');
        });
        $this->tabela($s, 'orc_acessos', function (Blueprint $t) {
            $t->unsignedInteger('usuario_id');
            $t->unsignedInteger('emp_id');
            $t->timestamps();
            $t->unique(['usuario_id', 'emp_id'], 'orc_acessos_par');
        });
        $this->tabela($s, 'orc_historicos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();                    // 0 = permissoes / catalogo global
            $t->unsignedInteger('orc_id')->nullable()->index();
            $t->string('acao', 80);
            $t->longText('dados_anteriores')->nullable();
            $t->longText('dados_novos')->nullable();
            $t->text('justificativa')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down()
    {
        // Intencionalmente nao apaga dados (tabelas orc_*).
    }
}

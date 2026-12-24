<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Estruturacao do Empreendimento. Tabelas novas e por base (empresa), todas InnoDB, prefixo emp_.
 * Nada legado e alterado: ca (centro de custo/empreendimento), cli, empresa, fluxo e terreno_* sao apenas referenciados por codigo.
 * Idempotente: so cria o que nao existe, so nas bases que tem ca, fluxo e terreno_oportunidades.
 */
class CreateEstruturacaoEmpreendimentoTables extends Migration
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
                if (!$s->hasTable('ca') || !$s->hasTable('fluxo') || !$s->hasTable('terreno_oportunidades')) {
                    continue;
                }
                $this->criar($s);
            } catch (\Throwable $e) {
                report($e); // base inacessivel nesta maquina: segue para a proxima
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
        $this->tabela($s, 'emp_empreendimentos', function (Blueprint $t) {
            $t->unsignedInteger('ca_cod')->unique();                          // centro de custo/empreendimento (ca.Cod), criado na aquisicao
            $t->unsignedInteger('oportunidade_id')->nullable()->index();      // terreno de origem
            $t->string('codigo', 20)->unique();
            $t->string('nome', 160);
            $t->string('tipo', 40)->nullable();
            $t->string('padrao', 30)->nullable();
            $t->string('etapa', 20)->default('CONSTITUICAO');
            $t->string('status', 15)->default('ATIVO');                       // ATIVO, LIBERADO, CANCELADO
            $t->string('empresa_responsavel', 160)->nullable();
            $t->string('modelo_societario', 15)->default('EMPRESA');         // EMPRESA, SPE
            $t->string('spe_razao', 160)->nullable();
            $t->string('spe_cnpj', 20)->nullable();
            $t->string('patrimonio_afetacao', 20)->nullable();
            $t->string('endereco', 255)->nullable();
            $t->date('prev_lancamento')->nullable();
            $t->date('inicio_previsto')->nullable();
            $t->date('conclusao_prevista')->nullable();
            $t->string('moeda', 5)->default('BRL');
            $t->string('indice', 15)->nullable();
            $t->string('competencia', 7)->nullable();                         // AAAA-MM
            $t->decimal('bdi', 6, 2)->default(0);
            $t->decimal('margem_minima', 6, 2)->default(0);
            $t->decimal('tir_minima', 6, 2)->default(0);
            $t->decimal('preco_m2', 14, 2)->default(0);
            $t->decimal('vendas_mes', 8, 2)->default(0);
            $t->date('inicio_vendas')->nullable();
            $t->decimal('entrada_pct', 6, 2)->default(0);
            $t->unsignedSmallInteger('parcelas_obra')->default(0);
            $t->decimal('saldo_chaves_pct', 6, 2)->default(0);
            $t->text('observacao')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'emp_responsaveis', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->string('funcao', 80);
            $t->string('nome', 120);
            $t->unsignedInteger('cli_cod')->nullable();
            $t->string('registro', 60)->nullable();
            $t->date('inicio')->nullable();
            $t->string('situacao', 15)->default('Ativo');
            $t->timestamps();
        });
        $this->tabela($s, 'emp_tipologias', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->string('codigo', 20);
            $t->string('descricao', 120);
            $t->decimal('area_privativa', 12, 2)->default(0);
            $t->unsignedSmallInteger('quartos')->default(0);
            $t->unsignedSmallInteger('suites')->default(0);
            $t->unsignedSmallInteger('vagas')->default(0);
            $t->decimal('preco', 16, 2)->default(0);
            $t->unsignedInteger('quantidade')->default(0);
            $t->string('diferenciais', 500)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'emp_areas', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->string('grupo', 80);
            $t->decimal('area_privativa', 14, 2)->default(0);
            $t->decimal('area_comum', 14, 2)->default(0);
            $t->decimal('area_construida', 14, 2)->default(0);
            $t->string('validacao', 15)->default('Preliminar');
            $t->timestamps();
        });
        $this->tabela($s, 'emp_diferenciais', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->string('descricao', 160);
            $t->string('observacao', 255)->nullable();
            $t->string('situacao', 15)->default('Premissa');
            $t->timestamps();
        });
        $this->tabela($s, 'emp_estrutura', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('pai_id')->nullable()->index();
            $t->string('tipo', 15);                                           // OBRA, BLOCO, PAVIMENTO, GARAGEM, AREA_COMUM, INFRA
            $t->string('nome', 80);
            $t->unsignedInteger('ordem')->default(0);
            $t->timestamps();
        });
        $this->tabela($s, 'emp_unidades', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('estrutura_id')->nullable()->index();
            $t->unsignedInteger('tipologia_id')->nullable()->index();
            $t->string('numero', 20);
            $t->decimal('area_privativa', 12, 2)->default(0);
            $t->decimal('area_comum', 12, 2)->default(0);
            $t->decimal('area_total', 12, 2)->default(0);
            $t->unsignedSmallInteger('quartos')->default(0);
            $t->unsignedSmallInteger('suites')->default(0);
            $t->unsignedSmallInteger('vagas')->default(0);
            $t->string('vaga_ident', 60)->nullable();
            $t->string('posicao_solar', 30)->nullable();
            $t->decimal('fracao_ideal', 10, 6)->default(0);                   // % do empreendimento (soma = 100)
            $t->string('planta_caminho', 255)->nullable();
            $t->string('planta_nome', 255)->nullable();
            $t->string('situacao', 15)->default('Planejada');
            $t->timestamps();
            $t->unique(['emp_id', 'numero'], 'emp_unidades_numero');
        });
        $this->tabela($s, 'emp_projetos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->string('disciplina', 80);
            $t->string('responsavel', 120)->nullable();
            $t->unsignedInteger('cli_cod')->nullable();
            $t->boolean('minimo')->default(false);                            // projeto minimo para a liberacao
            $t->string('situacao', 20)->default('Não iniciado');
            $t->string('art_rrt_numero', 40)->nullable();
            $t->string('art_rrt_situacao', 15)->default('Pendente');
            $t->date('proxima_entrega')->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'emp_projeto_versoes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('projeto_id')->index();
            $t->unsignedSmallInteger('versao');
            $t->string('revisao', 20)->nullable();
            $t->string('descricao', 255)->nullable();
            $t->string('caminho', 255)->nullable();
            $t->string('nome_arquivo', 255)->nullable();
            $t->date('entrega_data')->nullable();
            $t->string('justificativa', 255)->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        $this->tabela($s, 'emp_compatibilizacoes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('projeto_id')->nullable()->index();
            $t->string('descricao', 255);
            $t->string('situacao', 15)->default('Aberta');
            $t->timestamps();
        });
        $this->tabela($s, 'emp_licencas', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->string('nome', 120);
            $t->string('orgao', 80)->nullable();
            $t->string('protocolo', 40)->nullable();
            $t->date('data_protocolo')->nullable();
            $t->date('previsao')->nullable();
            $t->date('validade')->nullable();
            $t->string('situacao', 15)->default('Não iniciada');
            $t->string('bloqueio', 25)->nullable();                           // chave de bloqueador (ALVARA_CONSTRUCAO, REGISTRO_INCORPORACAO...)
            $t->string('pendencias', 255)->nullable();
            $t->string('observacao', 255)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'emp_licenca_documentos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('licenca_id')->index();
            $t->string('tipo', 60)->nullable();
            $t->string('caminho', 255);
            $t->string('nome_arquivo', 255);
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        $this->tabela($s, 'emp_viabilidades', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedSmallInteger('versao')->default(1);
            $t->decimal('vgv', 16, 2)->default(0);
            $t->decimal('custo_terreno', 16, 2)->default(0);
            $t->decimal('custo_construcao', 16, 2)->default(0);
            $t->decimal('custo_projetos', 16, 2)->default(0);
            $t->decimal('custo_licencas', 16, 2)->default(0);
            $t->decimal('custo_comercial', 16, 2)->default(0);
            $t->decimal('tributos', 16, 2)->default(0);
            $t->decimal('custo_financeiro', 16, 2)->default(0);
            $t->decimal('custo_total', 16, 2)->default(0);
            $t->decimal('margem', 8, 2)->default(0);
            $t->decimal('tir_anual', 8, 2)->nullable();
            $t->unsignedSmallInteger('prazo_meses')->default(36);
            $t->decimal('vendas_mes', 8, 2)->default(0);
            $t->text('premissas')->nullable();
            $t->boolean('congelada')->default(false);
            $t->string('congelada_por', 100)->nullable();
            $t->dateTime('congelada_em')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'emp_viab_cenarios', function (Blueprint $t) {
            $t->unsignedInteger('viabilidade_id')->index();
            $t->string('cenario', 15);
            $t->decimal('var_vgv', 6, 2)->default(0);
            $t->decimal('var_custo', 6, 2)->default(0);
            $t->decimal('vendas_mes', 8, 2)->default(0);
            $t->decimal('vgv', 16, 2)->default(0);
            $t->decimal('custo_total', 16, 2)->default(0);
            $t->decimal('margem', 8, 2)->default(0);
            $t->decimal('tir_anual', 8, 2)->nullable();
        });
        $this->tabela($s, 'emp_aprovacoes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('viabilidade_id');
            $t->string('status', 15)->default('PREPARADA');                   // PREPARADA, APROVADA, RETORNADA, RECUSADA, SUPERADA
            $t->string('alcada', 40)->nullable();
            $t->date('data_alvo')->nullable();
            $t->text('observacoes')->nullable();
            $t->decimal('valor_custo', 16, 2)->default(0);
            $t->text('pendencias')->nullable();                               // retrato das pendencias no momento da solicitacao
            $t->unsignedInteger('solicitado_por_id')->nullable();
            $t->string('solicitado_por', 100)->nullable();
            $t->dateTime('solicitado_em')->nullable();
            $t->unsignedInteger('decidido_por_id')->nullable();
            $t->string('decidido_por', 100)->nullable();
            $t->dateTime('decidido_em')->nullable();
            $t->text('justificativa')->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'emp_condicoes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('aprovacao_id')->index();
            $t->string('texto', 255);
            $t->boolean('atendida')->default(false);
            $t->string('evidencia', 255)->nullable();
            $t->string('atendida_por', 100)->nullable();
            $t->dateTime('atendida_em')->nullable();
        });
        $this->tabela($s, 'emp_bloqueadores', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->string('chave', 25);
            $t->boolean('ativo')->default(true);
            $t->timestamps();
            $t->unique(['emp_id', 'chave'], 'emp_bloqueadores_chave');
        });
        $this->tabela($s, 'emp_liberacoes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->string('destino', 25);
            $t->string('situacao', 10)->default('BLOQUEADA');               // BLOQUEADA, LIBERADA
            $t->dateTime('liberado_em')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
            $t->unique(['emp_id', 'destino'], 'emp_liberacoes_destino');
        });
        $this->tabela($s, 'emp_permissoes', function (Blueprint $t) {
            $t->unsignedInteger('usuario_id');
            $t->string('acao', 30);
            $t->decimal('valor_limite', 16, 2)->nullable();
            $t->timestamps();
            $t->unique(['usuario_id', 'acao'], 'emp_permissoes_acao');
        });
        $this->tabela($s, 'emp_historicos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();                           // 0 = alteracao de permissoes (nao pertence a um empreendimento)
            $t->string('acao', 80);
            $t->string('etapa_anterior', 20)->nullable();
            $t->string('etapa_nova', 20)->nullable();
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
        // Intencionalmente nao apaga dados: remova manualmente apenas se a base estiver sem uso (tabelas emp_*).
    }
}

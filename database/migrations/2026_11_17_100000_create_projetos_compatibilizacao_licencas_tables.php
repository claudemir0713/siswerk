<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Projetos, Compatibilizacao e Licencas. (1) Estende as tabelas da Estruturacao (emp_projetos, emp_projeto_versoes,
 * emp_compatibilizacoes, emp_licencas) SO com colunas novas; (2) cria as tabelas prj_* (InnoDB). Idempotente e por base:
 * so onde ja existem as tabelas emp_*. Nada e apagado, renomeado ou sobrescrito. SHOW COLUMNS no lugar do hasColumn do Laravel
 * (o servidor MySQL 5.1 nao o suporta).
 */
class CreateProjetosCompatibilizacaoLicencasTables extends Migration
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
                if (!$s->hasTable('emp_projetos') || !$s->hasTable('emp_projeto_versoes') || !$s->hasTable('emp_compatibilizacoes') || !$s->hasTable('emp_licencas')) {
                    continue;
                }
                $this->estender(DB::connection($nome));
                $this->criar($s);
                $this->semear(DB::connection($nome));
            } catch (\Throwable $e) {
                report($e); // base inacessivel nesta maquina: segue para a proxima
            }
        }
    }

    private function addCols($c, string $tabela, array $colunas): void
    {
        $add = [];
        foreach ($colunas as $nome => $def) {
            if (count($c->select("SHOW COLUMNS FROM `$tabela` LIKE '$nome'")) === 0) {
                $add[] = "ADD COLUMN `$nome` $def";
            }
        }
        if ($add) {
            $c->statement("ALTER TABLE `$tabela` " . implode(', ', $add));
        }
    }

    private function estender($c): void
    {
        $this->addCols($c, 'emp_projetos', [
            'escopo' => 'VARCHAR(255) NULL', 'entregaveis' => 'TEXT NULL', 'fase' => "VARCHAR(20) NOT NULL DEFAULT 'PLANEJADA'",
            'inicio_previsto' => 'DATE NULL', 'fim_previsto' => 'DATE NULL', 'inicio_real' => 'DATE NULL', 'fim_real' => 'DATE NULL',
            'progresso' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0', 'contrato_id' => 'INT UNSIGNED NULL',
        ]);
        $this->addCols($c, 'emp_projeto_versoes', [
            'status' => "VARCHAR(15) NOT NULL DEFAULT 'Em análise'", 'aprovada_por' => 'VARCHAR(100) NULL', 'aprovada_em' => 'DATETIME NULL',
            'base_versao_id' => 'INT UNSIGNED NULL', 'afeta_projeto' => 'TINYINT(1) NOT NULL DEFAULT 1', 'afeta_areas' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'afeta_memorial' => 'TINYINT(1) NOT NULL DEFAULT 0', 'afeta_viabilidade' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ]);
        $this->addCols($c, 'emp_compatibilizacoes', [
            'numero' => 'VARCHAR(12) NULL', 'prioridade' => "VARCHAR(10) NOT NULL DEFAULT 'Média'", 'projeto_origem_id' => 'INT UNSIGNED NULL',
            'estrutura_id' => 'INT UNSIGNED NULL', 'unidade_id' => 'INT UNSIGNED NULL', 'local' => 'VARCHAR(120) NULL', 'responsavel' => 'VARCHAR(120) NULL',
            'prazo' => 'DATE NULL', 'solucao' => 'TEXT NULL', 'versao_corretiva_id' => 'INT UNSIGNED NULL', 'etapa' => "VARCHAR(15) NOT NULL DEFAULT 'Identificado'",
            'motivo_encerramento' => 'VARCHAR(255) NULL',
        ]);
        $this->addCols($c, 'emp_licencas', [
            'municipio' => 'VARCHAR(80) NULL', 'tipo' => 'VARCHAR(40) NULL', 'responsavel_interno' => 'VARCHAR(100) NULL', 'bloqueia' => 'VARCHAR(15) NULL',
        ]);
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
        $this->tabela($s, 'prj_propostas', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('projeto_id')->index();
            $t->unsignedInteger('fornecedor_cli');
            $t->decimal('valor', 16, 2)->default(0);
            $t->unsignedSmallInteger('prazo_dias')->default(0);
            $t->unsignedSmallInteger('revisoes')->default(0);
            $t->decimal('nota_tecnica', 4, 1)->default(0);
            $t->string('escopo', 255)->nullable();
            $t->string('situacao', 15)->default('Recebida');
            $t->string('observacao', 255)->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'prj_contratos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('projeto_id')->index();
            $t->unsignedInteger('proposta_id')->nullable();
            $t->unsignedBigInteger('solicitacao_id')->nullable();           // solicitacao_compras.id (opcional, rastreabilidade)
            $t->string('numero', 20);
            $t->unsignedInteger('fornecedor_cli');
            $t->decimal('valor', 16, 2)->default(0);
            $t->date('prazo')->nullable();
            $t->unsignedInteger('conta_id')->nullable();                    // conta do plano de contas dos pagamentos
            $t->string('situacao', 15)->default('Rascunho');
            $t->string('aprovado_por', 100)->nullable();
            $t->dateTime('aprovado_em')->nullable();
            $t->date('data_assinatura')->nullable();
            $t->string('observacao', 255)->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
            $t->unique(['emp_id', 'numero'], 'prj_contratos_numero');
        });
        $this->tabela($s, 'prj_contrato_etapas', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('contrato_id')->index();
            $t->string('descricao', 120);
            $t->decimal('percentual', 6, 2)->default(0);
            $t->decimal('valor', 16, 2)->default(0);
            $t->string('condicao', 120)->nullable();
            $t->date('vencimento')->nullable();
            $t->unsignedInteger('versao_id')->nullable();                   // entrega (versao aprovada) que libera a etapa
            $t->string('situacao', 10)->default('Prevista');
            $t->unsignedInteger('fluxo_id')->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'prj_aditivos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('contrato_id')->index();
            $t->string('descricao', 255);
            $t->decimal('valor', 16, 2)->default(0);
            $t->smallInteger('prazo_dias')->default(0);
            $t->string('situacao', 10)->default('Proposto');
            $t->string('aprovado_por', 100)->nullable();
            $t->dateTime('aprovado_em')->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'prj_dependencias', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('projeto_id');
            $t->unsignedInteger('depende_id');
            $t->timestamps();
            $t->unique(['projeto_id', 'depende_id'], 'prj_dependencias_par');
        });
        $this->tabela($s, 'prj_reprogramacoes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('projeto_id')->index();
            $t->date('inicio_anterior')->nullable();
            $t->date('fim_anterior')->nullable();
            $t->date('inicio_novo')->nullable();
            $t->date('fim_novo')->nullable();
            $t->string('motivo', 255);
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        $this->tabela($s, 'prj_versao_arquivos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('versao_id')->index();
            $t->string('tipo', 15)->default('PROJETO');
            $t->string('caminho', 255);
            $t->string('nome_arquivo', 255);
            $t->unsignedBigInteger('tamanho')->default(0);
            $t->char('hash_sha256', 64);
            $t->string('memorial_compat', 12)->nullable();                  // Compativel / Incompativel (so memoriais)
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        $this->tabela($s, 'prj_ciencias', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('versao_id')->index();
            $t->string('area', 20);                                          // PROJETO, VIABILIDADE ou MEMORIAL
            $t->unsignedInteger('projeto_id')->nullable();                  // disciplina que precisa dar ciencia (area = PROJETO)
            $t->string('situacao', 10)->default('Pendente');
            $t->string('ciente_por', 100)->nullable();
            $t->dateTime('ciente_em')->nullable();
            $t->string('observacao', 255)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'prj_evidencias', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('compat_id')->index();
            $t->string('descricao', 255)->nullable();
            $t->string('caminho', 255);
            $t->string('nome_arquivo', 255);
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        $this->tabela($s, 'prj_art', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('projeto_id')->index();
            $t->unsignedInteger('contrato_id')->nullable();
            $t->string('tipo', 5)->default('ART');
            $t->string('conselho', 10)->nullable();
            $t->string('responsavel_tecnico', 120);
            $t->string('numero', 40)->nullable();
            $t->date('emissao')->nullable();
            $t->string('pagamento', 10)->default('Pendente');
            $t->date('pagamento_data')->nullable();
            $t->date('validade')->nullable();
            $t->string('situacao', 10)->default('Pendente');
            $t->string('caminho', 255)->nullable();
            $t->string('nome_arquivo', 255)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'prj_licenca_modelos', function (Blueprint $t) {
            $t->string('municipio', 80)->nullable();                         // vazio = qualquer municipio
            $t->string('uf', 2)->nullable();
            $t->string('orgao', 80)->nullable();
            $t->string('nome', 120);
            $t->string('tipo_empreendimento', 40)->nullable();               // vazio = qualquer tipo
            $t->string('bloqueia', 15)->nullable();
            $t->unsignedSmallInteger('ordem')->default(0);
            $t->boolean('ativo')->default(true);
            $t->timestamps();
        });
        $this->tabela($s, 'prj_exigencias', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('licenca_id')->index();
            $t->unsignedInteger('projeto_id')->nullable();
            $t->string('numero', 12)->nullable();
            $t->string('descricao', 255);
            $t->string('responsavel', 120)->nullable();
            $t->date('prazo')->nullable();
            $t->text('resposta')->nullable();
            $t->unsignedInteger('versao_resposta_id')->nullable();
            $t->date('reenvio_data')->nullable();
            $t->boolean('impeditiva')->default(false);
            $t->string('situacao', 12)->default('Aberta');
            $t->timestamps();
        });
        $this->tabela($s, 'prj_pacotes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedSmallInteger('versao')->default(1);
            $t->date('data_base');
            $t->string('situacao', 10)->default('RASCUNHO');
            $t->text('premissas')->nullable();
            $t->longText('bloqueios')->nullable();                           // retrato dos bloqueadores na geracao
            $t->string('gerado_por', 100)->nullable();
            $t->string('liberado_por', 100)->nullable();
            $t->dateTime('liberado_em')->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'prj_pacote_itens', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('pacote_id')->index();
            $t->string('tipo', 15);                                          // PROJETO, MEMORIAL, ESPECIFICACAO, QUADRO_AREAS, ART_RRT, PREMISSAS
            $t->unsignedInteger('projeto_id')->nullable();
            $t->unsignedInteger('versao_id')->nullable();
            $t->string('descricao', 255);
            $t->char('hash_sha256', 64)->nullable();
            $t->longText('dados')->nullable();                               // retrato congelado (quadro de areas, ART, premissas...)
            $t->timestamp('created_at')->useCurrent();
        });
        $this->tabela($s, 'prj_permissoes', function (Blueprint $t) {
            $t->unsignedInteger('usuario_id');
            $t->string('acao', 30);
            $t->decimal('valor_limite', 16, 2)->nullable();
            $t->timestamps();
            $t->unique(['usuario_id', 'acao'], 'prj_permissoes_acao');
        });
        $this->tabela($s, 'prj_acessos', function (Blueprint $t) {
            $t->unsignedInteger('usuario_id');
            $t->unsignedInteger('emp_id');
            $t->timestamps();
            $t->unique(['usuario_id', 'emp_id'], 'prj_acessos_par');
        });
        $this->tabela($s, 'prj_historicos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();                          // 0 = alteracao de permissoes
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

    /** Catalogo inicial de licencas (so se a tabela estiver vazia). */
    private function semear($c): void
    {
        if ($c->table('prj_licenca_modelos')->count() > 0) {
            return;
        }
        foreach (config('projetos.licencas_modelo_padrao') as $i => [$nome, $orgao, $bloqueia]) {
            $c->table('prj_licenca_modelos')->insert(['nome' => $nome, 'orgao' => $orgao, 'bloqueia' => $bloqueia, 'ordem' => $i + 1, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down()
    {
        // Intencionalmente nao apaga dados nem remove colunas (tabelas prj_* e colunas novas de emp_*).
    }
}

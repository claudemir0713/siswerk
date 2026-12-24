<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aquisicao de Terreno. Tabelas novas e por base (empresa), todas InnoDB (as gravacoes criticas usam transacao).
 * Nada legado e alterado: cli (proprietarios/corretor/fornecedor), ca (empreendimento), conta e fluxo (financeiro)
 * sao apenas referenciados por codigo. Idempotente: so cria o que nao existe, so nas bases que tem ca e fluxo.
 */
class CreateAquisicaoTerrenoTables extends Migration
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
                if (!$s->hasTable('ca') || !$s->hasTable('fluxo')) {
                    continue;
                }
                $this->criar($s);
            } catch (\Throwable $e) {
                // base inacessivel nesta maquina: segue para a proxima
                report($e);
            }
        }
    }

    private function criar($s): void
    {
        if (!$s->hasTable('terreno_oportunidades')) {
            $s->create('terreno_oportunidades', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('codigo', 20)->unique();
                $t->string('nome', 160);
                $t->string('origem', 30)->nullable();
                $t->string('responsavel', 100)->nullable();
                $t->unsignedInteger('corretor_cli')->nullable();            // cli.Cod
                $t->string('prioridade', 20)->default('Normal');
                $t->text('descricao')->nullable();
                $t->string('etapa', 20)->default('OPORTUNIDADE');
                $t->string('status', 12)->default('ATIVA');
                $t->string('endereco', 255)->nullable();
                $t->string('bairro', 80)->nullable();
                $t->string('municipio', 80)->nullable();
                $t->string('uf', 2)->nullable();
                $t->decimal('area_total', 14, 2)->default(0);
                $t->decimal('area_aproveitavel', 14, 2)->nullable();
                $t->decimal('frente', 10, 2)->nullable();
                $t->string('matricula', 60)->nullable();
                $t->string('cartorio', 120)->nullable();
                $t->string('mapa_url', 255)->nullable();
                $t->decimal('valor_pedido', 16, 2)->default(0);
                $t->string('tipo_negocio', 30)->nullable();
                $t->decimal('entrada_proposta', 16, 2)->nullable();
                $t->string('parcelamento', 120)->nullable();
                $t->date('validade_oferta')->nullable();
                $t->unsignedTinyInteger('score')->nullable();
                $t->unsignedInteger('ca_cod')->nullable();                    // ca.Cod do empreendimento criado/vinculado
                $t->string('motivo_encerramento', 255)->nullable();
                $t->string('usuario', 100)->nullable();
                $t->timestamps();
                $t->index(['etapa', 'status'], 'idx_terreno_etapa');
            });
        }

        if (!$s->hasTable('terreno_proprietarios')) {
            $s->create('terreno_proprietarios', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('oportunidade_id')->index();
                $t->unsignedInteger('cli_cod')->nullable();                   // cli.Cod (reaproveita o cadastro de clientes/fornecedores)
                $t->string('nome', 160);
                $t->string('cpf_cnpj', 20)->nullable();
                $t->string('telefone', 30)->nullable();
                $t->string('email', 120)->nullable();
                $t->string('representante', 120)->nullable();
                $t->decimal('percentual', 6, 2)->default(100);
                $t->boolean('principal')->default(false);
                $t->timestamps();
            });
        }

        if (!$s->hasTable('terreno_analises')) {
            $s->create('terreno_analises', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('oportunidade_id');
                $t->string('tipo', 15);                                        // JURIDICA, URBANISTICA, AMBIENTAL, TECNICA
                $t->string('item', 200);
                $t->string('situacao', 20)->default('Pendente');
                $t->boolean('bloqueador')->default(false);
                $t->string('resultado', 255)->nullable();
                $t->string('responsavel', 100)->nullable();
                $t->date('data_analise')->nullable();
                $t->string('atualizado_por', 100)->nullable();
                $t->timestamps();
                $t->index(['oportunidade_id', 'tipo'], 'idx_terreno_analise');
            });
        }

        if (!$s->hasTable('terreno_viabilidades')) {
            $s->create('terreno_viabilidades', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('oportunidade_id')->index();
                $t->unsignedSmallInteger('versao')->default(1);
                $t->decimal('vgv', 16, 2)->default(0);
                $t->decimal('custo_terreno', 16, 2)->default(0);               // terreno + despesas
                $t->decimal('custo_construcao', 16, 2)->default(0);
                $t->decimal('custo_projetos', 16, 2)->default(0);              // projetos, licencas, administracao
                $t->decimal('custo_comercial', 16, 2)->default(0);             // comercial, tributos, financeiro
                $t->decimal('custo_total', 16, 2)->default(0);
                $t->decimal('margem', 8, 2)->default(0);                       // % sobre o VGV
                $t->unsignedSmallInteger('prazo_meses')->default(36);
                $t->decimal('tir_anual', 8, 2)->nullable();
                $t->text('premissas')->nullable();
                $t->boolean('congelada')->default(false);
                $t->string('congelada_por', 100)->nullable();
                $t->dateTime('congelada_em')->nullable();
                $t->string('usuario', 100)->nullable();
                $t->timestamps();
            });
        }

        if (!$s->hasTable('terreno_documentos')) {
            $s->create('terreno_documentos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('oportunidade_id')->index();
                $t->string('tipo', 80);
                $t->boolean('obrigatorio')->default(false);
                $t->boolean('bloqueador')->default(false);
                $t->string('situacao', 15)->default('Pendente');                // Pendente, Recebido, Válido, Vencido, Dispensado
                $t->unsignedSmallInteger('versao')->default(0);
                $t->date('validade')->nullable();
                $t->string('responsavel', 100)->nullable();
                $t->string('nome_arquivo', 255)->nullable();
                $t->string('caminho', 255)->nullable();
                $t->string('observacao', 255)->nullable();
                $t->string('usuario', 100)->nullable();
                $t->timestamps();
            });
        }

        if (!$s->hasTable('terreno_pareceres')) {
            $s->create('terreno_pareceres', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('oportunidade_id')->index();
                $t->string('area', 15);                                        // ENGENHARIA, JURIDICO, FINANCEIRO, DIRETORIA
                $t->string('parecer', 30);                                     // Favorável, Favorável com ressalva, Desfavorável
                $t->text('texto')->nullable();
                $t->boolean('vigente')->default(true);
                $t->string('usuario', 100)->nullable();
                $t->timestamp('created_at')->useCurrent();
            });
        }

        if (!$s->hasTable('terreno_aprovacoes')) {
            $s->create('terreno_aprovacoes', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('oportunidade_id')->index();
                $t->unsignedInteger('viabilidade_id')->nullable();
                $t->string('status', 12)->default('PREPARADA');                 // PREPARADA, APROVADA, RETORNADA, RECUSADA, SUPERADA
                $t->unsignedInteger('preparado_por_id')->nullable();            // users.id (segregacao)
                $t->string('preparado_por', 100)->nullable();
                $t->dateTime('preparado_em')->nullable();
                $t->unsignedInteger('decidido_por_id')->nullable();
                $t->string('decidido_por', 100)->nullable();
                $t->dateTime('decidido_em')->nullable();
                $t->decimal('valor_recomendado', 16, 2)->nullable();
                $t->decimal('valor_maximo', 16, 2)->nullable();
                $t->decimal('entrada_maxima_pct', 6, 2)->nullable();
                $t->unsignedSmallInteger('parcelas_minimas')->nullable();
                $t->date('validade')->nullable();
                $t->text('justificativa')->nullable();
                $t->timestamps();
            });
        }

        if (!$s->hasTable('terreno_aprovacao_condicoes')) {
            $s->create('terreno_aprovacao_condicoes', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('aprovacao_id')->index();
                $t->unsignedInteger('oportunidade_id')->index();
                $t->string('texto', 255);
                $t->boolean('atendida')->default(false);
                $t->string('atendida_por', 100)->nullable();
                $t->dateTime('atendida_em')->nullable();
                $t->string('evidencia', 255)->nullable();
                $t->timestamps();
            });
        }

        if (!$s->hasTable('terreno_propostas')) {
            $s->create('terreno_propostas', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('oportunidade_id')->index();
                $t->unsignedSmallInteger('rodada');
                $t->string('proponente', 15);                                   // CONSTRUTORA, PROPRIETARIO
                $t->date('data_proposta');
                $t->decimal('valor', 16, 2);
                $t->decimal('entrada', 16, 2)->default(0);
                $t->unsignedSmallInteger('parcelas')->default(0);
                $t->string('status', 15)->default('ENVIADA');                   // ENVIADA, CONTRAPROPOSTA, SUPERADA, ACEITA, RECUSADA
                $t->string('observacao', 255)->nullable();
                $t->string('usuario', 100)->nullable();
                $t->timestamps();
                $t->unique(['oportunidade_id', 'rodada'], 'uq_terreno_rodada');
            });
        }

        if (!$s->hasTable('terreno_contratos')) {
            $s->create('terreno_contratos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('oportunidade_id')->unique();
                $t->unsignedInteger('proposta_id')->nullable();
                $t->decimal('valor', 16, 2);
                $t->decimal('entrada', 16, 2)->default(0);
                $t->unsignedSmallInteger('parcelas')->default(0);
                $t->text('condicoes_suspensivas')->nullable();
                $t->text('clausulas_revisadas')->nullable();
                $t->string('status', 15)->default('MINUTA');                    // MINUTA, EM_ASSINATURA, ASSINADO
                $t->dateTime('enviado_assinatura_em')->nullable();
                $t->date('data_assinatura')->nullable();
                $t->string('usuario', 100)->nullable();
                $t->timestamps();
            });
        }

        if (!$s->hasTable('terreno_pagamentos')) {
            $s->create('terreno_pagamentos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('oportunidade_id')->index();
                $t->string('tipo', 15);
                $t->string('descricao', 160)->nullable();
                $t->decimal('valor', 16, 2);
                $t->date('vencimento');
                $t->unsignedInteger('fluxo_id')->nullable();                     // fluxo.N gerado ao concluir
                $t->string('status', 12)->default('PLANEJADO');                  // PLANEJADO, GERADO, CANCELADO
                $t->timestamps();
            });
        }

        if (!$s->hasTable('terreno_fechamento')) {
            $s->create('terreno_fechamento', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('oportunidade_id')->unique();
                $t->date('escritura_data')->nullable();
                $t->string('escritura_tabelionato', 120)->nullable();
                $t->string('escritura_livro_folha', 60)->nullable();
                $t->date('registro_data')->nullable();
                $t->string('registro_matricula', 60)->nullable();
                $t->string('registro_protocolo', 60)->nullable();
                $t->date('imissao_data')->nullable();
                $t->string('observacao', 255)->nullable();
                $t->string('usuario', 100)->nullable();
                $t->timestamps();
            });
        }

        if (!$s->hasTable('terreno_ativos')) {
            $s->create('terreno_ativos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('oportunidade_id')->unique();
                $t->string('descricao', 200);
                $t->string('matricula', 60)->nullable();
                $t->decimal('area_total', 14, 2)->default(0);
                $t->decimal('valor_aquisicao', 16, 2)->default(0);
                $t->decimal('despesas_acessorias', 16, 2)->default(0);
                $t->decimal('valor_total', 16, 2)->default(0);
                $t->date('data_aquisicao')->nullable();
                $t->unsignedInteger('ca_cod')->nullable();
                $t->string('status', 12)->default('ATIVO');
                $t->string('usuario', 100)->nullable();
                $t->timestamps();
            });
        }

        if (!$s->hasTable('terreno_permissoes')) {
            $s->create('terreno_permissoes', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('usuario_id');                               // users.id
                $t->string('acao', 30);
                $t->decimal('valor_limite', 16, 2)->nullable();                  // alcada da acao "aprovar"; NULL = sem limite
                $t->timestamps();
                $t->unique(['usuario_id', 'acao'], 'uq_terreno_perm');
            });
        }

        if (!$s->hasTable('terreno_historicos')) {
            $s->create('terreno_historicos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('oportunidade_id')->index();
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
    }

    public function down()
    {
        // Intencionalmente nao apaga dados: remova manualmente apenas se a base estiver sem uso.
    }
}

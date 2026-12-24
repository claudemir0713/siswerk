<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comercial e Vendas, etapa 1: tabelas de venda versionadas, regras de preco, situacao comercial das unidades (com lock
 * otimista), complementos (vagas, depositos, areas comerciais), permissoes, acessos e historico. So cria tabelas com_*
 * (InnoDB), por base onde existem emp_unidades e orc_orcamentos. Nao altera, exclui, renomeia ou sobrescreve nada legado.
 */
class CreateComercialEtapa1Tables extends Migration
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
                if (!$s->hasTable('emp_unidades') || !$s->hasTable('emp_empreendimentos') || !$s->hasTable('orc_orcamentos')) {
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
        $this->tabela($s, 'com_tabelas', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->string('finalidade', 15)->default('VENDA');
            $t->unsignedSmallInteger('versao');
            $t->string('situacao', 15)->default('RASCUNHO');
            $t->date('vigencia_ini')->nullable();
            $t->date('vigencia_fim')->nullable();
            $t->unsignedInteger('orc_id')->nullable();                       // orcamento de referencia do custo (somente leitura)
            $t->decimal('preco_m2', 14, 2)->default(0);                      // usado quando a tipologia nao tem preco
            $t->decimal('margem_minima', 7, 2)->default(0);
            $t->decimal('desconto_max_pct', 7, 2)->default(0);
            $t->decimal('entrada_min_pct', 7, 2)->default(0);
            $t->decimal('comissao_pct', 7, 2)->default(0);
            $t->decimal('tributos_pct', 7, 2)->default(0);
            $t->decimal('desp_financeiras_pct', 7, 2)->default(0);
            $t->decimal('reajuste_geral_pct', 7, 2)->default(0);             // aplicado sobre a versao-base ao criar a nova versao
            $t->text('condicoes')->nullable();                               // plano de pagamento padrao (JSON)
            $t->text('indices')->nullable();                                 // indices ate/apos as chaves (JSON)
            $t->string('aprovadores', 255)->nullable();
            $t->text('justificativa')->nullable();
            $t->decimal('vgv', 16, 2)->default(0);
            $t->unsignedInteger('base_id')->nullable();
            $t->string('hash_conteudo', 64)->nullable();
            $t->string('submetido_por', 100)->nullable();
            $t->unsignedInteger('submetido_por_id')->nullable();
            $t->dateTime('submetido_em')->nullable();
            $t->string('aprovado_por', 100)->nullable();
            $t->dateTime('aprovado_em')->nullable();
            $t->string('publicado_por', 100)->nullable();
            $t->dateTime('publicado_em')->nullable();
            $t->text('motivo_recusa')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
            $t->unique(['emp_id', 'finalidade', 'versao'], 'com_tab_versao');
        });
        $this->tabela($s, 'com_tabela_regras', function (Blueprint $t) {
            $t->unsignedInteger('tabela_id')->index();
            $t->string('tipo', 20);
            $t->string('chave', 80)->nullable();                              // ex.: Norte, Vista livre, esquina; para vaga, o padrao
            $t->string('modo', 6)->default('PCT');
            $t->decimal('valor', 16, 4)->default(0);
            $t->string('descricao', 150)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'com_tabela_itens', function (Blueprint $t) {
            $t->unsignedInteger('tabela_id')->index();
            $t->unsignedInteger('unidade_id')->index();                       // emp_unidades
            $t->decimal('preco_base', 16, 2)->default(0);
            $t->decimal('ajustes', 16, 2)->default(0);
            $t->decimal('preco_final', 16, 2)->default(0);
            $t->decimal('custo_estimado', 16, 2)->default(0);
            $t->decimal('margem_pct', 8, 2)->nullable();
            $t->text('calculo')->nullable();                                  // memoria de calculo (JSON)
            $t->tinyInteger('manual')->default(0);
            $t->string('justificativa', 255)->nullable();
            $t->timestamps();
            $t->unique(['tabela_id', 'unidade_id'], 'com_tab_item');
        });
        $this->tabela($s, 'com_unidades', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('unidade_id')->unique();                      // emp_unidades
            $t->string('situacao', 15)->default('DISPONIVEL');
            $t->string('motivo', 255)->nullable();
            $t->string('vista', 80)->nullable();
            $t->string('diferenciais', 255)->nullable();
            $t->unsignedInteger('versao')->default(1);                        // controle de concorrencia
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'com_complementos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->string('tipo', 15);
            $t->string('codigo', 20);
            $t->string('descricao', 150)->nullable();
            $t->unsignedInteger('estrutura_id')->nullable();
            $t->decimal('area', 12, 2)->default(0);
            $t->decimal('preco', 16, 2)->default(0);
            $t->unsignedInteger('unidade_id')->nullable();                    // unidade a que esta vinculado
            $t->string('situacao', 12)->default('DISPONIVEL');
            $t->unsignedInteger('versao')->default(1);
            $t->timestamps();
            $t->unique(['emp_id', 'tipo', 'codigo'], 'com_compl_cod');
        });
        $this->tabela($s, 'com_permissoes', function (Blueprint $t) {
            $t->unsignedInteger('usuario_id');
            $t->string('acao', 30);
            $t->decimal('valor_limite', 16, 2)->nullable();
            $t->timestamps();
            $t->unique(['usuario_id', 'acao'], 'com_permissoes_acao');
        });
        $this->tabela($s, 'com_acessos', function (Blueprint $t) {
            $t->unsignedInteger('usuario_id');
            $t->unsignedInteger('emp_id');
            $t->timestamps();
            $t->unique(['usuario_id', 'emp_id'], 'com_acessos_par');
        });
        $this->tabela($s, 'com_historicos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();                           // 0 = permissoes
            $t->string('entidade', 20)->nullable();
            $t->unsignedInteger('entidade_id')->nullable();
            $t->string('acao', 80);
            $t->string('origem', 30)->nullable();
            $t->longText('dados_anteriores')->nullable();
            $t->longText('dados_novos')->nullable();
            $t->text('justificativa')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['entidade', 'entidade_id'], 'com_hist_ent');
        });
    }

    public function down()
    {
        // Intencionalmente nao apaga dados (tabelas com_*).
    }
}

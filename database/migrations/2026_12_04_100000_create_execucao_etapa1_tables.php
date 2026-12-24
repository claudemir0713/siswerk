<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Execução e Diário de Obra, etapa 1: permissões/acessos/histórico do módulo, linha de base (fotografia imutável do orçamento
 * aprovado), atividades e plano mensal. Só cria tabelas exe_* (InnoDB) em bases que já têm o Orçamento Executivo e Suprimentos.
 * Nada de módulos anteriores é alterado ou excluído.
 */
class CreateExecucaoEtapa1Tables extends Migration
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
                if (!$s->hasTable('orc_cron_fisico') || !$s->hasTable('emp_empreendimentos') || !$s->hasTable('emp_projetos')) {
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
        $this->tabela($s, 'exe_permissoes', function (Blueprint $t) {
            $t->unsignedInteger('usuario_id')->index();
            $t->string('acao', 30);
            $t->decimal('valor_limite', 16, 2)->nullable();
            $t->timestamps();
            $t->unique(['usuario_id', 'acao'], 'exe_perm_uq');
        });
        $this->tabela($s, 'exe_acessos', function (Blueprint $t) {
            $t->unsignedInteger('usuario_id')->index();
            $t->unsignedInteger('emp_id');
            $t->timestamps();
            $t->unique(['usuario_id', 'emp_id'], 'exe_acc_uq');
        });
        $this->tabela($s, 'exe_historicos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->string('entidade', 20)->nullable()->index();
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
        });
        // linha de base: fotografia imutável (cada geração é uma versão nova; a anterior fica SUPERADA e nunca é alterada)
        $this->tabela($s, 'exe_linhas_base', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->unsignedInteger('versao');
            $t->unsignedInteger('orc_id');
            $t->unsignedInteger('orc_versao');
            $t->string('situacao', 10)->default('VIGENTE');
            $t->string('hash_conteudo', 64);
            $t->string('hash_orcamento', 64)->nullable();                   // hash_conteudo do orçamento congelado
            $t->unsignedInteger('atividades_qtd')->default(0);
            $t->decimal('valor_total', 16, 2)->default(0);
            $t->decimal('valor_programado', 16, 2)->default(0);              // soma das atividades folha (o que o cronograma cobre)
            $t->date('inicio')->nullable();
            $t->date('fim')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->text('motivo')->nullable();
            $t->timestamps();
            $t->unique(['emp_id', 'versao'], 'exe_lb_uq');
        });
        $this->tabela($s, 'exe_atividades', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('linha_base_id')->index();
            $t->unsignedInteger('eap_id');
            $t->string('codigo', 40);
            $t->string('nome', 200);
            $t->string('eap_tipo', 20)->nullable();
            $t->unsignedInteger('pai_eap_id')->nullable();
            $t->string('und', 12)->default('%');
            $t->decimal('qtd_prevista', 16, 4)->default(100);                // 100 com und % = avanço percentual
            $t->decimal('valor_previsto', 16, 2)->default(0);
            $t->boolean('folha')->default(1);                                // sem descendente programado: entra no avanço ponderado
            $t->date('inicio_base');
            $t->date('fim_base');
            $t->string('local_tipo', 12)->default('GERAL');
            $t->unsignedInteger('estrutura_id')->nullable();
            $t->unsignedInteger('unidade_id')->nullable();
            $t->string('local_descricao', 200)->nullable();
            $t->unsignedInteger('responsavel_id')->nullable();
            $t->string('responsavel', 100)->nullable();
            $t->unsignedInteger('projeto_id')->nullable();                   // emp_projetos (disciplina) que libera a execução
            $t->unsignedInteger('projeto_versao_id')->nullable();            // versão APROVADA no momento da liberação
            $t->string('situacao', 12)->default('PLANEJADA');
            $t->unsignedInteger('liberada_por_id')->nullable();
            $t->string('liberada_por', 100)->nullable();
            $t->timestamp('liberada_em')->nullable();
            $t->text('observacao')->nullable();
            $t->unsignedInteger('versao')->default(1);                       // bloqueio otimista da edição
            $t->timestamps();
            $t->unique(['linha_base_id', 'eap_id'], 'exe_ativ_uq');
        });
        $this->tabela($s, 'exe_plano_mensal', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->unsignedInteger('linha_base_id');
            $t->unsignedInteger('atividade_id');
            $t->unsignedInteger('versao')->default(1);                       // versão do plano mensal (reprogramações, etapa 7)
            $t->char('competencia', 7);                                      // AAAA-MM
            $t->decimal('qtd_prevista', 16, 4);
            $t->decimal('perc_previsto', 9, 4);                              // % da atividade prevista no mês
            $t->timestamps();
            $t->unique(['atividade_id', 'versao', 'competencia'], 'exe_pm_uq');
            $t->index(['emp_id', 'competencia'], 'exe_pm_comp');
        });
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

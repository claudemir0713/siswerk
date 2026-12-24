<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Execução e Diário de Obra, etapa 2: planejamento semanal (semanas, compromissos por atividade e dia) e restrições das
 * atividades. Só cria tabelas exe_* (InnoDB) em bases que já têm a etapa 1. Nada de módulos anteriores é alterado.
 */
class CreateExecucaoEtapa2Tables extends Migration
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
                if (!$s->hasTable('exe_atividades')) {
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
        // semana de trabalho (segunda a domingo); COMPROMETIDA congela os compromissos (hash) e vira a base do PPC
        $this->tabela($s, 'exe_semanas', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->unsignedInteger('linha_base_id');
            $t->date('inicio');                                              // sempre uma segunda-feira
            $t->date('fim');
            $t->string('situacao', 12)->default('RASCUNHO');
            $t->string('hash_conteudo', 64)->nullable();
            $t->unsignedInteger('itens_qtd')->default(0);
            $t->unsignedInteger('criada_por_id')->nullable();
            $t->string('criada_por', 100)->nullable();
            $t->unsignedInteger('comprometida_por_id')->nullable();
            $t->string('comprometida_por', 100)->nullable();
            $t->timestamp('comprometida_em')->nullable();
            $t->text('observacao')->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->timestamps();
            $t->unique(['emp_id', 'inicio'], 'exe_sem_uq');
        });
        $this->tabela($s, 'exe_semana_itens', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->unsignedInteger('semana_id');
            $t->unsignedInteger('atividade_id');
            $t->date('dia');
            $t->decimal('qtd_planejada', 16, 4);
            $t->timestamps();
            $t->unique(['semana_id', 'atividade_id', 'dia'], 'exe_semi_uq');
            $t->index('atividade_id', 'exe_semi_ativ');
        });
        $this->tabela($s, 'exe_restricoes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('atividade_id')->index();
            $t->string('tipo', 12);
            $t->string('descricao', 300);
            $t->boolean('bloqueadora')->default(1);
            $t->string('situacao', 10)->default('ABERTA');
            $t->date('prazo')->nullable();
            $t->unsignedInteger('responsavel_id')->nullable();
            $t->string('responsavel', 100)->nullable();
            $t->unsignedInteger('criada_por_id')->nullable();
            $t->string('criada_por', 100)->nullable();
            $t->unsignedInteger('encerrada_por_id')->nullable();
            $t->string('encerrada_por', 100)->nullable();
            $t->timestamp('encerrada_em')->nullable();
            $t->text('tratativa')->nullable();                               // como foi eliminada / por que foi cancelada
            $t->unsignedInteger('versao')->default(1);
            $t->timestamps();
        });
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

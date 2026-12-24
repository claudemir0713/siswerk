<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Execução e Diário de Obra, etapa 5: fechamento do avanço físico por competência (fotografia imutável, base futura das Medições)
 * e meta de produtividade por atividade. PPC e planejado x realizado são calculados dos dados já aprovados. Só mexe em exe_*.
 */
class CreateExecucaoEtapa5Tables extends Migration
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
                if (!$s->hasTable('exe_diarios')) {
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
        if (!$s->hasColumn('exe_atividades', 'meta_prod')) {
            $s->table('exe_atividades', function (Blueprint $t) {
                $t->decimal('meta_prod', 14, 4)->nullable();                // meta de produtividade: quantidade por hora-homem
            });
        }
        $this->tabela($s, 'exe_avancos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->unsignedInteger('linha_base_id');
            $t->char('competencia', 7);                                      // AAAA-MM
            $t->unsignedInteger('versao')->default(1);
            $t->string('situacao', 10)->default('FECHADO');                  // FECHADO | SUPERADO
            $t->date('data_corte');
            $t->decimal('planejado_pct', 7, 2);
            $t->decimal('realizado_pct', 7, 2);
            $t->decimal('valor_executado', 16, 2)->default(0);
            $t->decimal('valor_programado', 16, 2)->default(0);
            $t->string('hash_conteudo', 64);
            $t->unsignedInteger('fechado_por_id')->nullable();
            $t->string('fechado_por', 100)->nullable();
            $t->text('justificativa')->nullable();                           // obrigatória ao refazer um fechamento
            $t->timestamps();
            $t->unique(['emp_id', 'competencia', 'versao'], 'exe_av_uq');
        });
        $this->tabela($s, 'exe_avanco_itens', function (Blueprint $t) {
            $t->unsignedInteger('avanco_id')->index();
            $t->unsignedInteger('atividade_id');
            $t->string('codigo', 40);
            $t->string('nome', 200);
            $t->string('und', 12);
            $t->decimal('qtd_prevista', 16, 4);
            $t->decimal('qtd_acumulada', 16, 4);
            $t->decimal('perc_realizado', 7, 2);
            $t->decimal('perc_planejado', 7, 2);
            $t->decimal('valor_previsto', 16, 2);
            $t->decimal('valor_executado', 16, 2);
            $t->boolean('folha')->default(1);
        });
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

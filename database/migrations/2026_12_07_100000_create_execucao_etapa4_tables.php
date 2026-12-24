<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Execução e Diário de Obra, etapa 4: diário de obra (rascunho → envio → conferência → aprovação), apontamentos de quantidade,
 * horas, equipe e equipamento, visitas e ocorrências. O avanço físico só considera apontamentos de diário aprovado. Só cria tabelas
 * exe_* (InnoDB). Nada de módulos anteriores é alterado.
 */
class CreateExecucaoEtapa4Tables extends Migration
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
                if (!$s->hasTable('exe_alocacoes')) {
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
        $this->tabela($s, 'exe_diarios', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->date('data');
            $t->string('situacao', 10)->default('RASCUNHO');                 // RASCUNHO | ENVIADO | CONFERIDO | APROVADO
            $t->string('clima_manha', 12)->nullable();
            $t->string('clima_tarde', 12)->nullable();
            $t->decimal('temperatura', 4, 1)->nullable();
            $t->unsignedSmallInteger('efetivo_proprio')->default(0);
            $t->unsignedSmallInteger('efetivo_terceiros')->default(0);
            $t->unsignedSmallInteger('equipamentos_ativos')->default(0);
            $t->text('resumo')->nullable();
            $t->text('observacoes')->nullable();
            $t->unsignedInteger('elaborado_por_id')->nullable();
            $t->string('elaborado_por', 100)->nullable();
            $t->unsignedInteger('enviado_por_id')->nullable();
            $t->timestamp('enviado_em')->nullable();
            $t->unsignedInteger('conferido_por_id')->nullable();
            $t->string('conferido_por', 100)->nullable();
            $t->timestamp('conferido_em')->nullable();
            $t->text('parecer_conferencia')->nullable();
            $t->unsignedInteger('aprovado_por_id')->nullable();
            $t->string('aprovado_por', 100)->nullable();
            $t->timestamp('aprovado_em')->nullable();
            $t->text('parecer_aprovacao')->nullable();
            $t->string('hash_conteudo', 64)->nullable();
            $t->unsignedInteger('devolucoes')->default(0);
            $t->unsignedInteger('versao')->default(1);
            $t->timestamps();
            $t->unique(['emp_id', 'data'], 'exe_diario_uq');
        });
        $this->tabela($s, 'exe_apontamentos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('diario_id')->index();
            $t->unsignedInteger('atividade_id')->index();
            $t->date('data');
            $t->decimal('quantidade', 16, 4);
            $t->decimal('horas', 8, 2)->default(0);
            $t->unsignedInteger('equipe_id')->nullable();
            $t->unsignedInteger('equipamento_id')->nullable();
            $t->string('local_descricao', 200)->nullable();
            $t->text('observacao')->nullable();
            $t->decimal('excedente_qtd', 16, 4)->default(0);                 // parte acima do previsto (acumulado)
            $t->text('justificativa_excedente')->nullable();
            $t->decimal('excedente_pct', 9, 2)->nullable();                  // calculado na aprovação
            $t->unsignedInteger('excedente_autorizado_por_id')->nullable();
            $t->string('excedente_autorizado_por', 100)->nullable();
            $t->string('situacao', 10)->default('RASCUNHO');                 // acompanha o diário: RASCUNHO | ENVIADO | APROVADO
            $t->unsignedInteger('criado_por_id')->nullable();
            $t->string('criado_por', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'exe_diario_visitas', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->unsignedInteger('diario_id')->index();
            $t->string('nome', 120);
            $t->string('empresa', 120)->nullable();
            $t->string('finalidade', 200)->nullable();
            $t->string('entrada', 5)->nullable();                            // HH:MM
            $t->string('saida', 5)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'exe_diario_ocorrencias', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->unsignedInteger('diario_id')->index();
            $t->string('tipo', 12);
            $t->string('descricao', 500);
            $t->unsignedInteger('atividade_id')->nullable();
            $t->decimal('horas_improdutivas', 6, 2)->default(0);
            $t->timestamps();
        });
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

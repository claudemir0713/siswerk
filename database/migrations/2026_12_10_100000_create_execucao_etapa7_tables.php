<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Execução e Diário de Obra, etapa 7: reprogramação preservando a linha de base original (datas originais intactas; a programação
 * vigente fica em colunas próprias e o plano mensal ganha uma versão nova a cada reprogramação aprovada) e registro das execuções
 * de relatórios/exportações. Só mexe em exe_*.
 */
class CreateExecucaoEtapa7Tables extends Migration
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
                if (!$s->hasTable('exe_alteracoes')) {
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
        if (!$s->hasColumn('exe_atividades', 'inicio_prog')) {
            $s->table('exe_atividades', function (Blueprint $t) {
                $t->date('inicio_prog')->nullable();                         // programação vigente (nula = igual à linha de base)
                $t->date('fim_prog')->nullable();
            });
        }
        if (!$s->hasColumn('exe_linhas_base', 'plano_versao')) {
            $s->table('exe_linhas_base', function (Blueprint $t) {
                $t->unsignedInteger('plano_versao')->default(1);             // versão vigente do plano mensal (1 = original)
            });
        }
        $this->tabela($s, 'exe_reprogramacoes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->unsignedInteger('linha_base_id');
            $t->unsignedInteger('versao');                                   // 1, 2, 3... (plano mensal versao + 1)
            $t->string('situacao', 10)->default('RASCUNHO');                 // RASCUNHO | APROVADA | REJEITADA | CANCELADA
            $t->string('causa', 14);                                         // CHUVA | PROJETO | MATERIAL | EQUIPE | CLIENTE | ALTERACAO | OUTRA
            $t->text('motivo');
            $t->unsignedInteger('itens_qtd')->default(0);
            $t->decimal('atraso_termino_dias', 7, 1)->default(0);            // novo término − término vigente
            $t->string('hash_conteudo', 64)->nullable();
            $t->unsignedInteger('solicitada_por_id')->nullable();
            $t->string('solicitada_por', 100)->nullable();
            $t->unsignedInteger('decidida_por_id')->nullable();
            $t->string('decidida_por', 100)->nullable();
            $t->timestamp('decidida_em')->nullable();
            $t->text('parecer')->nullable();
            $t->unsignedInteger('v')->default(1);                            // bloqueio otimista
            $t->timestamps();
            $t->unique(['emp_id', 'linha_base_id', 'versao'], 'exe_rep_uq');
        });
        $this->tabela($s, 'exe_reprogramacao_itens', function (Blueprint $t) {
            $t->unsignedInteger('reprogramacao_id')->index();
            $t->unsignedInteger('atividade_id');
            $t->date('inicio_anterior');
            $t->date('fim_anterior');
            $t->date('inicio_novo');
            $t->date('fim_novo');
        });
        $this->tabela($s, 'exe_relatorio_execucoes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->string('tipo', 24);
            $t->string('formato', 6);                                        // TELA | CSV
            $t->text('filtros')->nullable();
            $t->unsignedInteger('linhas')->default(0);
            $t->string('hash_sha256', 64)->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

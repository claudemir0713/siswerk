<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Execução e Diário de Obra, etapa 6: impedimentos (causa, impacto, responsável, prazo e ação), fotos/evidências vinculadas a
 * diário, atividade, impedimento e localização, e alterações de projeto na execução (análise de prazo e custo, aprovação por
 * alçada, nova versão de projeto e cobrança ao cliente). Só cria tabelas exe_* (InnoDB).
 */
class CreateExecucaoEtapa6Tables extends Migration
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
                if (!$s->hasTable('exe_avancos')) {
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
        $this->tabela($s, 'exe_impedimentos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->string('codigo', 12);                                        // IMP-0001
            $t->unsignedInteger('atividade_id')->nullable()->index();
            $t->unsignedInteger('diario_id')->nullable();
            $t->string('tipo', 12);
            $t->string('prioridade', 8)->default('MEDIA');                   // CRITICA | ALTA | MEDIA | BAIXA
            $t->string('descricao', 600);
            $t->string('causa', 300);
            $t->decimal('impacto_dias', 6, 1)->default(0);
            $t->decimal('impacto_horas', 8, 2)->default(0);
            $t->boolean('caminho_critico')->default(0);
            $t->unsignedInteger('responsavel_id')->nullable();
            $t->string('responsavel', 100)->nullable();
            $t->date('prazo')->nullable();
            $t->text('acao')->nullable();                                    // ação corretiva
            $t->text('solucao')->nullable();
            $t->string('situacao', 14)->default('REGISTRADO');               // REGISTRADO | EM_TRATAMENTO | VALIDACAO | ENCERRADO | CANCELADO
            $t->unsignedInteger('criado_por_id')->nullable();
            $t->string('criado_por', 100)->nullable();
            $t->unsignedInteger('encerrado_por_id')->nullable();
            $t->string('encerrado_por', 100)->nullable();
            $t->timestamp('encerrado_em')->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->timestamps();
            $t->unique(['emp_id', 'codigo'], 'exe_imp_uq');
        });
        $this->tabela($s, 'exe_fotos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('diario_id')->nullable()->index();
            $t->unsignedInteger('atividade_id')->nullable()->index();
            $t->unsignedInteger('impedimento_id')->nullable()->index();
            $t->unsignedInteger('estrutura_id')->nullable();
            $t->unsignedInteger('unidade_id')->nullable();
            $t->string('local_descricao', 200)->nullable();
            $t->string('legenda', 200);
            $t->date('data');
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->string('nome_arquivo', 200);
            $t->string('caminho', 300);
            $t->string('mime', 60);
            $t->unsignedInteger('tamanho');
            $t->string('hash_sha256', 64);
            $t->unsignedInteger('enviada_por_id')->nullable();
            $t->string('enviada_por', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'exe_alteracoes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->string('codigo', 12);                                        // ALT-0001
            $t->string('titulo', 150);
            $t->text('descricao');
            $t->string('origem', 16);                                        // CLIENTE | COMPATIBILIZACAO | CAMPO | PROJETISTA | OUTRO
            $t->unsignedInteger('atividade_id')->nullable();
            $t->unsignedInteger('projeto_id')->nullable();                   // disciplina que precisa de nova versão
            $t->unsignedInteger('unidade_id')->nullable();
            $t->decimal('impacto_prazo_dias', 6, 1)->nullable();
            $t->decimal('impacto_custo', 16, 2)->nullable();
            $t->string('cobranca', 12)->nullable();                          // CLIENTE | CONSTRUTORA | TERCEIRO | NAO_APLICA
            $t->decimal('cobranca_valor', 16, 2)->nullable();
            $t->boolean('bloqueia_execucao')->default(1);
            $t->string('situacao', 14)->default('SOLICITADA');               // SOLICITADA | EM_ANALISE | EM_APROVACAO | APROVADA | LIBERADA | REPROVADA | CANCELADA
            $t->unsignedInteger('projeto_versao_base_id')->nullable();       // última versão aprovada quando a alteração foi aprovada
            $t->unsignedInteger('projeto_versao_nova_id')->nullable();       // versão aprovada que liberou a execução
            $t->text('parecer_analise')->nullable();
            $t->text('parecer_decisao')->nullable();
            $t->unsignedInteger('solicitada_por_id')->nullable();
            $t->string('solicitada_por', 100)->nullable();
            $t->unsignedInteger('analisada_por_id')->nullable();
            $t->string('analisada_por', 100)->nullable();
            $t->unsignedInteger('decidida_por_id')->nullable();
            $t->string('decidida_por', 100)->nullable();
            $t->timestamp('decidida_em')->nullable();
            $t->unsignedInteger('liberada_por_id')->nullable();
            $t->string('liberada_por', 100)->nullable();
            $t->timestamp('liberada_em')->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->timestamps();
            $t->unique(['emp_id', 'codigo'], 'exe_alt_uq');
        });
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Execução e Diário de Obra, etapa 3: equipes (próprias e terceirizadas), equipamentos (próprios e locados), indisponibilidades
 * de equipamento e alocações a atividades. Só cria tabelas exe_* (InnoDB). Fornecedores (cli) e contratos (sup_contratos) só são
 * lidos. Nada de módulos anteriores é alterado.
 */
class CreateExecucaoEtapa3Tables extends Migration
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
                if (!$s->hasTable('exe_semanas')) {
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
        $this->tabela($s, 'exe_equipes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->string('nome', 120);
            $t->string('tipo', 12);                                          // PROPRIA | TERCEIRIZADA
            $t->unsignedInteger('fornecedor_cli')->nullable();               // cli (Forn = -1), obrigatório na terceirizada
            $t->string('fornecedor_nome', 150)->nullable();
            $t->unsignedInteger('contrato_id')->nullable();                  // sup_contratos ATIVO do mesmo fornecedor
            $t->string('especialidade', 80)->nullable();
            $t->unsignedSmallInteger('efetivo')->default(1);
            $t->unsignedInteger('encarregado_id')->nullable();
            $t->string('encarregado', 100)->nullable();
            $t->text('funcionarios')->nullable();                            // JSON [{cod, nome}] de x_funcionario (equipe própria)
            $t->boolean('ativa')->default(1);
            $t->text('observacao')->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->timestamps();
            $t->unique(['emp_id', 'nome'], 'exe_eqp_uq');
        });
        $this->tabela($s, 'exe_equipamentos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->string('nome', 120);
            $t->string('codigo', 40)->nullable();                            // patrimônio / tag
            $t->string('posse', 8);                                          // PROPRIO | LOCADO
            $t->unsignedInteger('fornecedor_cli')->nullable();               // locador
            $t->string('fornecedor_nome', 150)->nullable();
            $t->unsignedInteger('contrato_id')->nullable();
            $t->decimal('custo_diario', 14, 2)->nullable();
            $t->boolean('ativo')->default(1);
            $t->text('observacao')->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->timestamps();
            $t->unique(['emp_id', 'nome'], 'exe_eqpto_uq');
        });
        $this->tabela($s, 'exe_equip_indisponibilidades', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->unsignedInteger('equipamento_id')->index();
            $t->string('tipo', 12);                                          // MANUTENCAO | QUEBRA | AGUARDA_PECA | OUTRO
            $t->date('inicio');
            $t->date('fim')->nullable();                                     // aberta enquanto sem fim
            $t->string('motivo', 300);
            $t->unsignedInteger('criada_por_id')->nullable();
            $t->string('criada_por', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'exe_alocacoes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('atividade_id')->index();
            $t->string('recurso', 12);                                       // EQUIPE | EQUIPAMENTO
            $t->unsignedInteger('equipe_id')->nullable()->index();
            $t->unsignedInteger('equipamento_id')->nullable()->index();
            $t->date('inicio');
            $t->date('fim');
            $t->unsignedSmallInteger('quantidade')->default(1);              // pessoas (equipe) ou 1 (equipamento)
            $t->decimal('horas_dia', 4, 2)->default(8);
            $t->string('jornada', 20)->nullable();                           // ex.: 07:30–17:30
            $t->string('situacao', 10)->default('ATIVA');                    // ATIVA | ENCERRADA | CANCELADA
            $t->string('motivo', 300)->nullable();
            $t->unsignedInteger('criada_por_id')->nullable();
            $t->string('criada_por', 100)->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->timestamps();
        });
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

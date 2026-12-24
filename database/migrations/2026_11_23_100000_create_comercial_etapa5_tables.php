<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Comercial e Vendas, etapa 5: índices econômicos (com revisões), regras de reajuste por contrato (versionadas), evento de
 * transição e memória de cálculo por parcela. Só cria tabelas com_* (InnoDB), onde existe a etapa 4, e semeia o cadastro
 * de índices (sem valores). O valor original das parcelas nunca é alterado; cada cálculo é uma linha nova.
 */
class CreateComercialEtapa5Tables extends Migration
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
                if (!$s->hasTable('com_contratos')) {
                    continue;
                }
                $this->criar($s);
                $this->semear(DB::connection($nome));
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
        $this->tabela($s, 'com_indices', function (Blueprint $t) {
            $t->string('codigo', 20)->unique();
            $t->string('nome', 100);
            $t->string('entidade', 100)->nullable();                          // entidade publicadora
            $t->string('periodicidade', 10)->default('MENSAL');
            $t->string('formato', 10)->default('VARIACAO');                   // VALOR (numero-indice) | VARIACAO (% do periodo)
            $t->string('fonte', 150)->nullable();
            $t->tinyInteger('obrigatorio')->default(1);                       // bloqueia o calculo definitivo se faltar competencia
            $t->tinyInteger('ativo')->default(1);
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'com_indice_valores', function (Blueprint $t) {
            $t->unsignedInteger('indice_id')->index();
            $t->string('competencia', 7);
            $t->unsignedSmallInteger('revisao')->default(1);
            $t->decimal('valor', 18, 6)->nullable();
            $t->decimal('percentual', 12, 6)->nullable();
            $t->date('publicacao')->nullable();
            $t->string('fonte', 200)->nullable();
            $t->string('situacao', 10)->default('VIGENTE');                   // VIGENTE | SUPERADA | ESTIMADO
            $t->text('justificativa')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['indice_id', 'competencia', 'revisao'], 'com_idxv_rev');
        });
        $this->tabela($s, 'com_reajuste_regras', function (Blueprint $t) {
            $t->unsignedInteger('contrato_id')->index();
            $t->unsignedSmallInteger('versao');
            $t->string('situacao', 10)->default('VIGENTE');                   // VIGENTE | SUPERADA
            // fase 1: ate o evento de transicao
            $t->string('indice_ate', 20)->nullable();
            $t->string('competencia_base', 7)->nullable();
            $t->date('data_base')->nullable();
            $t->string('periodicidade', 10)->default('MENSAL');               // MENSAL | ANUAL
            $t->unsignedSmallInteger('defasagem_meses')->default(0);
            $t->unsignedSmallInteger('dia_aplicacao')->default(1);
            $t->string('proporcionalidade', 12)->default('NENHUMA');         // NENHUMA | PRO_RATA_DIA
            $t->string('arredondamento', 10)->default('CENTAVOS');           // CENTAVOS | TRUNCAR
            $t->string('indice_pendente', 12)->default('BLOQUEAR');          // BLOQUEAR | SIMULAR_ULTIMO (so simulacao)
            // fase 2: apos o evento de transicao
            $t->string('indice_apos', 20)->nullable();
            $t->decimal('juros_pct', 9, 4)->default(0);
            $t->string('juros_base', 8)->default('MENSAL');                  // taxa MENSAL | ANUAL
            $t->string('juros_modalidade', 10)->nullable();                  // SIMPLES | COMPOSTO (nunca presumida)
            $t->string('saldo_sujeito', 20)->default('PARCELAS_ABRANGIDAS');
            $t->unsignedSmallInteger('defasagem2_meses')->default(0);
            $t->decimal('multa_pct', 9, 4)->default(0);
            $t->decimal('mora_pct_mes', 9, 4)->default(0);
            $t->tinyInteger('validada_juridico')->default(0);
            $t->string('validada_por', 100)->nullable();
            $t->dateTime('validada_em')->nullable();
            $t->text('justificativa')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
            $t->unique(['contrato_id', 'versao'], 'com_rr_versao');
        });
        $this->tabela($s, 'com_reajuste_eventos', function (Blueprint $t) {
            $t->unsignedInteger('contrato_id')->unique();
            $t->string('evento', 30);
            $t->date('data_evento');
            $t->string('observacao', 255)->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'com_reajuste_calculos', function (Blueprint $t) {
            $t->string('chave', 64)->unique();                               // idempotencia do calculo definitivo
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('contrato_id')->index();
            $t->unsignedInteger('recebivel_id')->index();
            $t->unsignedSmallInteger('ordem');
            $t->date('data_referencia');
            $t->unsignedSmallInteger('regra_versao');
            $t->string('fase', 5);                                           // FASE1 | FASE2
            $t->decimal('valor_original', 16, 2);
            $t->string('indice', 20)->nullable();
            $t->decimal('indice_base', 18, 6)->nullable();
            $t->decimal('indice_aplicado', 18, 6)->nullable();
            $t->decimal('fator', 16, 8)->default(1);
            $t->decimal('correcao', 16, 2)->default(0);
            $t->decimal('taxa_adicional_pct', 9, 4)->default(0);
            $t->decimal('juros', 16, 2)->default(0);
            $t->decimal('multa', 16, 2)->default(0);
            $t->decimal('mora', 16, 2)->default(0);
            $t->decimal('abatimentos', 16, 2)->default(0);
            $t->decimal('valor_atualizado', 16, 2);
            $t->longText('memoria');                                         // JSON com todos os passos
            $t->tinyInteger('vigente')->default(1);
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    private function semear($c): void
    {
        $ind = [
            ['CUB-SC', 'CUB/SC (R8-N)', 'Sinduscon-SC', 'VALOR', 'Sinduscon-SC / fonte configurada'], ['INCC', 'INCC-M', 'FGV IBRE', 'VALOR', 'FGV IBRE / fonte configurada'],
            ['IPCA', 'IPCA', 'IBGE', 'VARIACAO', 'IBGE / fonte configurada'], ['IGP-M', 'IGP-M', 'FGV IBRE', 'VARIACAO', 'FGV IBRE / fonte configurada'], ['INPC', 'INPC', 'IBGE', 'VARIACAO', 'IBGE / fonte configurada'],
        ];
        foreach ($ind as $i) {
            if (!$c->table('com_indices')->where('codigo', $i[0])->exists()) {
                $c->table('com_indices')->insert(['codigo' => $i[0], 'nome' => $i[1], 'entidade' => $i[2], 'periodicidade' => 'MENSAL', 'formato' => $i[3], 'fonte' => $i[4], 'obrigatorio' => 1, 'ativo' => 1, 'usuario' => 'migration', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down()
    {
        // Intencionalmente nao apaga dados (tabelas com_*).
    }
}

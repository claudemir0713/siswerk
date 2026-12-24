<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Estruturação do Empreendimento: gerador da Estrutura física por intervalos (DE/ATÉ), em lote e com desfazer auditado.
 *
 * Só ACRESCENTA (InnoDB), sem tocar em dados existentes:
 *  - emp_estrutura_lotes: cada geração em lote (configuração usada, resumo, quem gerou e, se for o caso, quem desfez e por quê).
 *  - emp_estrutura.classe / nivel / lote_id: classificação do pavimento (Térreo, Garagem, Lazer, Residencial, Técnico...), o número
 *    do pavimento e o lote que o criou. Os itens que já existem ficam com NULL e nunca são desfeitos por um lote.
 *  - emp_unidades.lote_id / estrutura_sup_id: o lote que criou a unidade e o pavimento de cima do duplex (unidade em dois níveis;
 *    estrutura_id continua sendo o pavimento de baixo, então todo o resto do módulo segue funcionando).
 *
 * Nenhuma tabela legada (fluxo, cli, ca, reservas, rec_*) é tocada. Convenção do projeto: percorre as conexões mysql e só age
 * onde existem emp_estrutura e emp_unidades.
 */
class CreateEstruturaFisicaLotes extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            $s = Schema::connection($nome);
            if (!$s->hasTable('emp_estrutura') || !$s->hasTable('emp_unidades') || !$s->hasTable('emp_empreendimentos')) {
                continue;
            }
            try {
                if (!$s->hasTable('emp_estrutura_lotes')) {
                    $s->create('emp_estrutura_lotes', function (Blueprint $t) {
                        $t->engine = 'InnoDB';
                        $t->increments('id');
                        $t->unsignedInteger('emp_id');
                        $t->string('bloco', 20);
                        $t->string('situacao', 10)->default('GERADO');        // GERADO | DESFEITO
                        $t->longText('configuracao');                          // JSON normalizado usado na geração
                        $t->longText('resumo')->nullable();                    // JSON: unidades, pavimentos criados/reutilizados, por tipologia
                        $t->unsignedInteger('usuario_id')->nullable();
                        $t->string('usuario', 100)->nullable();
                        $t->string('ip', 45)->nullable();
                        $t->timestamp('desfeito_em')->nullable();
                        $t->string('desfeito_por', 100)->nullable();
                        $t->text('desfeito_justificativa')->nullable();
                        $t->timestamps();
                        $t->foreign('emp_id', 'fk_emp_lotes_emp_id')->references('id')->on('emp_empreendimentos');
                        $t->index(['emp_id', 'situacao'], 'idx_emp_lotes_emp');
                    });
                }
                if (!$s->hasColumn('emp_estrutura', 'lote_id')) {
                    $s->table('emp_estrutura', function (Blueprint $t) {
                        $t->string('classe', 15)->nullable();                  // TERREO | GARAGEM | LAZER | RESIDENCIAL | TECNICO | COMERCIAL | COBERTURA | OUTRO
                        $t->smallInteger('nivel')->unsigned()->nullable();     // número do pavimento no bloco (1..N)
                        $t->unsignedInteger('lote_id')->nullable();
                        $t->index(['emp_id', 'pai_id', 'nivel'], 'idx_emp_estrutura_nivel');
                        $t->foreign('lote_id', 'fk_emp_estrutura_lote')->references('id')->on('emp_estrutura_lotes');
                    });
                }
                if (!$s->hasColumn('emp_unidades', 'lote_id')) {
                    $s->table('emp_unidades', function (Blueprint $t) {
                        $t->unsignedInteger('estrutura_sup_id')->nullable();   // pavimento de cima do duplex (2 níveis)
                        $t->unsignedInteger('lote_id')->nullable();
                        $t->index('lote_id', 'idx_emp_unidades_lote');
                        $t->foreign('estrutura_sup_id', 'fk_emp_unidades_estrutura_sup')->references('id')->on('emp_estrutura');
                        $t->foreign('lote_id', 'fk_emp_unidades_lote')->references('id')->on('emp_estrutura_lotes');
                    });
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
        // Sem desfazer automático: as colunas passam a guardar a origem de registros reais. Reverter é restaurar o backup.
    }
}

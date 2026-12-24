<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aquisicao de Terreno: documentos a conferir por area de parecer (Engenharia, Arquitetura, Prefeitura...), com anexo.
 * Tabela nova, por base. Idempotente. Oportunidades que ja passaram da triagem recebem o checklist padrao.
 */
class CreateTerrenoParecerItensTable extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('terreno_oportunidades')) {
                    continue;
                }
                if (!$s->hasTable('terreno_parecer_itens')) {
                    $s->create('terreno_parecer_itens', function (Blueprint $t) {
                        $t->engine = 'InnoDB';
                        $t->increments('id');
                        $t->unsignedInteger('oportunidade_id');
                        $t->string('area', 15);                                    // ENGENHARIA, ARQUITETURA, PREFEITURA, JURIDICO, FINANCEIRO
                        $t->string('item', 200);
                        $t->boolean('obrigatorio')->default(true);
                        $t->string('situacao', 15)->default('Pendente');          // Pendente, Anexado, Conferido, Dispensado
                        $t->unsignedSmallInteger('versao')->default(0);
                        $t->string('nome_arquivo', 255)->nullable();
                        $t->string('caminho', 255)->nullable();
                        $t->string('observacao', 255)->nullable();
                        $t->string('conferido_por', 100)->nullable();
                        $t->dateTime('conferido_em')->nullable();
                        $t->string('usuario', 100)->nullable();
                        $t->timestamps();
                        $t->index(['oportunidade_id', 'area'], 'idx_terreno_parecer_item');
                    });
                }
                $db = \DB::connection($nome);
                $ids = $db->table('terreno_oportunidades')->whereNotIn('etapa', ['OPORTUNIDADE', 'TRIAGEM'])->pluck('id');
                foreach ($ids as $id) {
                    foreach (config('terreno.pareceres_checklist') as $area => $itens) {
                        foreach ($itens as [$item, $obrig]) {
                            if (!$db->table('terreno_parecer_itens')->where('oportunidade_id', $id)->where('area', $area)->where('item', $item)->exists()) {
                                $db->table('terreno_parecer_itens')->insert(['oportunidade_id' => $id, 'area' => $area, 'item' => $item, 'obrigatorio' => $obrig ? 1 : 0, 'created_at' => now(), 'updated_at' => now()]);
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
        // Intencionalmente nao apaga dados.
    }
}

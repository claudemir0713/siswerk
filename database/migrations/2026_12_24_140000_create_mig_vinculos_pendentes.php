<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * mig_vinculos_pendentes: registro dos vínculos com o legado (fluxo, cli, ca) que NÃO foram recriados numa carga de dados
 * entre bases por apontarem para registros inexistentes ou diferentes dos originais.
 * Guarda a origem, o ID original, o valor original do campo, o que existe hoje no destino e o motivo; a situação
 * (PENDENTE_VINCULO, RESOLVIDO, DESCARTADO) é atualizada quando alguém trata o vínculo.
 * Só cria a tabela (InnoDB, sem FK para tabelas legadas MyISAM); nenhuma tabela existente é alterada.
 */
class CreateMigVinculosPendentes extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            $s = Schema::connection($nome);
            if (!$s->hasTable('emp_empreendimentos') || $s->hasTable('mig_vinculos_pendentes')) {
                continue;
            }
            $s->create('mig_vinculos_pendentes', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->charset = 'utf8mb3';
                $t->collation = 'utf8mb3_unicode_ci';
                $t->bigIncrements('id');
                $t->string('lote', 40);
                $t->string('origem_banco', 60);
                $t->string('origem_tabela', 80);
                $t->unsignedBigInteger('origem_id');
                $t->string('campo', 60);
                $t->string('valor_original', 255)->nullable();
                $t->string('destino_tabela', 60)->nullable();
                $t->string('destino_registro', 500)->nullable();
                $t->string('motivo', 20);
                $t->text('detalhe')->nullable();
                $t->string('situacao', 20)->default('PENDENTE_VINCULO');
                $t->unsignedInteger('resolvido_por')->nullable();
                $t->timestamp('resolvido_em')->nullable();
                $t->text('observacao')->nullable();
                $t->timestamps();
                $t->unique(['lote', 'origem_tabela', 'origem_id', 'campo'], 'mig_vinc_pend_unico');
                $t->index('situacao', 'mig_vinc_pend_situacao');
            });
        }
    }

    public function down()
    {
        // Sem desfazer automático: a tabela guarda registro de auditoria da carga.
    }
}

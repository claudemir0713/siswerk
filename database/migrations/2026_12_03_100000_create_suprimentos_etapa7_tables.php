<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suprimentos e Contratos, etapa 7: relatórios e auditoria. Cria só sup_relatorio_execucoes (quem gerou ou exportou o quê, com
 * filtros, número de linhas e hash do conteúdo). A conferência de integridade é somente leitura e usa as tabelas já existentes.
 */
class CreateSuprimentosEtapa7Tables extends Migration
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
                if (!$s->hasTable('sup_fornecedores') || $s->hasTable('sup_relatorio_execucoes')) {
                    continue;
                }
                $s->create('sup_relatorio_execucoes', function (Blueprint $t) {
                    $t->engine = 'InnoDB';
                    $t->increments('id');
                    $t->unsignedInteger('emp_id')->index();
                    $t->string('tipo', 24);
                    $t->string('formato', 6);                                  // TELA | CSV
                    $t->text('filtros')->nullable();
                    $t->unsignedInteger('linhas')->default(0);
                    $t->string('hash_sha256', 64)->nullable();
                    $t->unsignedInteger('usuario_id')->nullable();
                    $t->string('usuario', 100)->nullable();
                    $t->string('ip', 45)->nullable();
                    $t->timestamp('created_at')->useCurrent();
                });
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

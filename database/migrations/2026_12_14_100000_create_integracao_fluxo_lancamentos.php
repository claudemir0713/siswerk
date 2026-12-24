<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Integração com o financeiro, etapa 2: razão de lançamentos (int_fluxo_lancamentos).
 * Todo título que um módulo novo cria ou ajusta no `fluxo` passa por uma única classe (App\Services\Integracao\FluxoPonte), que grava
 * aqui, na mesma transação, o que foi enviado: origem, chave idempotente, conteúdo (JSON + hash), título resultante (N) e o estado
 * anterior quando houve alteração. Serve de auditoria, de trava contra duplicidade e de ponto único a trocar na 2ª etapa do financeiro.
 * Só cria tabela nova (InnoDB); a tabela `fluxo` e as demais legadas não são alteradas.
 */
class CreateIntegracaoFluxoLancamentos extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('emp_empreendimentos') || $s->hasTable('int_fluxo_lancamentos')) {
                    continue;
                }
                $s->create('int_fluxo_lancamentos', function (Blueprint $t) {
                    $t->engine = 'InnoDB';
                    $t->increments('id');
                    $t->string('chave', 140)->unique();                         // ORIGEM:chave do módulo (idempotência)
                    $t->string('origem', 30)->index();                          // COM_RECEBIVEL, SUP_PARCELA, PRJ_ETAPA, TER_PAGAMENTO...
                    $t->string('operacao', 10);                                 // CRIAR | ATUALIZAR
                    $t->unsignedInteger('emp_id')->nullable()->index();
                    $t->unsignedInteger('fluxo_n')->nullable()->index();        // fluxo.N (legado: sem FK)
                    $t->string('situacao', 12)->default('ENTREGUE');           // ENTREGUE | REEMITIDO
                    $t->char('hash_payload', 64);
                    $t->longText('payload');                                    // o que foi enviado ao fluxo
                    $t->longText('antes')->nullable();                          // valores anteriores (ATUALIZAR) ou N anterior (REEMITIDO)
                    $t->unsignedSmallInteger('tentativas')->default(1);
                    $t->unsignedInteger('usuario_id')->nullable();
                    $t->string('usuario', 100)->nullable();
                    $t->timestamps();
                    $t->foreign('emp_id', 'fk_int_fluxo_lanc_emp_id')->references('id')->on('emp_empreendimentos')->onDelete('restrict')->onUpdate('restrict');
                });
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
    }
}

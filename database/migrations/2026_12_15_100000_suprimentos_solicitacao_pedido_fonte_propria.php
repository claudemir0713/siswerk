<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Suprimentos, independência do cadastro antigo (etapa 3): a solicitação de compra e o pedido passam a ter fonte própria em sup_*.
 *  - sup_solicitacoes ganha atendimento, datas e observação; sup_solicitacao_itens ganha quantidade atendida, saldo e situação
 *    (o saldo deixa de viver em solicitacao_compra_items);
 *  - sup_pedidos ganha a data do pedido;
 *  - sup_sequencias: numeração própria (por empreendimento e tipo), sem depender de solicitacao_compra_sequencias;
 *  - solicitacao_id passa a aceitar NULL (solicitação sem espelho no cadastro antigo) e numero/nr_pedido ficam únicos.
 * Dados já existentes são copiados UMA vez do cadastro antigo (só quando a coluna é criada). Nenhuma tabela legada é alterada.
 */
class SuprimentosSolicitacaoPedidoFontePropria extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('sup_solicitacoes') || !$s->hasTable('sup_pedidos')) {
                    continue;
                }
                $this->aplicar(DB::connection($nome), $s);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function aplicar($db, $s): void
    {
        if (!$s->hasTable('sup_sequencias')) {
            $s->create('sup_sequencias', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('emp_id');
                $t->string('tipo', 12);                                        // SOLICITACAO | PEDIDO
                $t->unsignedInteger('ultima_sequencia')->default(0);
                $t->timestamps();
                $t->unique(['emp_id', 'tipo'], 'sup_seq_uq');
                $t->foreign('emp_id', 'fk_sup_sequencias_emp_id')->references('id')->on('emp_empreendimentos')->onDelete('restrict')->onUpdate('restrict');
            });
        }

        // ---- solicitações
        $novo = !$s->hasColumn('sup_solicitacoes', 'atendimento');
        if ($novo) {
            $s->table('sup_solicitacoes', function (Blueprint $t) {
                $t->string('atendimento', 10)->default('PENDENTE');         // PENDENTE | PARCIAL | ATENDIDA
                $t->date('data_necessidade')->nullable();
                $t->string('obs', 500)->nullable();
                $t->dateTime('atendida_em')->nullable();
                $t->dateTime('cancelada_em')->nullable();
            });
        }
        $db->statement('ALTER TABLE sup_solicitacoes MODIFY solicitacao_id INT UNSIGNED NULL');
        if (!$s->hasColumn('sup_solicitacao_itens', 'quantidade_saldo')) {
            $s->table('sup_solicitacao_itens', function (Blueprint $t) {
                $t->decimal('quantidade_atendida', 16, 4)->default(0);
                $t->decimal('quantidade_saldo', 16, 4)->default(0);
                $t->string('situacao', 10)->default('PENDENTE');            // PENDENTE | PARCIAL | ATENDIDO | CANCELADO
                $t->date('data_necessidade')->nullable();
                $t->string('obs', 255)->nullable();
            });
            // copia única do que já existe: o saldo e as datas vêm do cadastro antigo; sem espelho, saldo = quantidade
            $db->statement('UPDATE sup_solicitacao_itens SET quantidade_saldo = quantidade');
            if ($s->hasTable('solicitacao_compra_items') && $s->hasTable('solicitacao_compras')) {
                $db->statement("UPDATE sup_solicitacao_itens i JOIN solicitacao_compra_items li ON li.id = i.solicitacao_item_id
                    SET i.quantidade_atendida = li.quantidade_atendida, i.quantidade_saldo = li.quantidade_saldo, i.data_necessidade = li.data_necessidade,
                        i.situacao = CASE li.status WHEN 'ATENDIDO' THEN 'ATENDIDO' WHEN 'PARCIAL' THEN 'PARCIAL' WHEN 'CANCELADO' THEN 'CANCELADO' ELSE 'PENDENTE' END");
            }
        }
        if ($novo && $s->hasTable('solicitacao_compras')) {
            $db->statement("UPDATE sup_solicitacoes s JOIN solicitacao_compras l ON l.id = s.solicitacao_id
                SET s.data_necessidade = l.data_necessidade, s.obs = l.obs, s.atendida_em = l.atendida_em, s.cancelada_em = l.cancelada_em,
                    s.atendimento = CASE l.status WHEN 'PEDIDO GERADO' THEN 'ATENDIDA' WHEN 'PARCIAL' THEN 'PARCIAL' ELSE 'PENDENTE' END");
        }

        // ---- pedidos
        if (!$s->hasColumn('sup_pedidos', 'data_pedido')) {
            $s->table('sup_pedidos', function (Blueprint $t) {
                $t->date('data_pedido')->nullable();
            });
            $db->statement('UPDATE sup_pedidos SET data_pedido = DATE(COALESCE(emitido_em, created_at))');
        }

        // ---- números únicos (só se não houver repetição)
        foreach ([['sup_solicitacoes', 'numero', 'sup_sol_numero_uq'], ['sup_pedidos', 'nr_pedido', 'sup_ped_nr_pedido_uq']] as [$tab, $col, $idx]) {
            $tem = $db->selectOne("SELECT COUNT(*) n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?", [$tab, $idx]);
            if ((int) $tem->n > 0) {
                continue;
            }
            $dup = (int) $db->selectOne("SELECT COUNT(*) n FROM (SELECT `{$col}` FROM `{$tab}` WHERE `{$col}` IS NOT NULL GROUP BY `{$col}` HAVING COUNT(*) > 1) x")->n;
            if ($dup > 0) {
                Log::warning('Suprimentos fonte própria (' . $db->getDatabaseName() . '): ' . $tab . '.' . $col . ' tem valores repetidos; índice único não criado.');
                continue;
            }
            $db->statement("ALTER TABLE `{$tab}` ADD UNIQUE `{$idx}` (`{$col}`)");
        }
    }

    public function down()
    {
    }
}

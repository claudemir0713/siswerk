<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contratos da base histórica (cadastro antigo de vendas) no novo processo comercial.
 *
 *  - com_contratos.origem: COMERCIAL (nasceu no funil: proposta -> reserva -> contrato) | LEGADO (gerado da venda antiga).
 *  - com_contratos.leg_reserva_id: reservas.Id da venda antiga (único; o mesmo par nunca gera dois contratos).
 *  - com_contratos.reserva_id e proposta_id passam a aceitar nulo: o contrato LEGADO não tem proposta nem reserva do funil
 *    (inventá-las poluiria o funil). As chaves estrangeiras continuam valendo para quem tem valor.
 *  - com_leg_contratos: uma linha por venda antiga ligada a um contrato (a principal e as vendidas junto, como 701 + 702),
 *    com o retrato (hash) da origem no momento da geração, para a conferência apontar o que mudou depois.
 *
 * Só acrescenta: nada legado (reservas, fluxo, cli) é alterado. Compatível com MySQL 5.5 (produção): a troca de nulidade
 * derruba e recria a chave estrangeira, porque o 5.5 não altera coluna com FK ativa.
 */
class ComercialContratosLegado extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') { continue; }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('com_contratos') || !$s->hasTable('emp_unidades')) { continue; }
                $this->aplicar($s, \DB::connection($nome));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function fk($db, string $tabela, string $nome): bool
    {
        return (bool) $db->selectOne("SELECT COUNT(*) AS n FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = 'FOREIGN KEY'", [$tabela, $nome])->n;
    }

    private function nulavel($db, string $coluna, string $fk, string $ref): void
    {
        $c = $db->selectOne("SELECT IS_NULLABLE AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'com_contratos' AND COLUMN_NAME = ?", [$coluna]);
        if (!$c || $c->n === 'YES') { return; }
        $tem = $this->fk($db, 'com_contratos', $fk);
        if ($tem) { $db->statement("ALTER TABLE com_contratos DROP FOREIGN KEY `$fk`"); }
        $db->statement("ALTER TABLE com_contratos MODIFY `$coluna` INT UNSIGNED NULL");
        if ($tem) { $db->statement("ALTER TABLE com_contratos ADD CONSTRAINT `$fk` FOREIGN KEY (`$coluna`) REFERENCES `$ref` (`id`)"); }
    }

    private function aplicar($s, $db): void
    {
        $this->nulavel($db, 'reserva_id', 'fk_com_contratos_reserva_id', 'com_reservas');
        $this->nulavel($db, 'proposta_id', 'fk_com_contratos_proposta_id', 'com_propostas');
        if (!$s->hasColumn('com_contratos', 'origem')) {
            $s->table('com_contratos', function (Blueprint $t) {
                $t->string('origem', 10)->default('COMERCIAL');                  // COMERCIAL | LEGADO
            });
        }
        if (!$s->hasColumn('com_contratos', 'leg_reserva_id')) {
            $s->table('com_contratos', function (Blueprint $t) {
                $t->unsignedInteger('leg_reserva_id')->nullable()->unique('com_contratos_leg_reserva_unico');   // reservas.Id (cadastro antigo)
            });
        }
        if (!$s->hasTable('com_leg_contratos')) {
            $s->create('com_leg_contratos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('emp_id')->index();
                $t->unsignedInteger('contrato_id')->index();
                $t->unsignedInteger('reserva_id')->unique('com_legctr_reserva_unico');   // reservas.Id: uma venda antiga, um contrato
                $t->unsignedInteger('unidade_id');                                        // emp_unidades
                $t->boolean('principal')->default(true);                                  // 0 = unidade vendida junto (grupo)
                $t->char('hash_origem', 64);                                              // retrato da venda e dos títulos na geração
                $t->unsignedInteger('execucao_id')->nullable();                          // com_leg_execucoes, quando existir
                $t->unsignedInteger('usuario_id')->nullable();
                $t->string('usuario', 100)->nullable();
                $t->timestamps();
                $t->foreign('contrato_id', 'fk_com_legctr_contrato_id')->references('id')->on('com_contratos')->onDelete('restrict')->onUpdate('restrict');
                $t->foreign('unidade_id', 'fk_com_legctr_unidade_id')->references('id')->on('emp_unidades')->onDelete('restrict')->onUpdate('restrict');
            });
        }
    }

    public function down()
    {
        // Intencionalmente não apaga dados.
    }
}

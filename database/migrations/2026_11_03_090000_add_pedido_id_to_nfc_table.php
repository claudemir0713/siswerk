<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vinculo direto da nota (nfc) com o pedido de compra: a listagem de notas e o fluxo de caixa previsto
 * filtram por nfc.pedido_id. Idempotente: so cria onde a base tem nfc e ainda nao tem a coluna.
 * As bases de empresa sao conexoes separadas, entao percorre as conexoes mysql configuradas.
 */
class AddPedidoIdToNfcTable extends Migration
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

    /** Consulta direta: o hasColumn do Laravel falha no MySQL antigo do servidor (sem generation_expression). */
    private function temColuna(string $nome): bool
    {
        $c = DB::connection($nome);
        return (bool) $c->selectOne(
            'SELECT 1 FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ?',
            [$c->getDatabaseName(), 'nfc', 'pedido_id']
        );
    }

    public function up()
    {
        foreach ($this->conexoes() as $nome) {
            try {
                $schema = Schema::connection($nome);
                if (!$schema->hasTable('nfc') || $this->temColuna($nome)) {
                    continue;
                }
                $schema->table('nfc', function (Blueprint $t) {
                    $t->unsignedBigInteger('pedido_id')->nullable();
                    $t->index('pedido_id', 'idx_nfc_pedido_id');
                });
            } catch (\Throwable $e) {
                // base inacessivel neste ambiente: segue para as demais
            }
        }
    }

    public function down()
    {
        // intencionalmente vazio: a coluna pode ja guardar vinculos com pedidos
    }
}

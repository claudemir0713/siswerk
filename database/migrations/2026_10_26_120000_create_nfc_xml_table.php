<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Controle de importacao de XML de NF-e (chave unica, hash do XML original, nota gravada).
 * Idempotente: cria apenas onde a base ja tem a tabela nfc e ainda nao tem nfc_xml.
 * As bases de empresa sao conexoes separadas, entao percorre as conexoes mysql configuradas.
 */
class CreateNfcXmlTable extends Migration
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
                $schema = Schema::connection($nome);
                if (!$schema->hasTable('nfc') || $schema->hasTable('nfc_xml')) {
                    continue;
                }
                $schema->create('nfc_xml', function (Blueprint $t) {
                    $t->increments('id');
                    $t->string('chave', 44)->unique();
                    $t->string('hash_sha256', 64);
                    $t->string('arquivo', 120);
                    $t->string('protocolo', 20)->nullable();
                    $t->string('cstat', 5)->nullable();
                    $t->string('numero_nf', 12)->nullable();
                    $t->string('cnpj_emitente', 14)->nullable();
                    $t->integer('fornecedor_id')->nullable();
                    $t->decimal('vl_nf', 15, 2)->default(0);
                    $t->integer('id_nfc')->nullable()->index();
                    $t->string('status', 20)->default('conferencia');
                    $t->integer('usuario_id')->nullable();
                    $t->timestamp('created_at')->nullable();
                    $t->timestamp('updated_at')->nullable();
                });
            } catch (\Throwable $e) {
                // base inacessivel neste ambiente: segue para as demais
            }
        }
    }

    public function down()
    {
        // intencionalmente vazio: nfc_xml guarda o historico dos XML originais importados
    }
}

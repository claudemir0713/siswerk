<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Regras da importação de extrato (OFX/PDF) no Saldo Bancário: o que lançar (conta, centro, pessoa, série) quando o
 * histórico se repete (tarifas etc.). Criada em cada base MySQL (o sistema troca de base pela sessão). Idempotente.
 */
class CreateExtratoRegrasTable extends Migration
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
                if ($schema->hasTable('extrato_regras') || ! $schema->hasTable('fluxo')) {
                    continue;
                }
                $schema->create('extrato_regras', function (Blueprint $table) {
                    $table->bigIncrements('id');
                    $table->string('chave', 120);                 // histórico normalizado (sem números/pontuação)
                    $table->tinyInteger('sinal');                 // 1 = entrada, -1 = saída
                    $table->unsignedInteger('Desp');
                    $table->unsignedInteger('CodCa');
                    $table->unsignedInteger('Fornecedor');
                    $table->unsignedInteger('CodSerie');
                    $table->string('exemplo', 200)->nullable();   // último histórico original, só para consulta
                    $table->unsignedInteger('usos')->default(0);
                    $table->dateTime('ultimo_uso')->nullable();
                    $table->unique(['chave', 'sinal']);
                });
            } catch (\Throwable $e) {
                continue;   // base inacessível não impede as demais
            }
        }
    }

    public function down()
    {
        foreach ($this->conexoes() as $nome) {
            try {
                Schema::connection($nome)->dropIfExists('extrato_regras');
            } catch (\Throwable $e) {
                continue;
            }
        }
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Regimes do IBS/CBS usados nos pagamentos da NF-e ABI (cadastro). Começa com os três da tabela cClassTrib 1.71;
 * o código continua sendo o valor gravado em ca.nfeabi_regime. Pode rodar mais de uma vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nfeabi_regimes')) {
            Schema::create('nfeabi_regimes', function (Blueprint $t) {
                $t->increments('id');
                $t->string('codigo', 12)->unique();
                $t->string('nome', 80);
                $t->char('cst', 3);
                $t->char('cclasstrib', 6);
                // reducao = alíquotas de referência com redução de "percentual"; fixa = "percentual" sobre o recebido, dividido entre os tributos
                $t->string('calculo', 8);
                $t->decimal('percentual', 7, 4);
                $t->boolean('redutores')->default(false);
                $t->boolean('ativo')->default(true);
                $t->timestamps();
            });
        }
        if (! DB::table('nfeabi_regimes')->exists()) {
            $agora = now();
            DB::table('nfeabi_regimes')->insert([
                ['codigo' => 'regular', 'nome' => 'Regime regular (redução de 50%)', 'cst' => '200', 'cclasstrib' => '200046', 'calculo' => 'reducao', 'percentual' => 50, 'redutores' => true, 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora],
                ['codigo' => 'ret', 'nome' => 'RET – 2,08% do recebido', 'cst' => '221', 'cclasstrib' => '221002', 'calculo' => 'fixa', 'percentual' => 2.08, 'redutores' => false, 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora],
                ['codigo' => 'ret_social', 'nome' => 'RET habitação social – 0,53%', 'cst' => '221', 'cclasstrib' => '221003', 'calculo' => 'fixa', 'percentual' => 0.53, 'redutores' => false, 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nfeabi_regimes');
    }
};

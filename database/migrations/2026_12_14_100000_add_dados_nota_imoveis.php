<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dados do imóvel para a nota de venda (NF-e ABI): registro do empreendimento (ca), tipo/uso da unidade (reservas),
 * registros (matrícula/inscrição/CIB, uma unidade pode ter mais de um) e compradores com percentual.
 * Só acrescenta; a mesma migration existe no werk e no siswerk e pode rodar mais de uma vez.
 */
class AddDadosNotaImoveis extends Migration
{
    private const CA = [
        'end_numero' => 20, 'cod_municipio_ibge' => 7, 'cartorio_ri' => 150, 'matricula_mae' => 40,
        'inscricao_imobiliaria' => 60, 'cib' => 20, 'cno' => 20,
    ];

    public function up()
    {
        $faltam = array_filter(array_keys(self::CA), function ($c) { return !Schema::hasColumn('ca', $c); });
        $habite = !Schema::hasColumn('ca', 'habite_se_data');
        if ($faltam || $habite) {
            Schema::table('ca', function (Blueprint $t) use ($faltam, $habite) {
                foreach ($faltam as $c) $t->string($c, self::CA[$c])->nullable();
                if ($habite) $t->date('habite_se_data')->nullable();
            });
        }

        foreach (['tipo_imovel', 'uso_imovel'] as $coluna) {
            if (!Schema::hasColumn('reservas', $coluna)) {
                Schema::table('reservas', function (Blueprint $t) use ($coluna) { $t->string($coluna, 15)->nullable(); });
            }
        }

        if (!Schema::hasTable('reservas_registro')) {
            Schema::create('reservas_registro', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->integer('id_reserva')->index();
                $t->string('descricao', 80)->nullable();
                $t->string('matricula', 40)->nullable();
                $t->string('inscricao_imobiliaria', 60)->nullable();
                $t->string('cib', 20)->nullable();
                $t->decimal('area', 12, 4)->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('reservas_comprador')) {
            Schema::create('reservas_comprador', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->integer('id_reserva')->index();
                $t->integer('cod_cli');
                $t->decimal('percentual', 7, 4);
                $t->timestamps();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('reservas_comprador');
        Schema::dropIfExists('reservas_registro');
        // as colunas de ca e reservas ficam: podem ter dados digitados
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** NF-e ABI (ver NFE-ABI.md): campos de cadastro, configuração fiscal e notas. Só acrescenta; pode rodar mais de uma vez. */
return new class extends Migration
{
    public function up(): void
    {
        $this->colunas('ca', ['indicador_incorporacao' => fn (Blueprint $t) => $t->unsignedTinyInteger('indicador_incorporacao')->nullable()]);
        $this->colunas('reservas', [
            'dt_contrato' => fn (Blueprint $t) => $t->date('dt_contrato')->nullable(),
            'tp_instrumento' => fn (Blueprint $t) => $t->char('tp_instrumento', 2)->nullable(),
            'det_operacao' => fn (Blueprint $t) => $t->char('det_operacao', 2)->nullable(),
            'redutor_ajuste' => fn (Blueprint $t) => $t->decimal('redutor_ajuste', 15, 2)->nullable(),
            'redutor_social' => fn (Blueprint $t) => $t->decimal('redutor_social', 15, 2)->nullable(),
        ]);
        $this->colunas('reservas_registro', ['valor' => fn (Blueprint $t) => $t->decimal('valor', 15, 2)->nullable()]);
        $this->colunas('cli', [
            'numero' => fn (Blueprint $t) => $t->string('numero', 20)->nullable(),
            'complemento' => fn (Blueprint $t) => $t->string('complemento', 60)->nullable(),
            'contribuinte_ibs' => fn (Blueprint $t) => $t->boolean('contribuinte_ibs')->default(false),
        ]);
        $this->colunas('empresa', [
            'numero' => fn (Blueprint $t) => $t->string('numero', 20)->nullable(),
            'complemento' => fn (Blueprint $t) => $t->string('complemento', 60)->nullable(),
            'cod_municipio_ibge' => fn (Blueprint $t) => $t->string('cod_municipio_ibge', 7)->nullable(),
        ]);

        if (! Schema::hasTable('nfeabi_config')) {
            Schema::create('nfeabi_config', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedSmallInteger('serie')->default(1);
                $t->unsignedInteger('proximo_numero')->default(1);
                $t->unsignedTinyInteger('ambiente')->default(2);
                $t->decimal('aliq_ibs_uf', 7, 4)->nullable();
                $t->decimal('aliq_ibs_mun', 7, 4)->nullable();
                $t->decimal('aliq_cbs', 7, 4)->nullable();
                $t->decimal('reducao', 7, 4)->nullable();
                $t->string('resp_cnpj', 14)->nullable();
                $t->string('resp_contato', 60)->nullable();
                $t->string('resp_email', 60)->nullable();
                $t->string('resp_fone', 14)->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('nfeabi_notas')) {
            Schema::create('nfeabi_notas', function (Blueprint $t) {
                $t->increments('id');
                $t->integer('id_reserva')->index();
                $t->unsignedInteger('id_registro');
                $t->unsignedSmallInteger('serie');
                $t->unsignedInteger('numero');
                $t->string('chave', 44);
                $t->unsignedTinyInteger('ambiente');
                $t->string('situacao', 15)->default('RASCUNHO');
                $t->decimal('valor', 15, 2);
                $t->text('parcelas')->nullable();
                $t->mediumText('xml');
                $t->string('protocolo', 20)->nullable();
                $t->unsignedBigInteger('usuario_id')->nullable();
                $t->timestamps();
                $t->unique(['ambiente', 'serie', 'numero']);
            });
        }
    }

    private function colunas(string $tabela, array $colunas): void
    {
        foreach ($colunas as $nome => $criar) {
            if (! Schema::hasColumn($tabela, $nome)) {
                Schema::table($tabela, fn (Blueprint $t) => $criar($t));
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nfeabi_notas');
        Schema::dropIfExists('nfeabi_config');
        // as colunas nos cadastros ficam: podem ter dados digitados
    }
};

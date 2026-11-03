<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddMoedaFluxo extends Migration
{
    public function up()
    {
        Schema::table('fluxo', function (Blueprint $table) {
            $table->integer('moeda_id')->index()->after('valor_em_cub');
            $table->double('valor_cotacao')->after('moeda_id');
            $table->double('valor_convertido')->after('valor_cotacao');
        });
    }
}

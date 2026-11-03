<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddMoedaResarva extends Migration
{
    public function up()
    {
        Schema::table('reservas', function (Blueprint $table) {

            $table->date('data_base')->index()->after('cubs');
            $table->integer('moeda_id')->index()->after('data_base');
            $table->double('valor_cotacao')->after('moeda_id');
            $table->double('valor_convertido')->after('valor_cotacao');
            $table->integer('entrega_moeda_id')->index()->after('valor_convertido');
            $table->date('entrega_data')->after('entrega_moeda_id');
            $table->double('entrega_acrescimo')->after('entrega_data');
            $table->double('m2_total')->after('m2');
        });
    }
}

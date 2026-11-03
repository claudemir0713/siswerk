<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddNfiIdOrigem extends Migration
{
    public function up()
    {
        Schema::table('nfc_itens', function (Blueprint $table) {
            $table->integer('nf_itens_id_origem')->after('id_centro_custo');
            $table->integer('nf_id_origem')->after('id_centro_custo');
        });
    }
}

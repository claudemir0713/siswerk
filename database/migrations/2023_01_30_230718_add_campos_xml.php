<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCamposXml extends Migration
{
    public function up()
    {
        Schema::table('nfc_itens', function (Blueprint $table) {
            $table->string('und_xml',3)->nullable();
            $table->double('qtd_xml')->nullable();
            $table->double('conversor')->nullable();

        });
    }
    public function down()
    {
        // alter table `nfc_itens` add `und_xml` varchar(3) null, add `qtd_xml` double null, add `conversor` double null
        // ALTER TABLE prod_conversao ADD operador varchar(1) DEFAULT '*'

    }

}

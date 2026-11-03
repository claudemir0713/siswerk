<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTipoNotaNfc extends Migration
{
    public function up()
    {
        Schema::table('nfc', function (Blueprint $table) {
            $table->string('tipo_nota',50)->default('Compra');
            $table->string('dev_compensada',1)->nullable();
        });
    }

}

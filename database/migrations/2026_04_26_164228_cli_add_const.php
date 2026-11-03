<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CliAddConst extends Migration
{
    public function up()
    {
        Schema::table('cli', function (Blueprint $table) {
            $table->date('constituicao')->nullable();
            $table->string('jusesc',100)->nullable();
            $table->string('atividade',100)->nullable();
        });
    }
}

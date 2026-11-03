<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMoedaPtaxTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('moeda_ptax', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('moeda_id')->index();
            $table->date('data')->nullable();
            $table->integer('ano')->nullable();
            $table->integer('mes')->nullable();
            $table->double('valor')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('moeda_ptax');
    }
}

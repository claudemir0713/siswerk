<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Regime do IBS/CBS do empreendimento nos pagamentos da NF-e ABI: regular, RET (2,08%) ou RET social (0,53%). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ca', 'nfeabi_regime')) {
            Schema::table('ca', fn (Blueprint $t) => $t->string('nfeabi_regime', 12)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ca', 'nfeabi_regime')) {
            Schema::table('ca', fn (Blueprint $t) => $t->dropColumn('nfeabi_regime'));
        }
    }
};

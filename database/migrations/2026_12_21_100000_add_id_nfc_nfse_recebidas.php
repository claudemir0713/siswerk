<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** NFS-e recebida passa a guardar a nota de compra gerada a partir dela. Idempotente. */
class AddIdNfcNfseRecebidas extends Migration
{
    public static function criar($s): void
    {
        if ($s->hasTable('nfse_recebidas') && !$s->hasColumn('nfse_recebidas', 'id_nfc')) {
            $s->table('nfse_recebidas', function (Blueprint $t) {
                $t->unsignedInteger('id_nfc')->nullable()->index();
            });
        }
    }

    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                self::criar(Schema::connection($nome));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
    }
}

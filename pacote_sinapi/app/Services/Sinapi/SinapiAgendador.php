<?php

namespace App\Services\Sinapi;

use App\Jobs\Sinapi\SinapiVerificarPublicacaoJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Escolhe as bases (empresas) que recebem a automacao e dispara a verificacao diaria de cada uma na fila "sinapi". */
class SinapiAgendador
{
    public static function bases(): array
    {
        $cfg = (array) config('sinapi.agenda.bases');
        if ($cfg) {
            $cand = $cfg;
        } else {
            $cand = [];
            try {
                $cand = DB::connection(config('database.default'))->table('bases')->pluck('base')->all();
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $ok = [];
        foreach (array_unique($cand) as $b) {
            try {
                if (Schema::connection($b)->hasTable('sinapi_publicacoes') && Schema::connection($b)->hasTable('orc_sinapi_importacoes')) {
                    $ok[] = $b;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
        return $ok;
    }

    public static function disparar(): int
    {
        if (!config('sinapi.agenda.ativo')) {
            return 0;
        }
        $n = 0;
        foreach (self::bases() as $b) {
            dispatch(new SinapiVerificarPublicacaoJob($b));
            $n++;
        }
        return $n;
    }
}

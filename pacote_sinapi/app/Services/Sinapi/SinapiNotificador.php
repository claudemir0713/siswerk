<?php

namespace App\Services\Sinapi;

use Illuminate\Support\Facades\Mail;

/**
 * Aviso por e-mail (usa a configuracao de e-mail do projeto) para os destinatarios de sinapi_config.notificar ou SINAPI_NOTIFICAR.
 * Nunca interrompe o processo: falha de e-mail apenas vai para o log.
 */
class SinapiNotificador extends SinapiBase
{
    public function avisar(string $assunto, string $texto): void
    {
        try {
            $dest = array_values(array_filter(array_map('trim', explode(',', (string) $this->cfg('notificar', implode(',', (array) config('sinapi.notificar')))))));
            if (!$dest) {
                return;
            }
            Mail::raw($texto . "\n\nEmpresa/base: " . $this->base . "\nSisWerk - Automação SINAPI", function ($m) use ($dest, $assunto) {
                $m->to($dest)->subject($assunto);
            });
        } catch (\Throwable $e) {
            try {
                $this->log(null, 'WARN', 'Não foi possível enviar o e-mail de aviso: ' . $e->getMessage());
            } catch (\Throwable $e2) {
            }
        }
    }
}

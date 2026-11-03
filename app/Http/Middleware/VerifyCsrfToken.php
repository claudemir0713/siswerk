<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array
     */
    protected $except = [
        // webhook dos bancos (cobranca bancaria): sem sessao/CSRF; a autenticidade vem do token na URL (hash) e da consulta ao banco
        'webhooks/cobranca/*',
    ];

    /**
     * O Laravel 13 aceita POST sem token quando o navegador manda
     * Sec-Fetch-Site: same-origin. Desligado para o CSRF continuar so por
     * token, como no Laravel 8: sem token valido, 419.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return bool
     */
    protected function hasValidOrigin($request)
    {
        return false;
    }
}

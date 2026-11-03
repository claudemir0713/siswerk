<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/*
|--------------------------------------------------------------------------
| Check If Application Is Under Maintenance
|--------------------------------------------------------------------------
|
| If the application is maintenance / demo mode via the "down" command we
| will require this file so that any prerendered template can be shown
| instead of starting the framework, which could cause an exception.
|
*/

if (file_exists(__DIR__.'/../storage/framework/maintenance.php')) {
    require __DIR__.'/../storage/framework/maintenance.php';
}

/*
|--------------------------------------------------------------------------
| Register The Auto Loader
|--------------------------------------------------------------------------
|
| Composer provides a convenient, automatically generated class loader for
| this application. We just need to utilize it! We'll simply require it
| into the script here so we don't need to manually load our classes.
|
*/

require __DIR__.'/../vendor/autoload.php';

/*
|--------------------------------------------------------------------------
| Run The Application
|--------------------------------------------------------------------------
|
| Once we have the application, we can handle the incoming request using
| the application's HTTP kernel. Then, we will send the response back
| to this client's browser, allowing them to enjoy our application.
|
*/

$app = require_once __DIR__.'/../bootstrap/app.php';

$kernel = $app->make(Kernel::class);

$response = $kernel->handle(
    $request = Request::capture()
);

// Os PDFs do mpdf (Output com 'I') mandam cabecalho e corpo direto, antes da
// resposta do Laravel. Ate o Symfony 7, Response::send() via que os cabecalhos
// ja tinham saido e mandava so o corpo. No Symfony 8 (Laravel 13) ele chama
// header() de novo: o PHP avisa, o Laravel transforma o aviso em erro, e cada
// PDF deixaria um ERROR no log e pularia o terminate. Aqui fica o comportamento
// do Symfony 7.
if (headers_sent()) {
    $response->sendContent();
    $response::closeOutputBuffers(0, true);
    flush();
} else {
    $response->send();
}

$kernel->terminate($request, $response);

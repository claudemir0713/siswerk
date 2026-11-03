<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});

// Webhook do bot de compras. Quem autentica e o segredo no cabecalho, conferido
// no controller; o endereco e registrado com `php artisan bot-compras:webhook`.
Route::post('telegram/compras', [\App\Http\Controllers\bot_compras\TelegramController::class, 'webhook'])->name('botCompras.webhook');

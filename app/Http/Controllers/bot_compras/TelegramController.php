<?php

namespace App\Http\Controllers\bot_compras;

use App\Http\Controllers\Controller;
use App\Services\BotCompras\Conversa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Webhook do Telegram (rota em routes/api.php, sem sessao nem CSRF). So aceita
 * chamada com o segredo registrado no setWebhook. Responde 200 mesmo quando o
 * processamento falha: com erro o Telegram reenviaria o mesmo update sem parar.
 */
class TelegramController extends Controller
{
    public function webhook(Request $request, Conversa $conversa)
    {
        $segredo = (string) config('bot_compras.telegram.segredo');
        if ($segredo === '' || !hash_equals($segredo, (string) $request->header('X-Telegram-Bot-Api-Secret-Token'))) {
            return response()->json(['ok' => false], 403);
        }
        try {
            $conversa->processar($request->json()->all());
        } catch (\Throwable $e) {
            Log::error('Bot de compras: erro ao tratar update', ['erro' => $e->getMessage(), 'local' => $e->getFile() . ':' . $e->getLine()]);
        }
        return response()->json(['ok' => true]);
    }
}

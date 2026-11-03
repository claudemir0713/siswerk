<?php

namespace App\Http\Controllers\cobranca;

use App\Http\Controllers\Controller;
use App\Services\Cobranca\WebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint publico do webhook de pagamentos: POST /webhooks/cobranca/{provedor}/{token}. Sem sessao e sem CSRF; a empresa e a
 * autenticidade vem do token (so o hash fica guardado). Toda a regra esta em WebhookService; a notificacao so manda CONSULTAR.
 */
class CobrancaWebhookController extends Controller
{
    public function __invoke(Request $request, string $provedor, string $token, WebhookService $svc): JsonResponse
    {
        $corpo = $request->json()->all();
        $r = $svc->receber($provedor, $token, is_array($corpo) ? $corpo : []);

        return response()->json($r['corpo'], $r['http']);
    }
}

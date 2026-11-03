<?php

namespace App\Services\Cobranca;

use App\Models\Cobranca\EventoCobranca;

/**
 * Auditoria da cobranca: grava cada chamada ao banco e cada acao relevante em cobranca_eventos, SEMPRE sanitizada
 * (segredos, tokens, certificados e assinaturas viram "***"; textos longos, como PDF em base64, sao cortados).
 */
class EventoService
{
    private const SEGREDO = '/secret|senha|passw|token|authorization|autentica|assertion|private|pem|certificad|chave_|credencia|webhook_url|x-itau-apikey/i';

    public function sanear(mixed $v, string $chave = ''): mixed
    {
        if ($chave !== '' && preg_match(self::SEGREDO, $chave) && ! is_array($v)) {
            return '***';
        }
        if (is_array($v)) {
            $r = [];
            foreach ($v as $k => $x) {
                $r[$k] = $this->sanear($x, (string) $k);
            }

            return $r;
        }
        if (is_string($v) && strlen($v) > 1500) {
            return substr($v, 0, 200).'...[cortado, '.strlen($v).' bytes]';
        }

        return $v;
    }

    public function json(mixed $v): ?string
    {
        if ($v === null || $v === [] || $v === '') {
            return null;
        }

        return json_encode($this->sanear($v), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    /** @param array $e operacao (obrigatorio), resultado, mensagem, provedor, config_id, titulo_id, origem, metodo, endpoint, http_status, requisicao, resposta */
    public function registrar(array $e): EventoCobranca
    {
        $u = function_exists('auth') ? auth()->user() : null;

        return EventoCobranca::create([
            'config_id' => $e['config_id'] ?? null,
            'titulo_id' => $e['titulo_id'] ?? null,
            'provedor' => $e['provedor'] ?? null,
            'operacao' => substr((string) $e['operacao'], 0, 24),
            'origem' => $e['origem'] ?? 'usuario',
            'metodo' => $e['metodo'] ?? null,
            'endpoint' => isset($e['endpoint']) ? substr(preg_replace('/[?#].*$/', '', (string) $e['endpoint']), 0, 200) : null,
            'http_status' => $e['http_status'] ?? null,
            'resultado' => $e['resultado'] ?? 'sucesso',
            'mensagem' => isset($e['mensagem']) ? mb_substr((string) $e['mensagem'], 0, 255) : null,
            'identificador' => $e['identificador'] ?? null,
            'requisicao' => $this->json($e['requisicao'] ?? null),
            'resposta' => $this->json($e['resposta'] ?? null),
            'user_id' => $u?->id,
            'user_nome' => $u ? mb_substr((string) ($u->name ?? ''), 0, 100) : null,
            'created_at' => now(),
        ]);
    }
}

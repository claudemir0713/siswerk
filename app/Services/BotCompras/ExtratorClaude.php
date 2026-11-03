<?php

namespace App\Services\BotCompras;

use Anthropic\Client;

/**
 * Leitura dos pedidos pela API da Anthropic (Claude), com a resposta presa ao
 * schema JSON (structured outputs).
 */
class ExtratorClaude extends ExtratorBase
{
    public function configurado(): bool
    {
        return (string) config('bot_compras.claude.chave') !== '';
    }

    public function descricao(): string
    {
        return 'Claude (' . $this->modelo() . ')';
    }

    protected function modelo(): string
    {
        return (string) (config('bot_compras.modelo') ?: config('bot_compras.claude.modelo'));
    }

    protected function cliente(): Client
    {
        return new Client(
            apiKey: (string) config('bot_compras.claude.chave'),
            // Explicito para nao herdar um ANTHROPIC_BASE_URL que exista no ambiente.
            baseUrl: 'https://api.anthropic.com',
            requestOptions: ['timeout' => 60.0, 'maxRetries' => 1],
        );
    }

    protected function gerarJson(string $sistema, string $mensagem, array $schema): string
    {
        $cliente = $this->cliente();

        $formato = ['format' => ['type' => 'json_schema', 'schema' => $schema]];
        if (config('bot_compras.esforco')) $formato['effort'] = (string) config('bot_compras.esforco');
        $parametros = [
            'model' => $this->modelo(),
            'maxTokens' => 16000,
            'system' => [['type' => 'text', 'text' => $sistema, 'cacheControl' => ['type' => 'ephemeral']]],
            'messages' => [['role' => 'user', 'content' => $mensagem]],
            'outputConfig' => $formato,
        ];

        // Nesses modelos os filtros de seguranca podem recusar por engano; com
        // fallbacks "default" a propria API refaz o pedido em outro modelo.
        if (preg_match('/^claude-(opus-5|fable-5|sonnet-5-5)/', $this->modelo())) {
            $resposta = $cliente->beta->messages->create(...$parametros, betas: ['server-side-fallback-2026-07-01'], fallbacks: 'default');
        } else {
            $resposta = $cliente->messages->create(...$parametros);
        }

        $this->uso = ['entrada' => (int) $resposta->usage->inputTokens, 'saida' => (int) $resposta->usage->outputTokens];
        if ($resposta->stopReason === 'refusal') throw new \RuntimeException('O Claude recusou a mensagem.');
        if ($resposta->stopReason === 'max_tokens') throw new \RuntimeException('A resposta do Claude foi cortada (max_tokens).');
        foreach ($resposta->content as $bloco) {
            if ($bloco->type === 'text') return $bloco->text;
        }
        throw new \RuntimeException('O Claude nao devolveu texto.');
    }
}

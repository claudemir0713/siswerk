<?php

namespace App\Services\BotCompras;

use Illuminate\Support\Facades\Http;

/**
 * Leitura dos pedidos pela API do Gemini (Google), com a resposta presa ao
 * schema JSON. A chave vem do Google AI Studio; o consumo e cobrado na conta de
 * faturamento do projeto da chave, onde entra o credito do Google Cloud.
 */
class ExtratorGemini extends ExtratorBase
{
    public function configurado(): bool
    {
        return (string) config('bot_compras.gemini.chave') !== '';
    }

    public function descricao(): string
    {
        return 'Gemini (' . $this->modelo() . ')';
    }

    protected function modelo(): string
    {
        return (string) (config('bot_compras.modelo') ?: config('bot_compras.gemini.modelo'));
    }

    protected function gerarJson(string $sistema, string $mensagem, array $schema): string
    {
        $resposta = Http::timeout(60)
            ->withHeaders(['x-goog-api-key' => (string) config('bot_compras.gemini.chave')])
            ->asJson()
            ->post('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($this->modelo()) . ':generateContent', [
                'systemInstruction' => ['parts' => [['text' => $sistema]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $mensagem]]]],
                'generationConfig' => ['responseMimeType' => 'application/json', 'responseJsonSchema' => $schema],
            ]);

        if (!$resposta->successful()) {
            throw new \RuntimeException('O Gemini respondeu ' . $resposta->status() . ': ' . mb_substr((string) $resposta->json('error.message', $resposta->body()), 0, 300));
        }
        $this->uso = ['entrada' => (int) $resposta->json('usageMetadata.promptTokenCount', 0), 'saida' => (int) $resposta->json('usageMetadata.candidatesTokenCount', 0)];

        $texto = '';
        foreach ((array) $resposta->json('candidates.0.content.parts', []) as $parte) {
            if (empty($parte['thought'])) $texto .= $parte['text'] ?? '';
        }
        if ($texto === '') {
            throw new \RuntimeException('O Gemini nao devolveu texto (' . ($resposta->json('candidates.0.finishReason') ?? $resposta->json('promptFeedback.blockReason') ?? 'sem motivo') . ').');
        }
        return $texto;
    }
}

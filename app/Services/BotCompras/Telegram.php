<?php

namespace App\Services\BotCompras;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Chamadas a API de bots do Telegram. Erro de rede ou recusa do Telegram nunca
 * derruba quem chamou: vai para o log e o metodo devolve null.
 */
class Telegram
{
    public function configurado(): bool
    {
        return (string) config('bot_compras.telegram.token') !== '';
    }

    /** Timeout curto: os avisos saem de dentro das telas de compra, que esperam a resposta. */
    public function chamar(string $metodo, array $parametros = [], int $timeout = 5): ?array
    {
        if (!$this->configurado()) return null;
        $token = (string) config('bot_compras.telegram.token');
        try {
            $resposta = Http::timeout($timeout)->asJson()->post('https://api.telegram.org/bot' . $token . '/' . $metodo, $parametros);
            $json = $resposta->json();
            if (!$resposta->successful() || empty($json['ok'])) {
                Log::warning('Telegram recusou ' . $metodo, ['status' => $resposta->status(), 'descricao' => $json['description'] ?? null]);
                return null;
            }
            return $json;
        } catch (\Throwable $e) {
            // A mensagem de erro do cURL traz a URL, e a URL traz o token.
            Log::warning('Falha ao chamar o Telegram (' . $metodo . '): ' . str_replace($token, '***', $e->getMessage()));
            return null;
        }
    }

    /** Envia texto em HTML (escapar com e() o que vem de usuario). Devolve a mensagem enviada. */
    public function enviar($chatId, string $texto, ?array $teclado = null): ?array
    {
        $parametros = ['chat_id' => $chatId, 'text' => $texto, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
        if ($teclado !== null) $parametros['reply_markup'] = $teclado;
        return $this->chamar('sendMessage', $parametros)['result'] ?? null;
    }

    /** Troca o texto de uma mensagem ja enviada; sem teclado, os botoes somem. */
    public function editar($chatId, int $mensagemId, string $texto, ?array $teclado = null): void
    {
        $parametros = ['chat_id' => $chatId, 'message_id' => $mensagemId, 'text' => $texto, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
        if ($teclado !== null) $parametros['reply_markup'] = $teclado;
        $this->chamar('editMessageText', $parametros);
    }

    public function tirarBotoes($chatId, int $mensagemId): void
    {
        $this->chamar('editMessageReplyMarkup', ['chat_id' => $chatId, 'message_id' => $mensagemId, 'reply_markup' => ['inline_keyboard' => []]]);
    }

    /** Todo toque em botao precisa de resposta, senao o Telegram fica mostrando "carregando". */
    public function responderBotao(string $callbackId, ?string $aviso = null): void
    {
        $parametros = ['callback_query_id' => $callbackId];
        if ($aviso !== null) $parametros['text'] = $aviso;
        $this->chamar('answerCallbackQuery', $parametros, 5);
    }

    public function digitando($chatId): void
    {
        $this->chamar('sendChatAction', ['chat_id' => $chatId, 'action' => 'typing'], 3);
    }

    public static function botoes(array $linhas): array
    {
        return ['inline_keyboard' => $linhas];
    }

    public static function botao(string $texto, string $dados): array
    {
        return ['text' => $texto, 'callback_data' => $dados];
    }

    public static function link(string $texto, string $url): array
    {
        return ['text' => $texto, 'url' => $url];
    }
}

<?php

/*
 * Bot de compras no Telegram (ver App\Services\BotCompras\Conversa).
 *
 * Sem TELEGRAM_BOT_TOKEN o bot fica desligado. Sem a chave da IA ele ainda
 * vincula as pessoas e responde /minhas, mas avisa que nao le pedidos.
 */
return [
    'telegram' => [
        'token' => env('TELEGRAM_BOT_TOKEN'),
        // O Telegram manda este valor no cabecalho X-Telegram-Bot-Api-Secret-Token
        // de toda chamada do webhook. E registrado pelo bot-compras:webhook.
        'segredo' => env('TELEGRAM_WEBHOOK_SECRET'),
    ],

    // Qual IA le os pedidos: 'claude' (API da Anthropic) ou 'gemini' (API do
    // Google, que aceita o credito do Google Cloud). BOT_COMPRAS_MODELO troca o
    // modelo; vazio usa o padrao de cada uma.
    'ia' => env('BOT_COMPRAS_IA', 'claude'),
    'modelo' => env('BOT_COMPRAS_MODELO'),
    // Opcional, so Claude: low, medium ou high. Menor = mais rapido e barato.
    'esforco' => env('BOT_COMPRAS_ESFORCO'),

    'claude' => [
        'chave' => env('ANTHROPIC_API_KEY'),
        'modelo' => 'claude-opus-5-5',
    ],

    'gemini' => [
        'chave' => env('GEMINI_API_KEY'),
        'modelo' => 'gemini-3.8-flash',
    ],

    // Pedido em andamento parado ha mais tempo que isso e descartado.
    'validade_rascunho_horas' => 12,
];

<?php

namespace App\Console\Commands;

use App\Services\BotCompras\Telegram;
use Illuminate\Console\Command;

/**
 * Liga o bot de compras: diz ao Telegram para onde mandar as mensagens
 * (setWebhook, com o segredo que o webhook confere) e registra o menu de
 * comandos. Rodar uma vez depois de configurar o token, e de novo se o
 * dominio ou o segredo mudarem.
 */
class BotComprasWebhook extends Command
{
    protected $signature = 'bot-compras:webhook
                            {--url= : endereco publico do webhook (padrao: a rota botCompras.webhook no APP_URL)}
                            {--remover : desliga o webhook}';

    protected $description = 'Registra no Telegram o webhook e os comandos do bot de compras';

    public function handle(Telegram $telegram)
    {
        if (!$telegram->configurado()) {
            $this->error('Defina TELEGRAM_BOT_TOKEN (o token que o @BotFather entrega).');
            return 1;
        }
        if ($this->option('remover')) {
            $telegram->chamar('deleteWebhook');
            $this->info('Webhook removido: o bot para de receber mensagens.');
            return 0;
        }

        $segredo = (string) config('bot_compras.telegram.segredo');
        if (strlen($segredo) < 16 || preg_match('/[^A-Za-z0-9_-]/', $segredo)) {
            $this->error('Defina TELEGRAM_WEBHOOK_SECRET com pelo menos 16 caracteres (letras, numeros, _ ou -).');
            return 1;
        }
        $url = $this->option('url') ?: route('botCompras.webhook');
        if (strpos($url, 'https://') !== 0) {
            $this->error('O Telegram so aceita webhook em https. Endereco: ' . $url . ' (use --url ou ajuste o APP_URL).');
            return 1;
        }

        $ok = $telegram->chamar('setWebhook', [
            'url' => $url,
            'secret_token' => $segredo,
            'allowed_updates' => ['message', 'callback_query'],
            'max_connections' => 5,
        ]);
        if (!$ok) {
            $this->error('O Telegram recusou o webhook (detalhes no log).');
            return 1;
        }
        $telegram->chamar('setMyCommands', ['commands' => [
            ['command' => 'minhas', 'description' => 'Suas últimas solicitações de compra'],
            ['command' => 'cancelar', 'description' => 'Desiste do pedido em andamento'],
            ['command' => 'ajuda', 'description' => 'Como fazer um pedido'],
        ]]);

        $bot = $telegram->chamar('getMe')['result'] ?? [];
        $info = $telegram->chamar('getWebhookInfo')['result'] ?? [];
        $this->info('Bot: @' . ($bot['username'] ?? '?') . '  ->  https://t.me/' . ($bot['username'] ?? ''));
        $this->info('Webhook: ' . ($info['url'] ?? '?') . ' (pendentes: ' . ($info['pending_update_count'] ?? 0) . ')');
        if (!empty($info['last_error_message'])) $this->warn('Ultimo erro do Telegram: ' . $info['last_error_message']);
        return 0;
    }
}

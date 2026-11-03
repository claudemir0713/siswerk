<?php

namespace App\Services\BotCompras;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * A conversa do bot de compras com uma pessoa, no chat privado do Telegram.
 *
 * A IA (Extrator) so transforma texto em dados. O resto e codigo: obra e data
 * sao perguntadas com botoes, o resumo e montado a partir dos dados (o que a
 * pessoa confirma e exatamente o que sera gravado) e a solicitacao e gravada na
 * base da obra, como se tivesse sido feita pelo sistema.
 *
 * So usa quem tem o celular cadastrado na tela Bot de Compras. O Telegram nao
 * mostra o numero de quem escreve: na primeira conversa o bot pede o contato
 * (botao "Compartilhar meu numero") e liga o Telegram ao usuario do sistema.
 *
 * bot_compras_conversas.estado diz o que o bot esta esperando: conversa (texto),
 * obra, data, data_digitada ou confirmacao; null = nada em andamento.
 */
class Conversa
{
    const AJUDA = "Me mande o que precisa, do jeito que mandaria no WhatsApp. Por exemplo:\n"
        . "<i>20 sacos de cimento CP-II e 10 barras de ferro 3/8 pro Tarumã, para segunda</i>\n\n"
        . "Eu confirmo com você antes de mandar para a compra.\n"
        . "/minhas — suas últimas solicitações\n"
        . "/cancelar — desiste do pedido em andamento";

    private $telegram;
    private $extrator;
    private $catalogo;
    private $solicitacoes;
    private $avisos;

    public function __construct(Telegram $telegram, Extrator $extrator, Catalogo $catalogo, Solicitacoes $solicitacoes, Avisos $avisos)
    {
        $this->telegram = $telegram;
        $this->extrator = $extrator;
        $this->catalogo = $catalogo;
        $this->solicitacoes = $solicitacoes;
        $this->avisos = $avisos;
    }

    /** Trata um update do webhook. Grupos sao ignorados: o bot so conversa no privado. */
    public function processar(array $update): void
    {
        $updateId = (int) ($update['update_id'] ?? 0);

        if (isset($update['callback_query'])) {
            $botao = $update['callback_query'];
            $chatId = $botao['message']['chat']['id'] ?? null;
            if ($chatId === null || ($botao['message']['chat']['type'] ?? '') !== 'private') return;
            if (!$this->novoUpdate($chatId, $updateId)) return;
            $this->botao($chatId, $botao);
            return;
        }

        $mensagem = $update['message'] ?? null;
        if (!$mensagem || ($mensagem['chat']['type'] ?? '') !== 'private') return;
        $chatId = $mensagem['chat']['id'];
        if (!$this->novoUpdate($chatId, $updateId)) return;

        if (isset($mensagem['contact'])) {
            $this->vincular($chatId, (int) $mensagem['from']['id'], $mensagem['contact']);
            return;
        }
        $usuario = $this->usuario((int) $mensagem['from']['id']);
        if (!$usuario) {
            $this->pedirNumero($chatId);
            return;
        }
        $texto = trim((string) ($mensagem['text'] ?? ''));
        if ($texto === '') {
            $this->telegram->enviar($chatId, 'Por enquanto eu só entendo mensagem escrita. Escreva o que você precisa, por favor.');
            return;
        }
        if ($texto[0] === '/') {
            $this->comando($chatId, $usuario, $texto);
            return;
        }
        $this->texto($chatId, $usuario, $texto);
    }

    private function texto($chatId, $usuario, string $texto): void
    {
        [$estado, $rascunho] = $this->carregar($chatId);

        if ($estado === 'data_digitada' && ($data = $this->lerData($texto))) {
            $rascunho['data_necessidade'] = $data;
            $this->avancar($chatId, $usuario, $rascunho);
            return;
        }
        if (!$this->extrator->configurado()) {
            $this->telegram->enviar($chatId, 'O bot de compras ainda está sendo configurado e por enquanto não lê pedidos. Faça a solicitação pelo sistema, por favor. Para ver as suas, use /minhas.');
            return;
        }

        $obras = $this->catalogo->obras((int) $usuario->id);
        $this->telegram->digitando($chatId);
        try {
            $lido = $this->extrator->extrair($texto, [
                'hoje' => now()->toDateString(),
                'obras' => array_column($obras, 'nome'),
                'unidades' => $this->catalogo->unidades(),
            ], $rascunho ? Rascunho::paraExtrator($rascunho) : null);
        } catch (\Throwable $e) {
            Log::warning('Bot de compras: a IA falhou', ['erro' => $e->getMessage()]);
            $this->telegram->enviar($chatId, 'Não consegui ler sua mensagem agora. Tente de novo daqui a pouco.');
            return;
        }

        switch ($lido['intencao']) {
            case 'status':
                $this->minhas($chatId, $usuario);
                return;
            case 'cancelar':
                $this->cancelar($chatId, $rascunho !== null);
                return;
            case 'confirmar':
                if ($rascunho && $estado === 'confirmacao') {
                    $this->gravar($chatId, $usuario, (string) ($rascunho['token'] ?? ''), null);
                } elseif ($rascunho) {
                    $this->avancar($chatId, $usuario, $rascunho);
                } else {
                    $this->telegram->enviar($chatId, self::AJUDA);
                }
                return;
            case 'outro':
                if ($rascunho) {
                    $this->telegram->enviar($chatId, 'Não entendi. Continue o pedido, ou use /cancelar para desistir.');
                    $this->avancar($chatId, $usuario, $rascunho);
                } else {
                    $this->telegram->enviar($chatId, 'Olá, ' . e($this->primeiroNome($usuario)) . "!\n\n" . self::AJUDA);
                }
                return;
        }

        $this->avancar($chatId, $usuario, Rascunho::juntar($rascunho, $lido, $obras, $texto), $lido['pergunta']);
    }

    /** Pergunta o que falta ou mostra o resumo. Cada passo troca o token: botao antigo deixa de valer. */
    private function avancar($chatId, $usuario, array $rascunho, ?string $pergunta = null): void
    {
        $rascunho['token'] = Str::random(8);

        if (empty($rascunho['itens'])) {
            $this->salvar($chatId, 'conversa', $rascunho);
            $this->telegram->enviar($chatId, 'Quais materiais você precisa? Escreva o material e a quantidade, por exemplo: <i>20 sacos de cimento CP-II</i>.');
            return;
        }
        if ($pergunta !== null) {
            $this->salvar($chatId, 'conversa', $rascunho);
            $this->telegram->enviar($chatId, e($pergunta));
            return;
        }
        foreach ($rascunho['itens'] as $item) {
            if ($item['quantidade'] === null) {
                $this->salvar($chatId, 'conversa', $rascunho);
                $this->telegram->enviar($chatId, 'Qual a quantidade de <b>' . e($item['descricao']) . '</b>?');
                return;
            }
        }
        if (empty($rascunho['obra'])) {
            $this->perguntarObra($chatId, $usuario, $rascunho);
            return;
        }
        if (empty($rascunho['data_necessidade']) || $rascunho['data_necessidade'] < now()->toDateString()) {
            $passou = !empty($rascunho['data_necessidade']);
            $rascunho['data_necessidade'] = null;
            $this->perguntarData($chatId, $rascunho, $passou);
            return;
        }

        $this->salvar($chatId, 'confirmacao', $rascunho);
        $this->telegram->enviar($chatId, $this->resumo($rascunho, 'Confere o pedido?'), Telegram::botoes([[
            Telegram::botao('✅ Enviar', 'ok:' . $rascunho['token']),
            Telegram::botao('✏️ Corrigir', 'ed:' . $rascunho['token']),
            Telegram::botao('❌ Cancelar', 'x:' . $rascunho['token']),
        ]]));
    }

    private function perguntarObra($chatId, $usuario, array $rascunho): void
    {
        $obras = $this->catalogo->obras((int) $usuario->id);
        $candidatas = $rascunho['obra_candidatas'] ?? [];
        $opcoes = $candidatas ? array_values(array_filter($obras, function ($obra) use ($candidatas) { return in_array($obra['nome'], $candidatas, true); })) : $obras;
        if (!$opcoes) {
            $this->salvar($chatId, null, null);
            $this->telegram->enviar($chatId, 'Não encontrei obras liberadas para você. Fale com quem cuida das compras.');
            return;
        }
        $this->salvar($chatId, 'obra', $rascunho);
        $botoes = array_map(function ($obra) use ($rascunho) {
            return Telegram::botao($obra['nome'], 'o:' . $rascunho['token'] . ':' . $obra['base'] . ':' . $obra['cod']);
        }, $opcoes);
        $this->telegram->enviar($chatId, $candidatas ? 'Qual destas obras?' : 'Pra qual obra?', Telegram::botoes(array_chunk($botoes, 2)));
    }

    private function perguntarData($chatId, array $rascunho, bool $passou = false): void
    {
        $this->salvar($chatId, 'data', $rascunho);
        $hoje = now()->startOfDay();
        $opcoes = [['Hoje', $hoje->copy()], ['Amanhã', $hoje->copy()->addDay()]];
        for ($dia = $hoje->copy()->addDays(2); count($opcoes) < 6; $dia->addDay()) {
            if (!$dia->isWeekend()) $opcoes[] = [null, $dia->copy()];
        }
        $botoes = [];
        foreach ($opcoes as [$rotulo, $dia]) {
            $texto = $rotulo ? $rotulo . ' ' . $dia->format('d/m') : ucfirst(Formato::data($dia->toDateString()));
            $botoes[] = Telegram::botao($texto, 'd:' . $rascunho['token'] . ':' . $dia->toDateString());
        }
        $linhas = array_chunk($botoes, 2);
        $linhas[] = [Telegram::botao('Outra data', 'd:' . $rascunho['token'] . ':outra')];
        $this->telegram->enviar($chatId, ($passou ? 'Essa data já passou. ' : '') . 'Pra quando precisa?', Telegram::botoes($linhas));
    }

    private function botao($chatId, array $botao): void
    {
        $mensagemId = (int) ($botao['message']['message_id'] ?? 0);
        $usuario = $this->usuario((int) ($botao['from']['id'] ?? 0));
        if (!$usuario) {
            $this->telegram->responderBotao($botao['id']);
            $this->pedirNumero($chatId);
            return;
        }
        [$acao, $token, $valor] = explode(':', (string) ($botao['data'] ?? ''), 3) + [null, null, null];
        [, $rascunho] = $this->carregar($chatId);
        if (!$rascunho || ($rascunho['token'] ?? null) !== $token) {
            $this->telegram->responderBotao($botao['id'], 'Esse botão é de um pedido que já mudou.');
            $this->telegram->tirarBotoes($chatId, $mensagemId);
            return;
        }

        switch ($acao) {
            case 'o':
                [$base, $cod] = explode(':', (string) $valor) + [null, null];
                $obra = null;
                foreach ($this->catalogo->obras((int) $usuario->id) as $candidata) {
                    if ($candidata['base'] === $base && (string) $candidata['cod'] === (string) $cod) $obra = $candidata;
                }
                if (!$obra) {
                    $this->telegram->responderBotao($botao['id'], 'Obra não encontrada.');
                    return;
                }
                $this->telegram->responderBotao($botao['id']);
                $this->telegram->editar($chatId, $mensagemId, 'Obra: <b>' . e($obra['nome']) . '</b>');
                $rascunho['obra'] = $obra;
                $rascunho['obra_candidatas'] = [];
                $this->avancar($chatId, $usuario, $rascunho);
                return;

            case 'd':
                $this->telegram->responderBotao($botao['id']);
                if ($valor === 'outra') {
                    $this->salvar($chatId, 'data_digitada', $rascunho);
                    $this->telegram->editar($chatId, $mensagemId, 'Pra quando precisa?');
                    $this->telegram->enviar($chatId, 'Escreva a data, por exemplo: <i>15/10</i>');
                    return;
                }
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $valor)) return;
                $this->telegram->editar($chatId, $mensagemId, 'Para: <b>' . Formato::data($valor) . '</b>');
                $rascunho['data_necessidade'] = $valor;
                $this->avancar($chatId, $usuario, $rascunho);
                return;

            case 'ok':
                $this->gravar($chatId, $usuario, (string) $token, $mensagemId, $botao['id']);
                return;

            case 'ed':
                $this->telegram->responderBotao($botao['id']);
                $this->salvar($chatId, 'conversa', $rascunho);
                $this->telegram->editar($chatId, $mensagemId, $this->resumo($rascunho, 'Corrigindo o pedido'));
                $this->telegram->enviar($chatId, 'O que você quer mudar? Pode escrever, por exemplo: <i>são 60 sacos</i>, <i>tira o arame</i> ou <i>troca a obra pro Canela</i>.');
                return;

            case 'x':
                $this->telegram->responderBotao($botao['id'], 'Pedido cancelado.');
                $this->salvar($chatId, null, null);
                $this->telegram->editar($chatId, $mensagemId, $this->resumo($rascunho, 'Pedido cancelado') . "\n\n❌ Não foi enviado.");
                return;
        }
        $this->telegram->responderBotao($botao['id']);
    }

    /** Grava a solicitacao com a conversa travada: dois toques em "Enviar" nao geram duas. */
    private function gravar($chatId, $usuario, string $token, ?int $mensagemId, ?string $botaoId = null): void
    {
        $acesso = DB::connection(config('database.default'));
        try {
            $resultado = $acesso->transaction(function () use ($acesso, $chatId, $usuario, $token) {
                $linha = $acesso->table('bot_compras_conversas')->where('chat_id', $chatId)->lockForUpdate()->first();
                $rascunho = $linha && $linha->rascunho ? json_decode($linha->rascunho, true) : null;
                if (!$rascunho || $linha->estado !== 'confirmacao' || ($rascunho['token'] ?? null) !== $token) return null;
                $nova = $this->solicitacoes->criar($rascunho['obra']['base'], (int) $usuario->id, $rascunho);
                $acesso->table('bot_compras_conversas')->where('chat_id', $chatId)->update(['estado' => null, 'rascunho' => null, 'updated_at' => now()]);
                return [$rascunho, $nova];
            });
        } catch (\Throwable $e) {
            Log::error('Bot de compras: falha ao gravar a solicitacao', ['chat_id' => $chatId, 'erro' => $e->getMessage()]);
            if ($botaoId) $this->telegram->responderBotao($botaoId);
            $this->telegram->enviar($chatId, 'Não consegui gravar a solicitação agora. Tente de novo daqui a pouco.');
            return;
        }
        if ($botaoId) $this->telegram->responderBotao($botaoId, $resultado ? 'Enviado!' : null);
        if (!$resultado) return;

        [$rascunho, $nova] = $resultado;
        $texto = $this->resumo($rascunho, 'Pedido enviado') . "\n\n✅ Solicitação nº <b>" . e($nova['nr']) . '</b> enviada para a compra. Eu aviso aqui quando ela andar.';
        if ($mensagemId) {
            $this->telegram->editar($chatId, $mensagemId, $texto);
        } else {
            $this->telegram->enviar($chatId, $texto);
        }
        $this->avisos->novaSolicitacao($rascunho['obra']['base'], $nova['id']);
    }

    private function resumo(array $rascunho, string $titulo): string
    {
        $obra = $rascunho['obra'];
        $nomeObra = e($obra['nome']) . (str_ends_with($obra['nome'], '(' . $obra['empresa'] . ')') ? '' : ' (' . e($obra['empresa']) . ')');
        $linhas = ['<b>' . $titulo . '</b>', 'Obra: <b>' . $nomeObra . '</b>'];
        $linhas[] = 'Para: <b>' . Formato::data($rascunho['data_necessidade']) . '</b>' . (!empty($rascunho['urgente']) ? ' · <b>URGENTE</b>' : '');
        foreach ($rascunho['itens'] as $i => $item) {
            $linhas[] = ($i + 1) . '. ' . e($item['descricao']) . ' — ' . Formato::quantidade($item['quantidade']) . ' ' . e($item['und']);
        }
        if (!empty($rascunho['observacao'])) $linhas[] = 'Obs.: ' . e($rascunho['observacao']);
        return implode("\n", $linhas);
    }

    private function minhas($chatId, $usuario): void
    {
        $lista = $this->solicitacoes->doUsuario((int) $usuario->id, $this->catalogo->bases((int) $usuario->id));
        if (!$lista) {
            $this->telegram->enviar($chatId, 'Você ainda não tem solicitações de compra.');
            return;
        }
        $linhas = ['<b>Suas últimas solicitações</b>'];
        foreach ($lista as $solicitacao) {
            $linhas[] = 'Nº ' . e($solicitacao->nr_solicitacao) . ' · ' . e(trim((string) $solicitacao->obra)) . ' (' . e($solicitacao->empresa) . ')'
                . ' · para ' . Formato::data($solicitacao->data_necessidade) . ' · ' . (Solicitacoes::STATUS[$solicitacao->status] ?? e(mb_strtolower($solicitacao->status)));
        }
        $this->telegram->enviar($chatId, implode("\n", $linhas));
    }

    private function cancelar($chatId, bool $havia): void
    {
        $this->salvar($chatId, null, null);
        $this->telegram->enviar($chatId, $havia ? 'Pedido cancelado. Quando precisar, é só mandar outro.' : 'Não há pedido em andamento.');
    }

    private function comando($chatId, $usuario, string $texto): void
    {
        // "/minhas" ou "/minhas@NomeDoBot"
        $comando = mb_strtolower((string) strtok(substr($texto, 1), ' @'));
        if ($comando === 'minhas') {
            $this->minhas($chatId, $usuario);
            return;
        }
        if ($comando === 'cancelar') {
            [, $rascunho] = $this->carregar($chatId);
            $this->cancelar($chatId, $rascunho !== null);
            return;
        }
        $this->telegram->enviar($chatId, 'Olá, ' . e($this->primeiroNome($usuario)) . "!\n\n" . self::AJUDA);
    }

    /** O contato tem que ser o da propria pessoa, e o numero tem que estar cadastrado num usuario ativo. */
    private function vincular($chatId, int $telegramId, array $contato): void
    {
        $semTeclado = ['remove_keyboard' => true];
        if ((int) ($contato['user_id'] ?? 0) !== $telegramId) {
            $this->telegram->enviar($chatId, 'Esse não é o seu número. Toque no botão <b>Compartilhar meu número</b> para mandar o seu.');
            return;
        }
        $chave = Telefone::chave($contato['phone_number'] ?? '');
        $acesso = DB::connection(config('database.default'));
        $usuario = null;
        if ($chave !== null) {
            foreach ($acesso->table('users')->where('ativo', 'S')->whereNotNull('telefone')->get(['id', 'name', 'telefone']) as $candidato) {
                if (Telefone::chave($candidato->telefone) === $chave) {
                    $usuario = $candidato;
                    break;
                }
            }
        }
        if (!$usuario) {
            Log::info('Bot de compras: numero nao cadastrado tentou entrar', ['telegram_id' => $telegramId]);
            $this->telegram->enviar($chatId, 'Seu número ainda não está liberado no bot de compras. Peça para quem cuida das compras cadastrar o seu celular no sistema.', $semTeclado);
            return;
        }
        $acesso->transaction(function () use ($acesso, $usuario, $telegramId, $chatId) {
            $acesso->table('users')->where('telegram_id', $telegramId)->where('id', '<>', $usuario->id)->update(['telegram_id' => null]);
            $acesso->table('users')->where('id', $usuario->id)->update(['telegram_id' => $telegramId]);
            $acesso->table('bot_compras_conversas')->where('chat_id', $chatId)->update(['usuario_id' => $usuario->id]);
        });
        $this->telegram->enviar($chatId, 'Pronto, ' . e($this->primeiroNome($usuario)) . "! Seu Telegram está ligado ao sistema.\n\n" . self::AJUDA, $semTeclado);
    }

    private function pedirNumero($chatId): void
    {
        $this->telegram->enviar($chatId, 'Olá! Este é o bot de compras do ' . e(config('app.name')) . ".\nPara usar, preciso confirmar o seu número: toque no botão abaixo.", [
            'keyboard' => [[['text' => '📱 Compartilhar meu número', 'request_contact' => true]]],
            'resize_keyboard' => true,
            'one_time_keyboard' => true,
        ]);
    }

    private function usuario(int $telegramId)
    {
        if ($telegramId <= 0) return null;
        return DB::connection(config('database.default'))->table('users')->where('telegram_id', $telegramId)->where('ativo', 'S')->first(['id', 'name']);
    }

    private function primeiroNome($usuario): string
    {
        return explode(' ', trim((string) $usuario->name))[0];
    }

    /** "15/10", "15/10/26", "15-10-2026", "hoje", "amanhã". Sem ano, vale a proxima vez que a data chegar. */
    private function lerData(string $texto): ?string
    {
        $texto = mb_strtolower(trim($texto));
        $hoje = now()->startOfDay();
        if ($texto === 'hoje') return $hoje->toDateString();
        if ($texto === 'amanha' || $texto === 'amanhã') return $hoje->addDay()->toDateString();
        if (!preg_match('/^(\d{1,2})[\/.\-](\d{1,2})(?:[\/.\-](\d{2}|\d{4}))?$/', $texto, $m)) return null;
        $ano = !empty($m[3]) ? (int) $m[3] : (int) $hoje->year;
        if ($ano < 100) $ano += 2000;
        if (!checkdate((int) $m[2], (int) $m[1], $ano)) return null;
        $data = sprintf('%04d-%02d-%02d', $ano, $m[2], $m[1]);
        if (empty($m[3]) && $data < $hoje->toDateString()) $data = sprintf('%04d-%02d-%02d', $ano + 1, $m[2], $m[1]);
        return $data < $hoje->toDateString() ? null : $data;
    }

    /** Registra o update e diz se e novo: o Telegram reenvia o que nao foi respondido a tempo. */
    private function novoUpdate($chatId, int $updateId): bool
    {
        $this->tabela()->insertOrIgnore(['chat_id' => $chatId, 'ultimo_update_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
        return $this->tabela()->where('chat_id', $chatId)->where('ultimo_update_id', '<', $updateId)->update(['ultimo_update_id' => $updateId]) > 0;
    }

    /** @return array{0: ?string, 1: ?array} estado e rascunho; [null, null] se nada valido em andamento */
    private function carregar($chatId): array
    {
        $linha = $this->tabela()->where('chat_id', $chatId)->first();
        if (!$linha || !$linha->rascunho) return [null, null];
        if (strtotime((string) $linha->updated_at) < time() - 3600 * (int) config('bot_compras.validade_rascunho_horas', 12)) return [null, null];
        $rascunho = json_decode($linha->rascunho, true);
        return is_array($rascunho) ? [$linha->estado, $rascunho] : [null, null];
    }

    private function salvar($chatId, ?string $estado, ?array $rascunho): void
    {
        $this->tabela()->where('chat_id', $chatId)->update([
            'estado' => $estado,
            'rascunho' => $rascunho === null ? null : json_encode($rascunho, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function tabela()
    {
        return DB::connection(config('database.default'))->table('bot_compras_conversas');
    }
}

<?php

namespace App\Http\Controllers\bot_compras;

use App\Http\Controllers\Controller;
use App\Services\BotCompras\Extrator;
use App\Services\BotCompras\Telefone;
use App\Services\BotCompras\Telegram;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Tela "Bot de Compras": quem pode pedir pelo Telegram (celular cadastrado) e
 * quem recebe os avisos de solicitacao nova. Mostra tambem se o bot e a IA ja
 * estao configurados.
 */
class AcessosController extends Controller
{
    public function index(Telegram $telegram, Extrator $extrator)
    {
        $usuarios = DB::connection(config('database.default'))->table('users')->where('ativo', 'S')->orderBy('name')
            ->get(['id', 'name', 'email', 'telefone', 'telegram_id', 'avisos_compra']);
        $nomeBot = $telegram->configurado()
            ? Cache::remember('bot_compras.nome_bot', 86400, function () use ($telegram) { return $telegram->chamar('getMe')['result']['username'] ?? null; })
            : null;
        $situacao = [
            'telegram' => $telegram->configurado(),
            'webhook' => (string) config('bot_compras.telegram.segredo') !== '',
            'nome_bot' => $nomeBot,
            'ia' => $extrator->configurado(),
            'ia_descricao' => $extrator->descricao(),
        ];
        return view('bot_compras.acessos', compact('usuarios', 'situacao'));
    }

    public function salvar(Request $request, $id)
    {
        $acesso = DB::connection(config('database.default'));
        $usuario = $acesso->table('users')->where('id', (int) $id)->first(['id', 'telefone']);
        if (!$usuario) return response()->json(['type' => 'error', 'title' => 'Erro', 'html' => 'Usuário não encontrado.', 'acao' => '', 'timer' => 3000], 200);

        $telefone = Telefone::limpar($request->telefone);
        $chave = Telefone::chave($telefone);
        if ($telefone !== null && $chave === null) {
            return response()->json(['type' => 'warning', 'title' => 'Celular inválido', 'html' => 'Informe o celular com DDD, por exemplo (54) 99999-1234.', 'acao' => '', 'timer' => 3500], 200);
        }
        if ($chave !== null) {
            foreach ($acesso->table('users')->where('id', '<>', $usuario->id)->whereNotNull('telefone')->get(['name', 'telefone']) as $outro) {
                if (Telefone::chave($outro->telefone) === $chave) {
                    return response()->json(['type' => 'warning', 'title' => 'Celular repetido', 'html' => 'Este celular já está no cadastro de ' . e($outro->name) . '.', 'acao' => '', 'timer' => 3500], 200);
                }
            }
        }

        $dados = ['telefone' => $telefone, 'avisos_compra' => $request->boolean('avisos_compra') ? 1 : 0];
        // Numero novo precisa ser confirmado de novo no Telegram.
        if (Telefone::chave($usuario->telefone) !== $chave) $dados['telegram_id'] = null;
        $acesso->table('users')->where('id', $usuario->id)->update($dados);

        return response()->json(['type' => 'success', 'title' => 'Sucesso', 'html' => 'Acesso salvo.', 'acao' => '', 'timer' => 1200], 200);
    }
}

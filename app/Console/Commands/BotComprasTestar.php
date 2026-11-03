<?php

namespace App\Console\Commands;

use App\Services\BotCompras\Extrator;
use App\Services\BotCompras\Rascunho;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Roda os casos de tests/BotCompras/casos.json na IA configurada (bot_compras.ia
 * e BOT_COMPRAS_MODELO) e mostra o que ela acertou, o tempo e os tokens. Serve
 * para escolher o modelo e para conferir mudancas nas instrucoes. Cada rodada
 * chama a IA de verdade (custa centavos).
 */
class BotComprasTestar extends Command
{
    protected $signature = 'bot-compras:testar
                            {--caso= : roda so os casos cujo id contem este texto}
                            {--arquivo=tests/BotCompras/casos.json : arquivo com os casos}';

    protected $description = 'Roda os casos de teste do bot de compras na IA configurada';

    public function handle(Extrator $extrator)
    {
        if (!$extrator->configurado()) {
            $this->error('Falta a chave da IA para ' . $extrator->descricao() . ' (ver config/bot_compras.php).');
            return 1;
        }
        $arquivo = base_path($this->option('arquivo'));
        $dados = is_file($arquivo) ? json_decode(file_get_contents($arquivo), true) : null;
        if (!is_array($dados)) {
            $this->error('Nao consegui ler ' . $arquivo);
            return 1;
        }
        $obras = array_map(function ($obra) { return $obra + ['empresa' => $obra['base']]; }, $dados['contexto']['obras']);
        $contexto = ['obras' => array_column($obras, 'nome'), 'unidades' => $dados['contexto']['unidades']];

        $this->info('IA: ' . $extrator->descricao());
        $acertos = $total = 0;
        $tempo = 0.0;
        $tokens = ['entrada' => 0, 'saida' => 0];
        foreach ($dados['casos'] as $caso) {
            if ($this->option('caso') && strpos($caso['id'], (string) $this->option('caso')) === false) continue;
            $total++;
            $inicio = microtime(true);
            try {
                $rascunho = $lido = null;
                foreach ($caso['mensagens'] as $mensagem) {
                    $lido = $extrator->extrair($mensagem, $contexto + ['hoje' => $caso['hoje']], $rascunho ? Rascunho::paraExtrator($rascunho) : null);
                    $uso = $extrator->uso();
                    $tokens['entrada'] += $uso['entrada'];
                    $tokens['saida'] += $uso['saida'];
                    if ($lido['intencao'] === 'pedido') $rascunho = Rascunho::juntar($rascunho, $lido, $obras, $mensagem);
                }
                $erros = $this->conferir($caso['esperado'], $lido, $rascunho);
            } catch (\Throwable $e) {
                $erros = ['erro: ' . $e->getMessage()];
            }
            $segundos = microtime(true) - $inicio;
            $tempo += $segundos;
            if (!$erros) {
                $acertos++;
                $this->line(sprintf('<info>certo </info> %-26s %5.1fs', $caso['id'], $segundos));
            } else {
                $this->line(sprintf('<error>errado</error> %-26s %5.1fs', $caso['id'], $segundos));
                foreach ($erros as $erro) $this->line('         ' . $erro);
            }
        }
        $this->newLine();
        $this->info(sprintf('%d de %d certos. Tempo medio %.1fs. Tokens: %d de entrada, %d de saida.', $acertos, $total, $total ? $tempo / $total : 0, $tokens['entrada'], $tokens['saida']));
        return $acertos === $total ? 0 : 1;
    }

    /** Compara o estado final (o pedido juntado, quando e pedido) com o esperado do caso. */
    private function conferir(array $esperado, array $lido, ?array $rascunho): array
    {
        $erros = [];
        if ($esperado['intencao'] !== $lido['intencao']) $erros[] = 'intencao: esperado ' . $esperado['intencao'] . ', veio ' . $lido['intencao'];
        $final = ($lido['intencao'] === 'pedido' && $rascunho) ? [
            'obra' => $rascunho['obra']['nome'] ?? null,
            'obra_candidatas' => $rascunho['obra_candidatas'] ?? [],
            'data_necessidade' => $rascunho['data_necessidade'] ?? null,
            'urgente' => (bool) ($rascunho['urgente'] ?? false),
            'itens' => $rascunho['itens'] ?? [],
        ] : $lido;

        foreach (['obra', 'data_necessidade', 'urgente'] as $campo) {
            if (array_key_exists($campo, $esperado) && $esperado[$campo] !== $final[$campo]) {
                $erros[] = $campo . ': esperado ' . $this->json($esperado[$campo]) . ', veio ' . $this->json($final[$campo]);
            }
        }
        if (array_key_exists('obra_candidatas', $esperado)) {
            $a = $esperado['obra_candidatas'];
            $b = $final['obra_candidatas'];
            sort($a);
            sort($b);
            if ($a !== $b) $erros[] = 'obra_candidatas: esperado ' . $this->json($a) . ', veio ' . $this->json($b);
        }

        $sobra = $final['itens'];
        foreach ($esperado['itens'] ?? [] as $item) {
            $achou = null;
            foreach ($sobra as $i => $extraido) {
                if ($this->casa($item, $extraido)) {
                    $achou = $i;
                    break;
                }
            }
            if ($achou === null) {
                $erros[] = 'faltou item: ' . $this->json($item['contem']) . ' ' . $this->json($item['qtd_und']);
            } else {
                unset($sobra[$achou]);
            }
        }
        foreach ($sobra as $extraido) {
            $erros[] = 'item a mais ou diferente: ' . $extraido['descricao'] . ' — ' . $this->json($extraido['quantidade']) . ' ' . $extraido['und'];
        }
        return $erros;
    }

    private function casa(array $esperado, array $extraido): bool
    {
        $descricao = $this->normal($extraido['descricao']);
        foreach ($esperado['contem'] as $palavra) {
            $tem = false;
            foreach ((array) $palavra as $opcao) {
                if (strpos($descricao, $this->normal($opcao)) !== false) $tem = true;
            }
            if (!$tem) return false;
        }
        foreach ($esperado['nao_contem'] ?? [] as $palavra) {
            if (strpos($descricao, $this->normal($palavra)) !== false) return false;
        }
        foreach ($esperado['qtd_und'] as [$quantidade, $unidades]) {
            if ($extraido['quantidade'] !== null && abs($extraido['quantidade'] - $quantidade) < 0.0001 && in_array($extraido['und'], $unidades, true)) return true;
        }
        return false;
    }

    private function normal(string $texto): string
    {
        return mb_strtolower(Str::ascii($texto));
    }

    private function json($valor): string
    {
        return json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

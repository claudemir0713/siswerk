<?php

namespace App\Services\Financeiro;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Regras comuns da Visao Financeira e do Fluxo de Caixa Previsto (somente leitura).
 *
 * - Empresa = base MySQL (tabela `bases`), limitada as bases vinculadas ao usuario (`usuario_base`).
 * - Titulo em aberto = linha de `fluxo` sem ValorPagto. A baixa parcial do sistema ja divide o titulo
 *   em duas linhas (paga + saldo em aberto), entao somar as abertas = somar so o saldo em aberto.
 * - Transferencia interna = Desp < 0 (tela Saldo Bancario); nunca entra em receber/pagar.
 * - Provisao = linha de `fluxo` sem Fornecedor e com Desp > 0 (tela Previsao).
 */
class FinanceiroEscopo
{
    /** Data efetiva de vencimento (mesma coalescencia usada nas telas de Financeiro). */
    public const DT = 'COALESCE(f.DataVencBaixa, f.DataVenc)';

    /** Valor em aberto, sempre positivo (DEBITO e gravado negativo). */
    public const VAL = 'ABS(COALESCE(f.ValorVenc, f.Valor, 0))';

    public static function autorizar(string $rota): void
    {
        abort_unless(self::pode($rota), 403, 'Você não tem permissão para acessar esta tela.');
    }

    /** O usuário tem o item de menu desta rota liberado (sem abortar: para mostrar ou esconder botões). */
    public static function pode(string $rota): bool
    {
        return DB::connection(config('database.default'))->table('menu_usuario')
            ->join('menu', 'menu.id', '=', 'menu_usuario.menuId')
            ->where('menu_usuario.usuarioId', auth()->id())
            ->where('menu.rota', $rota)
            ->whereNull('menu_usuario.deleted_at')
            ->exists();
    }

    /** Bases (empresas) que o usuario pode consultar: [['base' => 'schmitt', 'nome' => 'Schmitt'], ...]. */
    public static function empresas(): array
    {
        $central = DB::connection(config('database.default'));
        $lista = $central->table('usuario_base as ub')
            ->join('bases as b', 'b.id', '=', 'ub.base_id')
            ->where('ub.usuario_id', auth()->id())
            ->orderBy('b.nome')
            ->get(['b.base', 'b.nome'])
            ->map(fn ($r) => ['base' => $r->base, 'nome' => $r->nome])
            ->all();

        if (!$lista) {
            $atual = session('base') ?: 'financeiro';
            $nome = $central->table('bases')->where('base', $atual)->value('nome') ?: $atual;
            $lista = [['base' => $atual, 'nome' => $nome]];
        }

        return array_values(array_filter($lista, fn ($e) => config('database.connections.' . $e['base'])));
    }

    /** Conexoes a consultar para o filtro "empresa" (vazio ou 'todas' = todas as permitidas): [base => nome]. */
    public static function bases(?string $empresa): array
    {
        $permitidas = array_column(self::empresas(), 'nome', 'base');
        // aceita uma ou varias empresas separadas por virgula; vazio ou 'todas' = todas as permitidas
        $pedidas = array_filter(array_map('trim', explode(',', (string) $empresa)));
        if (!$pedidas || in_array('todas', $pedidas, true)) return $permitidas;
        return array_intersect_key($permitidas, array_flip($pedidas));
    }

    /** Quebra "base|codigo" (obra/conta) validando a base contra as permitidas. */
    public static function chave(?string $valor, array $bases): ?array
    {
        if (!$valor || !str_contains($valor, '|')) return null;
        [$base, $cod] = explode('|', $valor, 2);
        return isset($bases[$base]) && is_numeric($cod) ? [$base, (int) $cod] : null;
    }

    /** Obras (centros de atividade) das bases: [['valor' => 'base|cod', 'nome' => ..., 'empresa' => ...]]. */
    public static function obras(array $bases): array
    {
        $r = [];
        foreach ($bases as $base => $nomeBase) {
            try {
                foreach (DB::connection($base)->table('ca')->where('Cod', '>=', 2000)->orderBy('Ca')->get(['Cod', 'Ca']) as $o) {
                    $r[] = ['valor' => $base . '|' . $o->Cod, 'nome' => trim($o->Ca), 'empresa' => $nomeBase, 'base' => $base];
                }
            } catch (\Throwable $e) {
                // base sem a tabela: ignora; o aviso aparece nos dados
            }
        }
        return $r;
    }

    /** Titulos em aberto (sem transferencias, pagos e valores zerados). Com provisoes, inclui Fornecedor nulo. */
    public static function abertos(string $conn, bool $comProvisoes = false): Builder
    {
        $q = DB::connection($conn)->table('fluxo as f')
            ->where('f.Desp', '>', 0)
            ->whereNull('f.ValorPagto')
            ->whereIn('f.Tipo', ['CRÉDITO', 'DÉBITO'])
            ->whereRaw(self::DT . ' IS NOT NULL')
            ->whereRaw(self::VAL . ' > 0');
        if (!$comProvisoes) $q->whereNotNull('f.Fornecedor');
        return $q;
    }

    public static function nomePessoa(): string
    {
        return "COALESCE(NULLIF(TRIM(c.Razao), ''), NULLIF(TRIM(c.Nome), ''), 'Sem cadastro')";
    }

    /** Curva de Pareto: ordena desc por $campo e acrescenta pct, acum e classe (A ate 80%, B ate 95%, C). */
    public static function pareto(array $itens, string $campo): array
    {
        usort($itens, fn ($a, $b) => $b[$campo] <=> $a[$campo]);
        $total = array_sum(array_column($itens, $campo));
        $acum = 0.0;
        foreach ($itens as &$i) {
            $antes = $total > 0 ? $acum / $total * 100 : 100;
            $acum += $i[$campo];
            $i['pct'] = $total > 0 ? round($i[$campo] / $total * 100, 2) : 0;
            $i['acum'] = $total > 0 ? round($acum / $total * 100, 2) : 0;
            $i['classe'] = $antes < 80 ? 'A' : ($antes < 95 ? 'B' : 'C');
        }
        return $itens;
    }
}

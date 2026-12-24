<?php

namespace App\Services\Extrato;

use Illuminate\Support\Carbon;
use App\Models\fluxo;

/**
 * Compara as linhas de um extrato com as baixas do banco no sistema (fluxo.CodBancoMov) e diz o que dá para conciliar.
 * NÃO grava nada: devolve a análise; quem concilia é o ExtratoBancarioController::conciliar, depois que a pessoa confere.
 *
 * Para cada linha do extrato, na ordem:
 *   1. 'conciliado'      já existe baixa do banco, mesmo valor, conciliada na data do extrato (ou baixada nela);
 *   2. 'encontrado'      baixa ainda não conciliada, mesmo valor, na mesma data; senão, a mais próxima em até TOLERANCIA_DIAS;
 *   3. 'sem_lancamento'  nada no sistema: a pessoa pode lançar (em geral tarifas) sem sair da tela.
 * Uma baixa do sistema serve a UMA linha só (as de data exata são atribuídas antes das aproximadas).
 */
class ConciliadorExtrato
{
    public const TOLERANCIA_DIAS = 3;

    private const TARIFA = '/\b(TARIFA|TARIF|TAR\.|TAXA|IOF|ANUIDADE|MANUT|MENSALIDADE|COB\s*EMI|COB\s*COMPE|PACOTE|CESTA|ENCARGO|COMISS|SERV\.?\s*BANC|JUROS|MULTA|DOC\/TED|TED\s*TARIFA)/iu';

    /**
     * @param  array<int, array{data: string, valor: float, descricao: string, doc: string, id: string}>  $linhas
     * @return array{linhas: array, resumo: array}
     */
    public function analisar(int $banco, array $linhas): array
    {
        if (! $linhas) {
            return ['linhas' => [], 'resumo' => $this->resumo([])];
        }

        $datas = array_column($linhas, 'data');
        $ini = Carbon::parse(min($datas))->subDays(self::TOLERANCIA_DIAS)->toDateString();
        $fim = Carbon::parse(max($datas))->addDays(self::TOLERANCIA_DIAS)->toDateString();

        $sistema = fluxo::from('fluxo as f')
            ->leftJoin('cli as c', 'c.Cod', '=', 'f.Fornecedor')
            ->where('f.CodBancoMov', $banco)->whereNotNull('f.ValorPagto')
            ->whereBetween('f.DataPagto', [$ini, $fim])
            ->selectRaw("f.N, f.Tipo, f.NF, f.Dpl, f.Obs, f.DataPagto, f.DataConc, f.ValorPagto,
                COALESCE(NULLIF(TRIM(c.Razao), ''), NULLIF(TRIM(c.Nome), '')) AS Pessoa")
            ->orderBy('f.DataPagto')->orderBy('f.N')->get();

        $cent = fn ($v) => (int) round(((float) $v) * 100);
        $dia = fn ($v) => substr((string) $v, 0, 10);

        // índices por valor em centavos
        $conc = $aberto = [];
        foreach ($sistema as $s) {
            $s->cent = $cent($s->ValorPagto);
            if ($s->DataConc) {
                $conc[$s->cent][] = $s;
            } else {
                $aberto[$s->cent][] = $s;
            }
        }

        $res = [];
        foreach ($linhas as $i => $l) {
            $res[$i] = $l + ['indice' => $i, 'situacao' => 'sem_lancamento', 'n' => null, 'sistema' => null, 'tarifa' => $l['valor'] < 0 && (bool) preg_match(self::TARIFA, $l['descricao'])];
        }

        // 1) já conciliadas
        foreach ($res as $i => &$r) {
            $k = $cent($r['valor']);
            foreach ($conc[$k] ?? [] as $j => $s) {
                if ($dia($s->DataConc) === $r['data'] || $dia($s->DataPagto) === $r['data']) {
                    $r['situacao'] = 'conciliado';
                    $r['n'] = (int) $s->N;
                    $r['sistema'] = $this->descrever($s);
                    unset($conc[$k][$j]);

                    break;
                }
            }
        }
        unset($r);

        // 2) abertas: primeiro a data exata, depois a mais próxima dentro da tolerância
        foreach ([0, self::TOLERANCIA_DIAS] as $limite) {
            foreach ($res as $i => &$r) {
                if ($r['situacao'] !== 'sem_lancamento') {
                    continue;
                }
                $k = $cent($r['valor']);
                $melhor = null;
                $menor = PHP_INT_MAX;
                foreach ($aberto[$k] ?? [] as $j => $s) {
                    $d = abs(Carbon::parse($dia($s->DataPagto))->diffInDays(Carbon::parse($r['data'])));
                    if ($d <= $limite && $d < $menor) {
                        $melhor = $j;
                        $menor = $d;
                    }
                }
                if ($melhor !== null) {
                    $s = $aberto[$k][$melhor];
                    $r['situacao'] = 'encontrado';
                    $r['n'] = (int) $s->N;
                    $r['sistema'] = $this->descrever($s) + ['dias' => $menor];
                    unset($aberto[$k][$melhor]);
                }
            }
            unset($r);
        }

        $res = array_values($res);

        return ['linhas' => $res, 'resumo' => $this->resumo($res)];
    }

    private function descrever(object $s): array
    {
        return [
            'n' => (int) $s->N, 'data' => substr((string) $s->DataPagto, 0, 10), 'valor' => (float) $s->ValorPagto,
            'pessoa' => $s->Pessoa, 'nf' => $s->NF, 'dpl' => $s->Dpl, 'obs' => $s->Obs, 'conciliado' => $s->DataConc ? substr((string) $s->DataConc, 0, 10) : null,
        ];
    }

    private function resumo(array $linhas): array
    {
        $conta = fn (string $sit) => count(array_filter($linhas, fn ($l) => $l['situacao'] === $sit));

        return [
            'total' => count($linhas), 'conciliado' => $conta('conciliado'), 'encontrado' => $conta('encontrado'), 'sem_lancamento' => $conta('sem_lancamento'),
            'tarifas' => count(array_filter($linhas, fn ($l) => $l['situacao'] === 'sem_lancamento' && $l['tarifa'])),
            'entradas' => round(array_sum(array_map(fn ($l) => $l['valor'] > 0 ? $l['valor'] : 0, $linhas)), 2),
            'saidas' => round(array_sum(array_map(fn ($l) => $l['valor'] < 0 ? $l['valor'] : 0, $linhas)), 2),
        ];
    }
}

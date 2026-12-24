<?php

namespace App\Services\Sinapi;

/**
 * Compara a competencia em staging com a anterior (ou com a revisao anterior, em retificacao) e confere a consistencia interna.
 * Resultado em sinapi_diferencas + contagens exatas no resumo da publicacao. Nao altera nenhuma base publicada.
 */
class SinapiComparacaoService extends SinapiBase
{
    /** Define contra o que comparar: revisao anterior da mesma competencia (retificacao) ou competencia publicada anterior. */
    public function anterior($p): ?array
    {
        $db = $this->db();
        $uf = $p->uf ?: config('sinapi.uf');
        if ((int) $p->revisao > 0) {
            $ant = $db->table('sinapi_publicacoes')->where('competencia', $p->competencia)->where('revisao', '<', $p->revisao)
                ->whereNotIn('estado', ['CANCELADA', 'ARQUIVO_INVALIDO', 'ERRO'])->orderByDesc('revisao')->first();
            if ($ant) {
                $orc = in_array($ant->estado, ['IMPORTADA', 'PUBLICADA'], true);
                return ['fonte' => $orc ? 'orc' : 'stg', 'pub_id' => (int) $ant->id, 'competencia' => $ant->competencia, 'revisao' => (int) $ant->revisao, 'uf' => $uf, 'rotulo' => $ant->competencia . ' R' . $ant->revisao];
            }
        }
        $ant = $db->table('sinapi_publicacoes')->where('competencia', '<', $p->competencia)->where('estado', 'PUBLICADA')->orderByDesc('competencia')->orderByDesc('revisao')->first();
        if ($ant) {
            return ['fonte' => 'orc', 'pub_id' => (int) $ant->id, 'competencia' => $ant->competencia, 'revisao' => (int) $ant->revisao, 'uf' => $uf, 'rotulo' => $ant->competencia . ($ant->revisao ? ' R' . $ant->revisao : '')];
        }
        $leg = $db->table('orc_sinapi_importacoes')->where('uf', $uf)->where('publicada', 1)->where('competencia', '<', $p->competencia)->orderByDesc('competencia')->orderByDesc('revisao')->first(['competencia', 'revisao']);
        if ($leg) {
            return ['fonte' => 'orc', 'pub_id' => null, 'competencia' => $leg->competencia, 'revisao' => (int) $leg->revisao, 'uf' => $uf, 'rotulo' => $leg->competencia . ' (importação manual)'];
        }
        return null;
    }

    private function itensAnt(array $a, string $regime): array
    {
        $m = [];
        $q = $a['fonte'] === 'orc'
            ? $this->db()->table('orc_sinapi_itens')->where(['competencia' => $a['competencia'], 'uf' => $a['uf'], 'regime' => $regime, 'revisao' => $a['revisao']])
            : $this->db()->table('sinapi_stg_itens')->where(['publicacao_id' => $a['pub_id'], 'regime' => $regime]);
        foreach ($q->get(['tipo', 'codigo', 'descricao', 'unidade', 'preco']) as $r) {
            $m[$r->tipo . '|' . $r->codigo] = $r;
        }
        return $m;
    }

    private function coefAnt(array $a, string $regime): array
    {
        $m = [];
        $q = $a['fonte'] === 'orc'
            ? $this->db()->table('orc_sinapi_coef')->where(['competencia' => $a['competencia'], 'uf' => $a['uf'], 'regime' => $regime, 'revisao' => $a['revisao']])
            : $this->db()->table('sinapi_stg_coef')->where(['publicacao_id' => $a['pub_id'], 'regime' => $regime]);
        foreach ($q->get(['comp_codigo', 'item_tipo', 'item_codigo', 'coeficiente']) as $r) {
            $kk = $r->item_tipo . '|' . $r->item_codigo;
            $m[$r->comp_codigo][$kk] = ($m[$r->comp_codigo][$kk] ?? 0.0) + (float) $r->coeficiente;      // item repetido na composicao: soma
        }
        return $m;
    }

    /** @return array resumo com as contagens */
    public function comparar(int $pubId): array
    {
        $p = $this->pub($pubId);
        $db = $this->db();
        $cmp = config('sinapi.comparacao');
        $limite = $this->limiteVariacao();
        $db->table('sinapi_diferencas')->where('publicacao_id', $pubId)->delete();            // reprocessamento nao duplica
        $ant = $this->anterior($p);
        $regs = $db->table('sinapi_stg_itens')->where('publicacao_id', $pubId)->distinct()->pluck('regime')->all();
        $tot = ['precos_alterados' => 0, 'acima_limite' => 0, 'novos' => 0, 'removidos' => 0, 'unidade_alterada' => 0, 'sem_componentes' => 0, 'divergencia_total' => 0, 'coef_alterados' => 0, 'itens_comuns' => 0, 'itens_anterior' => 0];
        $linhas = ['PRECO' => [], 'OUTROS' => []];

        foreach ($regs as $reg) {
            $cur = [];
            foreach ($db->table('sinapi_stg_itens')->where(['publicacao_id' => $pubId, 'regime' => $reg])->get(['tipo', 'codigo', 'descricao', 'unidade', 'preco']) as $r) {
                $cur[$r->tipo . '|' . $r->codigo] = $r;
            }
            $coef = [];
            $uso = [];
            foreach ($db->table('sinapi_stg_coef')->where(['publicacao_id' => $pubId, 'regime' => $reg])->get(['comp_codigo', 'item_tipo', 'item_codigo', 'coeficiente']) as $r) {
                $kk = $r->item_tipo . '|' . $r->item_codigo;
                $coef[$r->comp_codigo][$kk] = ($coef[$r->comp_codigo][$kk] ?? 0.0) + (float) $r->coeficiente;
                $uso[$r->item_tipo . '|' . $r->item_codigo] = ($uso[$r->item_tipo . '|' . $r->item_codigo] ?? 0) + 1;
            }

            // ---- consistencia interna das composicoes (somente se a aba analitica existe)
            if ($coef) {
                foreach ($cur as $k => $it) {
                    if ($it->tipo !== 'COMPOSICAO') {
                        continue;
                    }
                    if (empty($coef[$it->codigo])) {
                        $tot['sem_componentes']++;
                        $linhas['OUTROS'][] = $this->linha($pubId, $reg, 'SEM_COMPONENTES', 'COMPOSICAO', $it, null, null, null, 0, 1, 'Composição sem componentes na estrutura analítica.');
                        continue;
                    }
                    $soma = 0.0;
                    $faltou = false;
                    foreach ($coef[$it->codigo] as $ik => $co) {
                        $filho = $cur[$ik] ?? null;
                        if (!$filho) { $faltou = true; break; }
                        $soma += $co * (float) $filho->preco;
                    }
                    if (!$faltou && (float) $it->preco > 0) {
                        $dif = abs($soma - (float) $it->preco) / (float) $it->preco * 100;
                        // ruido de arredondamento (centavos) nao e divergencia: exige percentual E diferenca minima em reais
                        if ($dif > $cmp['tolerancia_total_pct'] && abs($soma - (float) $it->preco) > (float) ($cmp['tolerancia_total_abs'] ?? 0.05)) {
                            $tot['divergencia_total']++;
                            $linhas['OUTROS'][] = $this->linha($pubId, $reg, 'DIVERGENCIA_TOTAL', 'COMPOSICAO', $it, (float) $it->preco, round($soma, 4), round($dif, 2), 0, 1, 'Total da composição difere da soma dos componentes.');
                        }
                    }
                }
            }
            if (!$ant) {
                continue;
            }

            // ---- comparacao com a competencia/revisao anterior
            $prev = $this->itensAnt($ant, $reg);
            $tot['itens_anterior'] += count($prev);
            foreach ($cur as $k => $it) {
                if (!isset($prev[$k])) {
                    $tot['novos']++;
                    $linhas['OUTROS'][] = $this->linha($pubId, $reg, 'NOVO', $it->tipo, $it, null, (float) $it->preco, null, 0, 0, 'Código novo na competência.');
                    continue;
                }
                $tot['itens_comuns']++;
                $o = $prev[$k];
                if ($o->unidade !== null && $it->unidade !== null && mb_strtoupper(trim($o->unidade)) !== mb_strtoupper(trim($it->unidade))) {
                    $tot['unidade_alterada']++;
                    $linhas['OUTROS'][] = $this->linha($pubId, $reg, 'UNIDADE', $it->tipo, $it, (float) $o->preco, (float) $it->preco, null, $uso[$k] ?? 0, 1, 'Unidade alterada: ' . $o->unidade . ' → ' . $it->unidade, $o->unidade);
                }
                $old = (float) $o->preco;
                $new = (float) $it->preco;
                if (abs($new - $old) < 0.00005) {
                    continue;
                }
                $var = $old > 0 ? ($new - $old) / $old * 100 : null;
                $tot['precos_alterados']++;
                $alerta = $var !== null && abs($var) > $limite ? 1 : 0;
                if ($alerta) { $tot['acima_limite']++; }
                $linhas['PRECO'][] = $this->linha($pubId, $reg, 'PRECO', $it->tipo, $it, $old, $new, $var === null ? null : round($var, 2), $uso[$k] ?? 0, $alerta, null, $o->unidade);
            }
            foreach ($prev as $k => $o) {
                if (!isset($cur[$k])) {
                    $tot['removidos']++;
                    $linhas['OUTROS'][] = $this->linha($pubId, $reg, 'REMOVIDO', $o->tipo, $o, (float) $o->preco, null, null, $uso[$k] ?? 0, 1, 'Código ausente na nova competência.');
                }
            }
            if ($coef) {
                $pc = $this->coefAnt($ant, $reg);
                $mudou = 0;
                foreach ($coef as $comp => $itens) {
                    if (!isset($pc[$comp])) { continue; }
                    $dif = 0;
                    foreach ($itens + $pc[$comp] as $ik => $_) {
                        if (abs(($itens[$ik] ?? 0) - ($pc[$comp][$ik] ?? 0)) > 0.0000005) { $dif++; }
                    }
                    if ($dif) {
                        $mudou++;
                        $it = $cur['COMPOSICAO|' . $comp] ?? null;
                        $linhas['OUTROS'][] = ['publicacao_id' => $pubId, 'regime' => $reg, 'tipo' => 'COEFICIENTE', 'item_tipo' => 'COMPOSICAO', 'codigo' => mb_substr($comp, 0, 20), 'descricao' => $it ? mb_substr($it->descricao, 0, 300) : null,
                            'anterior' => null, 'novo' => null, 'unidade_anterior' => null, 'unidade_nova' => null, 'variacao_pct' => null, 'impacto' => 0, 'alerta' => 0, 'detalhe' => $dif . ' componente(s) com coeficiente alterado.'];
                    }
                }
                $tot['coef_alterados'] += $mudou;
            }
        }

        // grava: alertas primeiro e limitados (contagens acima sao exatas)
        usort($linhas['PRECO'], function ($a, $b) { return [$b['alerta'], abs((float) $b['variacao_pct'])] <=> [$a['alerta'], abs((float) $a['variacao_pct'])]; });
        $grav = array_merge(array_slice($linhas['PRECO'], 0, (int) $cmp['max_linhas_precos']), $linhas['OUTROS']);
        $coefLinhas = 0;
        $grav = array_values(array_filter($grav, function ($l) use (&$coefLinhas, $cmp) {
            if ($l['tipo'] !== 'COEFICIENTE') { return true; }
            return ++$coefLinhas <= (int) $cmp['max_linhas_coef'];
        }));
        foreach (array_chunk($grav, 400) as $bloco) {
            $db->table('sinapi_diferencas')->insert($bloco);
        }
        $pctRem = ($tot['itens_anterior'] > 0) ? round($tot['removidos'] / $tot['itens_anterior'] * 100, 2) : 0;
        $res = $tot + ['sem_anterior' => $ant === null, 'anterior' => $ant ? $ant['rotulo'] : null, 'limite_variacao_pct' => $limite, 'removidos_pct' => $pctRem,
            'variacoes_alerta' => $tot['acima_limite']];
        $this->salvarResumo($pubId, ['comparacao' => $res]);
        return $res;
    }

    private function linha(int $pubId, string $reg, string $tipo, string $itemTipo, $it, ?float $ant, ?float $novo, ?float $var, int $impacto, int $alerta, ?string $det, ?string $undAnt = null): array
    {
        return ['publicacao_id' => $pubId, 'regime' => $reg, 'tipo' => $tipo, 'item_tipo' => $itemTipo, 'codigo' => mb_substr($it->codigo, 0, 20), 'descricao' => mb_substr((string) $it->descricao, 0, 300),
            'anterior' => $ant, 'novo' => $novo, 'unidade_anterior' => $undAnt, 'unidade_nova' => $it->unidade ?? null, 'variacao_pct' => $var, 'impacto' => $impacto, 'alerta' => $alerta, 'detalhe' => $det ? mb_substr($det, 0, 255) : null];
    }
}

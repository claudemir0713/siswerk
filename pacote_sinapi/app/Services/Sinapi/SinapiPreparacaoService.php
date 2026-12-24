<?php

namespace App\Services\Sinapi;

use App\Services\Terreno\TerrenoException;

/**
 * Prepara os dados de Santa Catarina em tabelas de STAGING (sinapi_stg_*), sem tocar nas tabelas publicadas (orc_sinapi_*),
 * e gera a comparacao com a competencia anterior. Reprocessavel: limpa o staging da publicacao antes de recarregar.
 */
class SinapiPreparacaoService extends SinapiBase
{
    /** @return array ['ok' => bool, 'contagens' => [...], 'comparacao' => [...]] ; lanca TerrenoException para arquivo/layout invalido. */
    public function preparar(int $pubId, ?callable $progresso = null): array
    {
        $p = $this->pub($pubId);
        $db = $this->db();
        $dir = $this->abs((string) $p->caminho_extraido);
        $arquivos = is_dir($dir) ? (glob($dir . DIRECTORY_SEPARATOR . '*.xlsx') ?: []) : [];
        if (!$arquivos) {
            throw new TerrenoException('Não há planilhas extraídas para preparar. Reprocesse a validação.');
        }
        $leitor = new SinapiLeitorXlsx();
        $mapas = [];
        foreach ($arquivos as $a) {
            $mapas[$a] = $leitor->mapear($a)['mapa'];
        }
        $db->table('sinapi_stg_itens')->where('publicacao_id', $pubId)->delete();
        $db->table('sinapi_stg_coef')->where('publicacao_id', $pubId)->delete();

        $conta = [];
        $rejeitadas = 0;
        $erros = [];
        $passos = [];
        foreach ((array) config('sinapi.regimes') as $reg) {
            foreach (['INSUMO', 'COMPOSICAO', 'COEFICIENTE'] as $tipo) {
                foreach ($mapas as $arq => $m) {
                    if (isset($m[$reg][$tipo])) {
                        $passos[] = [$reg, $tipo, $arq, $m[$reg][$tipo]];
                        break;
                    }
                }
            }
        }
        $n = 0;
        foreach ($passos as [$reg, $tipo, $arq, $det]) {
            $r = $leitor->ler($arq, $det, $tipo);
            $rejeitadas += $r['rejeitadas'];
            $erros = array_merge($erros, array_slice($r['erros'], 0, 5));
            $total = count($r['linhas']) + $r['rejeitadas'];
            if ($total > 0 && $r['rejeitadas'] > max(10, $total * 0.5)) {
                throw new TerrenoException('Muitas linhas rejeitadas na aba ' . $det['aba'] . ' (' . $r['rejeitadas'] . ' de ' . $total . '). Confira o layout. ' . implode(' ', array_slice($r['erros'], 0, 3)));
            }
            foreach (array_chunk($r['linhas'], 400) as $bloco) {
                if ($tipo === 'COEFICIENTE') {
                    $db->table('sinapi_stg_coef')->insert(array_map(function ($l) use ($pubId, $reg) { return ['publicacao_id' => $pubId, 'regime' => $reg] + $l; }, $bloco));
                } else {
                    $db->table('sinapi_stg_itens')->insert(array_map(function ($l) use ($pubId, $reg, $tipo) { return ['publicacao_id' => $pubId, 'regime' => $reg, 'tipo' => $tipo] + $l; }, $bloco));
                }
            }
            $conta[$reg][$tipo] = count($r['linhas']);
            $n++;
            if ($progresso) { $progresso((int) (80 * $n / max(1, count($passos)))); }
        }

        // regimes completos: precisam de insumos e composicoes acima do minimo (evita arquivo vazio/de outra UF)
        $min = (array) config('sinapi.minimos');
        $regimes = [];
        foreach ($conta as $reg => $c) {
            if (($c['INSUMO'] ?? 0) >= $min['INSUMO'] && ($c['COMPOSICAO'] ?? 0) >= $min['COMPOSICAO']) {
                $regimes[] = $reg;
            } else {
                $db->table('sinapi_stg_itens')->where(['publicacao_id' => $pubId, 'regime' => $reg])->delete();
                $db->table('sinapi_stg_coef')->where(['publicacao_id' => $pubId, 'regime' => $reg])->delete();
                $this->log($pubId, 'WARN', 'Regime ' . $reg . ' descartado: menos de ' . $min['INSUMO'] . ' insumos ou ' . $min['COMPOSICAO'] . ' composições para ' . config('sinapi.uf') . '.');
                unset($conta[$reg]);
            }
        }
        if (!$regimes) {
            throw new TerrenoException('Nenhum regime tem dados suficientes para ' . config('sinapi.uf') . ' (mínimo de ' . $min['INSUMO'] . ' insumos e ' . $min['COMPOSICAO'] . ' composições).');
        }
        $db->table('sinapi_publicacoes')->where('id', $pubId)->update(['regimes' => implode(',', $regimes), 'uf' => config('sinapi.uf'), 'preparada_em' => now()]);

        $comp = (new SinapiComparacaoService($this->base))->comparar($pubId);
        if ($progresso) { $progresso(100); }

        $resumo = ['contagens' => $conta, 'rejeitadas' => $rejeitadas, 'regimes' => $regimes, 'comparacao' => $comp, 'amostra_erros' => array_slice($erros, 0, 10)];
        $this->salvarResumo($pubId, $resumo);
        $pp = $this->pub($pubId);
        $dirRes = $this->dirAbs($pp, 'resumo');
        file_put_contents($dirRes . DIRECTORY_SEPARATOR . 'preparacao.json', json_encode($resumo, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $db->table('sinapi_publicacoes')->where('id', $pubId)->update(['caminho_resumo' => $this->dirRel($pp, 'resumo')]);
        return ['ok' => true] + $resumo;
    }
}

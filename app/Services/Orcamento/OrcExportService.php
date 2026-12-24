<?php

namespace App\Services\Orcamento;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Exportacoes do orcamento: Excel (Resumo, EAP, Quantitativos, Composicoes, Insumos, EAP x Local, Validacoes) e PDF
 * (capa, parametros, competencia SINAPI/UF/regime, resumo executivo, EAP hierarquica, quantitativos, custos, BDI, vinculos,
 * pendencias e memoria de calculo). Preserva codigos, niveis, item-pai, recuos e totalizacoes. Somente leitura.
 */
class OrcExportService extends OrcBase
{
    public function dados(int $empId, int $oid): array
    {
        $this->exigir('visualizar');
        $e = $this->empAcesso($empId);
        $o = $this->orc($empId, $oid);
        $db = $this->db();
        $cfg = config('orcamento');
        $arvore = app(OrcEapService::class)->arvore($oid);
        $itens = $db->table('orc_itens')->where('orc_id', $oid)->get()->keyBy('eap_id');
        $porId = []; foreach ($arvore as $n) { $porId[$n->id] = $n; }
        $quants = $db->table('orc_quantitativos')->where('orc_id', $oid)->orderBy('eap_id')->orderBy('id')->get();
        $comps = $db->table('orc_composicoes')->get()->keyBy('id');
        $preco = app(OrcPrecoService::class);
        $locais = app(OrcLocalService::class)->listar($oid);
        $est = $db->table('emp_estrutura')->where('emp_id', $empId)->pluck('nome', 'id')->all();
        $tip = $db->table('emp_tipologias')->where('emp_id', $empId)->pluck('codigo', 'id')->all();
        $uni = $db->table('emp_unidades')->where('emp_id', $empId)->pluck('numero', 'id')->all();
        $valid = app(OrcValidacaoService::class)->avaliar($o);
        $bloq = app(OrcBloqueioService::class)->avaliar($o);
        $conta = app(OrcEapService::class)->contagem($oid);

        $linhasEap = []; $linhasComp = []; $insumos = []; $direto = 0.0; $bdiTot = 0.0;
        foreach ($arvore as $n) {
            $it = $itens[$n->id] ?? null;
            $linhasEap[] = ['codigo' => $n->codigo, 'nivel' => (int) $n->nivel, 'pai' => $n->pai_codigo, 'natureza' => $cfg['naturezas'][$n->natureza] ?? $n->natureza, 'nome' => $n->nome, 'totalizacao' => $cfg['totalizacoes'][$n->totalizacao] ?? $n->totalizacao,
                'und' => $n->und, 'qtd' => $it ? (float) $it->quantidade : null, 'total' => (float) $n->total, 'ativo' => (bool) $n->ativo, 'conta' => (bool) $n->conta, 'caminho' => $n->caminho];
            if ($n->tipo !== 'SERVICO' || !$it) { continue; }
            $qtd = (float) $it->quantidade;
            $comp = $it->composicao_id ? ($comps[$it->composicao_id] ?? null) : null;
            $ref = $it->fonte === 'SINAPI' ? 'SINAPI ' . $it->sinapi_codigo . ' (' . $o->competencia . '/' . $o->uf . '/' . $o->regime . ')' : ($comp ? $comp->codigo . ' V' . $comp->versao : ($cfg['fontes_preco_item'][$it->fonte] ?? $it->fonte));
            $dir = $qtd * (float) $it->preco_adotado; $bd = $qtd * (float) $it->custo_bdi;
            if (isset($conta[$n->id])) { $direto += $dir; $bdiTot += $bd; }
            $linhasComp[] = ['codigo' => $n->codigo, 'servico' => $n->nome, 'fonte' => $cfg['fontes_preco_item'][$it->fonte] ?? $it->fonte, 'referencia' => $ref, 'und' => $n->und, 'qtd' => $qtd, 'preco_direto' => $it->preco_adotado === null ? null : (float) $it->preco_adotado,
                'bdi_pct' => $it->bdi_pct !== null ? (float) $it->bdi_pct : (float) $o->bdi, 'preco_unit' => (float) $it->preco_unit, 'custo_direto' => round($dir, 2), 'bdi' => round($bd, 2), 'total' => (float) $it->total, 'soma' => isset($conta[$n->id]), 'justificativa' => $it->justificativa];
            if ($it->fonte === 'PROPRIA' && $comp) {
                foreach ($preco->custoComposicao($o, (int) $comp->id)['linhas'] as $l) {
                    $insumos[] = ['codigo' => $n->codigo, 'servico' => $n->nome, 'categoria' => $cfg['categorias_insumo'][$l['categoria']] ?? $l['categoria'], 'insumo' => $l['descricao'], 'und' => $l['unidade'], 'coef' => $l['coeficiente'], 'perda' => $l['perda_pct'],
                        'preco' => $l['preco'], 'origem' => $l['origem'], 'qtd_total' => round($l['coeficiente'] * $qtd, 4), 'custo_total' => round($l['custo'] * $qtd, 2)];
                }
            } elseif ($it->fonte === 'SINAPI' && $it->sinapi_codigo) {
                $rev = (int) ($o->sinapi_revisao ?? 0);
                $base = ['competencia' => $o->competencia, 'uf' => $o->uf, 'regime' => $o->regime, 'revisao' => $rev];
                foreach ($db->table('orc_sinapi_coef')->where($base)->where('comp_codigo', $it->sinapi_codigo)->get() as $c) {
                    $si = $db->table('orc_sinapi_itens')->where($base)->where('tipo', $c->item_tipo)->where('codigo', $c->item_codigo)->first();
                    $pr = $si ? (float) $si->preco : null;
                    $insumos[] = ['codigo' => $n->codigo, 'servico' => $n->nome, 'categoria' => $c->item_tipo, 'insumo' => $c->item_codigo . ' — ' . ($si->descricao ?? ''), 'und' => $si->unidade ?? '', 'coef' => (float) $c->coeficiente, 'perda' => 0.0,
                        'preco' => $pr, 'origem' => 'SINAPI ' . $o->competencia, 'qtd_total' => round((float) $c->coeficiente * $qtd, 4), 'custo_total' => $pr === null ? null : round($pr * (float) $c->coeficiente * $qtd, 2)];
                }
            }
        }
        $linhasQ = [];
        foreach ($quants as $q) {
            $n = $porId[$q->eap_id] ?? null;
            $linhasQ[] = ['eap' => $n ? $n->codigo : '', 'servico' => $n ? $n->nome : '', 'descricao' => $q->descricao, 'local' => $q->localizacao, 'und' => $q->und, 'base' => (float) ($q->qtd_base ?? $q->quantidade), 'perda' => (float) $q->perda_pct, 'final' => (float) $q->quantidade,
                'origem' => $cfg['origens_quantitativo'][$q->origem] ?? $q->origem, 'revisao' => $q->revisao_doc, 'situacao' => $cfg['situacoes_quantitativo'][$q->situacao] ?? $q->situacao, 'formula' => $q->formula, 'memoria' => $q->memoria, 'arquivo' => $q->arquivo_origem,
                'responsavel' => $q->usuario, 'data' => substr((string) $q->updated_at, 0, 10)];
        }
        $linhasL = [];
        foreach ($locais as $l) {
            $n = $porId[$l->eap_id] ?? null;
            $alvo = $l->tipo_local === 'PAVIMENTOS' ? ($est[$l->pav_ini_id] ?? '') . ($l->pav_fim_id && $l->pav_fim_id != $l->pav_ini_id ? ' a ' . ($est[$l->pav_fim_id] ?? '') : '')
                : ($l->tipo_local === 'TIPOLOGIA' ? ($tip[$l->tipologia_id] ?? '') : ($l->tipo_local === 'UNIDADES' ? implode(', ', array_map(function ($i) use ($uni) { return $uni[$i] ?? $i; }, $l->unidades)) : ($est[$l->estrutura_id] ?? '')));
            $linhasL[] = ['eap' => $n ? $n->codigo : '', 'servico' => $n ? $n->nome : '', 'tipo' => $cfg['locais'][$l->tipo_local] ?? $l->tipo_local, 'alvo' => $alvo, 'cobertura' => $cfg['coberturas'][$l->cobertura] ?? $l->cobertura, 'obs' => $l->observacao];
        }
        $linhasV = array_map(function ($v) { return ['severidade' => $v['severidade'] === 'BLOQUEADOR' ? 'Bloqueador' : 'Informativa', 'item' => $v['item'], 'problema' => $v['problema'], 'acao' => $v['acao']]; }, $valid);
        $total = (float) $o->total; $area = (float) $o->area_ref;
        return ['e' => $e, 'o' => $o, 'resumo' => ['total' => $total, 'direto' => round($direto, 2), 'bdi' => round($bdiTot, 2), 'area' => $area, 'm2' => $area > 0 ? round($total / $area, 2) : null,
            'servicos' => count($linhasComp), 'quantitativos' => count($linhasQ), 'bloqueadores' => count(array_filter($valid, function ($v) { return $v['severidade'] === 'BLOQUEADOR'; })), 'informativas' => count(array_filter($valid, function ($v) { return $v['severidade'] !== 'BLOQUEADOR'; })), 'gerado' => date('d/m/Y H:i'), 'usuario' => $this->usuario()],
            'eap' => $linhasEap, 'quant' => $linhasQ, 'comp' => $linhasComp, 'insumos' => $insumos, 'locais' => $linhasL, 'valid' => $linhasV, 'fluxo' => array_map(function ($b) { return ['rotulo' => $b['rotulo'], 'ok' => $b['ok'], 'detalhe' => $b['detalhe']]; }, $bloq)];
    }

    // ------------------------------------------------------------------ Excel
    public function excel(array $d): string
    {
        $o = $d['o']; $r = $d['resumo']; $cfg = config('orcamento');
        $x = new Spreadsheet();
        $aba = function ($titulo, array $cab, array $linhas, array $largs = [], array $fmt = []) use ($x) {
            static $primeira = true;
            $s = $primeira ? $x->getActiveSheet() : $x->createSheet();
            $primeira = false;
            $s->setTitle($titulo);
            foreach ($cab as $i => $c) { $s->setCellValueByColumnAndRow($i + 1, 1, $c); }
            $s->getStyle('A1:' . $s->getHighestColumn() . '1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $s->getStyle('A1:' . $s->getHighestColumn() . '1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('173C5E');
            foreach ($linhas as $ri => $l) { foreach (array_values($l) as $ci => $v) { $s->setCellValueExplicitByColumnAndRow($ci + 1, $ri + 2, $v, is_numeric($v) && !is_string($v) ? \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC : \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING); } }
            foreach ($cab as $i => $c) { $s->getColumnDimensionByColumn($i + 1)->setWidth($largs[$i] ?? 16); }
            foreach ($fmt as $col => $f) { $s->getStyle($col . '2:' . $col . max(2, count($linhas) + 1))->getNumberFormat()->setFormatCode($f); }
            $s->freezePane('A2');
            return $s;
        };
        $b = '#,##0.00'; $q = '#,##0.0000';
        $res = [['Empreendimento', $d['e']->codigo . ' — ' . $d['e']->nome], ['Orçamento', 'V' . $o->versao . ' — ' . ($cfg['situacoes'][$o->situacao] ?? $o->situacao)], ['Competência SINAPI', $o->competencia ?: '—'], ['UF', $o->uf], ['Regime', $cfg['sinapi']['regimes'][$o->regime] ?? $o->regime],
            ['BDI (%)', (float) $o->bdi], ['Encargos (%)', (float) $o->encargos_pct], ['Custo direto (R$)', $r['direto']], ['BDI (R$)', $r['bdi']], ['Total (R$)', $r['total']], ['Área de referência (m²)', $r['area']], ['Custo por m² (R$)', $r['m2']],
            ['Serviços', $r['servicos']], ['Quantitativos', $r['quantitativos']], ['Pendências bloqueadoras', $r['bloqueadores']], ['Pendências informativas', $r['informativas']], ['Gerado em', $r['gerado'] . ' por ' . $r['usuario']]];
        $aba('Resumo', ['Parâmetro', 'Valor'], $res, [30, 60]);
        $aba('EAP', ['Código', 'Nível', 'Item-pai', 'Natureza', 'Item (recuo por nível)', 'Totalização', 'UND', 'Qtd.', 'Total (R$)', 'Situação', 'Soma no total'], array_map(function ($l) {
            return [$l['codigo'], $l['nivel'], $l['pai'], $l['natureza'], str_repeat('    ', max(0, $l['nivel'] - 1)) . $l['nome'], $l['totalizacao'], $l['und'], $l['qtd'], $l['total'], $l['ativo'] ? 'Ativo' : 'Inativo', $l['conta'] ? 'Sim' : 'Não'];
        }, $d['eap']), [22, 7, 16, 18, 52, 24, 7, 14, 16, 10, 12], ['H' => $q, 'I' => $b]);
        $aba('Quantitativos', ['EAP', 'Serviço', 'Descrição', 'Local', 'UND', 'Qtd. base', 'Perda %', 'Qtd. final', 'Origem', 'Revisão', 'Situação', 'Fórmula', 'Memória de cálculo', 'Arquivo', 'Responsável', 'Data'], array_map('array_values', $d['quant']), [18, 34, 34, 22, 7, 14, 9, 14, 22, 10, 12, 30, 50, 24, 20, 12], ['F' => $q, 'H' => $q]);
        $aba('Composições', ['EAP', 'Serviço', 'Fonte', 'Referência', 'UND', 'Qtd.', 'Preço direto', 'BDI %', 'Preço c/ BDI', 'Custo direto', 'BDI (R$)', 'Total', 'Soma', 'Justificativa'], array_map(function ($l) {
            return [$l['codigo'], $l['servico'], $l['fonte'], $l['referencia'], $l['und'], $l['qtd'], $l['preco_direto'], $l['bdi_pct'], $l['preco_unit'], $l['custo_direto'], $l['bdi'], $l['total'], $l['soma'] ? 'Sim' : 'Não', $l['justificativa']];
        }, $d['comp']), [18, 34, 18, 34, 7, 14, 14, 8, 14, 16, 14, 16, 7, 34], ['F' => $q, 'G' => $b, 'I' => $b, 'J' => $b, 'K' => $b, 'L' => $b]);
        $aba('Insumos', ['EAP', 'Serviço', 'Categoria', 'Insumo', 'UND', 'Coeficiente', 'Perda %', 'Preço unit.', 'Origem do preço', 'Qtd. total', 'Custo total'], array_map('array_values', $d['insumos']), [18, 34, 16, 50, 7, 12, 9, 14, 22, 14, 16], ['F' => '#,##0.000000', 'H' => $b, 'J' => $q, 'K' => $b]);
        $aba('EAP × Local', ['EAP', 'Serviço', 'Tipo de local', 'Local', 'Cobertura', 'Observação'], array_map('array_values', $d['locais']), [18, 40, 24, 40, 12, 34]);
        $aba('Validações', ['Severidade', 'Item', 'Problema', 'Ação'], array_map('array_values', $d['valid']), [14, 44, 70, 60]);
        $x->setActiveSheetIndex(0);
        $arq = tempnam(sys_get_temp_dir(), 'orc') . '.xlsx';
        (new Xlsx($x))->save($arq);
        return $arq;
    }

    // ------------------------------------------------------------------ PDF
    private static function e($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
    private static function n($v, int $c = 2): string { return $v === null ? '—' : number_format((float) $v, $c, ',', '.'); }

    public function pdf(array $d): string
    {
        $o = $d['o']; $r = $d['resumo']; $cfg = config('orcamento');
        $h = '<style>body{font-family:sans-serif;font-size:8.5pt;color:#223b58}h1{font-size:22pt;color:#173c5e}h2{font-size:12pt;color:#173c5e;border-bottom:1px solid #d7e2ed;padding-bottom:3px;margin-top:14px}table{width:100%;border-collapse:collapse}th{background:#173c5e;color:#fff;font-size:7.5pt;text-align:left;padding:4px}td{border-bottom:1px solid #e3eaf2;padding:3px 4px;vertical-align:top}.r{text-align:right}.b{font-weight:bold}.cinza{color:#7a8aa0}.red{color:#b42335}.ok{color:#12815b}</style>';
        $h .= '<div style="margin-top:80mm"><h1>Orçamento Executivo e EAP</h1><p style="font-size:14pt">' . self::e($d['e']->codigo . ' — ' . $d['e']->nome) . '</p><p>' . self::e($d['e']->endereco) . '</p><p>Versão V' . (int) $o->versao . ' — ' . self::e($cfg['situacoes'][$o->situacao] ?? $o->situacao) . '</p><p class="cinza">Gerado em ' . self::e($r['gerado']) . ' por ' . self::e($r['usuario']) . '</p></div><pagebreak />';
        $h .= '<h2>Parâmetros e competência SINAPI</h2><table><tbody>';
        foreach ([['Competência SINAPI', $o->competencia ?: '—'], ['UF', $o->uf], ['Regime', $cfg['sinapi']['regimes'][$o->regime] ?? $o->regime], ['BDI', self::n($o->bdi) . '%'], ['Encargos sobre mão de obra', self::n($o->encargos_pct) . '%'], ['Prazo de pagamento / retenção', (int) $o->cond_pgto_dias . ' dias / ' . self::n($o->retencao_pct) . '%'], ['Data-base', $o->data_base ?: '—']] as $l) { $h .= '<tr><td>' . self::e($l[0]) . '</td><td class="b">' . self::e($l[1]) . '</td></tr>'; }
        $h .= '</tbody></table><h2>Resumo executivo</h2><table><tbody>';
        foreach ([['Custo direto', 'R$ ' . self::n($r['direto'])], ['BDI', 'R$ ' . self::n($r['bdi'])], ['Total do orçamento', 'R$ ' . self::n($r['total'])], ['Área de referência', self::n($r['area']) . ' m²'], ['Custo por m²', $r['m2'] === null ? '—' : 'R$ ' . self::n($r['m2'])], ['Serviços / quantitativos', $r['servicos'] . ' / ' . $r['quantitativos']], ['Pendências bloqueadoras / informativas', $r['bloqueadores'] . ' / ' . $r['informativas']]] as $l) { $h .= '<tr><td>' . self::e($l[0]) . '</td><td class="b">' . self::e($l[1]) . '</td></tr>'; }
        $h .= '</tbody></table><h2>EAP hierárquica</h2><table><thead><tr><th>Código</th><th>Item</th><th>Natureza</th><th>Totalização</th><th>UND</th><th class="r">Qtd.</th><th class="r">Total (R$)</th></tr></thead><tbody>';
        foreach ($d['eap'] as $l) {
            $h .= '<tr' . ($l['ativo'] ? '' : ' class="cinza"') . '><td>' . self::e($l['codigo']) . '</td><td style="padding-left:' . (4 + 10 * max(0, $l['nivel'] - 1)) . 'px" class="' . ($l['natureza'] === 'Serviço' || $l['natureza'] === 'Item orçamentário' ? '' : 'b') . '">' . self::e($l['nome']) . ($l['ativo'] ? '' : ' (inativo)') . '</td><td>' . self::e($l['natureza']) . '</td><td>' . self::e($l['totalizacao']) . '</td><td>' . self::e($l['und']) . '</td><td class="r">' . self::n($l['qtd'], 2) . '</td><td class="r">' . self::n($l['total']) . '</td></tr>';
        }
        $h .= '</tbody></table><pagebreak /><h2>Quantitativos</h2><table><thead><tr><th>EAP</th><th>Descrição</th><th>Local</th><th>UND</th><th class="r">Base</th><th class="r">Perda</th><th class="r">Final</th><th>Origem / revisão</th><th>Situação</th></tr></thead><tbody>';
        foreach ($d['quant'] as $l) { $h .= '<tr><td>' . self::e($l['eap']) . '</td><td>' . self::e($l['descricao']) . '</td><td>' . self::e($l['local']) . '</td><td>' . self::e($l['und']) . '</td><td class="r">' . self::n($l['base'], 2) . '</td><td class="r">' . self::n($l['perda']) . '%</td><td class="r b">' . self::n($l['final'], 2) . '</td><td>' . self::e($l['origem'] . ($l['revisao'] ? ' / ' . $l['revisao'] : '')) . '</td><td>' . self::e($l['situacao']) . '</td></tr>'; }
        $h .= '</tbody></table><h2>Custos e BDI por serviço</h2><table><thead><tr><th>EAP</th><th>Serviço</th><th>Fonte / referência</th><th class="r">Qtd.</th><th class="r">Preço direto</th><th class="r">BDI %</th><th class="r">Preço c/ BDI</th><th class="r">Total</th></tr></thead><tbody>';
        foreach ($d['comp'] as $l) { $h .= '<tr><td>' . self::e($l['codigo']) . '</td><td>' . self::e($l['servico']) . ($l['soma'] ? '' : ' <span class="cinza">(não soma)</span>') . '</td><td>' . self::e($l['referencia']) . '</td><td class="r">' . self::n($l['qtd'], 2) . ' ' . self::e($l['und']) . '</td><td class="r">' . self::n($l['preco_direto']) . '</td><td class="r">' . self::n($l['bdi_pct']) . '</td><td class="r">' . self::n($l['preco_unit']) . '</td><td class="r b">' . self::n($l['total']) . '</td></tr>'; }
        $h .= '</tbody></table><h2>Vínculos físicos (EAP × Local)</h2><table><thead><tr><th>EAP</th><th>Serviço</th><th>Tipo de local</th><th>Local</th><th>Cobertura</th></tr></thead><tbody>';
        foreach ($d['locais'] as $l) { $h .= '<tr><td>' . self::e($l['eap']) . '</td><td>' . self::e($l['servico']) . '</td><td>' . self::e($l['tipo']) . '</td><td>' . self::e($l['alvo']) . '</td><td>' . self::e($l['cobertura']) . '</td></tr>'; }
        $h .= '</tbody></table><h2>Pendências</h2><table><thead><tr><th>Severidade</th><th>Item</th><th>Problema</th><th>Ação</th></tr></thead><tbody>';
        foreach ($d['valid'] as $l) { $h .= '<tr><td class="' . ($l['severidade'] === 'Bloqueador' ? 'red b' : 'cinza') . '">' . self::e($l['severidade']) . '</td><td>' . self::e($l['item']) . '</td><td>' . self::e($l['problema']) . '</td><td>' . self::e($l['acao']) . '</td></tr>'; }
        if (!$d['valid']) { $h .= '<tr><td colspan="4" class="ok">Nenhuma pendência.</td></tr>'; }
        $h .= '</tbody></table><pagebreak /><h2>Memória de cálculo dos quantitativos</h2><table><thead><tr><th>EAP</th><th>Descrição</th><th>Fórmula</th><th>Memória</th><th>Arquivo / responsável / data</th></tr></thead><tbody>';
        foreach ($d['quant'] as $l) { $h .= '<tr><td>' . self::e($l['eap']) . '</td><td>' . self::e($l['descricao']) . '</td><td>' . self::e($l['formula']) . '<br><span class="cinza">' . self::n($l['base'], 4) . ' × (1 + ' . self::n($l['perda']) . '%) = ' . self::n($l['final'], 4) . '</span></td><td>' . self::e($l['memoria']) . '</td><td>' . self::e(trim($l['arquivo'] . ' · ' . $l['responsavel'] . ' · ' . $l['data'], ' ·')) . '</td></tr>'; }
        $h .= '</tbody></table>';
        $mpdf = new \Mpdf\Mpdf(['mode' => 'utf-8', 'format' => 'A4-L', 'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 12, 'margin_bottom' => 14, 'tempDir' => sys_get_temp_dir()]);
        $mpdf->SetFooter('SisWerk · Orçamento V' . (int) $o->versao . ' · página {PAGENO} de {nbpg}');
        $mpdf->WriteHTML($h);
        return $mpdf->Output('', 'S');
    }
}

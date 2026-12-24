<?php

namespace App\Services\Orcamento;

use App\Services\Terreno\TerrenoException;

/**
 * Cronograma fisico (por etapa, bloco, pavimento e servico), cronograma financeiro mensal (derivado do avanco fisico e das
 * condicoes de pagamento) e plano de compras e contratacoes (calculado pelo cronograma, descontando recebimentos, pedidos a
 * receber e estoque/reservas informados). Tudo editavel apenas em versao RASCUNHO.
 */
class OrcPlanoService extends OrcBase
{
    // ------------------------------------------------------------------ cronograma fisico
    private function fisicoAberto($o): void
    {
        $this->editavel($o);
        if ($o->fisico_fechado_em) {
            throw new TerrenoException('O cronograma físico está fechado. Reabra-o para alterar.');
        }
    }

    public function salvarFisico(int $empId, int $oid, array $in): int
    {
        $this->exigir('planejar');
        return $this->tx(function () use ($empId, $oid, $in) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->fisicoAberto($o);
            $db = $this->db();
            $no = $db->table('orc_eap')->where('id', (int) ($in['eap_id'] ?? 0))->where('orc_id', $oid)->first();
            $erros = [];
            if (!$no) { $erros[] = 'Informe o item da EAP.'; }
            elseif ($no->tipo === 'EMPREENDIMENTO') { $erros[] = 'Programe etapas, blocos, pavimentos ou serviços (não o item raiz).'; }
            $ini = (string) ($in['inicio'] ?? ''); $fim = (string) ($in['fim'] ?? '');
            if (!$this->dataValida($ini) || !$this->dataValida($fim)) { $erros[] = 'Informe início e fim válidos.'; }
            elseif ($fim < $ini) { $erros[] = 'O fim não pode ser anterior ao início.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $ant = $db->table('orc_cron_fisico')->where('orc_id', $oid)->where('eap_id', $no->id)->first();
            $dados = ['inicio' => $ini, 'fim' => $fim, 'observacao' => $this->txt($in['observacao'] ?? '', 200), 'updated_at' => now()];
            if ($ant) {
                $db->table('orc_cron_fisico')->where('id', $ant->id)->update($dados);
                $id = (int) $ant->id;
            } else {
                $id = (int) $db->table('orc_cron_fisico')->insertGetId($dados + ['orc_id' => $oid, 'eap_id' => $no->id, 'created_at' => now()]);
            }
            $db->table('orc_orcamentos')->where('id', $oid)->update(['financeiro_fechado_em' => null, 'compras_geradas_em' => null, 'updated_at' => now()]);
            $this->registrar($empId, $ant ? 'CRONOGRAMA FÍSICO ALTERADO' : 'CRONOGRAMA FÍSICO INCLUÍDO', $ant, $dados + ['eap' => $no->codigo], null, null, null, $oid);
            return $id;
        });
    }

    public function excluirFisico(int $empId, int $oid, int $id): void
    {
        $this->exigir('excluir');
        $this->tx(function () use ($empId, $oid, $id) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->fisicoAberto($o);
            $c = $this->db()->table('orc_cron_fisico')->where('id', $id)->where('orc_id', $oid)->first();
            if (!$c) { throw new TerrenoException('Lançamento não encontrado.', 404); }
            $this->db()->table('orc_cron_fisico')->where('id', $id)->delete();
            $this->registrar($empId, 'CRONOGRAMA FÍSICO EXCLUÍDO', $c, null, null, null, null, $oid);
        });
    }

    /** Janela de cada servico com valor: propria ou a do ancestral mais proximo. */
    public function janelas(int $oid): array
    {
        $db = $this->db();
        $nos = $db->table('orc_eap')->where('orc_id', $oid)->get()->keyBy('id');
        $cron = $db->table('orc_cron_fisico')->where('orc_id', $oid)->get()->keyBy('eap_id');
        $itens = $db->table('orc_itens')->where('orc_id', $oid)->get();
        $conta = app(OrcEapService::class)->contagem($oid);      // so itens ativos que entram no total (anti dupla contagem)
        $r = []; $desc = [];
        foreach ($itens as $i) {
            $n = $nos[$i->eap_id] ?? null;
            if (!$n || !isset($conta[$n->id])) { continue; }
            $c = null; $x = $n;
            while ($x) {
                if (isset($cron[$x->id])) { $c = $cron[$x->id]; break; }
                $x = $x->pai_id ? ($nos[$x->pai_id] ?? null) : null;
            }
            if ($c) { $r[$i->eap_id] = ['inicio' => $c->inicio, 'fim' => $c->fim, 'total' => (float) $i->total, 'item' => $i, 'no' => $n]; }
            elseif ((float) $i->total > 0 || (float) $i->quantidade > 0) { $desc[] = $n->codigo . ' ' . $n->nome; }
        }
        return ['janelas' => $r, 'descobertos' => $desc];
    }

    /** Valor fisico por mes (distribuicao linear por dia). */
    public function distribuicao(int $oid): array
    {
        $j = $this->janelas($oid);
        $meses = [];
        foreach ($j['janelas'] as $w) {
            if ($w['total'] <= 0) { continue; }
            $ini = strtotime($w['inicio']); $fim = strtotime($w['fim']);
            $dias = (int) round(($fim - $ini) / 86400) + 1;
            $porDia = $w['total'] / $dias;
            $acum = 0.0; $mes = null;
            for ($d = 0; $d < $dias; $d++) {
                $m = date('Y-m', $ini + $d * 86400);
                $meses[$m] = ($meses[$m] ?? 0) + $porDia;
            }
        }
        ksort($meses);
        $tot = 0.0; foreach ($j['janelas'] as $w) { $tot += $w['total']; }
        $soma = array_sum($meses);
        if ($meses && abs($soma - $tot) > 0.0001) {
            $ult = array_keys($meses); $ult = end($ult); $meses[$ult] += ($tot - $soma);
        }
        foreach ($meses as $k => $v) { $meses[$k] = round($v, 2); }
        $dif = round(array_sum($meses) - round($tot, 2), 2);
        if ($meses && $dif != 0) { $ks = array_keys($meses); $meses[end($ks)] = round($meses[end($ks)] - $dif, 2); }
        return ['meses' => $meses, 'descobertos' => $j['descobertos'], 'janelas' => $j['janelas']];
    }

    public function fecharFisico(int $empId, int $oid): void
    {
        $this->exigir('planejar');
        $this->tx(function () use ($empId, $oid) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->fisicoAberto($o);
            $d = $this->distribuicao($oid);
            $erros = [];
            if (!$this->db()->table('orc_cron_fisico')->where('orc_id', $oid)->exists()) { $erros[] = 'O cronograma físico está vazio.'; }
            if ($d['descobertos']) { $erros[] = 'Serviços sem programação (própria ou da etapa/bloco/pavimento superior): ' . implode('; ', array_slice($d['descobertos'], 0, 8)) . (count($d['descobertos']) > 8 ? ' e mais ' . (count($d['descobertos']) - 8) : '') . '.'; }
            if ((float) $o->total <= 0) { $erros[] = 'O orçamento ainda não tem valor: defina quantitativos e preços antes de fechar o cronograma.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $this->db()->table('orc_orcamentos')->where('id', $oid)->update(['fisico_fechado_em' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'CRONOGRAMA FÍSICO FECHADO', null, ['total' => (float) $o->total, 'meses' => count($d['meses'])], null, null, null, $oid);
        });
    }

    public function reabrirFisico(int $empId, int $oid, ?string $just): void
    {
        $this->exigir('planejar');
        $this->tx(function () use ($empId, $oid, $just) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            if (!$o->fisico_fechado_em) { throw new TerrenoException('O cronograma físico já está aberto.'); }
            if (!$just || mb_strlen(trim($just)) < 10) { throw new TerrenoException('Informe a justificativa da reabertura (mínimo de 10 caracteres).'); }
            $this->db()->table('orc_orcamentos')->where('id', $oid)->update(['fisico_fechado_em' => null, 'financeiro_fechado_em' => null, 'compras_geradas_em' => null, 'updated_at' => now()]);
            $this->registrar($empId, 'CRONOGRAMA FÍSICO REABERTO', null, null, trim($just), null, null, $oid);
        });
    }

    // ------------------------------------------------------------------ cronograma financeiro
    public function gerarFinanceiro(int $empId, int $oid): array
    {
        $this->exigir('planejar');
        return $this->tx(function () use ($empId, $oid) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            if (!$o->fisico_fechado_em) { throw new TerrenoException('Feche o cronograma físico antes de gerar o financeiro.'); }
            $d = $this->distribuicao($oid);
            if (!$d['meses']) { throw new TerrenoException('Não há valor distribuído no cronograma físico.'); }
            $meses = array_keys($d['meses']);
            $shift = (int) round($o->cond_pgto_dias / 30);
            $ret = (float) $o->retencao_pct / 100;
            $pag = [];
            $mesAdd = function (string $m, int $n) { return date('Y-m', strtotime($m . '-01 +' . $n . ' month')); };
            foreach ($d['meses'] as $m => $v) {
                $liquido = round($v * (1 - $ret), 2);
                $pm = $mesAdd($m, $shift);
                $pag[$pm] = ($pag[$pm] ?? 0) + $liquido;
            }
            $total = round(array_sum($d['meses']), 2);
            $retido = round($total - array_sum($pag), 2);
            if ($retido != 0) {
                $pm = $mesAdd(end($meses), $shift + ($ret > 0 ? 1 : 0));
                $pag[$pm] = ($pag[$pm] ?? 0) + $retido;
            }
            $todos = array_unique(array_merge($meses, array_keys($pag)));
            sort($todos);
            $db = $this->db();
            $db->table('orc_cron_financeiro')->where('orc_id', $oid)->delete();
            $af = 0.0; $ap = 0.0;
            foreach ($todos as $m) {
                $vf = round($d['meses'][$m] ?? 0, 2); $vp = round($pag[$m] ?? 0, 2);
                $af += $vf; $ap += $vp;
                $db->table('orc_cron_financeiro')->insert(['orc_id' => $oid, 'mes' => $m, 'valor_fisico' => $vf, 'valor_pagamento' => $vp, 'acum_fisico' => round($af, 2), 'acum_pagamento' => round($ap, 2)]);
            }
            $db->table('orc_orcamentos')->where('id', $oid)->update(['financeiro_fechado_em' => null, 'updated_at' => now()]);
            $this->registrar($empId, 'CRONOGRAMA FINANCEIRO GERADO', null, ['meses' => count($todos), 'total' => $total, 'prazo_dias' => (int) $o->cond_pgto_dias, 'retencao_pct' => (float) $o->retencao_pct], null, null, null, $oid);
            return ['message' => 'Cronograma financeiro gerado: ' . count($todos) . ' mês(es), total de R$ ' . number_format($total, 2, ',', '.') . '.'];
        });
    }

    public function fecharFinanceiro(int $empId, int $oid): void
    {
        $this->exigir('planejar');
        $this->tx(function () use ($empId, $oid) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            if (!$o->fisico_fechado_em) { throw new TerrenoException('Feche o cronograma físico primeiro.'); }
            $r = $this->db()->table('orc_cron_financeiro')->where('orc_id', $oid)->selectRaw('COUNT(*) n, SUM(valor_fisico) f, SUM(valor_pagamento) p')->first();
            $erros = [];
            if (!(int) $r->n) { $erros[] = 'Gere o cronograma financeiro antes de fechá-lo.'; }
            else {
                if (abs((float) $r->f - (float) $o->total) > 0.05) { $erros[] = 'O avanço físico mensal (R$ ' . number_format((float) $r->f, 2, ',', '.') . ') não fecha com o total do orçamento (R$ ' . number_format((float) $o->total, 2, ',', '.') . '). Gere novamente.'; }
                if (abs((float) $r->p - (float) $o->total) > 0.05) { $erros[] = 'Os pagamentos previstos (R$ ' . number_format((float) $r->p, 2, ',', '.') . ') não fecham com o total do orçamento.'; }
            }
            if ($erros) { throw new TerrenoException($erros); }
            $this->db()->table('orc_orcamentos')->where('id', $oid)->update(['financeiro_fechado_em' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'CRONOGRAMA FINANCEIRO FECHADO', null, ['total' => (float) $o->total], null, null, null, $oid);
        });
    }

    public function reabrirFinanceiro(int $empId, int $oid, ?string $just): void
    {
        $this->exigir('planejar');
        $this->tx(function () use ($empId, $oid, $just) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            if (!$o->financeiro_fechado_em) { throw new TerrenoException('O cronograma financeiro já está aberto.'); }
            if (!$just || mb_strlen(trim($just)) < 10) { throw new TerrenoException('Informe a justificativa da reabertura (mínimo de 10 caracteres).'); }
            $this->db()->table('orc_orcamentos')->where('id', $oid)->update(['financeiro_fechado_em' => null, 'updated_at' => now()]);
            $this->registrar($empId, 'CRONOGRAMA FINANCEIRO REABERTO', null, null, trim($just), null, null, $oid);
        });
    }

    // ------------------------------------------------------------------ plano de compras e contratacoes
    private function produtoDe($it, $l): ?int
    {
        if ($l['prod'] ?? null) { return (int) $l['prod']; }
        return null;
    }

    public function gerarCompras(int $empId, int $oid): array
    {
        $this->exigir('planejar');
        return $this->tx(function () use ($empId, $oid) {
            $e = $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            if (!$o->fisico_fechado_em) { throw new TerrenoException('O plano de compras é calculado pelo cronograma: feche o cronograma físico primeiro.'); }
            $db = $this->db();
            $preco = app(OrcPrecoService::class);
            $j = $this->janelas($oid);
            $vinc = $db->table('orc_vinculos')->get()->keyBy(function ($v) { return $v->sinapi_tipo . '|' . $v->sinapi_codigo; });
            $linhas = [];
            $add = function ($tipo, $prod, $desc, $und, $mes, $qtd, $valor, $semProd) use (&$linhas) {
                $k = $tipo . '|' . ($prod ?: 0) . '|' . mb_strtolower($desc) . '|' . $und . '|' . $mes;
                if (!isset($linhas[$k])) { $linhas[$k] = ['tipo' => $tipo, 'prod_id' => $prod, 'descricao' => mb_substr($desc, 0, 200), 'unidade' => mb_substr($und, 0, 10), 'mes' => $mes, 'qtd' => 0.0, 'valor' => 0.0, 'sem' => $semProd]; }
                $linhas[$k]['qtd'] += $qtd; $linhas[$k]['valor'] += $valor;
            };
            foreach ($j['janelas'] as $eapId => $w) {
                $i = $w['item'];
                $qtd = (float) $i->quantidade;
                if ($qtd <= 0) { continue; }
                $mes = substr($w['inicio'], 0, 7);
                if ($i->fonte === 'PROPRIA' && $i->composicao_id) {
                    $cc = $preco->custoComposicao($o, (int) $i->composicao_id);
                    foreach ($cc['linhas'] as $l) {
                        $it = $db->table('orc_composicao_itens')->where('id', $l['id'])->first();
                        $q = $l['coeficiente'] * $qtd * (1 + $l['perda_pct'] / 100);
                        $valor = $q * (float) ($l['preco'] ?? 0);
                        $prod = null; $fator = 1.0;
                        if ($it->fonte_preco === 'PRODUTO' && $it->prod_id) { $prod = (int) $it->prod_id; }
                        elseif ($it->fonte_preco === 'SINAPI' && $it->sinapi_codigo) {
                            $v = $vinc[($it->sinapi_tipo ?: 'INSUMO') . '|' . $it->sinapi_codigo] ?? null;
                            if ($v && $v->prod_id) { $prod = (int) $v->prod_id; }
                        }
                        if (in_array($l['categoria'], ['MATERIAL', 'EQUIPAMENTO'], true)) { $add('MATERIAL', $prod, $l['descricao'], $l['unidade'], $mes, $q, $valor, $prod ? 0 : 1); }
                        else { $add('CONTRATACAO', null, $l['descricao'] . ' — ' . $w['no']->nome, $l['unidade'], $mes, $q, $valor, 0); }
                    }
                } else {
                    $prod = $i->fonte === 'COMPRA' && $i->prod_id ? (int) $i->prod_id : null;
                    $add($prod ? 'MATERIAL' : 'CONTRATACAO', $prod, $w['no']->nome, $w['no']->und ?: 'UN', $mes, $qtd, (float) $i->preco_adotado * $qtd, 0);
                }
            }
            // ajustes informados antes de regenerar
            $ajustes = [];
            foreach ($db->table('orc_compras')->where('orc_id', $oid)->where('qtd_ajuste', '>', 0)->get() as $a) {
                $ajustes[$a->tipo . '|' . ($a->prod_id ?: 0) . '|' . mb_strtolower($a->descricao) . '|' . $a->unidade . '|' . $a->mes] = (float) $a->qtd_ajuste;
            }
            $db->table('orc_compras')->where('orc_id', $oid)->delete();
            // estoque/recebimentos e pedidos a receber por produto (centro de custo do empreendimento)
            $pool = [];
            $prods = array_values(array_unique(array_filter(array_map(function ($l) { return $l['prod_id']; }, $linhas))));
            if ($prods && $e->ca_cod) {
                $rec = $db->table('nfc_itens')->where('id_centro_custo', (int) $e->ca_cod)->whereIn('id_prod', $prods)->selectRaw('id_prod, SUM(qtd) q')->groupBy('id_prod')->pluck('q', 'id_prod')->all();
                $ped = $db->table('pedido_items as pi')->join('pedido as p', 'p.id', '=', 'pi.pedido_id')->where('p.id_centro_custo', (int) $e->ca_cod)->whereIn('pi.produto_id', $prods)
                    ->whereRaw("UPPER(COALESCE(p.status,'')) NOT LIKE 'CANCEL%'")->selectRaw('pi.produto_id as pid, SUM(pi.quantidade) as emit, SUM(pi.quantidade_saldo) as sal')->groupBy('pi.produto_id')->get()->keyBy('pid');
                foreach ($prods as $pid) {
                    $pool[$pid] = ['estoque' => (float) ($rec[$pid] ?? 0), 'receber' => (float) ($ped[$pid]->sal ?? 0), 'emitidos' => (float) ($ped[$pid]->emit ?? 0), 'informado' => false];
                }
            }
            uasort($linhas, function ($a, $b) { return strcmp($a['mes'], $b['mes']); });
            $n = 0; $semProd = 0;
            foreach ($linhas as $k => $l) {
                $pid = $l['prod_id'];
                $ajuste = $ajustes[$k] ?? 0.0;
                $bruta = round($l['qtd'], 4);
                $est = 0.0; $rcb = 0.0; $emit = 0.0;
                if ($pid && isset($pool[$pid])) {
                    $faltante = max(0, $bruta - $ajuste);
                    $est = min($faltante, $pool[$pid]['estoque']); $pool[$pid]['estoque'] -= $est; $faltante -= $est;
                    $rcb = min($faltante, $pool[$pid]['receber']); $pool[$pid]['receber'] -= $rcb;
                    if (!$pool[$pid]['informado']) { $emit = $pool[$pid]['emitidos']; $pool[$pid]['informado'] = true; }
                }
                $liq = max(0, round($bruta - $ajuste - $est - $rcb, 4));
                $unit = $bruta > 0 ? $l['valor'] / $bruta : 0;
                $db->table('orc_compras')->insert(['orc_id' => $oid, 'tipo' => $l['tipo'], 'prod_id' => $pid, 'descricao' => $l['descricao'], 'unidade' => $l['unidade'], 'mes' => $l['mes'], 'qtd_bruta' => $bruta, 'qtd_estoque' => round($est, 4),
                    'qtd_pedidos' => round($emit, 4), 'qtd_receber' => round($rcb, 4), 'qtd_ajuste' => $ajuste, 'qtd_liquida' => $liq, 'valor_estimado' => round($liq * $unit, 2), 'sem_produto' => $l['sem']]);
                $n++; $semProd += $l['sem'];
            }
            $db->table('orc_orcamentos')->where('id', $oid)->update(['compras_geradas_em' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'PLANO DE COMPRAS GERADO', null, ['linhas' => $n, 'materiais_sem_produto' => $semProd], null, null, null, $oid);
            return ['message' => 'Plano de compras gerado: ' . $n . ' linha(s)' . ($semProd ? ', ' . $semProd . ' material(is) sem produto cadastrado vinculado' : '') . '.'];
        });
    }

    /** Estoque/reserva informado manualmente (nao existe saldo de estoque no sistema: so recebimentos e pedidos). */
    public function ajustarCompra(int $empId, int $oid, int $cid, $qtd): void
    {
        $this->exigir('planejar');
        $this->tx(function () use ($empId, $oid, $cid, $qtd) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $c = $this->db()->table('orc_compras')->where('id', $cid)->where('orc_id', $oid)->first();
            if (!$c) { throw new TerrenoException('Linha do plano não encontrada.', 404); }
            $q = $this->num($qtd);
            if ($q < 0) { throw new TerrenoException('O estoque/reserva informado não pode ser negativo.'); }
            $this->db()->table('orc_compras')->where('id', $cid)->update(['qtd_ajuste' => $q]);
            $this->registrar($empId, 'PLANO DE COMPRAS AJUSTADO', ['qtd_ajuste' => (float) $c->qtd_ajuste], ['qtd_ajuste' => $q, 'linha' => $c->descricao . ' ' . $c->mes], null, null, null, $oid);
            $this->gerarCompras($empId, $oid);
        });
    }

    /** Pendencias do plano (usado pelo bloqueador). */
    public function problemasCompras($o): array
    {
        $db = $this->db();
        $p = [];
        $n = (int) $db->table('orc_compras')->where('orc_id', $o->id)->count();
        if (!$o->compras_geradas_em || !$n) { return ['O plano de compras ainda não foi gerado.']; }
        if ($o->dados_em && $o->compras_geradas_em < $o->dados_em) { $p[] = 'O plano de compras está desatualizado em relação às alterações do orçamento. Gere-o novamente.'; }
        if ($o->fisico_fechado_em && $o->compras_geradas_em < $o->fisico_fechado_em) { $p[] = 'O plano foi gerado antes do último fechamento do cronograma físico.'; }
        $sem = (int) $db->table('orc_compras')->where('orc_id', $o->id)->where('sem_produto', 1)->count();
        if ($sem) { $p[] = $sem . ' material(is) sem produto cadastrado vinculado (vincule o insumo SINAPI a um produto ou use o produto na composição).'; }
        $neg = (int) $db->table('orc_compras')->where('orc_id', $o->id)->where(function ($w) { $w->where('qtd_liquida', '<', 0)->orWhere('qtd_bruta', '<=', 0); })->count();
        if ($neg) { $p[] = $neg . ' linha(s) com quantidade inválida.'; }
        return $p;
    }
}

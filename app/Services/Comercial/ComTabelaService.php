<?php

namespace App\Services\Comercial;

use App\Services\Terreno\TerrenoException;

/**
 * Tabelas de venda versionadas: rascunho -> em analise -> aprovada -> publicada -> encerrada/substituida. Edicao so em
 * rascunho; versao publicada e imutavel (ajuste = nova versao). Propostas, reservas e contratos ficam vinculados a versao
 * usada na emissao (tabela_id). So uma tabela vigente por empreendimento e finalidade.
 */
class ComTabelaService extends ComBase
{
    private function tabela(int $empId, int $tid, bool $lock = false)
    {
        $q = $this->db()->table('com_tabelas')->where('id', $tid)->where('emp_id', $empId);
        $t = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$t) { throw new TerrenoException('Tabela de vendas não encontrada.', 404); }
        return $t;
    }

    private function editavel($t): void
    {
        if ($t->situacao !== 'RASCUNHO') {
            throw new TerrenoException('A tabela V' . $t->versao . ' está ' . mb_strtolower(config('comercial.situacoes_tabela')[$t->situacao]) . ' e não pode ser alterada. Crie uma nova versão.');
        }
    }

    /** Tabela publicada e dentro da vigencia (hoje) para o empreendimento e a finalidade. */
    /** Tabela publicada e vigente. Sem finalidade informada, aceita qualquer uma (preferindo Venda direta, depois Lançamento e Estoque). */
    public function vigente(int $empId, ?string $finalidade = null)
    {
        $h = date('Y-m-d');
        $q = $this->db()->table('com_tabelas')->where('emp_id', $empId)->where('situacao', 'PUBLICADA')
            ->where(function ($w) use ($h) { $w->whereNull('vigencia_ini')->orWhere('vigencia_ini', '<=', $h); })
            ->where(function ($w) use ($h) { $w->whereNull('vigencia_fim')->orWhere('vigencia_fim', '>=', $h); });
        if ($finalidade !== null) { $q->where('finalidade', $finalidade); }
        else { $q->orderByRaw("FIELD(finalidade, 'VENDA', 'LANCAMENTO', 'ESTOQUE')"); }
        return $q->orderByDesc('versao')->first();
    }

    private function parametros(array $in, $base = null, $emp = null): array
    {
        $erros = [];
        $pct = function ($k, $r, $d = 0) use ($in, $base, &$erros) {
            $v = array_key_exists($k, $in) ? ($in[$k] === '' ? 0.0 : $this->num($in[$k])) : (float) ($base->$k ?? $d);
            if ($v < 0 || $v > 100) { $erros[] = $r . ' deve estar entre 0 e 100%.'; }
            return round($v, 2);
        };
        $p = ['margem_minima' => $pct('margem_minima', 'Margem mínima', $emp->margem_minima ?? 0), 'desconto_max_pct' => $pct('desconto_max_pct', 'Desconto máximo'), 'entrada_min_pct' => $pct('entrada_min_pct', 'Entrada mínima'),
            'comissao_pct' => $pct('comissao_pct', 'Comissão'), 'tributos_pct' => $pct('tributos_pct', 'Tributos'), 'desp_financeiras_pct' => $pct('desp_financeiras_pct', 'Despesas financeiras')];
        $m2 = array_key_exists('preco_m2', $in) ? ($in['preco_m2'] === '' ? 0.0 : $this->num($in['preco_m2'])) : (float) ($base->preco_m2 ?? ($emp->preco_m2 ?? 0));
        if ($m2 < 0) { $erros[] = 'O preço por m² não pode ser negativo.'; }
        $p['preco_m2'] = round($m2, 2);
        foreach (['vigencia_ini', 'vigencia_fim'] as $k) {
            $v = array_key_exists($k, $in) ? ($in[$k] === '' ? null : (string) $in[$k]) : ($base->$k ?? null);
            if ($v !== null && !$this->dataValida($v)) { $erros[] = 'Data inválida em ' . ($k === 'vigencia_ini' ? 'vigência inicial' : 'vigência final') . '.'; }
            $p[$k] = $v;
        }
        if ($p['vigencia_ini'] && $p['vigencia_fim'] && $p['vigencia_fim'] < $p['vigencia_ini']) { $erros[] = 'A vigência final não pode ser anterior à inicial.'; }
        $fin = (string) ($in['finalidade'] ?? ($base->finalidade ?? 'VENDA'));
        if (!isset(config('comercial.finalidades')[$fin])) { $erros[] = 'Finalidade inválida.'; }
        $p['finalidade'] = $fin;
        $p['aprovadores'] = $this->txt($in['aprovadores'] ?? ($base->aprovadores ?? ''), 255);
        $cond = $in['condicoes'] ?? null;
        if (is_array($cond)) {
            $ent = $this->num($cond['entrada_pct'] ?? 0); $chv = $this->num($cond['chaves_pct'] ?? 0);
            if ($ent < 0 || $chv < 0 || $ent + $chv > 100) { $erros[] = 'Entrada e saldo nas chaves não podem passar de 100%.'; }
            $p['condicoes'] = json_encode(['entrada_pct' => $ent, 'mensais' => (int) ($cond['mensais'] ?? 0), 'reforcos' => (int) ($cond['reforcos'] ?? 0), 'chaves_pct' => $chv], JSON_UNESCAPED_UNICODE);
        } elseif ($base) { $p['condicoes'] = $base->condicoes; }
        $ind = $in['indices'] ?? null;
        if (is_array($ind)) {
            $p['indices'] = json_encode(['ate_chaves' => $this->txt($ind['ate_chaves'] ?? '', 30), 'apos_chaves' => $this->txt($ind['apos_chaves'] ?? '', 30), 'juros_apos_pct' => $this->num($ind['juros_apos_pct'] ?? 0)], JSON_UNESCAPED_UNICODE);
        } elseif ($base) { $p['indices'] = $base->indices; }
        if ($erros) { throw new TerrenoException($erros); }
        return $p;
    }

    public function criar(int $empId, array $in): int
    {
        $this->exigir('precificar');
        return $this->tx(function () use ($empId, $in) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            $db = $this->db();
            $p = $this->parametros($in, null, $e);
            if ($db->table('com_tabelas')->where('emp_id', $empId)->where('finalidade', $p['finalidade'])->exists()) {
                throw new TerrenoException('Já existe tabela para esta finalidade. Crie uma nova versão a partir da última.');
            }
            $orc = $db->table('orc_orcamentos')->where('emp_id', $empId)->where('situacao', 'APROVADO')->orderByDesc('versao')->value('id');
            $id = (int) $db->table('com_tabelas')->insertGetId($p + ['emp_id' => $empId, 'versao' => 1, 'situacao' => 'RASCUNHO', 'orc_id' => $orc, 'justificativa' => $this->txt($in['justificativa'] ?? 'Tabela inicial', 2000), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->recalcularInterno($e, $this->tabela($empId, $id));
            $this->registrar($empId, 'TABELA CRIADA', null, ['versao' => 1] + $p, null, null, null, 'TABELA', $id);
            return $id;
        });
    }

    public function novaVersao(int $empId, int $baseId, array $in): int
    {
        $this->exigir('precificar');
        $just = trim((string) ($in['justificativa'] ?? ''));
        if (mb_strlen($just) < 10) { throw new TerrenoException('Informe a justificativa da nova versão (mínimo de 10 caracteres).'); }
        return $this->tx(function () use ($empId, $baseId, $in, $just) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            $db = $this->db();
            $b = $this->tabela($empId, $baseId, true);
            if (in_array($b->situacao, ['RASCUNHO', 'EM_ANALISE'], true)) { throw new TerrenoException('A versão V' . $b->versao . ' ainda está em andamento.'); }
            if ($db->table('com_tabelas')->where('emp_id', $empId)->where('finalidade', $b->finalidade)->whereIn('situacao', ['RASCUNHO', 'EM_ANALISE'])->exists()) { throw new TerrenoException('Já existe uma versão em andamento para esta finalidade.'); }
            $p = $this->parametros($in + ['vigencia_ini' => '', 'vigencia_fim' => ''], $b, $e);
            $rej = array_key_exists('reajuste_geral_pct', $in) ? ($in['reajuste_geral_pct'] === '' ? 0.0 : $this->num($in['reajuste_geral_pct'])) : 0.0;
            if ($rej < -50 || $rej > 100) { throw new TerrenoException('O reajuste geral deve estar entre -50% e 100%.'); }
            $nova = (int) $db->table('com_tabelas')->insertGetId($p + ['emp_id' => $empId, 'versao' => (int) $db->table('com_tabelas')->where('emp_id', $empId)->where('finalidade', $b->finalidade)->max('versao') + 1, 'situacao' => 'RASCUNHO', 'orc_id' => $b->orc_id,
                'reajuste_geral_pct' => $rej, 'base_id' => $b->id, 'justificativa' => mb_substr($just, 0, 2000), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($db->table('com_tabela_regras')->where('tabela_id', $baseId)->get() as $r) {
                $a = (array) $r; unset($a['id']); $a['tabela_id'] = $nova; $db->table('com_tabela_regras')->insert($a);
            }
            foreach ($db->table('com_tabela_itens')->where('tabela_id', $baseId)->get() as $i) {
                $a = (array) $i; unset($a['id']); $a['tabela_id'] = $nova;
                if ($rej != 0 && $i->manual) { $a['preco_final'] = round((float) $i->preco_final * (1 + $rej / 100), 2); }
                $db->table('com_tabela_itens')->insert($a);
            }
            $n = $this->tabela($empId, $nova);
            $this->recalcularInterno($e, $n, $rej);
            $this->registrar($empId, 'TABELA NOVA VERSÃO', ['base' => 'V' . $b->versao], ['versao' => (int) $n->versao, 'reajuste_geral_pct' => $rej], $just, null, null, 'TABELA', $nova);
            return $nova;
        });
    }

    public function salvarParametros(int $empId, int $tid, array $in): void
    {
        $this->exigir('precificar');
        $this->tx(function () use ($empId, $tid, $in) {
            $e = $this->empAcesso($empId);
            $t = $this->tabela($empId, $tid, true);
            $this->editavel($t);
            $in['finalidade'] = $t->finalidade;
            $p = $this->parametros($in, $t, $e);
            unset($p['finalidade']);
            $orc = array_key_exists('orc_id', $in) ? ($in['orc_id'] === '' ? null : (int) $in['orc_id']) : $t->orc_id;
            if ($orc && !$this->db()->table('orc_orcamentos')->where('id', $orc)->where('emp_id', $empId)->whereIn('situacao', ['APROVADO', 'SUPERADO'])->exists()) { throw new TerrenoException('Escolha um orçamento aprovado como referência de custo.'); }
            $this->db()->table('com_tabelas')->where('id', $tid)->update($p + ['orc_id' => $orc, 'updated_at' => now()]);
            $this->recalcularInterno($e, $this->tabela($empId, $tid));
            $this->registrar($empId, 'TABELA PARÂMETROS', $this->diff($t, $p), $p, null, null, null, 'TABELA', $tid);
        });
    }

    // ------------------------------------------------------------------ regras
    public function salvarRegra(int $empId, int $tid, array $in): int
    {
        $this->exigir('precificar');
        return $this->tx(function () use ($empId, $tid, $in) {
            $e = $this->empAcesso($empId);
            $t = $this->tabela($empId, $tid, true);
            $this->editavel($t);
            $cfg = config('comercial');
            $tipo = (string) ($in['tipo'] ?? ''); $modo = (string) ($in['modo'] ?? 'PCT');
            $valor = $this->num($in['valor'] ?? 0);
            if (in_array($tipo, ['PAVIMENTO', 'VAGA_ADICIONAL'], true)) { $modo = 'VALOR'; }
            $erros = [];
            if (!isset($cfg['tipos_regra'][$tipo])) { $erros[] = 'Informe o tipo da regra.'; }
            if (!isset($cfg['modos_regra'][$modo])) { $erros[] = 'Informe o modo (percentual ou valor).'; }
            if ($valor == 0) { $erros[] = 'Informe o valor da regra.'; }
            if ($modo === 'PCT' && abs($valor) > 100) { $erros[] = 'O percentual deve estar entre -100% e 100%.'; }
            $chave = $this->txt($in['chave'] ?? '', 80);
            if (in_array($tipo, ['SOLAR', 'VISTA', 'DIFERENCIAL'], true) && !$chave) { $erros[] = 'Informe a chave (ex.: Norte, vista livre, esquina).'; }
            if ($tipo === 'REDUTOR' && $valor > 0) { $valor = -$valor; }
            if ($erros) { throw new TerrenoException($erros); }
            $dados = ['tipo' => $tipo, 'chave' => $chave, 'modo' => $modo, 'valor' => $valor, 'descricao' => $this->txt($in['descricao'] ?? '', 150), 'updated_at' => now()];
            $db = $this->db();
            if (!empty($in['id'])) {
                if (!$db->table('com_tabela_regras')->where('id', (int) $in['id'])->where('tabela_id', $tid)->exists()) { throw new TerrenoException('Regra não encontrada.', 404); }
                $db->table('com_tabela_regras')->where('id', (int) $in['id'])->update($dados); $id = (int) $in['id'];
            } else { $id = (int) $db->table('com_tabela_regras')->insertGetId($dados + ['tabela_id' => $tid, 'created_at' => now()]); }
            $this->recalcularInterno($e, $this->tabela($empId, $tid));
            $this->registrar($empId, 'TABELA REGRA SALVA', null, $dados, null, null, null, 'TABELA', $tid);
            return $id;
        });
    }

    public function excluirRegra(int $empId, int $tid, int $rid): void
    {
        $this->exigir('excluir');
        $this->tx(function () use ($empId, $tid, $rid) {
            $e = $this->empAcesso($empId);
            $t = $this->tabela($empId, $tid, true);
            $this->editavel($t);
            $r = $this->db()->table('com_tabela_regras')->where('id', $rid)->where('tabela_id', $tid)->first();
            if (!$r) { throw new TerrenoException('Regra não encontrada.', 404); }
            $this->db()->table('com_tabela_regras')->where('id', $rid)->delete();
            $this->recalcularInterno($e, $this->tabela($empId, $tid));
            $this->registrar($empId, 'TABELA REGRA EXCLUÍDA', $r, null, null, null, null, 'TABELA', $tid);
        });
    }

    // ------------------------------------------------------------------ calculo de precos
    public function recalcular(int $empId, int $tid): void
    {
        $this->exigir('precificar');
        $this->tx(function () use ($empId, $tid) {
            $e = $this->empAcesso($empId);
            $t = $this->tabela($empId, $tid, true);
            $this->editavel($t);
            $this->recalcularInterno($e, $t);
            $this->registrar($empId, 'TABELA RECALCULADA', null, null, null, null, null, 'TABELA', $tid);
        });
    }

    /** Custo por unidade: rateio do orcamento aprovado (ou do custo de construcao da viabilidade) pela area total. */
    private function custosPorUnidade($e, $t, $unidades): array
    {
        $db = $this->db();
        $total = 0.0;
        if ($t->orc_id) { $total = (float) $db->table('orc_orcamentos')->where('id', $t->orc_id)->value('total'); }
        if ($total <= 0) { $total = (float) $db->table('emp_viabilidades')->where('emp_id', $e->id)->where('congelada', 1)->orderByDesc('versao')->value('custo_construcao'); }
        $soma = 0.0; foreach ($unidades as $u) { $soma += (float) $u->area_total; }
        $r = [];
        foreach ($unidades as $u) { $r[$u->id] = ($total > 0 && $soma > 0) ? round($total * (float) $u->area_total / $soma, 2) : 0.0; }
        return $r;
    }

    private function recalcularInterno($e, $t, float $reajuste = 0.0): void
    {
        $db = $this->db();
        $unidades = $db->table('emp_unidades')->where('emp_id', $e->id)->orderBy('id')->get();
        $tip = $db->table('emp_tipologias')->where('emp_id', $e->id)->get()->keyBy('id');
        $est = $db->table('emp_estrutura')->where('emp_id', $e->id)->get()->keyBy('id');
        $com = $db->table('com_unidades')->where('emp_id', $e->id)->get()->keyBy('unidade_id');
        $regras = $db->table('com_tabela_regras')->where('tabela_id', $t->id)->get();
        $custos = $this->custosPorUnidade($e, $t, $unidades);
        $itens = $db->table('com_tabela_itens')->where('tabela_id', $t->id)->get()->keyBy('unidade_id');
        $encargos = (float) $t->comissao_pct + (float) $t->tributos_pct + (float) $t->desp_financeiras_pct;
        $vgv = 0.0;
        foreach ($unidades as $u) {
            $it = $itens[$u->id] ?? null;
            $calc = [];
            if ($it && $it->manual) {
                $final = (float) $it->preco_final; $base = (float) $it->preco_base; $aj = round($final - $base, 2);
                $calc = ['manual' => true];
            } else {
                $tp = $u->tipologia_id ? ($tip[$u->tipologia_id] ?? null) : null;
                $base = ($tp && (float) $tp->preco > 0) ? (float) $tp->preco : round((float) $u->area_privativa * (float) $t->preco_m2, 2);
                $calc['base'] = ['origem' => ($tp && (float) $tp->preco > 0) ? 'tipologia ' . $tp->codigo : 'área privativa x preço/m²', 'valor' => $base];
                if ($reajuste != 0 && $it) { $base = round($base * (1 + $reajuste / 100), 2); $calc['reajuste_geral_pct'] = $reajuste; }
                $aj = 0.0; $cu = $com[$u->id] ?? null;
                $pav = $u->estrutura_id ? ($est[$u->estrutura_id] ?? null) : null;
                foreach ($regras as $r) {
                    $v = 0.0; $ok = false;
                    if ($r->tipo === 'PAVIMENTO' && $pav && (int) $pav->ordem > 1) { $v = (float) $r->valor * ((int) $pav->ordem - 1); $ok = true; }
                    elseif ($r->tipo === 'SOLAR' && $u->posicao_solar && mb_stripos($u->posicao_solar, (string) $r->chave) !== false) { $ok = true; }
                    elseif ($r->tipo === 'VISTA' && $cu && $cu->vista && mb_stripos($cu->vista, (string) $r->chave) !== false) { $ok = true; }
                    elseif ($r->tipo === 'DIFERENCIAL' && $cu && $cu->diferenciais && mb_stripos($cu->diferenciais, (string) $r->chave) !== false) { $ok = true; }
                    elseif ($r->tipo === 'VAGA_ADICIONAL') { $pad = (int) $r->chave; $ex = max(0, (int) $u->vagas - $pad); if ($ex > 0) { $v = (float) $r->valor * $ex; $ok = true; } }
                    elseif (in_array($r->tipo, ['ACRESCIMO', 'REDUTOR'], true)) { $ok = true; }
                    if (!$ok) { continue; }
                    if ($r->tipo !== 'PAVIMENTO' && $r->tipo !== 'VAGA_ADICIONAL') { $v = $r->modo === 'PCT' ? $base * (float) $r->valor / 100 : (float) $r->valor; }
                    $aj += $v; $calc['regras'][] = ['tipo' => $r->tipo, 'chave' => $r->chave, 'valor' => round($v, 2)];
                }
                $aj = round($aj, 2); $final = round($base + $aj, 2);
                if ($final < 0) { $final = 0.0; }
            }
            $custo = $custos[$u->id] ?? 0.0;
            $margem = $final > 0 && $custo > 0 ? round(($final - $custo - $final * $encargos / 100) / $final * 100, 2) : null;
            $calc['custo'] = $custo; $calc['encargos_pct'] = $encargos;
            $dados = ['preco_base' => $base, 'ajustes' => $aj, 'preco_final' => $final, 'custo_estimado' => $custo, 'margem_pct' => $margem, 'calculo' => json_encode($calc, JSON_UNESCAPED_UNICODE), 'updated_at' => now()];
            if ($it) { $db->table('com_tabela_itens')->where('id', $it->id)->update($dados); }
            else { $db->table('com_tabela_itens')->insert($dados + ['tabela_id' => $t->id, 'unidade_id' => $u->id, 'manual' => 0, 'created_at' => now()]); }
            $vgv += $final;
        }
        $db->table('com_tabelas')->where('id', $t->id)->update(['vgv' => round($vgv, 2), 'updated_at' => now()]);
    }

    public function definirPrecoManual(int $empId, int $tid, int $unidadeId, array $in): void
    {
        $this->exigir('precificar');
        $this->tx(function () use ($empId, $tid, $unidadeId, $in) {
            $e = $this->empAcesso($empId);
            $t = $this->tabela($empId, $tid, true);
            $this->editavel($t);
            $it = $this->db()->table('com_tabela_itens')->where('tabela_id', $tid)->where('unidade_id', $unidadeId)->first();
            if (!$it) { throw new TerrenoException('Unidade sem item nesta tabela. Recalcule a tabela.', 404); }
            if (!empty($in['restaurar'])) {
                $this->db()->table('com_tabela_itens')->where('id', $it->id)->update(['manual' => 0, 'justificativa' => null]);
                $this->recalcularInterno($e, $this->tabela($empId, $tid));
                $this->registrar($empId, 'PREÇO MANUAL REMOVIDO', ['preco_final' => (float) $it->preco_final], null, null, null, null, 'TABELA', $tid);
                return;
            }
            $preco = $this->num($in['preco'] ?? 0); $just = $this->txt($in['justificativa'] ?? '', 255);
            if ($preco <= 0) { throw new TerrenoException('Informe um preço maior que zero.'); }
            if (!$just || mb_strlen($just) < 10) { throw new TerrenoException('Justifique o preço manual (mínimo de 10 caracteres).'); }
            $this->db()->table('com_tabela_itens')->where('id', $it->id)->update(['manual' => 1, 'preco_final' => round($preco, 2), 'justificativa' => $just]);
            $this->recalcularInterno($e, $this->tabela($empId, $tid));
            $this->registrar($empId, 'PREÇO MANUAL DEFINIDO', ['preco_final' => (float) $it->preco_final], ['preco_final' => round($preco, 2), 'unidade_id' => $unidadeId], $just, null, null, 'TABELA', $tid);
        });
    }

    // ------------------------------------------------------------------ bloqueadores e fluxo de aprovacao
    public function avaliar($t): array
    {
        $db = $this->db();
        $cfg = config('comercial');
        $r = [];
        $item = function ($chave, $ok, $detalhe, $n = null) use (&$r, $cfg) { $r[] = ['chave' => $chave, 'rotulo' => $cfg['bloqueadores_tabela'][$chave], 'ok' => (bool) $ok, 'detalhe' => $detalhe, 'n' => $n === null ? ($ok ? 0 : 1) : (int) $n]; };
        $item('EMP_LIBERADO', $this->liberadoComercial((int) $t->emp_id), $this->liberadoComercial((int) $t->emp_id) ? 'Liberado pela Estruturação' : 'O empreendimento ainda não foi liberado para o Comercial');
        $pend = [];
        if (!$t->vigencia_ini) { $pend[] = 'vigência inicial'; }
        if ((float) $t->margem_minima <= 0) { $pend[] = 'margem mínima'; }
        if ((float) $t->desconto_max_pct < 0) { $pend[] = 'desconto máximo'; }
        $cond = $t->condicoes ? json_decode($t->condicoes, true) : null;
        if (!$cond) { $pend[] = 'condição de pagamento padrão'; }
        $item('PARAMETROS', !$pend, $pend ? 'Faltam: ' . implode(', ', $pend) : 'Parâmetros completos');
        $itens = $db->table('com_tabela_itens as i')->join('emp_unidades as u', 'u.id', '=', 'i.unidade_id')->where('i.tabela_id', $t->id)->get(['i.*', 'u.numero']);
        $nUn = (int) $db->table('emp_unidades')->where('emp_id', $t->emp_id)->count();
        $sem = $itens->filter(function ($i) { return (float) $i->preco_final <= 0; })->pluck('numero')->all();
        $faltam = $nUn - $itens->count();
        $item('UNID_SEM_PRECO', !$sem && $faltam <= 0 && $nUn > 0, $nUn === 0 ? 'O empreendimento não tem unidades' : (($sem || $faltam > 0) ? (count($sem) + max(0, $faltam)) . ' unidade(s) sem preço' . ($sem ? ': ' . implode(', ', array_slice($sem, 0, 8)) : '') : $itens->count() . ' unidade(s) precificadas'), count($sem) + max(0, $faltam));
        $baixa = $itens->filter(function ($i) use ($t) { return $i->margem_pct !== null && (float) $i->margem_pct < (float) $t->margem_minima; })->pluck('numero')->all();
        $item('MARGEM_MINIMA', !$baixa, $baixa ? count($baixa) . ' unidade(s) abaixo de ' . rtrim(rtrim(number_format((float) $t->margem_minima, 2, ',', ''), '0'), ',') . '% (exige alçada de exceção): ' . implode(', ', array_slice($baixa, 0, 8)) : 'Margens dentro do mínimo' . ($itens->whereNotNull('margem_pct')->count() ? '' : ' (sem custo para calcular)'), count($baixa));
        $man = $itens->filter(function ($i) { return $i->manual && (!$i->justificativa || mb_strlen($i->justificativa) < 10); })->pluck('numero')->all();
        $item('PRECO_MANUAL', !$man, $man ? 'Sem justificativa: ' . implode(', ', array_slice($man, 0, 8)) : 'Preços manuais justificados');
        $v = [];
        if ($t->vigencia_ini && $t->vigencia_fim && $t->vigencia_fim < $t->vigencia_ini) { $v[] = 'fim anterior ao início'; }
        if ($t->vigencia_fim && $t->vigencia_fim < date('Y-m-d')) { $v[] = 'tabela já vencida'; }
        $ant = $db->table('com_tabelas')->where('emp_id', $t->emp_id)->where('finalidade', $t->finalidade)->where('situacao', 'PUBLICADA')->where('id', '<>', $t->id)->first();
        if ($ant && $t->vigencia_ini && $ant->vigencia_ini && $t->vigencia_ini <= $ant->vigencia_ini) { $v[] = 'início deve ser posterior ao da V' . $ant->versao . ' vigente (' . $ant->vigencia_ini . ')'; }
        $item('VIGENCIA', !$v, $v ? implode('; ', $v) : 'Vigência válida');
        return $r;
    }

    public function hashConteudo(int $tid): string
    {
        $db = $this->db();
        $t = $db->table('com_tabelas')->where('id', $tid)->first(['emp_id', 'finalidade', 'versao', 'vigencia_ini', 'vigencia_fim', 'preco_m2', 'margem_minima', 'desconto_max_pct', 'entrada_min_pct', 'comissao_pct', 'tributos_pct', 'desp_financeiras_pct', 'condicoes', 'indices', 'orc_id', 'vgv']);
        $pack = ['t' => (array) $t, 'r' => $db->table('com_tabela_regras')->where('tabela_id', $tid)->orderBy('id')->get(['tipo', 'chave', 'modo', 'valor'])->map(function ($x) { return (array) $x; })->all(),
            'i' => $db->table('com_tabela_itens')->where('tabela_id', $tid)->orderBy('unidade_id')->get(['unidade_id', 'preco_base', 'ajustes', 'preco_final', 'custo_estimado', 'manual'])->map(function ($x) { return (array) $x; })->all()];
        return hash('sha256', json_encode($pack, JSON_UNESCAPED_UNICODE));
    }

    public function submeter(int $empId, int $tid): void
    {
        $this->exigir('submeter');
        $this->tx(function () use ($empId, $tid) {
            $e = $this->empAcesso($empId);
            $this->exigirOperavel($e);
            $t = $this->tabela($empId, $tid, true);
            $this->editavel($t);
            $this->recalcularInterno($e, $t);
            $t = $this->tabela($empId, $tid);
            $abertos = array_values(array_filter($this->avaliar($t), function ($b) { return !$b['ok'] && $b['chave'] !== 'MARGEM_MINIMA'; }));
            if ($abertos) { throw new TerrenoException(array_merge(['A tabela tem pendências e não pode ser enviada à análise:'], array_map(function ($b) { return $b['rotulo'] . ' — ' . $b['detalhe']; }, $abertos))); }
            $h = $this->hashConteudo($tid);
            $this->db()->table('com_tabelas')->where('id', $tid)->update(['situacao' => 'EM_ANALISE', 'hash_conteudo' => $h, 'submetido_por' => $this->usuario(), 'submetido_por_id' => auth()->id(), 'submetido_em' => now(), 'motivo_recusa' => null, 'updated_at' => now()]);
            $this->registrar($empId, 'TABELA ENVIADA À ANÁLISE', null, ['versao' => (int) $t->versao, 'vgv' => (float) $t->vgv, 'sha256' => $h], null, null, null, 'TABELA', $tid);
        });
    }

    public function decidir(int $empId, int $tid, string $decisao, ?string $just): void
    {
        $this->exigir('aprovar');
        $this->tx(function () use ($empId, $tid, $decisao, $just) {
            $e = $this->empAcesso($empId);
            $t = $this->tabela($empId, $tid, true);
            if ($t->situacao !== 'EM_ANALISE') { throw new TerrenoException('Só é possível decidir sobre tabelas em análise.'); }
            $just = trim((string) $just);
            if (!in_array($decisao, ['aprovar', 'recusar'], true)) { throw new TerrenoException('Decisão inválida.'); }
            if ($decisao === 'recusar') {
                if (mb_strlen($just) < 10) { throw new TerrenoException('Informe o motivo da recusa (mínimo de 10 caracteres).'); }
                $this->db()->table('com_tabelas')->where('id', $tid)->update(['situacao' => 'RASCUNHO', 'motivo_recusa' => $just, 'updated_at' => now()]);
                $this->registrar($empId, 'TABELA RECUSADA', null, ['versao' => (int) $t->versao], $just, null, null, 'TABELA', $tid);
                return;
            }
            if ((int) $t->submetido_por_id === (int) auth()->id() && !ComPermissao::admin()) { throw new TerrenoException('Quem enviou a tabela à análise não pode aprová-la (segregação de funções).'); }
            $lim = ComPermissao::limite('aprovar');
            if ($lim !== null && (float) $t->vgv > $lim) { throw new TerrenoException('O VGV da tabela (R$ ' . number_format((float) $t->vgv, 2, ',', '.') . ') excede a sua alçada de aprovação (R$ ' . number_format($lim, 2, ',', '.') . ').'); }
            if ($this->hashConteudo($tid) !== $t->hash_conteudo) { throw new TerrenoException('O conteúdo mudou depois do envio. Recuse a tabela e reenvie.'); }
            $abertos = array_values(array_filter($this->avaliar($t), function ($b) { return !$b['ok']; }));
            $margem = array_values(array_filter($abertos, function ($b) { return $b['chave'] === 'MARGEM_MINIMA'; }));
            $outros = array_values(array_filter($abertos, function ($b) { return $b['chave'] !== 'MARGEM_MINIMA'; }));
            if ($outros) { throw new TerrenoException(array_merge(['Há pendências abertas:'], array_map(function ($b) { return $b['rotulo'] . ' — ' . $b['detalhe']; }, $outros))); }
            if ($margem) {
                if (!ComPermissao::pode('excecao')) { throw new TerrenoException('Há unidades com margem abaixo do mínimo: a aprovação exige a alçada de exceção de margem. ' . $margem[0]['detalhe']); }
                if (mb_strlen($just) < 10) { throw new TerrenoException('Aprovar com margem abaixo do mínimo exige justificativa (mínimo de 10 caracteres).'); }
            }
            $this->db()->table('com_tabelas')->where('id', $tid)->update(['situacao' => 'APROVADA', 'aprovado_por' => $this->usuario(), 'aprovado_em' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'TABELA APROVADA', null, ['versao' => (int) $t->versao, 'vgv' => (float) $t->vgv, 'excecao_margem' => (bool) $margem], $just ?: null, null, null, 'TABELA', $tid);
        });
    }

    public function publicar(int $empId, int $tid): void
    {
        $this->exigir('publicar');
        $this->tx(function () use ($empId, $tid) {
            $e = $this->empAcesso($empId);
            $this->exigirOperavel($e);
            $db = $this->db();
            $t = $this->tabela($empId, $tid, true);
            if ($t->situacao !== 'APROVADA') { throw new TerrenoException('Nenhuma tabela pode ser publicada sem aprovação.'); }
            if ($this->hashConteudo($tid) !== $t->hash_conteudo) { throw new TerrenoException('O conteúdo da tabela difere do que foi aprovado. Publicação recusada.'); }
            $vig = array_values(array_filter($this->avaliar($t), function ($b) { return !$b['ok'] && in_array($b['chave'], ['EMP_LIBERADO', 'VIGENCIA'], true); }));
            if ($vig) { throw new TerrenoException(array_merge(['Não é possível publicar:'], array_map(function ($b) { return $b['rotulo'] . ' — ' . $b['detalhe']; }, $vig))); }
            $ant = $db->table('com_tabelas')->where('emp_id', $empId)->where('finalidade', $t->finalidade)->where('situacao', 'PUBLICADA')->where('id', '<>', $tid)->lockForUpdate()->get();
            if ($ant->count() && !config('comercial.permite_tabelas_simultaneas')) {
                foreach ($ant as $a) {
                    $fim = date('Y-m-d', strtotime($t->vigencia_ini . ' -1 day'));
                    $db->table('com_tabelas')->where('id', $a->id)->update(['situacao' => $t->vigencia_ini <= date('Y-m-d') ? 'SUBSTITUIDA' : 'PUBLICADA', 'vigencia_fim' => ($a->vigencia_fim && $a->vigencia_fim < $fim) ? $a->vigencia_fim : $fim, 'updated_at' => now()]);
                    $this->registrar($empId, 'TABELA VIGÊNCIA ENCERRADA POR NOVA VERSÃO', ['situacao' => 'PUBLICADA', 'vigencia_fim' => $a->vigencia_fim], ['vigencia_fim' => $fim, 'por' => 'V' . $t->versao], null, null, null, 'TABELA', (int) $a->id);
                }
            }
            $db->table('com_tabelas')->where('id', $tid)->update(['situacao' => 'PUBLICADA', 'publicado_por' => $this->usuario(), 'publicado_em' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'TABELA PUBLICADA', null, ['versao' => (int) $t->versao, 'vigencia_ini' => $t->vigencia_ini, 'vigencia_fim' => $t->vigencia_fim], null, null, null, 'TABELA', $tid);
        });
    }

    public function encerrar(int $empId, int $tid, ?string $just): void
    {
        $this->exigir('publicar');
        $this->tx(function () use ($empId, $tid, $just) {
            $this->empAcesso($empId);
            $t = $this->tabela($empId, $tid, true);
            if ($t->situacao !== 'PUBLICADA') { throw new TerrenoException('Só é possível encerrar tabelas publicadas.'); }
            if (!$just || mb_strlen(trim($just)) < 10) { throw new TerrenoException('Informe a justificativa do encerramento (mínimo de 10 caracteres).'); }
            $fim = ($t->vigencia_fim && $t->vigencia_fim < date('Y-m-d')) ? $t->vigencia_fim : date('Y-m-d', strtotime('-1 day'));
            $this->db()->table('com_tabelas')->where('id', $tid)->update(['situacao' => 'ENCERRADA', 'vigencia_fim' => $fim, 'updated_at' => now()]);
            $this->registrar($empId, 'TABELA ENCERRADA', ['situacao' => 'PUBLICADA'], ['situacao' => 'ENCERRADA'], trim($just), null, null, 'TABELA', $tid);
        });
    }

    public function excluir(int $empId, int $tid): void
    {
        $this->exigir('excluir');
        $this->tx(function () use ($empId, $tid) {
            $this->empAcesso($empId);
            $db = $this->db();
            $t = $this->tabela($empId, $tid, true);
            $deps = [];
            if ($t->situacao !== 'RASCUNHO') { $deps[] = 'Somente rascunhos podem ser excluídos; versões enviadas, aprovadas ou publicadas ficam preservadas.'; }
            if ($db->table('com_tabelas')->where('base_id', $tid)->exists()) { $deps[] = 'Existe versão criada a partir desta.'; }
            foreach (['com_propostas', 'com_reservas', 'com_contratos'] as $tab) {
                try { if ($db->table($tab)->where('tabela_id', $tid)->exists()) { $deps[] = 'Vinculada a registros de ' . $tab . '.'; } } catch (\Throwable $x) { /* etapa ainda nao instalada */ }
            }
            if ($deps) { throw new TerrenoException(array_merge(['Não é possível excluir a tabela V' . $t->versao . ':'], $deps)); }
            $this->registrar($empId, 'TABELA EXCLUÍDA', ['versao' => (int) $t->versao, 'situacao' => $t->situacao], null, null, null, null, 'TABELA', $tid);
            $db->table('com_tabela_itens')->where('tabela_id', $tid)->delete();
            $db->table('com_tabela_regras')->where('tabela_id', $tid)->delete();
            $db->table('com_tabelas')->where('id', $tid)->delete();
        });
    }
}

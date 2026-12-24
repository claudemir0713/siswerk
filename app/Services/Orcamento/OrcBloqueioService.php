<?php

namespace App\Services\Orcamento;

use App\Services\Terreno\TerrenoException;

/**
 * Bloqueadores do orcamento-base (11), submissao, aprovacao por alcada e congelamento da linha de base.
 */
class OrcBloqueioService extends OrcBase
{
    /** @return array<int,array{chave:string,rotulo:string,ok:bool,detalhe:string}> */
    public function avaliar($o): array
    {
        $db = $this->db();
        $cfg = config('orcamento');
        $r = [];
        $item = function ($chave, $ok, $detalhe, $n = null) use (&$r, $cfg) { $r[] = ['chave' => $chave, 'rotulo' => $cfg['bloqueadores'][$chave], 'ok' => (bool) $ok, 'detalhe' => $detalhe, 'n' => $n === null ? ($ok ? 0 : 1) : (int) $n]; };
        $lista = function (array $x, int $max = 6) { return implode('; ', array_slice($x, 0, $max)) . (count($x) > $max ? ' e mais ' . (count($x) - $max) : ''); };
        $nos = $db->table('orc_eap')->where('orc_id', $o->id)->where('ativo', 1)->get()->keyBy('id');          // itens inativos saem das validacoes
        $locais = $db->table('orc_eap_local')->where('orc_id', $o->id)->pluck('eap_id')->flip()->all();
        $itens = $db->table('orc_itens')->where('orc_id', $o->id)->get()->filter(function ($i) use ($nos) { return isset($nos[$i->eap_id]); })->values();
        $quants = $db->table('orc_quantitativos')->where('orc_id', $o->id)->where('situacao', '!=', 'SUBSTITUIDO')->get()->filter(function ($q) use ($nos) { return isset($nos[$q->eap_id]); })->values();
        $nome = function ($id) use ($nos) { $n = $nos[$id] ?? null; return $n ? $n->codigo . ' ' . $n->nome : '#' . $id; };
        $preco = app(OrcPrecoService::class);
        $qtdPor = $quants->groupBy('eap_id');

        // 1. item sem preco ou composicao
        $sem = [];
        foreach ($itens as $i) {
            if ($i->preco_adotado === null || (float) $i->preco_adotado <= 0) { $sem[] = $nome($i->eap_id); }
        }
        $item('ITEM_SEM_PRECO', $itens->count() > 0 && !$sem, !$itens->count() ? 'A EAP não tem serviços' : ($sem ? count($sem) . ' serviço(s) sem preço: ' . $lista($sem) : $itens->count() . ' serviço(s) precificados'), count($sem));

        // 2. quantitativo sem origem ou memoria (ou servico sem quantitativo)
        $q2 = [];
        foreach ($quants as $q) {
            if (!isset($cfg['origens_quantitativo'][$q->origem]) || !$q->memoria || mb_strlen(trim($q->memoria)) < $cfg['memoria_min']) { $q2[] = $nome($q->eap_id) . ' — ' . $q->descricao; }
        }
        foreach ($itens as $i) {
            if (!isset($qtdPor[$i->eap_id]) || (float) $qtdPor[$i->eap_id]->sum('quantidade') <= 0) { $q2[] = $nome($i->eap_id) . ' — sem quantitativo'; }
        }
        $item('QUANT_SEM_ORIGEM', !$q2, $q2 ? count($q2) . ' pendência(s): ' . $lista($q2) : 'Todos os quantitativos têm origem e memória de cálculo');

        // 3. divergencia entre projeto e orcamento
        $div = [];
        $tol = (float) $cfg['tolerancia_area_pct'];
        foreach ($nos as $n) {
            if (!$n->estrutura_id) { continue; }
            $ref = ($qtdPor[$n->id] ?? collect())->where('referencia', 'AREA_CONSTRUIDA');
            if (!$ref->count()) { continue; }
            $area = (float) $db->table('emp_estrutura')->where('id', $n->estrutura_id)->value('area_construida');
            $orc = (float) $ref->sum('quantidade');
            if ($area > 0 && abs($orc - $area) / $area * 100 > $tol) { $div[] = $nome($n->id) . ': orçamento ' . number_format($orc, 2, ',', '.') . ' m² x projeto ' . number_format($area, 2, ',', '.') . ' m²'; }
        }
        $vinculadas = $nos->pluck('estrutura_id')->filter()->all();
        foreach ($db->table('emp_estrutura')->where('emp_id', $o->emp_id)->whereIn('tipo', ['OBRA', 'BLOCO', 'PAVIMENTO'])->get() as $s) {
            if (!in_array($s->id, $vinculadas)) { $div[] = $s->nome . ' existe na estrutura física e não está na EAP'; }
        }
        $item('DIVERGENCIA_PROJETO', !$div, $div ? count($div) . ' divergência(s): ' . $lista($div) : 'EAP e áreas conferem com a estrutura do projeto', count($div));

        // 4. versao de projeto diferente do pacote aprovado
        $pv = $db->table('prj_pacote_itens')->where('pacote_id', $o->pacote_id)->where('tipo', 'PROJETO')->pluck('versao_id', 'projeto_id')->all();
        $v4 = [];
        foreach ($quants->where('origem', 'PROJETO') as $q) {
            $esp = $pv[$q->projeto_id] ?? null;
            if (!$esp || (int) $esp !== (int) $q->versao_id) {
                $disc = $db->table('emp_projetos')->where('id', $q->projeto_id)->value('disciplina');
                $v4[] = $nome($q->eap_id) . ' usa ' . ($disc ?: 'disciplina') . ' V' . ($db->table('emp_projeto_versoes')->where('id', $q->versao_id)->value('versao') ?: '?') . ', pacote tem ' . ($esp ? 'V' . $db->table('emp_projeto_versoes')->where('id', $esp)->value('versao') : 'nenhuma versão aprovada');
            }
        }
        $item('VERSAO_PROJETO', !$v4, $v4 ? count($v4) . ' quantitativo(s): ' . $lista($v4) : 'Quantitativos de projeto usam as versões do pacote');

        // 5. vinculo SINAPI pendente + 6. composicao incompleta
        $compIds = $itens->where('fonte', 'PROPRIA')->pluck('composicao_id')->filter()->unique()->values()->all();
        $pend = []; $inc = [];
        $vinc = $db->table('orc_vinculos')->get()->keyBy(function ($v) { return $v->sinapi_tipo . '|' . $v->sinapi_codigo; });
        $impOk = $o->competencia && $db->table('orc_sinapi_importacoes')->where(['competencia' => $o->competencia, 'uf' => $o->uf, 'regime' => $o->regime, 'revisao' => (int) ($o->sinapi_revisao ?? 0)])->exists();
        $usaSinapi = false;
        foreach ($compIds as $cid) {
            $c = $db->table('orc_composicoes')->where('id', $cid)->first();
            $rot = $c ? $c->codigo . ' V' . $c->versao : '#' . $cid;
            if ($c && $c->situacao === 'RASCUNHO') { $inc[] = $rot . ' ainda é rascunho'; }
            $cc = $preco->custoComposicao($o, (int) $cid);
            if (!$cc['completa']) { $inc[] = $rot . ': ' . $lista($cc['faltas'], 2); }
            foreach ($db->table('orc_composicao_itens')->where('composicao_id', $cid)->where('fonte_preco', 'SINAPI')->get() as $ci) {
                $usaSinapi = true;
                $v = $vinc[($ci->sinapi_tipo ?: 'INSUMO') . '|' . $ci->sinapi_codigo] ?? null;
                if ($o->exige_vinculo && (!$v || (!$v->dispensado && !$v->prod_id && !$v->unidade_interna))) { $pend[] = 'SINAPI ' . $ci->sinapi_codigo . ' (' . $ci->descricao . ') em ' . $rot; }
            }
        }
        foreach ($itens->where('fonte', 'SINAPI') as $i) {
            $usaSinapi = true;
            $v = $vinc['COMPOSICAO|' . $i->sinapi_codigo] ?? null;
            if ($o->exige_vinculo && (!$v || (!$v->dispensado && !$v->prod_id && !$v->unidade_interna))) { $pend[] = 'Composição SINAPI ' . $i->sinapi_codigo . ' em ' . $nome($i->eap_id); }
        }
        if ($usaSinapi && !$impOk) { $pend[] = 'A competência ' . ($o->competencia ?: '(não definida)') . '/' . $o->uf . '/' . $o->regime . ' não foi importada'; }
        $item('SINAPI_PENDENTE', !$pend, $pend ? count($pend) . ' pendência(s): ' . $lista(array_values(array_unique($pend))) : ($o->exige_vinculo ? 'Vínculos SINAPI em dia' : 'Vínculo SINAPI não exigido neste orçamento'));
        $item('COMPOSICAO_INCOMPLETA', !$inc, $inc ? count($inc) . ' composição(ões): ' . $lista($inc, 4) : 'Composições completas');

        // 7. cronogramas
        $c7 = [];
        if (!$o->fisico_fechado_em) { $c7[] = 'Cronograma físico aberto'; }
        elseif ($o->dados_em && $o->dados_em > $o->fisico_fechado_em) { $c7[] = 'Houve alteração de EAP, quantitativo ou preço depois do fechamento do cronograma físico'; }
        if (!$o->financeiro_fechado_em) { $c7[] = 'Cronograma financeiro aberto'; }
        elseif ($o->fisico_fechado_em && $o->financeiro_fechado_em < $o->fisico_fechado_em) { $c7[] = 'Cronograma financeiro anterior ao último fechamento do físico'; }
        else {
            $f = $db->table('orc_cron_financeiro')->where('orc_id', $o->id)->selectRaw('SUM(valor_pagamento) p, SUM(valor_fisico) f')->first();
            if (abs((float) $f->p - (float) $o->total) > 0.05 || abs((float) $f->f - (float) $o->total) > 0.05) { $c7[] = 'O cronograma financeiro não fecha com o total do orçamento'; }
        }
        $item('CRONOGRAMA', !$c7, $c7 ? implode('; ', $c7) : 'Cronogramas físico e financeiro fechados');

        // 8. EAP sem vinculo com obra, bloco ou servico
        $e8 = [];
        $filhos = $nos->groupBy('pai_id');
        $temServico = function ($id) use (&$temServico, $nos, $filhos) {
            $n = $nos[$id]; if ($n->tipo === 'SERVICO') { return true; }
            foreach ($filhos[$id] ?? [] as $f) { if ($temServico($f->id)) { return true; } }
            return false;
        };
        foreach ($nos as $n) {
            if (in_array($n->tipo, $cfg['eap_exige_vinculo'], true) && !$n->estrutura_id) { $e8[] = $n->codigo . ' ' . $n->nome . ' sem vínculo com a estrutura física'; }
            if ($n->tipo === 'SERVICO') {
                $ok = false; $x = $n->pai_id ? ($nos[$n->pai_id] ?? null) : null;
                if (isset($locais[$n->id])) { $ok = true; }      // vinculado a um local pela matriz EAP x Local
                while (!$ok && $x) { if (in_array($x->tipo, ['OBRA', 'BLOCO', 'PAVIMENTO', 'UNIDADE', 'AREA_COMUM'], true) || isset($locais[$x->id])) { $ok = true; break; } $x = $x->pai_id ? ($nos[$x->pai_id] ?? null) : null; }
                if (!$ok) { $e8[] = $n->codigo . ' ' . $n->nome . ' sem local: fora de obra, bloco, pavimento, unidade ou área comum e sem vínculo na matriz EAP × Local'; }
            } elseif (in_array($n->tipo, ['ETAPA', 'UNIDADE'], true) && !$temServico($n->id)) { $e8[] = $n->codigo . ' ' . $n->nome . ' sem serviços'; }
        }
        if (!$nos->where('tipo', 'SERVICO')->count()) { $e8[] = 'A EAP não tem serviços'; }
        $item('EAP_SEM_VINCULO', !$e8, $e8 ? count($e8) . ' item(ns): ' . $lista($e8) : 'EAP vinculada à estrutura e aos serviços');

        // 9. diferenca contra a viabilidade
        $e = $this->emp((int) $o->emp_id);
        $cmp = app(OrcService::class)->comparativo($e, $o);
        $tolV = (float) $cfg['tolerancia_viabilidade_pct'];
        if ($cmp['dif_viabilidade_pct'] === null) { $item('DIFERENCA_VIABILIDADE', true, 'Sem viabilidade congelada para comparar'); }
        else {
            $dif = $cmp['dif_viabilidade_pct'];
            $just = $o->justificativa_viabilidade && mb_strlen(trim($o->justificativa_viabilidade)) >= 10;
            $item('DIFERENCA_VIABILIDADE', abs($dif) <= $tolV || $just, abs($dif) <= $tolV ? 'Diferença de ' . number_format($dif, 2, ',', '.') . '% dentro da tolerância de ' . $tolV . '%' : ($just ? 'Diferença de ' . number_format($dif, 2, ',', '.') . '% justificada' : 'Diferença de ' . number_format($dif, 2, ',', '.') . '% contra a viabilidade V' . $cmp['viabilidade_versao'] . ' sem justificativa'));
        }

        // 10. plano de compras
        $p10 = app(OrcPlanoService::class)->problemasCompras($o);
        $item('PLANO_COMPRAS', !$p10, $p10 ? implode('; ', $p10) : 'Plano de compras consistente');

        // 11. pendencia critica do pacote executivo
        $pk = $this->pacote((int) $o->pacote_id);
        $p11 = [];
        if (!$pk) { $p11[] = 'Pacote não encontrado'; }
        else {
            if ($pk->situacao !== 'LIBERADO') { $p11[] = 'O pacote V' . $pk->versao . ' está ' . $pk->situacao . ' (crie nova revisão para religar ao pacote liberado)'; }
            foreach ($db->table('prj_pacote_itens')->where('pacote_id', $pk->id)->get(['descricao', 'dados']) as $pi) {
                $d = $pi->dados ? json_decode($pi->dados, true) : [];
                if (!empty($d['pendente']) && !empty($d['obrigatorio'])) { $p11[] = $pi->descricao; }
            }
            if ($o->pacote_hash && $this->hashPacote((int) $pk->id) !== $o->pacote_hash) { $p11[] = 'itens do pacote divergem do vínculo'; }
        }
        $item('PACOTE_PENDENCIA', !$p11, $p11 ? implode('; ', $p11) : 'Pacote V' . $pk->versao . ' liberado e sem pendência crítica');

        // 12. validacoes da EAP e dos quantitativos (as que ja tem bloqueador proprio acima nao sao contadas de novo)
        $v12 = array_values(array_filter(app(OrcValidacaoService::class)->avaliar($o), function ($v) { return $v['severidade'] === 'BLOQUEADOR' && !$v['coberta']; }));
        $item('EAP_QUANT_VALIDACAO', !$v12, $v12 ? count($v12) . ' pendência(s): ' . $lista(array_map(function ($v) { return $v['item'] . ' — ' . $v['problema']; }, $v12)) : 'Unidades, duplicidades, revisões e totalização conferem', count($v12));

        // 13-15. protecoes contra dados inconsistentes de outros modulos (somente leitura; nada e corrigido aqui)
        $ig = app(OrcIntegridadeService::class);
        $cc = $ig->centroCusto((int) $o->emp_id);
        $item('CENTRO_CUSTO', $cc['ok'], $cc['ok'] ? 'Centro de custo ' . ($cc['definitivo'] ?? '—') . ' confirmado em todas as origens' : implode(' ', $cc['problemas']), count($cc['problemas']));
        $ef = $ig->estruturaFisica((int) $o->emp_id);
        $item('ESTRUTURA_FISICA', $ef['ok'], $ef['ok'] ? 'Estrutura física consistente e conforme a configuração preservada' : count($ef['problemas']) . ' inconsistência(s): ' . $lista($ef['problemas'], 4), count($ef['problemas']));
        $ct = $ig->custoTerreno((int) $o->emp_id);
        $item('CUSTO_TERRENO', $ct['ok'], $ct['ok'] ? 'Custo do terreno conferido em todas as origens' : count($ct['divergencias']) . ' divergência(s): ' . $lista($ct['divergencias'], 4), count($ct['divergencias']));
        return $r;
    }

    public function hashConteudo(int $oid): string
    {
        $db = $this->db();
        $o = $db->table('orc_orcamentos')->where('id', $oid)->first(['pacote_id', 'competencia', 'uf', 'regime', 'bdi', 'encargos_pct', 'cond_pgto_dias', 'retencao_pct', 'total']);
        $cod = $db->table('orc_eap')->where('orc_id', $oid)->pluck('codigo', 'id')->all();
        $pack = [
            'o' => (array) $o,
            'eap' => $db->table('orc_eap')->where('orc_id', $oid)->orderBy('codigo')->get(['codigo', 'tipo', 'nome', 'estrutura_id', 'und'])->map(function ($x) { return (array) $x; })->all(),
            'q' => $db->table('orc_quantitativos')->where('orc_id', $oid)->orderBy('id')->get()->map(function ($x) use ($cod) { return [$cod[$x->eap_id] ?? '', $x->descricao, $x->und, (string) $x->quantidade, $x->origem, $x->versao_id, $x->memoria]; })->all(),
            'i' => $db->table('orc_itens')->where('orc_id', $oid)->orderBy('eap_id')->get()->map(function ($x) use ($cod) { return [$cod[$x->eap_id] ?? '', $x->fonte, $x->composicao_id, $x->sinapi_codigo, (string) $x->preco_adotado, (string) $x->bdi_pct, (string) $x->total]; })->all(),
            'cf' => $db->table('orc_cron_fisico')->where('orc_id', $oid)->orderBy('eap_id')->get()->map(function ($x) use ($cod) { return [$cod[$x->eap_id] ?? '', $x->inicio, $x->fim]; })->all(),
            'cn' => $db->table('orc_cron_financeiro')->where('orc_id', $oid)->orderBy('mes')->get(['mes', 'valor_fisico', 'valor_pagamento'])->map(function ($x) { return (array) $x; })->all(),
            'co' => $db->table('orc_compras')->where('orc_id', $oid)->orderBy('id')->get(['tipo', 'descricao', 'mes', 'qtd_bruta', 'qtd_liquida'])->map(function ($x) { return (array) $x; })->all(),
        ];
        return hash('sha256', json_encode($pack, JSON_UNESCAPED_UNICODE));
    }

    public function submeter(int $empId, int $oid): void
    {
        $this->exigir('revisar');
        $this->empAcesso($empId);
        $ig = app(OrcIntegridadeService::class);        // antes da transacao: a auditoria do bloqueio nao pode ser desfeita
        $ig->exigirCentroCusto($empId, 'submeter orçamento');
        $ig->exigirEstrutura($empId, 'submeter orçamento');
        $ig->exigirCustoTerreno($empId, 'submeter orçamento (consolidação econômica)');
        $this->tx(function () use ($empId, $oid) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            app(OrcPrecoService::class)->recalcular($o);
            $o = $this->orc($empId, $oid);
            $abertos = array_values(array_filter($this->avaliar($o), function ($b) { return !$b['ok']; }));
            if ($abertos) {
                throw new TerrenoException(array_merge(['O orçamento tem ' . count($abertos) . ' bloqueador(es) e não pode ser submetido à aprovação:'], array_map(function ($b) { return $b['rotulo'] . ' — ' . $b['detalhe']; }, $abertos)));
            }
            $h = $this->hashConteudo($oid);
            $this->db()->table('orc_orcamentos')->where('id', $oid)->update(['situacao' => 'EM_APROVACAO', 'hash_conteudo' => $h, 'submetido_por' => $this->usuario(), 'submetido_por_id' => auth()->id(), 'submetido_em' => now(), 'updated_at' => now()]);
            $this->db()->table('orc_aprovacoes')->insert(['orc_id' => $oid, 'acao' => 'SUBMETIDO', 'valor' => $o->total, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
            $this->registrar($empId, 'ORÇAMENTO SUBMETIDO', null, ['versao' => $o->versao, 'total' => (float) $o->total, 'sha256' => $h], null, null, null, $oid);
        });
    }

    public function decidir(int $empId, int $oid, string $decisao, ?string $just): void
    {
        $this->exigir('aprovar');
        if ($decisao === 'aprovar') {
            $this->empAcesso($empId);
            $ig = app(OrcIntegridadeService::class);
            $ig->exigirCentroCusto($empId, 'aprovar e congelar linha de base');
            $ig->exigirEstrutura($empId, 'aprovar e congelar linha de base');
            $ig->exigirCustoTerreno($empId, 'aprovação econômica e congelamento da linha de base');
        }
        $this->tx(function () use ($empId, $oid, $decisao, $just) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $db = $this->db();
            if ($o->situacao !== 'EM_APROVACAO') { throw new TerrenoException('Só é possível decidir sobre versões em aprovação.'); }
            if (!in_array($decisao, ['aprovar', 'reprovar'], true)) { throw new TerrenoException('Decisão inválida.'); }
            $just = trim((string) $just);
            if ($decisao === 'reprovar' && mb_strlen($just) < 10) { throw new TerrenoException('Informe o motivo da reprovação (mínimo de 10 caracteres).'); }
            if ($decisao === 'reprovar') {
                $db->table('orc_orcamentos')->where('id', $oid)->update(['situacao' => 'REPROVADO', 'updated_at' => now()]);
                $db->table('orc_aprovacoes')->insert(['orc_id' => $oid, 'acao' => 'REPROVADO', 'valor' => $o->total, 'justificativa' => $just, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
                $this->registrar($empId, 'ORÇAMENTO REPROVADO', null, ['versao' => $o->versao], $just, null, null, $oid);
                return;
            }
            if ((int) $o->submetido_por_id === (int) auth()->id() && !OrcPermissao::admin()) {
                throw new TerrenoException('Quem submeteu o orçamento não pode aprová-lo (segregação de funções).');
            }
            $lim = OrcPermissao::limite('aprovar');
            if ($lim !== null && (float) $o->total > $lim) {
                throw new TerrenoException('O valor do orçamento (R$ ' . number_format((float) $o->total, 2, ',', '.') . ') excede a sua alçada de aprovação (R$ ' . number_format($lim, 2, ',', '.') . ').');
            }
            if ($this->hashConteudo($oid) !== $o->hash_conteudo) { throw new TerrenoException('O conteúdo mudou depois da submissão. Reprove a versão e crie nova revisão.'); }
            $abertos = array_values(array_filter($this->avaliar($o), function ($b) { return !$b['ok']; }));
            if ($abertos) {
                throw new TerrenoException(array_merge(['Há bloqueador(es) abertos:'], array_map(function ($b) { return $b['rotulo'] . ' — ' . $b['detalhe']; }, $abertos)));
            }
            $arv = app(OrcService::class)->arvore($oid);
            $base = [
                'versao' => (int) $o->versao, 'total' => (float) $o->total, 'area_ref' => (float) $o->area_ref, 'custo_m2' => (float) $o->area_ref > 0 ? round((float) $o->total / (float) $o->area_ref, 2) : null,
                'pacote' => ['id' => (int) $o->pacote_id, 'hash' => $o->pacote_hash], 'sinapi' => ['competencia' => $o->competencia, 'uf' => $o->uf, 'regime' => $o->regime], 'bdi' => (float) $o->bdi, 'sha256' => $o->hash_conteudo,
                'eap' => array_map(function ($n) { return ['codigo' => $n->codigo, 'tipo' => $n->tipo, 'nome' => $n->nome, 'total' => $n->total]; }, $arv),
                'cronograma_fisico' => $db->table('orc_cron_fisico')->where('orc_id', $oid)->get(['eap_id', 'inicio', 'fim'])->all(),
                'cronograma_financeiro' => $db->table('orc_cron_financeiro')->where('orc_id', $oid)->orderBy('mes')->get(['mes', 'valor_fisico', 'valor_pagamento'])->all(),
                'aprovado_por' => $this->usuario(), 'aprovado_em' => date('Y-m-d H:i:s'),
            ];
            $db->table('orc_orcamentos')->where('emp_id', $empId)->where('situacao', 'APROVADO')->where('id', '<>', $oid)->update(['situacao' => 'SUPERADO', 'updated_at' => now()]);
            $db->table('orc_orcamentos')->where('id', $oid)->update(['situacao' => 'APROVADO', 'aprovado_por' => $this->usuario(), 'aprovado_em' => now(), 'linha_base' => json_encode($base, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
            $db->table('orc_aprovacoes')->insert(['orc_id' => $oid, 'acao' => 'APROVADO', 'valor' => $o->total, 'justificativa' => $just ?: null, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
            $this->registrar($empId, 'ORÇAMENTO APROVADO — LINHA DE BASE CONGELADA', null, ['versao' => $o->versao, 'total' => (float) $o->total, 'sha256' => $o->hash_conteudo], $just ?: null, null, null, $oid);
        });
    }

    /** Confere se uma versao aprovada continua identica ao conteudo congelado. */
    public function integridade($o): ?bool
    {
        if (!$o->hash_conteudo || !in_array($o->situacao, ['EM_APROVACAO', 'APROVADO', 'SUPERADO'], true)) { return null; }
        return $this->hashConteudo((int) $o->id) === $o->hash_conteudo;
    }
}

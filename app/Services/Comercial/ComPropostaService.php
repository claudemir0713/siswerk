<?php

namespace App\Services\Comercial;

use App\Services\Terreno\TerrenoException;

/**
 * Simulação e proposta. O fluxo financeiro é calculado em CENTAVOS inteiros: a diferença de arredondamento vai para a
 * última parcela, de modo que a soma das parcelas é sempre exatamente o preço proposto (os percentuais ficam
 * armazenados com 4 casas, sem arredondar o total). A proposta fica presa à versão da tabela vigente no momento do envio.
 * Fluxo: rascunho -> calculada -> enviada -> em aprovação -> aprovada | recusada | expirada | cancelada (convertida em reserva: etapa 3).
 */
class ComPropostaService extends ComBase
{
    private function cents($v): int { return (int) round($this->num($v) * 100); }

    private function proposta(int $empId, int $pid, bool $lock = false)
    {
        $q = $this->db()->table('com_propostas')->where('id', $pid)->where('emp_id', $empId);
        $p = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$p) { throw new TerrenoException('Proposta não encontrada.', 404); }
        return $p;
    }

    private function addMeses(string $data, int $meses): string
    {
        $d = new \DateTime($data); $dia = (int) $d->format('j'); $d->modify('first day of this month'); $d->modify('+' . $meses . ' month');
        $d->setDate((int) $d->format('Y'), (int) $d->format('n'), min($dia, (int) $d->format('t')));
        return $d->format('Y-m-d');
    }

    /** Distribui $total (centavos) em $n parcelas; o resto vai para a última. */
    private function ratear(int $total, int $n): array
    {
        if ($n <= 0) { return []; }
        $b = intdiv($total, $n); $r = array_fill(0, $n, $b); $r[$n - 1] += $total - $b * $n;
        return $r;
    }

    private function margem(float $preco, float $custo, float $encargosPct): ?float
    {
        return ($preco > 0 && $custo > 0) ? round(($preco - $custo - $preco * $encargosPct / 100) / $preco * 100, 4) : null;
    }

    /**
     * Motor de cálculo (sem gravar). Devolve preço, desconto, margens, fluxo completo, alçadas exigidas e bloqueios.
     * Bloqueios (erros) não se resolvem por alçada; necessidades (alçadas) se resolvem com aprovação.
     */
    public function calcular(int $empId, array $in): array
    {
        $db = $this->db();
        $cfg = config('comercial');
        $e = $this->emp($empId);
        $bloq = []; $uid = (int) ($in['unidade_id'] ?? 0);
        $un = $db->table('emp_unidades')->where('id', $uid)->where('emp_id', $empId)->first();
        if (!$un) { throw new TerrenoException('Selecione a unidade.'); }
        $linha = $db->table('com_unidades')->where('unidade_id', $uid)->first();
        if (!$linha) { app(ComUnidadeService::class)->sincronizar($empId); $linha = $db->table('com_unidades')->where('unidade_id', $uid)->first(); }
        if ($linha && !in_array($linha->situacao, ['DISPONIVEL', 'EM_PROPOSTA'], true)) { $bloq[] = 'A unidade ' . $un->numero . ' está ' . mb_strtolower($cfg['situacoes_unidade'][$linha->situacao]) . ' e não pode receber proposta.'; }
        $tab = app(ComTabelaService::class)->vigente($empId);
        $it = $tab ? $db->table('com_tabela_itens')->where('tabela_id', $tab->id)->where('unidade_id', $uid)->first() : null;
        if (!$this->liberadoComercial($empId)) { $bloq[] = 'Empreendimento não liberado comercialmente.'; }
        if (!$tab) { $bloq[] = 'Não há tabela de vendas aprovada, publicada e vigente.'; }
        elseif (!$it || (float) $it->preco_final <= 0) { $bloq[] = 'Unidade sem preço na tabela vigente V' . $tab->versao . '.'; }
        if ($bloq) { return ['bloqueios' => $bloq, 'necessidades' => [], 'parcelas' => [], 'ok' => false]; }

        $hoje = date('Y-m-d');
        $tabCond = $tab->condicoes ? json_decode($tab->condicoes, true) : [];
        $tabInd = $tab->indices ? json_decode($tab->indices, true) : [];
        $precoTab = (float) $it->preco_final; $custo = (float) $it->custo_estimado;
        $precoProp = ($in['preco_proposto'] ?? '') === '' ? $precoTab : $this->num($in['preco_proposto']);
        $entPct = ($in['entrada_pct'] ?? '') === '' ? (float) ($tabCond['entrada_pct'] ?? 0) : $this->num($in['entrada_pct']);
        $sinal = ($in['sinal_valor'] ?? '') === '' ? 0.0 : $this->num($in['sinal_valor']);
        $mens = (int) ($in['mensais_qtd'] ?? ($tabCond['mensais'] ?? 0)); $refQtd = (int) ($in['reforcos_qtd'] ?? 0); $refPer = max(1, (int) ($in['reforco_periodo'] ?? 6));
        $refPct = ($in['reforcos_pct'] ?? '') === '' ? 0.0 : $this->num($in['reforcos_pct']);
        $chvPct = ($in['chaves_pct'] ?? '') === '' ? (float) ($tabCond['chaves_pct'] ?? 0) : $this->num($in['chaves_pct']);
        $fin = ($in['financiamento_valor'] ?? '') === '' ? 0.0 : $this->num($in['financiamento_valor']);
        $perm = ($in['permuta_valor'] ?? '') === '' ? 0.0 : $this->num($in['permuta_valor']);
        $car = (int) ($in['carencia_meses'] ?? 0);
        $indAte = $in['indice_ate'] ?? ($tabInd['ate_chaves'] ?? ''); $indApos = $in['indice_apos'] ?? ($tabInd['apos_chaves'] ?? '');
        $juros = ($in['juros_apos_pct'] ?? '') === '' ? (float) ($tabInd['juros_apos_pct'] ?? 0) : $this->num($in['juros_apos_pct']);
        $comPct = ($in['comissao_pct'] ?? '') === '' ? (float) $tab->comissao_pct : $this->num($in['comissao_pct']);
        $validade = (string) ($in['validade'] ?? date('Y-m-d', strtotime('+3 days')));
        $primeiro = (string) ($in['primeiro_vencimento'] ?? date('Y-m-d', strtotime('+30 days')));
        $chaves = (string) ($in['data_chaves'] ?? ($e->conclusao_prevista ?: ''));

        if ($precoProp <= 0) { $bloq[] = 'Informe o preço proposto.'; }
        foreach (['entrada' => $entPct, 'reforços' => $refPct, 'saldo nas chaves' => $chvPct, 'comissão' => $comPct] as $n => $v) { if ($v < 0 || $v > 100) { $bloq[] = 'O percentual de ' . $n . ' deve estar entre 0 e 100.'; } }
        if ($sinal < 0 || $fin < 0 || $perm < 0 || $mens < 0 || $refQtd < 0 || $car < 0) { $bloq[] = 'Valores e quantidades não podem ser negativos.'; }
        if (($refQtd > 0) !== ($refPct > 0)) { $bloq[] = 'Reforços: informe a quantidade e o percentual juntos.'; }
        foreach ([['índice até as chaves', $indAte], ['índice após as chaves', $indApos]] as $x) { if ($x[1] !== '' && !in_array($x[1], $cfg['indices_aceitos'], true)) { $bloq[] = 'O ' . $x[0] . ' "' . $x[1] . '" não está cadastrado.'; } }
        if ($indAte === '' || $indApos === '') { $bloq[] = 'Informe o índice até e após as chaves (ou "Sem correção").'; }
        if (!$this->dataValida($validade) || $validade < $hoje) { $bloq[] = 'A validade da proposta deve ser uma data de hoje em diante.'; }
        if (!$this->dataValida($primeiro) || $primeiro < $hoje) { $bloq[] = 'O primeiro vencimento deve ser uma data de hoje em diante.'; }
        if (($chvPct > 0 || $fin > 0) && !$this->dataValida($chaves)) { $bloq[] = 'Informe a data prevista das chaves (para a parcela nas chaves/financiamento).'; }
        if ($perm > $precoProp) { $bloq[] = 'A permuta não pode ser maior que o preço.'; }
        if ($bloq) { return ['bloqueios' => $bloq, 'necessidades' => [], 'parcelas' => [], 'ok' => false]; }

        $P = (int) round($precoProp * 100); $entC = (int) round($P * $entPct / 100); $sinC = (int) round($sinal * 100);
        $refC = (int) round($P * $refPct / 100); $chvC = (int) round($P * $chvPct / 100); $finC = (int) round($fin * 100); $perC = (int) round($perm * 100);
        if ($sinC > $entC) { $bloq[] = 'O sinal não pode ser maior que a entrada (o sinal faz parte da entrada).'; }
        $menC = $P - $entC - $refC - $chvC - $finC - $perC;
        if ($menC < 0) { $bloq[] = 'As parcelas (entrada, reforços, chaves, financiamento e permuta) excedem o preço.'; }
        if ($menC > 0 && $mens <= 0) { $bloq[] = 'Sobra saldo de R$ ' . number_format($menC / 100, 2, ',', '.') . ' sem parcelas mensais para recebê-lo: o fluxo não fecha em 100%.'; }
        if ($menC == 0 && $mens > 0) { $bloq[] = 'Há parcelas mensais informadas, mas o saldo para elas é zero.'; }
        if ($bloq) { return ['bloqueios' => $bloq, 'necessidades' => [], 'parcelas' => [], 'ok' => false]; }

        $parc = []; $ord = 1;
        $add = function ($tipo, $venc, $c, $ind = null) use (&$parc, &$ord) { if ($c > 0) { $parc[] = ['tipo' => $tipo, 'ordem' => $ord++, 'vencimento' => $venc, 'valor' => $c / 100, 'centavos' => $c, 'indice' => $ind]; } };
        // parcelas que vencem a partir da data das chaves (inclusive a própria parcela das chaves) passam a ser corrigidas pelo índice "após as chaves"
        $indDe = function ($venc) use ($indAte, $indApos, $chaves) {
            $ind = ($chaves && $venc && $venc >= $chaves) ? $indApos : $indAte;
            return $ind !== '' && $ind !== 'Sem correção' ? $ind : null;
        };
        $add('SINAL', $hoje, $sinC);
        $add('ENTRADA', $primeiro, $entC - $sinC, $indAte !== 'Sem correção' ? $indAte : null);
        foreach ($this->ratear($menC, $mens) as $i => $c) { $add('MENSAL', $this->addMeses($primeiro, $car + $i + 1), $c, $indDe($this->addMeses($primeiro, $car + $i + 1))); }
        foreach ($this->ratear($refC, $refQtd) as $i => $c) { $add('REFORCO', $this->addMeses($primeiro, $refPer * ($i + 1)), $c, $indDe($this->addMeses($primeiro, $refPer * ($i + 1)))); }
        $add('CHAVES', $chaves ?: null, $chvC, $indDe($chaves ?: null));
        $add('FINANCIAMENTO', $chaves ?: null, $finC);
        $add('PERMUTA', null, $perC);
        $soma = array_sum(array_column($parc, 'centavos'));
        if ($soma !== $P) { return ['bloqueios' => ['O fluxo não fecha em 100% (diferença de R$ ' . number_format(($P - $soma) / 100, 2, ',', '.') . ').'], 'necessidades' => [], 'parcelas' => [], 'ok' => false]; }

        $descV = round(max(0, $precoTab - $precoProp), 2); $descPct = $precoTab > 0 ? round($descV / $precoTab * 100, 4) : 0.0;
        $enc = fn($com) => $com + (float) $tab->tributos_pct + (float) $tab->desp_financeiras_pct;
        $mAntes = $this->margem($precoTab, $custo, $enc((float) $tab->comissao_pct)); $mDepois = $this->margem($precoProp, $custo, $enc($comPct));
        $lim = $cfg['limites_padrao'];
        $nec = [];
        $nece = function ($tipo, $ref, $prop, $exc) use (&$nec) { if ($exc > 0.00005) { $nec[] = ['tipo' => $tipo, 'referencia' => $ref, 'proposto' => $prop, 'excesso' => round($exc, 4)]; } };
        $nece('DESCONTO', (float) $tab->desconto_max_pct, $descPct, $descPct - (float) $tab->desconto_max_pct);
        if ($mDepois !== null) { $nece('MARGEM', (float) $tab->margem_minima, $mDepois, (float) $tab->margem_minima - $mDepois); }
        $nece('ENTRADA', (float) $tab->entrada_min_pct, $entPct, (float) $tab->entrada_min_pct - $entPct);
        $nece('PRAZO', (float) $lim['mensais_max'], (float) $mens, $mens - $lim['mensais_max']);
        $nece('CARENCIA', (float) $lim['carencia_max_meses'], (float) $car, $car - $lim['carencia_max_meses']);
        $nece('REFORCOS', (float) $lim['reforcos_max_pct'], $refPct, $refPct - $lim['reforcos_max_pct']);
        $nece('SALDO_CHAVES', (float) $lim['chaves_max_pct'], $chvPct, $chvPct - $lim['chaves_max_pct']);
        $nece('JUROS', (float) ($tabInd['juros_apos_pct'] ?? 0), $juros, $juros - (float) ($tabInd['juros_apos_pct'] ?? 0));
        if (($tabInd['ate_chaves'] ?? $indAte) !== $indAte || ($tabInd['apos_chaves'] ?? $indApos) !== $indApos) { $nece('INDICE', 0, 1, 1); }
        if ($perC > 0) { $nece('PERMUTA', 0, round($perC / $P * 100, 4), round($perC / $P * 100, 4)); }
        $nece('COMISSAO', (float) $tab->comissao_pct, $comPct, $comPct - (float) $tab->comissao_pct);

        $semAprov = [];
        foreach ($nec as $n) { $n['aprovadores'] = app(ComAlcadaService::class)->aprovadores($empId, $n['tipo'], $n['excesso']); if (!$n['aprovadores']) { $semAprov[] = $cfg['tipos_alcada'][$n['tipo']]; } }
        return ['ok' => true, 'bloqueios' => [], 'unidade' => ['id' => (int) $un->id, 'numero' => $un->numero], 'tabela_id' => (int) $tab->id, 'tabela_versao' => (int) $tab->versao,
            'preco_tabela' => $precoTab, 'preco_proposto' => round($precoProp, 2), 'desconto_valor' => $descV, 'desconto_pct' => $descPct, 'custo_estimado' => $custo, 'margem_antes' => $mAntes, 'margem_depois' => $mDepois,
            'entrada_pct' => $entPct, 'sinal_valor' => $sinal, 'mensais_qtd' => $mens, 'reforcos_qtd' => $refQtd, 'reforco_periodo' => $refPer, 'reforcos_pct' => $refPct, 'chaves_pct' => $chvPct, 'financiamento_valor' => $fin, 'permuta_valor' => $perm,
            'saldo_financeiro' => ($P - $perC) / 100, 'carencia_meses' => $car, 'indice_ate' => $indAte, 'indice_apos' => $indApos, 'juros_apos_pct' => $juros, 'comissao_pct' => $comPct, 'comissao_valor' => round($P * $comPct / 100) / 100,
            'validade' => $validade, 'primeiro_vencimento' => $primeiro, 'data_chaves' => $chaves ?: null, 'parcelas' => $parc, 'necessidades' => array_map(function ($n) use ($empId) { $n['aprovadores'] = app(ComAlcadaService::class)->aprovadores($empId, $n['tipo'], $n['excesso']); return $n; }, $nec),
            'alertas' => $semAprov ? ['Sem aprovador com alçada suficiente para: ' . implode(', ', $semAprov) . '. Configure as alçadas antes de enviar.'] : [], 'impacto_vgv' => round($precoProp - $precoTab, 2)];
    }

    public function simular(int $empId, array $in): array
    {
        $this->exigir('propor');
        $this->empAcesso($empId);
        return $this->calcular($empId, $in);
    }

    private function numeroProposta(int $empId): string
    {
        $n = (int) $this->db()->table('com_propostas')->where('emp_id', $empId)->count() + 1;
        do { $num = 'PROP-' . $empId . '-' . str_pad((string) $n++, 5, '0', STR_PAD_LEFT); } while ($this->db()->table('com_propostas')->where('numero', $num)->exists());
        return $num;
    }

    public function salvar(int $empId, array $in): int
    {
        $this->exigir('propor');
        return $this->tx(function () use ($empId, $in) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            $db = $this->db();
            $id = (int) ($in['id'] ?? 0);
            $ant = null;
            if ($id) {
                $ant = $this->proposta($empId, $id, true);
                if (!in_array($ant->situacao, ['RASCUNHO', 'CALCULADA'], true)) { throw new TerrenoException('A proposta ' . $ant->numero . ' está ' . mb_strtolower(config('comercial.situacoes_proposta')[$ant->situacao]) . ' e não pode ser alterada. Duplique-a para criar uma nova.'); }
                if (isset($in['versao']) && (int) $in['versao'] !== (int) $ant->versao) { throw new TerrenoException('A proposta foi alterada por outra pessoa. Atualize e tente novamente.', 409); }
            }
            $r = $this->calcular($empId, $in);
            if (!$r['ok']) { throw new TerrenoException(array_merge(['A proposta não pôde ser calculada:'], $r['bloqueios'])); }
            $parts = $in['participantes'] ?? [];
            if (!is_array($parts) || !$parts) { throw new TerrenoException('Informe ao menos um comprador (lead).'); }
            $vistos = []; $leadIds = [];
            foreach ($parts as $p) {
                $lid = (int) ($p['lead_id'] ?? 0); $papel = (string) ($p['papel'] ?? 'COMPRADOR');
                if (!$lid || !$db->table('com_leads')->where('id', $lid)->exists()) { throw new TerrenoException('Participante não encontrado no CRM.'); }
                if (isset($vistos[$lid])) { throw new TerrenoException('O mesmo participante foi informado duas vezes.'); }
                if (!isset(config('comercial.papeis_participante')[$papel])) { throw new TerrenoException('Papel de participante inválido.'); }
                $vistos[$lid] = $papel; $leadIds[] = $lid;
            }
            if (!in_array('COMPRADOR', $vistos, true)) { throw new TerrenoException('Informe ao menos um participante como comprador.'); }
            if (!$ant) { $this->exigirNaoDuplicada($empId, (int) $r['unidade']['id'], $r, array_keys($vistos)); }
            $dados = ['unidade_id' => $r['unidade']['id'], 'tabela_id' => $r['tabela_id'], 'oportunidade_id' => !empty($in['oportunidade_id']) ? (int) $in['oportunidade_id'] : null, 'situacao' => 'CALCULADA', 'validade' => $r['validade'], 'data_chaves' => $r['data_chaves'], 'primeiro_vencimento' => $r['primeiro_vencimento'],
                'preco_tabela' => $r['preco_tabela'], 'preco_proposto' => $r['preco_proposto'], 'desconto_valor' => $r['desconto_valor'], 'desconto_pct' => $r['desconto_pct'], 'custo_estimado' => $r['custo_estimado'], 'margem_antes' => $r['margem_antes'], 'margem_depois' => $r['margem_depois'],
                'entrada_pct' => $r['entrada_pct'], 'sinal_valor' => $r['sinal_valor'], 'mensais_qtd' => $r['mensais_qtd'], 'reforcos_qtd' => $r['reforcos_qtd'], 'reforco_periodo' => $r['reforco_periodo'], 'reforcos_pct' => $r['reforcos_pct'], 'chaves_pct' => $r['chaves_pct'],
                'financiamento_valor' => $r['financiamento_valor'], 'permuta_valor' => $r['permuta_valor'], 'saldo_financeiro' => $r['saldo_financeiro'], 'carencia_meses' => $r['carencia_meses'], 'indice_ate' => $r['indice_ate'], 'indice_apos' => $r['indice_apos'],
                'juros_apos_pct' => $r['juros_apos_pct'], 'comissao_pct' => $r['comissao_pct'], 'comissao_valor' => $r['comissao_valor'], 'observacoes' => $this->txt($in['observacoes'] ?? '', 4000),
                'necessidades' => json_encode($r['necessidades'], JSON_UNESCAPED_UNICODE), 'updated_at' => now()];
            if ($ant) { $db->table('com_propostas')->where('id', $id)->update($dados + ['versao' => (int) $ant->versao + 1]); $db->table('com_proposta_parcelas')->where('proposta_id', $id)->delete(); $db->table('com_proposta_participantes')->where('proposta_id', $id)->delete(); }
            else { $id = (int) $db->table('com_propostas')->insertGetId($dados + ['numero' => $this->numeroProposta($empId), 'emp_id' => $empId, 'criado_por_id' => auth()->id(), 'criado_por' => $this->usuario(), 'versao' => 1, 'created_at' => now()]); }
            foreach ($r['parcelas'] as $p) { $db->table('com_proposta_parcelas')->insert(['proposta_id' => $id, 'tipo' => $p['tipo'], 'ordem' => $p['ordem'], 'vencimento' => $p['vencimento'], 'valor' => $p['valor'], 'indice' => $p['indice']]); }
            foreach ($vistos as $lid => $papel) { $db->table('com_proposta_participantes')->insert(['proposta_id' => $id, 'lead_id' => $lid, 'papel' => $papel, 'participacao_pct' => count($vistos) === 1 ? 100 : (float) ($in['participacoes'][$lid] ?? 0)]); }
            if (!empty($dados['oportunidade_id'])) { $this->avancarOportunidade($empId, (int) $dados['oportunidade_id'], 'SIMULACAO'); }
            $this->registrar($empId, $ant ? 'PROPOSTA ALTERADA' : 'PROPOSTA CRIADA', $ant ? ['preco_proposto' => (float) $ant->preco_proposto] : null, ['preco_proposto' => $r['preco_proposto'], 'tabela' => 'V' . $r['tabela_versao'], 'alcadas' => count($r['necessidades'])], null, null, null, 'PROPOSTA', $id);
            return $id;
        });
    }

    private function avancarOportunidade(int $empId, int $opId, string $etapa): void
    {
        $o = $this->db()->table('com_oportunidades')->where('id', $opId)->where('emp_id', $empId)->first();
        if (!$o) { return; }
        $ordem = array_keys(config('comercial.funil'));
        if (in_array($o->etapa, ['GANHO', 'PERDIDO'], true) || array_search($o->etapa, $ordem) >= array_search($etapa, $ordem)) { return; }
        app(ComCrmService::class)->moverEtapa($empId, $opId, $etapa, [], 'FLUXO:proposta');
    }

    /** Valida os documentos mínimos dos compradores. */
    private function documentos(int $pid): array
    {
        $erros = [];
        foreach ($this->db()->table('com_proposta_participantes as p')->join('com_leads as l', 'l.id', '=', 'p.lead_id')->where('p.proposta_id', $pid)->get(['l.nome', 'l.cpf_cnpj', 'l.telefone', 'l.email', 'p.papel']) as $l) {
            $f = [];
            if (!$l->cpf_cnpj) { $f[] = 'CPF/CNPJ'; }
            if (!$l->telefone && !$l->email) { $f[] = 'telefone ou e-mail'; }
            if ($f) { $erros[] = $l->nome . ' (' . mb_strtolower(config('comercial.papeis_participante')[$l->papel]) . '): falta ' . implode(' e ', $f) . '.'; }
        }
        return $erros;
    }

    /** Envia a proposta. Devolve avisos (ex.: documentos ausentes) que não bloqueiam o envio. */
    public function enviar(int $empId, int $pid): array
    {
        $this->exigir('propor');
        $avisos = [];
        $this->tx(function () use ($empId, $pid, &$avisos) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            $db = $this->db();
            $p = $this->proposta($empId, $pid, true);
            if (!in_array($p->situacao, ['RASCUNHO', 'CALCULADA'], true)) { throw new TerrenoException('Só propostas em rascunho ou calculadas podem ser enviadas.'); }
            app(ComPermutaService::class)->exigirAprovadas($empId, $pid, (float) $p->permuta_valor);
            $doc = $this->documentos($pid);
            if ($doc) { $avisos = $doc; }  // alerta discreto, não bloqueia o envio
            // revalida agora: tabela vigente, preco, unidade e alcadas (a proposta fica presa a versao vigente na emissao)
            $in = (array) $p; $in['preco_proposto'] = $p->preco_proposto; $in['validade'] = $p->validade;
            $r = $this->calcular($empId, $in);
            if (!$r['ok']) { throw new TerrenoException(array_merge(['A proposta não pode ser enviada:'], $r['bloqueios'])); }
            if ($r['alertas']) { throw new TerrenoException($r['alertas']); }
            $db->table('com_propostas')->where('id', $pid)->update(['tabela_id' => $r['tabela_id'], 'preco_tabela' => $r['preco_tabela'], 'preco_proposto' => $r['preco_proposto'], 'desconto_valor' => $r['desconto_valor'], 'desconto_pct' => $r['desconto_pct'], 'custo_estimado' => $r['custo_estimado'],
                'margem_antes' => $r['margem_antes'], 'margem_depois' => $r['margem_depois'], 'necessidades' => json_encode($r['necessidades'], JSON_UNESCAPED_UNICODE)]);
            $db->table('com_proposta_parcelas')->where('proposta_id', $pid)->delete();
            foreach ($r['parcelas'] as $x) { $db->table('com_proposta_parcelas')->insert(['proposta_id' => $pid, 'tipo' => $x['tipo'], 'ordem' => $x['ordem'], 'vencimento' => $x['vencimento'], 'valor' => $x['valor'], 'indice' => $x['indice']]); }
            // unidade: segura como "em proposta" (revalida sob lock)
            $linha = $db->table('com_unidades')->where('unidade_id', $p->unidade_id)->first();
            if ($linha && $linha->situacao === 'DISPONIVEL') { app(ComUnidadeService::class)->transicao($empId, (int) $p->unidade_id, 'EM_PROPOSTA', 'Proposta ' . $p->numero, 'FLUXO:proposta', ['DISPONIVEL']); }
            $sol = $this->usuario();
            foreach ($r['necessidades'] as $n) { $db->table('com_aprovacoes')->insert(['entidade' => 'PROPOSTA', 'entidade_id' => $pid, 'emp_id' => $empId, 'tipo_operacao' => $n['tipo'], 'valor_referencia' => $n['referencia'], 'valor_proposto' => $n['proposto'], 'excesso' => $n['excesso'], 'situacao' => 'PENDENTE', 'solicitante_id' => auth()->id(), 'solicitante' => $sol, 'created_at' => now(), 'updated_at' => now()]); }
            // sem alçadas a proposta fica ENVIADA e espera a aprovação (ou recusa) de quem tem permissão; com alçadas, EM_APROVACAO
            $nova = $r['necessidades'] ? 'EM_APROVACAO' : 'ENVIADA';
            $hash = $this->hashProposta($pid);
            $db->table('com_propostas')->where('id', $pid)->update(['situacao' => $nova, 'hash_conteudo' => $hash, 'enviada_em' => now(), 'aprovada_em' => $nova === 'APROVADA' ? now() : null, 'versao' => (int) $p->versao + 1, 'updated_at' => now()]);
            if ($p->oportunidade_id) { $this->avancarOportunidade($empId, (int) $p->oportunidade_id, 'PROPOSTA'); }
            $this->registrar($empId, $nova === 'ENVIADA' ? 'PROPOSTA ENVIADA (AGUARDA APROVAÇÃO)' : 'PROPOSTA ENVIADA PARA APROVAÇÃO (ALÇADAS)', null, ['tabela' => 'V' . $r['tabela_versao'], 'preco' => $r['preco_proposto'], 'alcadas' => array_column($r['necessidades'], 'tipo'), 'sha256' => $hash], null, null, null, 'PROPOSTA', $pid);
        });
        return $avisos;
    }

    public function hashProposta(int $pid): string
    {
        $db = $this->db();
        $p = $db->table('com_propostas')->where('id', $pid)->first(['emp_id', 'unidade_id', 'tabela_id', 'preco_tabela', 'preco_proposto', 'entrada_pct', 'sinal_valor', 'mensais_qtd', 'reforcos_qtd', 'reforcos_pct', 'chaves_pct', 'financiamento_valor', 'permuta_valor', 'carencia_meses', 'indice_ate', 'indice_apos', 'juros_apos_pct', 'comissao_pct', 'validade']);
        $pack = ['p' => (array) $p, 'c' => $db->table('com_proposta_parcelas')->where('proposta_id', $pid)->orderBy('ordem')->get(['tipo', 'ordem', 'vencimento', 'valor'])->map(function ($x) { return (array) $x; })->all(),
            'pt' => $db->table('com_proposta_participantes')->where('proposta_id', $pid)->orderBy('lead_id')->get(['lead_id', 'papel'])->map(function ($x) { return (array) $x; })->all()];
        return hash('sha256', json_encode($pack, JSON_UNESCAPED_UNICODE));
    }

    public function decidir(int $empId, int $aprovacaoId, string $decisao, ?string $just): void
    {
        $this->exigir('aprovar_proposta');
        $this->tx(function () use ($empId, $aprovacaoId, $decisao, $just) {
            $this->empAcesso($empId);
            $db = $this->db();
            $a = $db->table('com_aprovacoes')->where('id', $aprovacaoId)->where('emp_id', $empId)->where('entidade', 'PROPOSTA')->lockForUpdate()->first();
            if (!$a) { throw new TerrenoException('Solicitação de aprovação não encontrada.', 404); }
            $p = $this->proposta($empId, (int) $a->entidade_id, true);
            if ($a->situacao !== 'PENDENTE' || $p->situacao !== 'EM_APROVACAO') { throw new TerrenoException('Esta solicitação já foi decidida ou a proposta não está em aprovação.'); }
            if (!in_array($decisao, ['aprovar', 'recusar'], true)) { throw new TerrenoException('Decisão inválida.'); }
            $just = trim((string) $just);
            if (mb_strlen($just) < 10) { throw new TerrenoException('Informe a justificativa da decisão (mínimo de 10 caracteres).'); }
            $uid = (int) auth()->id();
            if (config('comercial.segregacao_aprovacao') && (int) $p->criado_por_id === $uid && !in_array($uid, config('comercial.administradores', []), true)) { throw new TerrenoException('Quem preparou a proposta não pode aprová-la (segregação de funções).'); }
            if (!app(ComAlcadaService::class)->podeAprovar($empId, $a->tipo_operacao, (float) $a->excesso, $uid)) { throw new TerrenoException('Você não tem alçada para aprovar "' . config('comercial.tipos_alcada')[$a->tipo_operacao] . '" com este valor.'); }
            if ($this->hashProposta((int) $p->id) !== $p->hash_conteudo) { throw new TerrenoException('O conteúdo da proposta mudou depois do envio. Cancele e crie nova proposta.'); }
            $db->table('com_aprovacoes')->where('id', $aprovacaoId)->update(['situacao' => $decisao === 'aprovar' ? 'APROVADA' : 'RECUSADA', 'aprovador_id' => $uid, 'aprovador' => $this->usuario(), 'decidida_em' => now(), 'justificativa' => $just, 'updated_at' => now()]);
            $this->registrar($empId, 'ALÇADA ' . ($decisao === 'aprovar' ? 'APROVADA' : 'RECUSADA') . ': ' . $a->tipo_operacao, ['valor_proposto' => (float) $a->valor_proposto, 'referencia' => (float) $a->valor_referencia], ['decisao' => $decisao], $just, null, null, 'PROPOSTA', (int) $p->id);
            if ($decisao === 'recusar') {
                $db->table('com_aprovacoes')->where('entidade', 'PROPOSTA')->where('entidade_id', $p->id)->where('situacao', 'PENDENTE')->update(['situacao' => 'CANCELADA', 'updated_at' => now()]);
                $db->table('com_propostas')->where('id', $p->id)->update(['situacao' => 'RECUSADA', 'motivo' => $just, 'versao' => (int) $p->versao + 1, 'updated_at' => now()]);
                $this->liberarUnidade($empId, (int) $p->unidade_id, (int) $p->id);
                $this->registrar($empId, 'PROPOSTA RECUSADA', null, null, $just, null, null, 'PROPOSTA', (int) $p->id);
                return;
            }
            if (!$db->table('com_aprovacoes')->where('entidade', 'PROPOSTA')->where('entidade_id', $p->id)->where('situacao', 'PENDENTE')->exists()) {
                $db->table('com_propostas')->where('id', $p->id)->update(['situacao' => 'APROVADA', 'aprovada_em' => now(), 'versao' => (int) $p->versao + 1, 'updated_at' => now()]);
                $this->registrar($empId, 'PROPOSTA APROVADA', null, ['alcadas' => $db->table('com_aprovacoes')->where('entidade', 'PROPOSTA')->where('entidade_id', $p->id)->count()], null, null, null, 'PROPOSTA', (int) $p->id);
            }
        });
    }

    /** Decisão final da proposta enviada sem alçadas: aprovar (segue para reserva e contrato) ou recusar (libera a unidade). */
    public function decidirFinal(int $empId, int $pid, string $decisao, ?string $just): void
    {
        $this->exigir('aprovar_proposta');
        $this->tx(function () use ($empId, $pid, $decisao, $just) {
            $this->empAcesso($empId);
            $db = $this->db();
            $p = $this->proposta($empId, $pid, true);
            if ($p->situacao !== 'ENVIADA') { throw new TerrenoException('Só propostas enviadas e sem alçadas pendentes podem ser aprovadas ou recusadas aqui. Situação atual: ' . mb_strtolower(config('comercial.situacoes_proposta')[$p->situacao] ?? $p->situacao) . '.'); }
            if (!in_array($decisao, ['aprovar', 'recusar'], true)) { throw new TerrenoException('Decisão inválida.'); }
            $just = trim((string) $just);
            if ($decisao === 'recusar' && mb_strlen($just) < 10) { throw new TerrenoException('Informe o motivo da recusa (mínimo de 10 caracteres).'); }
            $uid = (int) auth()->id();
            if (config('comercial.segregacao_aprovacao') && (int) $p->criado_por_id === $uid && !in_array($uid, config('comercial.administradores', []), true)) { throw new TerrenoException('Quem preparou a proposta não pode aprová-la (segregação de funções).'); }
            if ($db->table('com_aprovacoes')->where('entidade', 'PROPOSTA')->where('entidade_id', $pid)->where('situacao', 'PENDENTE')->exists()) { throw new TerrenoException('Há alçadas pendentes: decida cada uma na lista de alçadas.'); }
            if ($this->hashProposta($pid) !== $p->hash_conteudo) { throw new TerrenoException('O conteúdo da proposta mudou depois do envio. Cancele e crie nova proposta.'); }
            if ($decisao === 'aprovar') {
                $db->table('com_propostas')->where('id', $pid)->update(['situacao' => 'APROVADA', 'aprovada_em' => now(), 'versao' => (int) $p->versao + 1, 'updated_at' => now()]);
                $this->registrar($empId, 'PROPOSTA APROVADA', ['situacao' => 'ENVIADA'], ['situacao' => 'APROVADA'], $just !== '' ? $just : null, null, null, 'PROPOSTA', $pid);
            } else {
                $db->table('com_propostas')->where('id', $pid)->update(['situacao' => 'RECUSADA', 'motivo' => $just, 'versao' => (int) $p->versao + 1, 'updated_at' => now()]);
                $this->liberarUnidade($empId, (int) $p->unidade_id, $pid);
                $this->registrar($empId, 'PROPOSTA RECUSADA', ['situacao' => 'ENVIADA'], ['situacao' => 'RECUSADA'], $just, null, null, 'PROPOSTA', $pid);
            }
        });
    }

    /** Barra uma proposta nova idêntica a outra ainda aberta (rascunho/calculada) da mesma unidade e dos mesmos compradores: evita gravar duas vezes sem querer. */
    private function exigirNaoDuplicada(int $empId, int $unidadeId, array $r, array $leadIds): void
    {
        $num = ['preco_proposto', 'entrada_pct', 'sinal_valor', 'mensais_qtd', 'reforcos_qtd', 'reforco_periodo', 'reforcos_pct', 'chaves_pct', 'financiamento_valor', 'permuta_valor', 'carencia_meses', 'juros_apos_pct', 'comissao_pct'];
        $txt = ['indice_ate', 'indice_apos', 'data_chaves'];
        $assina = function ($f, array $leads) use ($num, $txt) {
            $a = [];
            foreach ($num as $k) { $a[$k] = number_format((float) ($f[$k] ?? 0), 4, '.', ''); }
            foreach ($txt as $k) { $a[$k] = (string) ($f[$k] ?? ''); }
            sort($leads);
            return md5(json_encode([$a, $leads]));
        };
        $nova = $assina($r, $leadIds);
        $db = $this->db();
        foreach ($db->table('com_propostas')->where('emp_id', $empId)->where('unidade_id', $unidadeId)->whereIn('situacao', ['RASCUNHO', 'CALCULADA'])->get() as $o) {
            $leads = $db->table('com_proposta_participantes')->where('proposta_id', $o->id)->pluck('lead_id')->map(function ($x) { return (int) $x; })->all();
            if ($assina((array) $o, $leads) === $nova) { throw new TerrenoException('Já existe a proposta ' . $o->numero . ' com as mesmas condições para esta unidade e este comprador. Abra-a (ou use Alterar) em vez de criar outra.', 409); }
        }
    }

    /** Proposta a que uma solicitação de alçada pertence. */
    public function propostaDaAprovacao(int $empId, int $aprovacaoId): int
    {
        return (int) $this->db()->table('com_aprovacoes')->where('id', $aprovacaoId)->where('emp_id', $empId)->where('entidade', 'PROPOSTA')->value('entidade_id');
    }

    /**
     * Proposta aprovada = cliente vai comprar: reserva a unidade na hora (vencimento padrão), sem passo manual.
     * Só roda se a proposta está APROVADA e quem aprovou pode reservar; qualquer falha vira aviso e a aprovação continua valendo.
     * Devolve ['reserva' => número|null, 'avisos' => [...]].
     */
    public function reservarAposAprovacao(int $empId, int $pid): array
    {
        $db = $this->db();
        $p = $db->table('com_propostas')->where('id', $pid)->where('emp_id', $empId)->first(['situacao']);
        if (!$p || $p->situacao !== 'APROVADA') { return ['reserva' => null, 'avisos' => []]; }
        if (!ComPermissao::pode('reservar')) { return ['reserva' => null, 'avisos' => ['Sem permissão para reservar: use o botão "Reservar unidade" da proposta.']]; }
        try {
            $rid = app(ComReservaService::class)->criar($empId, ['proposta_id' => $pid]);
            return ['reserva' => (string) $db->table('com_reservas')->where('id', $rid)->value('numero'), 'reserva_id' => $rid, 'avisos' => []];
        } catch (TerrenoException $e) {
            $msg = $e->erros(); array_unshift($msg, 'A proposta foi aprovada, mas a unidade não pôde ser reservada agora:');
            return ['reserva' => null, 'avisos' => $msg];
        }
    }

    /** Exclui de vez uma proposta criada sem querer. Só vale para propostas que não seguram a unidade nem têm reserva, contrato ou permuta. */
    public function excluir(int $empId, int $pid): void
    {
        $this->exigir('propor');
        $this->tx(function () use ($empId, $pid) {
            $this->empAcesso($empId);
            $db = $this->db();
            $p = $this->proposta($empId, $pid, true);
            if (!in_array($p->situacao, ['RASCUNHO', 'CALCULADA', 'CANCELADA', 'RECUSADA', 'EXPIRADA'], true)) { throw new TerrenoException('A proposta está ' . mb_strtolower(config('comercial.situacoes_proposta')[$p->situacao] ?? $p->situacao) . '. Cancele a proposta antes de excluí-la.'); }
            foreach (['com_reservas' => 'reserva', 'com_contratos' => 'contrato', 'com_permutas' => 'permuta'] as $t => $nome) {
                if ($db->table($t)->where('proposta_id', $pid)->exists()) { throw new TerrenoException('A proposta tem ' . $nome . ' vinculada e não pode ser excluída.'); }
            }
            $db->table('com_proposta_parcelas')->where('proposta_id', $pid)->delete();
            $db->table('com_proposta_participantes')->where('proposta_id', $pid)->delete();
            $db->table('com_aprovacoes')->where('entidade', 'PROPOSTA')->where('entidade_id', $pid)->delete();
            $db->table('com_oportunidades')->where('proposta_id', $pid)->update(['proposta_id' => null]);
            $db->table('com_propostas')->where('id', $pid)->delete();
            $this->liberarUnidade($empId, (int) $p->unidade_id, $pid);
            $this->registrar($empId, 'PROPOSTA EXCLUÍDA', ['numero' => $p->numero, 'situacao' => $p->situacao, 'preco' => (float) $p->preco_proposto], null, null, null, null, 'PROPOSTA', $pid);
        });
    }

    private function liberarUnidade(int $empId, int $unidadeId, int $exceto): void
    {
        $db = $this->db();
        $outras = $db->table('com_propostas')->where('unidade_id', $unidadeId)->where('id', '<>', $exceto)->whereIn('situacao', config('comercial.propostas_abertas'))->exists();
        if ($outras) { return; }
        $l = $db->table('com_unidades')->where('unidade_id', $unidadeId)->first();
        if ($l && $l->situacao === 'EM_PROPOSTA') { app(ComUnidadeService::class)->transicao($empId, $unidadeId, 'DISPONIVEL', 'Sem propostas abertas', 'FLUXO:proposta', ['EM_PROPOSTA']); }
    }

    public function cancelar(int $empId, int $pid, ?string $motivo): void
    {
        $this->exigir('propor');
        $this->tx(function () use ($empId, $pid, $motivo) {
            $this->empAcesso($empId);
            $p = $this->proposta($empId, $pid, true);
            if (in_array($p->situacao, ['CONVERTIDA', 'CANCELADA', 'EXPIRADA', 'RECUSADA'], true)) { throw new TerrenoException('A proposta já está ' . mb_strtolower(config('comercial.situacoes_proposta')[$p->situacao]) . '.'); }
            if (!$motivo || mb_strlen(trim($motivo)) < 10) { throw new TerrenoException('Informe o motivo do cancelamento (mínimo de 10 caracteres).'); }
            $this->db()->table('com_aprovacoes')->where('entidade', 'PROPOSTA')->where('entidade_id', $pid)->where('situacao', 'PENDENTE')->update(['situacao' => 'CANCELADA', 'updated_at' => now()]);
            $this->db()->table('com_propostas')->where('id', $pid)->update(['situacao' => 'CANCELADA', 'motivo' => trim($motivo), 'versao' => (int) $p->versao + 1, 'updated_at' => now()]);
            $this->liberarUnidade($empId, (int) $p->unidade_id, $pid);
            $this->registrar($empId, 'PROPOSTA CANCELADA', ['situacao' => $p->situacao], null, trim($motivo), null, null, 'PROPOSTA', $pid);
        });
    }

    /** Cria nova proposta (rascunho) a partir de outra, para alterar condições depois de enviada, recusada ou expirada. */
    public function duplicar(int $empId, int $pid): int
    {
        $this->exigir('propor');
        $db = $this->db();
        $p = $this->proposta($empId, $pid);
        $in = (array) $p; $in['id'] = null; $in['validade'] = date('Y-m-d', strtotime('+3 days')); $in['primeiro_vencimento'] = max($p->primeiro_vencimento, date('Y-m-d'));
        $in['participantes'] = $db->table('com_proposta_participantes')->where('proposta_id', $pid)->get(['lead_id', 'papel'])->map(function ($x) { return (array) $x; })->all();
        unset($in['versao']);
        return $this->salvar($empId, $in);
    }

    /** Expira propostas vencidas e devolve a unidade. Chamada pelo comando comercial:expirar-propostas e na leitura. */
    public function expirarVencidas(?int $empId = null): int
    {
        $db = $this->db(); $n = 0;
        $q = $db->table('com_propostas')->whereIn('situacao', ['CALCULADA', 'ENVIADA', 'EM_APROVACAO', 'APROVADA'])->where('validade', '<', date('Y-m-d'));
        if ($empId) { $q->where('emp_id', $empId); }
        foreach ($q->get() as $p) {
            try {
                $this->tx(function () use ($p, &$n) {
                    $x = $this->db()->table('com_propostas')->where('id', $p->id)->lockForUpdate()->first();
                    if (!in_array($x->situacao, ['CALCULADA', 'ENVIADA', 'EM_APROVACAO', 'APROVADA'], true) || $x->validade >= date('Y-m-d')) { return; }
                    $this->db()->table('com_aprovacoes')->where('entidade', 'PROPOSTA')->where('entidade_id', $x->id)->where('situacao', 'PENDENTE')->update(['situacao' => 'CANCELADA', 'updated_at' => now()]);
                    $this->db()->table('com_propostas')->where('id', $x->id)->update(['situacao' => 'EXPIRADA', 'versao' => (int) $x->versao + 1, 'updated_at' => now()]);
                    $this->liberarUnidade((int) $x->emp_id, (int) $x->unidade_id, (int) $x->id);
                    $this->registrar((int) $x->emp_id, 'PROPOSTA EXPIRADA', ['validade' => $x->validade], null, null, null, null, 'PROPOSTA', (int) $x->id, 'JOB');
                    $n++;
                });
            } catch (\Throwable $e) { report($e); }
        }
        return $n;
    }

    /** Revalidação exigida antes de converter em reserva (etapa 3): tabela, preço, unidade, validade e alçadas. */
    public function revalidar(int $empId, int $pid): array
    {
        $db = $this->db(); $p = $this->proposta($empId, $pid); $b = [];
        if ($p->situacao !== 'APROVADA') { $b[] = 'A proposta não está aprovada.'; }
        if ($p->validade < date('Y-m-d')) { $b[] = 'A proposta está vencida: gere uma nova com a tabela vigente.'; }
        $tab = app(ComTabelaService::class)->vigente($empId);
        if (!$tab) { $b[] = 'Não há tabela vigente.'; }
        elseif ((int) $tab->id !== (int) $p->tabela_id) { $b[] = 'A tabela vigente mudou (V' . $tab->versao . '): a proposta precisa ser revalidada.'; }
        else { $it = $db->table('com_tabela_itens')->where('tabela_id', $tab->id)->where('unidade_id', $p->unidade_id)->first(); if (!$it || abs((float) $it->preco_final - (float) $p->preco_tabela) > 0.005) { $b[] = 'O preço da unidade mudou na tabela.'; } }
        $l = $db->table('com_unidades')->where('unidade_id', $p->unidade_id)->first();
        if (!$l || !in_array($l->situacao, ['EM_PROPOSTA', 'DISPONIVEL'], true)) { $b[] = 'A unidade não está mais disponível.'; }
        if ($db->table('com_aprovacoes')->where('entidade', 'PROPOSTA')->where('entidade_id', $pid)->where('situacao', '<>', 'APROVADA')->exists()) { $b[] = 'Há alçadas pendentes ou recusadas.'; }
        if ($this->hashProposta($pid) !== $p->hash_conteudo) { $b[] = 'O conteúdo diverge do que foi aprovado.'; }
        return $b;
    }

    public function listar(int $empId): array
    {
        $this->expirarVencidas($empId);
        $db = $this->db();
        $ps = $db->table('com_propostas as p')->join('emp_unidades as u', 'u.id', '=', 'p.unidade_id')->where('p.emp_id', $empId)->orderByDesc('p.id')->limit(300)->get(['p.*', 'u.numero as unidade_numero']);
        $ids = $ps->pluck('id')->all() ?: [0];
        $parc = $db->table('com_proposta_parcelas')->whereIn('proposta_id', $ids)->orderBy('ordem')->get()->groupBy('proposta_id');
        $part = $db->table('com_proposta_participantes as x')->join('com_leads as l', 'l.id', '=', 'x.lead_id')->whereIn('x.proposta_id', $ids)->get(['x.proposta_id', 'x.lead_id', 'x.papel', 'l.nome'])->groupBy('proposta_id');
        $apr = $db->table('com_aprovacoes')->where('entidade', 'PROPOSTA')->whereIn('entidade_id', $ids)->orderBy('id')->get()->groupBy('entidade_id');
        $tabs = $db->table('com_tabelas')->where('emp_id', $empId)->pluck('versao', 'id')->all();
        foreach ($ps as $p) {
            $p->parcelas = ($parc[$p->id] ?? collect())->values()->all(); $p->participantes = ($part[$p->id] ?? collect())->values()->all(); $p->aprovacoes = ($apr[$p->id] ?? collect())->values()->all();
            $p->necessidades = $p->necessidades ? json_decode($p->necessidades, true) : []; $p->tabela_versao = $tabs[$p->tabela_id] ?? null;
        }
        return $ps->all();
    }
}

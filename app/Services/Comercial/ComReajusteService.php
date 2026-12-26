<?php

namespace App\Services\Comercial;

use App\Services\Financeiro\FinReceberService;
use App\Services\Terreno\TerrenoException;

/**
 * Reajuste contratual em duas fases e memória de cálculo.
 *  - Fase 1 (até o evento de transição): índice, competência-base, periodicidade, defasagem, proporcionalidade e arredondamento da regra.
 *  - Fase 2 (após o evento): outro índice + taxa adicional (juros) com modalidade EXPLÍCITA e validada pelo Jurídico.
 * A transição NÃO usa a data prevista da obra: só o evento registrado (entrega efetiva das chaves, Habite-se...). O valor original
 * da parcela nunca é alterado; cada cálculo definitivo é uma linha nova com a memória completa (chave idempotente).
 * Índice ausente bloqueia o cálculo definitivo; estimativa só em simulação.
 */
class ComReajusteService extends ComBase
{
    private function contrato(int $empId, int $cid)
    {
        $c = $this->db()->table('com_contratos')->where('id', $cid)->where('emp_id', $empId)->first();
        if (!$c) { throw new TerrenoException('Contrato não encontrado.', 404); }
        return $c;
    }

    private function mes(string $d): string { return substr($d, 0, 7); }

    public function regra(int $cid)
    {
        return $this->db()->table('com_reajuste_regras')->where('contrato_id', $cid)->where('situacao', 'VIGENTE')->orderByDesc('versao')->first();
    }

    /** Sugestão de regra a partir do contrato (índices e juros da proposta). */
    public function regraPadrao($c): array
    {
        return ['indice_ate' => $c->indice_ate && $c->indice_ate !== 'Sem correção' ? $c->indice_ate : null, 'competencia_base' => !empty($c->competencia_base) ? (string) $c->competencia_base : $this->mes($this->db()->table('com_propostas')->where('id', $c->proposta_id)->value('created_at') ?: date('Y-m-d')), 'periodicidade' => 'MENSAL', 'defasagem_meses' => 0, 'dia_aplicacao' => 1,
            'proporcionalidade' => 'NENHUMA', 'arredondamento' => 'CENTAVOS', 'indice_pendente' => 'BLOQUEAR', 'indice_apos' => $c->indice_apos && $c->indice_apos !== 'Sem correção' ? $c->indice_apos : null, 'juros_pct' => (float) $c->juros_apos_pct, 'juros_base' => 'MENSAL', 'juros_modalidade' => null,
            'saldo_sujeito' => 'PARCELAS_ABRANGIDAS', 'defasagem2_meses' => 0, 'multa_pct' => 0, 'mora_pct_mes' => 0,
            'piso_zero' => 0, 'transicao_pos_chaves' => 'VENCIMENTO', 'janela_fase2' => 'DEFASADA', 'mora_modalidade' => 'SIMPLES', 'corrige_futuras' => 0];
    }

    public function salvarRegra(int $empId, int $cid, array $in): int
    {
        $this->exigir('reajustar');
        return $this->tx(function () use ($empId, $cid, $in) {
            $this->empAcesso($empId);
            $db = $this->db(); $cfg = config('comercial');
            $c = $this->contrato($empId, $cid);
            if ($c->situacao !== 'ATIVO') { throw new TerrenoException('A regra de reajuste vale para contratos ativos.'); }
            $ant = $this->regra($cid);
            $erros = [];
            $ind1 = ($in['indice_ate'] ?? '') === '' ? null : (string) $in['indice_ate']; $ind2 = ($in['indice_apos'] ?? '') === '' ? null : (string) $in['indice_apos'];
            foreach ([$ind1, $ind2] as $x) { if ($x !== null && !$db->table('com_indices')->where('codigo', $x)->where('ativo', 1)->exists()) { $erros[] = 'O índice "' . $x . '" não está cadastrado ou está inativo.'; } }
            $comp = (string) ($in['competencia_base'] ?? '');
            if ($ind1 && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $comp)) { $erros[] = 'Informe a competência-base (AAAA-MM) do índice até as chaves.'; }
            $per = (string) ($in['periodicidade'] ?? 'MENSAL'); if (!isset($cfg['periodicidades_reajuste'][$per])) { $erros[] = 'Periodicidade inválida.'; }
            $prop = (string) ($in['proporcionalidade'] ?? 'NENHUMA'); if (!isset($cfg['proporcionalidades'][$prop])) { $erros[] = 'Proporcionalidade inválida.'; }
            $arr = (string) ($in['arredondamento'] ?? 'CENTAVOS'); if (!isset($cfg['arredondamentos'][$arr])) { $erros[] = 'Arredondamento inválido.'; }
            $pen = (string) ($in['indice_pendente'] ?? 'BLOQUEAR'); if (!isset($cfg['tratamentos_pendente'][$pen])) { $erros[] = 'Tratamento de índice pendente inválido.'; }
            $dia = (int) ($in['dia_aplicacao'] ?? 1); if ($dia < 1 || $dia > 31) { $erros[] = 'Dia de aplicação deve estar entre 1 e 31.'; }
            $def1 = (int) ($in['defasagem_meses'] ?? 0); $def2 = (int) ($in['defasagem2_meses'] ?? 0); if ($def1 < 0 || $def1 > 12 || $def2 < 0 || $def2 > 12) { $erros[] = 'Defasagem deve estar entre 0 e 12 meses.'; }
            $juros = ($in['juros_pct'] ?? '') === '' ? 0.0 : $this->num($in['juros_pct']); if ($juros < 0 || $juros > 100) { $erros[] = 'Juros adicionais devem estar entre 0 e 100%.'; }
            $mod = ($in['juros_modalidade'] ?? '') === '' ? null : (string) $in['juros_modalidade']; if ($mod !== null && !isset($cfg['modalidades_juros'][$mod])) { $erros[] = 'Modalidade de juros inválida.'; }
            if ($juros > 0 && $mod === null) { $erros[] = 'Juros sem modalidade: informe se são simples ou compostos (nunca presumidos).'; }
            $base = (string) ($in['juros_base'] ?? 'MENSAL'); if (!isset($cfg['bases_juros'][$base])) { $erros[] = 'Base da taxa inválida.'; }
            $sal = (string) ($in['saldo_sujeito'] ?? 'PARCELAS_ABRANGIDAS'); if (!isset($cfg['saldos_sujeitos'][$sal])) { $erros[] = 'Saldo sujeito inválido.'; }
            $multa = ($in['multa_pct'] ?? '') === '' ? 0.0 : $this->num($in['multa_pct']); $mora = ($in['mora_pct_mes'] ?? '') === '' ? 0.0 : $this->num($in['mora_pct_mes']);
            if ($multa < 0 || $multa > 20 || $mora < 0 || $mora > 10) { $erros[] = 'Multa (até 20%) ou mora (até 10% ao mês) fora do intervalo.'; }
            if (!$ind1 && !$ind2 && $juros <= 0) { $erros[] = 'A regra precisa de ao menos um índice ou juros.'; }
            $piso = !empty($in['piso_zero']) ? 1 : 0; $fut = !empty($in['corrige_futuras']) ? 1 : 0;
            $trans = (string) ($in['transicao_pos_chaves'] ?? 'VENCIMENTO'); if (!isset($cfg['transicoes_pos_chaves'][$trans])) { $erros[] = 'Transição pós-chaves inválida.'; }
            $jan = (string) ($in['janela_fase2'] ?? 'DEFASADA'); if (!isset($cfg['janelas_fase2'][$jan])) { $erros[] = 'Janela de aplicação do índice inválida.'; }
            $mmod = (string) ($in['mora_modalidade'] ?? 'SIMPLES'); if (!isset($cfg['modalidades_mora'][$mmod])) { $erros[] = 'Modalidade da mora inválida.'; }
            $novas = ['piso_zero' => $piso, 'transicao_pos_chaves' => $trans, 'janela_fase2' => $jan, 'mora_modalidade' => $mmod, 'corrige_futuras' => $fut];
            $temCol = $db->getSchemaBuilder()->hasColumn('com_reajuste_regras', 'piso_zero');
            if (!$temCol && $novas !== ['piso_zero' => 0, 'transicao_pos_chaves' => 'VENCIMENTO', 'janela_fase2' => 'DEFASADA', 'mora_modalidade' => 'SIMPLES', 'corrige_futuras' => 0]) { $erros[] = 'As opções do motor de reajuste (piso zero, transição, janela, mora, parcelas futuras) exigem a migration 2026_12_28_100000_add_opcoes_motor_reajuste neste banco.'; }
            $just = $this->txt($in['justificativa'] ?? '', 255);
            if ($ant && (!$just || mb_strlen($just) < 10)) { $erros[] = 'Alterar a regra cria nova versão e exige justificativa (mínimo de 10 caracteres).'; }
            if ($erros) { throw new TerrenoException($erros); }
            $dados = ['indice_ate' => $ind1, 'competencia_base' => $ind1 ? $comp : null, 'data_base' => ($in['data_base'] ?? '') !== '' && $this->dataValida((string) $in['data_base']) ? $in['data_base'] : null, 'periodicidade' => $per, 'defasagem_meses' => $def1, 'dia_aplicacao' => $dia, 'proporcionalidade' => $prop, 'arredondamento' => $arr, 'indice_pendente' => $pen,
                'indice_apos' => $ind2, 'juros_pct' => $juros, 'juros_base' => $base, 'juros_modalidade' => $mod, 'saldo_sujeito' => $sal, 'defasagem2_meses' => $def2, 'multa_pct' => $multa, 'mora_pct_mes' => $mora, 'justificativa' => $just] + ($temCol ? $novas : []);
            if ($ant) { $db->table('com_reajuste_regras')->where('id', $ant->id)->update(['situacao' => 'SUPERADA', 'updated_at' => now()]); }
            $id = (int) $db->table('com_reajuste_regras')->insertGetId($dados + ['contrato_id' => $cid, 'versao' => $ant ? (int) $ant->versao + 1 : 1, 'situacao' => 'VIGENTE', 'validada_juridico' => 0, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, $ant ? 'REGRA DE REAJUSTE NOVA VERSÃO' : 'REGRA DE REAJUSTE DEFINIDA', $ant ? ['versao' => (int) $ant->versao] : null, $dados + ['versao' => $ant ? (int) $ant->versao + 1 : 1], $just, null, null, 'CONTRATO', $cid);
            return $id;
        });
    }

    public function validarJuridico(int $empId, int $cid): void
    {
        $this->exigir('validar_juridico');
        $this->tx(function () use ($empId, $cid) {
            $this->empAcesso($empId);
            $this->contrato($empId, $cid);
            $r = $this->regra($cid);
            if (!$r) { throw new TerrenoException('O contrato ainda não tem regra de reajuste.'); }
            if ((float) $r->juros_pct > 0 && !$r->juros_modalidade) { throw new TerrenoException('Defina a modalidade dos juros (simples ou compostos) antes da validação.'); }
            $this->db()->table('com_reajuste_regras')->where('id', $r->id)->update(['validada_juridico' => 1, 'validada_por' => $this->usuario(), 'validada_em' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'REGRA DE REAJUSTE VALIDADA PELO JURÍDICO', null, ['versao' => (int) $r->versao, 'juros_pct' => (float) $r->juros_pct, 'modalidade' => $r->juros_modalidade], null, null, null, 'CONTRATO', $cid);
        });
    }

    public function registrarEvento(int $empId, int $cid, array $in): void
    {
        $this->exigir('reajustar');
        $this->tx(function () use ($empId, $cid, $in) {
            $this->empAcesso($empId);
            $db = $this->db(); $cfg = config('comercial');
            $c = $this->contrato($empId, $cid);
            if ($c->situacao !== 'ATIVO') { throw new TerrenoException('O evento vale para contratos ativos.'); }
            $evt = (string) ($in['evento'] ?? $c->evento_transicao); $data = (string) ($in['data_evento'] ?? '');
            if (!isset($cfg['eventos_transicao'][$evt])) { throw new TerrenoException('Evento inválido.'); }
            if ($evt !== $c->evento_transicao) { throw new TerrenoException('O contrato define "' . $cfg['eventos_transicao'][$c->evento_transicao] . '" como evento de transição. Outro evento exige aditivo contratual.'); }
            if (!$this->dataValida($data) || $data > date('Y-m-d')) { throw new TerrenoException('Informe a data efetiva do evento (válida e não futura): a data prevista da obra não é usada.'); }
            $ant = $db->table('com_reajuste_eventos')->where('contrato_id', $cid)->first();
            if ($ant && (!isset($in['justificativa']) || mb_strlen(trim($in['justificativa'])) < 10)) { throw new TerrenoException('O evento já foi registrado em ' . $ant->data_evento . '. Para corrigir, informe a justificativa (mínimo de 10 caracteres).'); }
            if ($ant && $db->table('com_reajuste_calculos')->where('contrato_id', $cid)->where('fase', 'FASE2')->exists()) { throw new TerrenoException('Já existem cálculos definitivos de fase 2 com este evento: a correção da data exige reprocessamento controlado (nova regra e novo cálculo).'); }
            $dados = ['evento' => $evt, 'data_evento' => $data, 'observacao' => $this->txt($in['observacao'] ?? '', 255), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => now()];
            if ($ant) { $db->table('com_reajuste_eventos')->where('id', $ant->id)->update($dados); } else { $db->table('com_reajuste_eventos')->insert($dados + ['contrato_id' => $cid, 'created_at' => now()]); }
            $this->registrar($empId, 'EVENTO DE TRANSIÇÃO REGISTRADO', $ant ? ['data_evento' => $ant->data_evento] : null, ['evento' => $evt, 'data_evento' => $data], $in['justificativa'] ?? null, null, null, 'CONTRATO', $cid);
        });
    }

    private function arred(float $v, string $modo): float
    {
        return $modo === 'TRUNCAR' ? (float) (floor($v * 100 + 1e-9) / 100) : round($v, 2);
    }

    /** Competência de referência do índice para a parcela, conforme periodicidade e defasagem. */
    private function refComp(string $dataEfetiva, int $defasagem, string $base, string $periodicidade): string
    {
        $r = ComIndiceService::somaMeses($this->mes($dataEfetiva), -$defasagem);
        if ($periodicidade === 'ANUAL' && ComIndiceService::mesIdx($r) > ComIndiceService::mesIdx($base)) {
            $k = intdiv(ComIndiceService::mesIdx($r) - ComIndiceService::mesIdx($base), 12);
            $r = ComIndiceService::somaMeses($base, 12 * $k);
        }
        return $r;
    }

    /** Opções do motor por contrato. Regra sem as colunas novas (banco ainda sem a migration) assume o padrão. */
    public function opcoes($regra): array
    {
        $cfg = config('comercial');
        $t = (string) ($regra->transicao_pos_chaves ?? 'VENCIMENTO'); $j = (string) ($regra->janela_fase2 ?? 'DEFASADA'); $mo = (string) ($regra->mora_modalidade ?? 'SIMPLES');
        return ['piso_zero' => (bool) ($regra->piso_zero ?? false), 'transicao' => isset($cfg['transicoes_pos_chaves'][$t]) ? $t : 'VENCIMENTO', 'janela' => isset($cfg['janelas_fase2'][$j]) ? $j : 'DEFASADA',
            'mora' => isset($cfg['modalidades_mora'][$mo]) ? $mo : 'SIMPLES', 'futuras' => (bool) ($regra->corrige_futuras ?? false)];
    }

    private function indiceProprio($x): ?string
    {
        $x = trim((string) $x);
        return $x === '' || mb_strtolower($x) === 'sem correção' ? null : $x;
    }

    /**
     * Memória de cálculo de uma parcela. 'pendencias' lista o que impede o cálculo definitivo.
     *  - Parcela renegociada ($rec->reneg_base = AAAA-MM da data-base da renegociação): o valor já traz a correção até essa data. A correção
     *    recomeça da data-base, só com o índice próprio da parcela ($rec->indice); sem índice o valor negociado é fixo (sem juros adicionais do contrato).
     *  - Pagamento parcial ($rec->amortizacoes = [['data','valor']]): a cada pagamento o devido na data define a fração amortizada; só o saldo
     *    nominal restante continua sendo corrigido. Sem a composição dos pagamentos o cálculo definitivo fica pendente (não se abate nominal).
     */
    public function calcularParcela($regra, $c, $rec, $evento, string $dataRef, bool $permiteUltimo = false): array
    {
        $ind = app(ComIndiceService::class); $o = $this->opcoes($regra); $regraContrato = $regra;
        $orig = (float) $rec->valor_original; $venc = $rec->vencimento;
        $m = ['ordem' => (int) $rec->ordem, 'tipo' => $rec->tipo, 'vencimento' => $venc, 'valor_original' => $orig, 'data_referencia' => $dataRef, 'opcoes' => $o, 'passos' => []];
        $pend = [];
        // renegociada: correção recomeça da data-base da renegociação
        $reneg = !empty($rec->reneg_base) ? (string) $rec->reneg_base : null;
        if ($reneg) {
            $idxP = $this->indiceProprio($rec->indice ?? null); $r = clone $regra; $r->indice_ate = $idxP; $r->indice_apos = $idxP; $r->competencia_base = $reneg; if (!$idxP) { $r->juros_pct = 0; } $regra = $r;
            $m['passos'][] = ['renegociada' => ['data_base' => $reneg, 'indice_proprio' => $idxP, 'motivo' => 'o valor da parcela já inclui a correção até a data-base da renegociação']];
        }
        // pagamentos parciais: amortização proporcional ao devido na data de cada pagamento
        $saldo = $orig; $recebido = round((float) ($rec->valor_recebido ?? 0), 2); $lista = [];
        foreach ((array) ($rec->amortizacoes ?? []) as $a) { if ($a['data'] <= $dataRef && (float) $a['valor'] > 0) { $lista[] = $a; } }
        usort($lista, function ($x, $y) { return strcmp($x['data'], $y['data']); });
        $pago = 0.0;
        foreach ($lista as $a) {
            $sub = (object) ['ordem' => $rec->ordem, 'tipo' => $rec->tipo, 'vencimento' => $venc, 'valor_original' => $saldo, 'valor_recebido' => 0, 'reneg_base' => $rec->reneg_base ?? null, 'indice' => $rec->indice ?? null, 'amortizacoes' => []];
            $x = $this->calcularParcela($regraContrato, $c, $sub, $evento, $a['data'], $permiteUltimo); foreach ($x['pendencias'] as $p) { $pend[] = $p; }
            $devido = (float) $x['valor_atualizado']; $f = $devido > 0.004 ? min(1.0, (float) $a['valor'] / $devido) : 1.0;
            $am = $f >= 1.0 ? $saldo : round($saldo * $f, 2); $saldo = round($saldo - $am, 2); $pago += (float) $a['valor'];
            $m['passos'][] = ['pagamento_parcial' => ['data' => $a['data'], 'pago' => round((float) $a['valor'], 2), 'devido_na_data' => $devido, 'fracao' => round($f, 8), 'principal_amortizado' => $am, 'saldo_nominal' => $saldo]];
        }
        $usaAm = (bool) $lista; $m['saldo_nominal'] = $saldo;
        if (!$usaAm && $recebido > 0.004) { $pend[] = 'recebimento parcial sem data e composição do pagamento: não se abate valor nominal de saldo corrigido (registre o pagamento)'; }
        if ($usaAm && abs(round($pago, 2) - $recebido) > 0.01 && isset($rec->valor_recebido)) { $pend[] = 'pagamentos registrados (R$ ' . number_format($pago, 2, ',', '.') . ') diferem do recebido da parcela (R$ ' . number_format($recebido, 2, ',', '.') . ')'; }
        $vencida = $venc < $dataRef;
        $efetiva = ($vencida || $o['futuras']) ? $dataRef : $venc;
        $fase2 = $evento && ($o['transicao'] === 'COBRANCA' ? $this->mes($efetiva) > $this->mes($evento->data_evento) : $venc >= $evento->data_evento);
        $m['fase'] = $fase2 ? 'FASE2' : 'FASE1';
        $fatorTotal = 1.0; $indiceNome = null; $iBase = null; $iApl = null;
        // fase 1
        if ($regra->indice_ate) {
            $limite1 = $fase2 ? ($o['janela'] === 'DEFASADA' ? ComIndiceService::somaMeses($this->mes($evento->data_evento), -(int) $regra->defasagem_meses) : $this->mes($evento->data_evento)) : $this->refComp($efetiva, (int) $regra->defasagem_meses, (string) $regra->competencia_base, $regra->periodicidade);
            $f1 = $ind->fator($regra->indice_ate, (string) $regra->competencia_base, $limite1);
            if ($f1['fator'] === null) { foreach ($f1['faltam'] as $x) { $pend[] = $regra->indice_ate . ' ' . $x; } if ($permiteUltimo) { $f1['fator'] = 1.0; $m['estimado'] = true; } }
            $m['passos'][] = ['fase' => 'FASE1', 'indice' => $regra->indice_ate, 'base' => $regra->competencia_base, 'referencia' => $limite1, 'indice_base' => $f1['base'], 'indice_aplicado' => $f1['aplicado'], 'fator' => $f1['fator'], 'variacoes' => $f1['passos'] ?? null];
            $fator1 = $f1['fator'] ?? 1.0;
            // proporcionalidade no ultimo periodo (fase 1, sem evento)
            if (!$fase2 && $regra->proporcionalidade === 'PRO_RATA_DIA' && $fator1 != 1.0 && $regra->periodicidade === 'MENSAL') {
                $dias = (int) date('t', strtotime($efetiva)); $prop = min(1.0, max(0.0, (int) date('j', strtotime($efetiva)) / $dias));
                $anterior = $ind->fator($regra->indice_ate, (string) $regra->competencia_base, ComIndiceService::somaMeses($limite1, -1));
                if ($anterior['fator'] !== null) { $fator1 = $anterior['fator'] * (1 + ($fator1 / $anterior['fator'] - 1) * $prop); $m['passos'][] = ['proporcionalidade' => 'PRO_RATA_DIA', 'fracao_do_ultimo_periodo' => round($prop, 6), 'fator_ajustado' => $fator1]; }
            }
            $fatorTotal *= $fator1; $indiceNome = $regra->indice_ate; $iBase = $f1['base']; $iApl = $f1['aplicado'];
        }
        // fase 2
        $juros = 0.0; $taxa = 0.0; $baseMes2 = null;
        if ($fase2) {
            $baseMes2 = $reneg && $reneg > $this->mes($evento->data_evento) ? $reneg : $this->mes($evento->data_evento);
            if ($regra->indice_apos) {
                $def2 = (int) $regra->defasagem2_meses;
                $base2 = $o['janela'] === 'DEFASADA' ? ComIndiceService::somaMeses($baseMes2, -$def2) : $baseMes2;
                $ref2 = ComIndiceService::somaMeses($this->mes($efetiva), -$def2);
                $f2 = $ind->fator($regra->indice_apos, $base2, $ref2, $o['piso_zero']);
                if ($f2['fator'] === null) { foreach ($f2['faltam'] as $x) { $pend[] = $regra->indice_apos . ' ' . $x; } if ($permiteUltimo) { $f2['fator'] = 1.0; $m['estimado'] = true; } }
                $m['passos'][] = ['fase' => 'FASE2', 'indice' => $regra->indice_apos, 'base' => $base2, 'referencia' => $ref2, 'janela' => $o['janela'], 'piso_zero' => $o['piso_zero'], 'indice_base' => $f2['base'], 'indice_aplicado' => $f2['aplicado'], 'fator' => $f2['fator'], 'variacoes' => $f2['passos'] ?? null];
                $fatorTotal *= ($f2['fator'] ?? 1.0); $indiceNome = $regra->indice_apos; $iBase = $f2['base'] ?? $iBase; $iApl = $f2['aplicado'] ?? $iApl;
            }
        }
        $correcao = $this->arred($saldo * ($fatorTotal - 1), $regra->arredondamento); $corrigido = round($saldo + $correcao, 2);
        if ($fase2 && (float) $regra->juros_pct > 0) {
            if (!$regra->juros_modalidade) { $pend[] = 'juros sem modalidade definida'; }
            elseif (!$regra->validada_juridico) { $pend[] = 'regra de juros ainda não validada pelo Jurídico'; }
            $n = max(0, ComIndiceService::mesIdx($this->mes($efetiva)) - ComIndiceService::mesIdx($baseMes2));
            $mensal = $regra->juros_base === 'ANUAL' ? ($regra->juros_modalidade === 'COMPOSTO' ? (pow(1 + (float) $regra->juros_pct / 100, 1 / 12) - 1) : (float) $regra->juros_pct / 100 / 12) : (float) $regra->juros_pct / 100;
            $taxa = (float) $regra->juros_pct;
            if ($regra->juros_modalidade) { $juros = $this->arred($regra->juros_modalidade === 'COMPOSTO' ? $corrigido * (pow(1 + $mensal, $n) - 1) : $corrigido * $mensal * $n, $regra->arredondamento); }
            $m['passos'][] = ['juros' => ['modalidade' => $regra->juros_modalidade, 'taxa' => $taxa, 'base_da_taxa' => $regra->juros_base, 'taxa_mensal_efetiva' => round($mensal, 8), 'meses' => $n, 'base_de_calculo' => $corrigido]];
        }
        $multa = 0.0; $mora = 0.0;
        if ($vencida) {
            $baseE = $corrigido + $juros;
            $multa = (float) $regra->multa_pct > 0 ? $this->arred($baseE * (float) $regra->multa_pct / 100, $regra->arredondamento) : 0.0;
            $dias = (int) round((strtotime($dataRef) - strtotime($venc)) / 86400); $mp = (float) $regra->mora_pct_mes;
            $mora = $mp > 0 ? $this->arred($o['mora'] === 'COMPOSTA' ? $baseE * (pow(1 + $mp / 100, $dias / 30) - 1) : $baseE * $mp / 100 * $dias / 30, $regra->arredondamento) : 0.0;
            $m['passos'][] = ['atraso' => ['dias' => $dias, 'multa_pct' => (float) $regra->multa_pct, 'mora_pct_mes' => $mp, 'mora_modalidade' => $o['mora']]];
        }
        // abatimentos: com pagamentos registrados o valor atualizado já é o SALDO (a soma paga fica em 'abatimentos' para o saldo bruto = atualizado + abatimentos - quitado)
        $abat = $usaAm ? round($pago, 2) : $recebido;
        $atual = round($corrigido + $juros + $multa + $mora - ($usaAm ? 0.0 : $abat), 2);
        $m += ['indice' => $indiceNome, 'indice_base' => $iBase, 'indice_aplicado' => $iApl, 'fator' => round($fatorTotal, 8), 'correcao' => $correcao, 'taxa_adicional_pct' => $taxa, 'juros' => $juros, 'multa' => $multa, 'mora' => $mora, 'abatimentos' => $abat, 'valor_atualizado' => $atual, 'pendencias' => array_values(array_unique($pend))];
        return $m;
    }

    /** Pagamentos confirmados (fin_baixas) por recebível, quando a tabela existe: [recebivel_id => [['data','valor']]]. Só leitura. */
    private function amortizacoesDe(array $ids): array
    {
        $db = $this->db(); $s = $db->getSchemaBuilder();
        if (!$ids || !$s->hasTable('fin_baixas_vinculos') || !$s->hasTable('fin_baixas') || !$s->hasTable('fin_receber_parcelas')) { return []; }
        $r = [];
        foreach ($db->table('fin_baixas_vinculos as v')->join('fin_baixas as b', 'b.id', '=', 'v.baixa_id')->join('fin_receber_parcelas as p', 'p.id', '=', 'v.parcela_id')
            ->whereIn('p.recebivel_id', $ids)->where('v.tipo', 'BAIXA')->where('v.ativo', 1)->where('b.situacao', 'CONFIRMADA')->orderBy('b.data_pagamento')->get(['p.recebivel_id', 'b.data_pagamento', 'v.valor_total']) as $x) {
            $r[(int) $x->recebivel_id][] = ['data' => (string) $x->data_pagamento, 'valor' => (float) $x->valor_total];
        }
        return $r;
    }

    /** Simula ou calcula em definitivo. Definitivo só se não houver nenhuma pendência (índice, juros, regra). */
    public function calcular(int $empId, int $cid, ?string $dataRef, bool $definitivo, bool $permiteUltimo = false): array
    {
        $this->exigir($definitivo ? 'reajustar' : 'visualizar');
        $dataRef = $dataRef ?: date('Y-m-d');
        if (!$this->dataValida($dataRef)) { throw new TerrenoException('Data de referência inválida.'); }
        $run = function () use ($empId, $cid, $dataRef, $definitivo, $permiteUltimo) {
            $e = $this->empAcesso($empId);
            $db = $this->db();
            $c = $this->contrato($empId, $cid);
            if ($c->situacao !== 'ATIVO') { throw new TerrenoException('Só contratos ativos têm reajuste.'); }
            $regra = $this->regra($cid);
            if (!$regra) { throw new TerrenoException('Defina a regra de reajuste do contrato antes de calcular.'); }
            $evento = $db->table('com_reajuste_eventos')->where('contrato_id', $cid)->first();
            $linhas = []; $pend = [];
            $q = $db->table('com_recebiveis')->where('contrato_id', $cid)->where('situacao', 'ABERTA')->whereNotNull('vencimento');
            if (!$this->opcoes($regra)['futuras']) { $q->where('vencimento', '<=', $dataRef); }
            $recs = $q->orderBy('ordem')->get(); $idsReneg = $recs->pluck('reneg_id')->filter()->unique()->values()->all();
            $rgs = $idsReneg ? $db->table('com_renegociacoes')->whereIn('id', $idsReneg)->pluck('data_base', 'id')->all() : [];
            $ams = $this->amortizacoesDe($recs->pluck('id')->all());
            foreach ($recs as $rec) {
                $rec->reneg_base = $rec->reneg_id && isset($rgs[$rec->reneg_id]) ? $this->mes((string) $rgs[$rec->reneg_id]) : (!empty($rec->base_correcao) ? (string) $rec->base_correcao : null);   // após as chaves: recomeça no mês da entrega, pelo índice da própria parcela $rec->amortizacoes = $ams[(int) $rec->id] ?? [];
                $l = $this->calcularParcela($regra, $c, $rec, $evento, $dataRef, $permiteUltimo && !$definitivo && $regra->indice_pendente === 'SIMULAR_ULTIMO');
                $l['recebivel_id'] = (int) $rec->id; $linhas[] = $l;
                foreach ($l['pendencias'] as $p) { $pend[$p] = true; }
            }
            if ($definitivo) {
                if ($pend) { throw new TerrenoException(array_merge(['Cálculo definitivo bloqueado:'], array_keys($pend))); }
                $criados = 0; $existentes = 0;
                foreach ($linhas as $l) {
                    $chave = hash('sha256', implode('|', [$cid, $l['recebivel_id'], $dataRef, (int) $regra->versao, $l['valor_atualizado'], $l['fator'], $l['juros'], $l['multa'], $l['mora']]));
                    if ($db->table('com_reajuste_calculos')->where('chave', $chave)->exists()) { $existentes++; continue; }
                    $db->table('com_reajuste_calculos')->where('recebivel_id', $l['recebivel_id'])->update(['vigente' => 0]);
                    $db->table('com_reajuste_calculos')->insert(['chave' => $chave, 'emp_id' => $empId, 'contrato_id' => $cid, 'recebivel_id' => $l['recebivel_id'], 'ordem' => $l['ordem'], 'data_referencia' => $dataRef, 'regra_versao' => (int) $regra->versao, 'fase' => $l['fase'], 'valor_original' => $l['valor_original'], 'indice' => $l['indice'], 'indice_base' => $l['indice_base'], 'indice_aplicado' => $l['indice_aplicado'],
                        'fator' => $l['fator'], 'correcao' => $l['correcao'], 'taxa_adicional_pct' => $l['taxa_adicional_pct'], 'juros' => $l['juros'], 'multa' => $l['multa'], 'mora' => $l['mora'], 'abatimentos' => $l['abatimentos'], 'valor_atualizado' => $l['valor_atualizado'], 'memoria' => json_encode($l, JSON_UNESCAPED_UNICODE), 'vigente' => 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
                    $criados++;
                }
                // Fase 3.2: o calculo vigente vai para a parcela financeira na MESMA transacao (valor_original/valor_devido nao mudam; nada no fluxo). Se o espelho recusar, o calculo nao e gravado.
                if ($linhas) { app(FinReceberService::class)->espelharEmTransacao($e, $cid, 'ComReajusteService::calcular', 'reajuste'); }
                $this->registrar($empId, 'REAJUSTE CALCULADO (DEFINITIVO)', null, ['data_referencia' => $dataRef, 'regra_versao' => (int) $regra->versao, 'parcelas' => count($linhas), 'novas' => $criados, 'ja_calculadas' => $existentes], null, null, null, 'CONTRATO', $cid);
            }
            return ['definitivo' => $definitivo, 'data_referencia' => $dataRef, 'regra_versao' => (int) $regra->versao, 'pendencias' => array_keys($pend), 'parcelas' => $linhas, 'total_original' => round(array_sum(array_column($linhas, 'valor_original')), 2), 'total_atualizado' => round(array_sum(array_column($linhas, 'valor_atualizado')), 2)];
        };
        return $definitivo ? $this->tx($run) : $run();
    }

    /** Competências de índice que faltam para as parcelas vencidas (alerta). */
    public function pendencias(int $empId): array
    {
        $db = $this->db(); $r = [];
        foreach ($db->table('com_contratos')->where('emp_id', $empId)->where('situacao', 'ATIVO')->get() as $c) {
            $regra = $this->regra((int) $c->id);
            if (!$regra) { $r[] = ['contrato' => $c->numero, 'contrato_id' => (int) $c->id, 'tipo' => 'SEM_REGRA', 'detalhe' => 'Contrato ativo sem regra de reajuste.']; continue; }
            try { $x = $this->calcular($empId, (int) $c->id, date('Y-m-d'), false); } catch (\Throwable $e) { continue; }
            $faltam = [];
            foreach ($x['parcelas'] as $p) { if ($p['vencimento'] <= date('Y-m-d')) { foreach ($p['pendencias'] as $pd) { $faltam[$pd] = true; } } }
            if ($faltam) { $r[] = ['contrato' => $c->numero, 'contrato_id' => (int) $c->id, 'tipo' => 'INDICE_PENDENTE', 'detalhe' => implode('; ', array_slice(array_keys($faltam), 0, 6))]; }
        }
        return $r;
    }

    public function listar(int $empId): array
    {
        $db = $this->db();
        $regras = $db->table('com_reajuste_regras as r')->join('com_contratos as c', 'c.id', '=', 'r.contrato_id')->where('c.emp_id', $empId)->orderByDesc('r.versao')->get(['r.*']);
        $ev = $db->table('com_reajuste_eventos as e')->join('com_contratos as c', 'c.id', '=', 'e.contrato_id')->where('c.emp_id', $empId)->get(['e.*'])->keyBy('contrato_id');
        $calc = $db->table('com_reajuste_calculos')->where('emp_id', $empId)->where('vigente', 1)->orderBy('contrato_id')->orderBy('ordem')->get(['id', 'contrato_id', 'recebivel_id', 'ordem', 'data_referencia', 'regra_versao', 'fase', 'valor_original', 'indice', 'fator', 'correcao', 'juros', 'multa', 'mora', 'abatimentos', 'valor_atualizado', 'usuario', 'created_at'])->groupBy('contrato_id');
        return ['regras' => $regras->all(), 'eventos' => $ev->all(), 'calculos' => $calc->map(function ($x) { return $x->values()->all(); })->all()];
    }

    public function memoria(int $empId, int $calcId): array
    {
        $this->exigir('visualizar');
        $this->empAcesso($empId);
        $x = $this->db()->table('com_reajuste_calculos')->where('id', $calcId)->where('emp_id', $empId)->first();
        if (!$x) { throw new TerrenoException('Cálculo não encontrado.', 404); }
        return ['calculo' => $x, 'memoria' => json_decode($x->memoria, true)];
    }
}

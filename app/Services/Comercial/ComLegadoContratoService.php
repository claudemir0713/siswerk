<?php

namespace App\Services\Comercial;

use App\Services\Financeiro\FinReceberService;
use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;

/**
 * Contratos da base histórica: transforma cada venda do cadastro antigo (reservas com Status "Vendido") de um empreendimento
 * que já existe no novo processo em um contrato ATIVO de origem LEGADO, ligado aos títulos que o financeiro já tem.
 *
 * O que é gerado, por venda (uma transação cada; a falha de uma não desfaz as outras):
 *  - com_contratos (origem LEGADO, leg_reserva_id = reservas.Id, sem proposta nem reserva do funil);
 *  - com_contrato_partes (comprador do cadastro antigo; o lead é reaproveitado pelo cli_cod ou criado com origem LEGADO);
 *  - com_contrato_parcelas e com_recebiveis: uma parcela por título do fluxo, com fluxo_n, valor e vencimento do título e a
 *    baixa que ele já tem (pago = RECEBIDA; pago a menor = ABERTA com o valor recebido, igual à sincronização da Carteira);
 *  - com_unidades VENDIDA (a principal e as vendidas junto no mesmo grupo, como 701 + 702);
 *  - com_leg_contratos (vínculo venda antiga -> contrato, com o hash da origem) e o Contas a Receber (fin_receber*).
 *
 * Regras de confiança:
 *  - nunca escreve no cadastro antigo nem no fluxo (só lê); o elo com o título é com_recebiveis.fluxo_n;
 *  - idempotente: a venda antiga já ligada não é gerada de novo; um título do fluxo só pertence a uma parcela;
 *  - não ajusta valores: se os títulos não fecham com o valor negociado (tolerância de R$ 1,00), a venda fica PENDENTE com o
 *    motivo, para ser corrigida na origem; títulos do mesmo cliente sem id_reserva só entram se fecharem a diferença exatamente;
 *  - simulação (analisar) antes, conferência (conferir) depois, e desfazer enquanto o contrato não tiver movimento próprio do
 *    novo processo (renegociação, reajuste, permuta, comissão, baixa registrada no Contas a Receber).
 */
class ComLegadoContratoService extends ComBase
{
    /** Diferença aceita entre o valor negociado e a soma dos títulos (arredondamentos de parcelas). */
    const TOLERANCIA = 1.00;

    // ================================================================== leitura

    /** Simulação: o que seria gerado e por que cada venda pendente não pode ser gerada. Não grava nada. */
    public function analisar(int $empId, array $valores = []): array
    {
        $this->exigir('consultar_legado');
        $e = $this->empAcesso($empId);
        return $this->montar($e, $valores);
    }

    private function data($v): ?string
    {
        $v = trim((string) $v);
        return ($v === '' || strpos($v, '0000-00-00') === 0 || !preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) ? null : substr($v, 0, 10);
    }

    private function credito($t): bool
    {
        return stripos(trim((string) $t->Tipo), 'CR') === 0;
    }

    private static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        return strtr($s, ['á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'õ' => 'o', 'ô' => 'o', 'ú' => 'u', 'ç' => 'c']);
    }

    /** Tipo da parcela pelo texto do título (Obs e Dpl), no padrão em que o cadastro antigo grava. */
    private function tipoParcela($t, bool $primeiro, ?string $dtVenda): string
    {
        $txt = self::norm((string) $t->Obs . ' ' . (string) $t->Dpl);
        if (preg_match('/refor/', $txt) || preg_match('#/r\d+\b#', $txt)) { return 'REFORCO'; }
        if (preg_match('/\bsinal\b/', $txt)) { return 'SINAL'; }
        if (preg_match('/entrada|distrato|credito do|\/e\d+\b/', $txt)) { return 'ENTRADA'; }
        if (preg_match('/chave/', $txt)) { return 'CHAVES'; }
        if (preg_match('/financ/', $txt)) { return 'FINANCIAMENTO'; }
        if (preg_match('/parcela|mensal/', $txt)) { return 'MENSAL'; }
        $venc = $this->data($t->DataVenc);
        if ($primeiro && $venc && $dtVenda && strtotime($venc) <= strtotime($dtVenda . ' +45 days')) { return 'ENTRADA'; }
        return 'MENSAL';
    }

    /** Índice aceito pelo módulo a partir da moeda do título (cadastro moedas). */
    private function indiceDe(?int $moedaId, array $moedas): ?string
    {
        if (!$moedaId || !isset($moedas[$moedaId])) { return null; }
        $m = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $moedas[$moedaId]));
        if (strpos($m, 'CUB') === 0) { return 'CUB-SC'; }
        $mapa = ['INCC' => 'INCC', 'IPCA' => 'IPCA', 'IGPM' => 'IGP-M', 'INPC' => 'INPC'];
        return $mapa[$m] ?? null;
    }

    /** Monta a análise de todas as vendas do centro de custo do empreendimento. */
    /** $valores: [reserva principal => valor da permuta] informados na geração, para venda sem títulos e sem valor no cadastro antigo. */
    private function montar($e, array $valores = []): array
    {
        $db = $this->db(); $s = $db->getSchemaBuilder();
        $ca = (int) $e->ca_cod; $empId = (int) $e->id;
        if ($ca <= 0) { throw new TerrenoException('O empreendimento não tem centro de custo: não há como achar as vendas do cadastro antigo.'); }
        $conta = (int) config('comercial.conta_receita_venda');
        $temLeg = $s->hasTable('com_leg_contratos') && $s->hasColumn('com_contratos', 'origem');

        // ---- vendas do cadastro antigo, agrupadas (grupo_id liga unidades vendidas juntas)
        $rs = $db->table('reservas')->where('centro_custo', $ca)->orderBy('Id')->get();
        $porId = $rs->keyBy('Id');
        $grupos = [];
        foreach ($rs as $r) {
            if (trim((string) $r->Status) !== 'Vendido') { continue; }
            $g = ($r->grupo_id && isset($porId[(int) $r->grupo_id])) ? (int) $r->grupo_id : (int) $r->Id;
            $grupos[$g][] = $r;
        }
        $idsVendidos = []; foreach ($grupos as $g) { foreach ($g as $r) { $idsVendidos[] = (int) $r->Id; } }

        // ---- novo processo
        $unis = $db->table('emp_unidades')->where('emp_id', $empId)->get(['id', 'numero'])->keyBy(function ($u) { return mb_strtolower(trim((string) $u->numero)); });
        $espelho = $db->table('com_unidades')->where('emp_id', $empId)->get(['unidade_id', 'situacao'])->keyBy('unidade_id');
        $ctrUni = $db->table('com_contratos')->where('emp_id', $empId)->where('situacao', '<>', 'CANCELADO')->get(['id', 'numero', 'unidade_id'] + ($temLeg ? [3 => 'origem'] : []))->keyBy('unidade_id');
        // preço da tabela publicada mais recente: só sugestão do valor da permuta quando o cadastro antigo não tem valor
        $tabId = $s->hasTable('com_tabelas') ? $db->table('com_tabelas')->where('emp_id', $empId)->where('situacao', 'PUBLICADA')->orderByDesc('id')->value('id') : null;
        $tabela = $tabId ? $db->table('com_tabela_itens')->where('tabela_id', $tabId)->pluck('preco_final', 'unidade_id')->all() : [];
        $valores = array_filter(array_map(function ($v) { return round((float) $v, 2); }, $valores), function ($v) { return $v > 0; });
        $resUni = $db->table('com_reservas')->where('emp_id', $empId)->whereIn('situacao', config('comercial.reservas_vivas'))->get(['numero', 'unidade_id'])->keyBy('unidade_id');
        $gerados = $temLeg ? $db->table('com_leg_contratos as l')->join('com_contratos as c', 'c.id', '=', 'l.contrato_id')->where('l.emp_id', $empId)->get(['l.reserva_id', 'l.contrato_id', 'l.principal', 'l.hash_origem', 'c.numero', 'c.situacao', 'c.preco'])->keyBy('reserva_id') : collect();

        // ---- compradores (reservas_comprador, quando houver; senão o cliente da reserva)
        $compr = $s->hasTable('reservas_comprador') && $idsVendidos ? $db->table('reservas_comprador')->whereIn('id_reserva', $idsVendidos)->orderBy('id')->get(['id_reserva', 'cod_cli', 'percentual'])->groupBy('id_reserva') : collect();
        $clis = [];
        foreach ($grupos as $g) { foreach ($g as $r) { if ((int) $r->cod_cli > 0) { $clis[] = (int) $r->cod_cli; } foreach ($compr[$r->Id] ?? [] as $c) { $clis[] = (int) $c->cod_cli; } } }
        $clis = array_values(array_unique($clis));
        $cliNome = $clis ? $db->table('cli')->whereIn('Cod', $clis)->pluck('Razao', 'Cod') : collect();

        // ---- títulos: os ligados à reserva (fluxo.id_reserva) e os candidatos (mesmo cliente e obra, sem id_reserva)
        $comMoeda = $s->hasColumn('fluxo', 'moeda_id');
        $cols = ['N', 'id_reserva', 'Dpl', 'Tipo', 'Lanc', 'Valor', 'DataCom', 'DataVenc', 'DataPagto', 'ValorPagto', 'Fornecedor', 'Desp', 'CodCa', 'Obs', 'NF'];
        if ($comMoeda) { $cols[] = 'moeda_id'; }
        $tit = collect();
        foreach (array_chunk($idsVendidos, 400) as $l) { $tit = $tit->merge(FluxoPonte::de($db)->porReserva($l, $cols)); }
        $titPorRes = $tit->groupBy('id_reserva');
        $cand = $clis ? $db->table('fluxo')->whereIn('Fornecedor', $clis)->where('CodCa', $ca)->where('Desp', $conta)->where(function ($w) { $w->whereNull('id_reserva')->orWhere('id_reserva', 0); })->orderBy('DataVenc')->orderBy('N')->get($cols)->filter(function ($t) { return $this->credito($t); })->groupBy('Fornecedor') : collect();
        $gruposDoCli = [];
        foreach ($grupos as $gid => $g) { foreach ($this->clientesDoGrupo($g, $compr) as $c) { $gruposDoCli[$c['cod']][$gid] = true; } }
        $moedas = $s->hasTable('moedas') ? $db->table('moedas')->get(['id', 'simbolo', 'moeda'])->mapWithKeys(function ($m) { return [(int) $m->id => $m->simbolo ?: $m->moeda]; })->all() : [];

        // títulos do fluxo já ligados a algum recebível / parcela financeira (um título pertence a uma só parcela)
        $todosN = array_merge($tit->pluck('N')->all(), $cand->flatten(1)->pluck('N')->all());
        $ligados = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $todosN))), 500) as $l) {
            foreach ($db->table('com_recebiveis')->whereIn('fluxo_n', $l)->get(['fluxo_n', 'contrato_id']) as $x) { $ligados[(int) $x->fluxo_n] = (int) $x->contrato_id; }
            if ($s->hasTable('fin_receber_parcelas')) { foreach ($db->table('fin_receber_parcelas as p')->join('fin_receber as h', 'h.id', '=', 'p.receber_id')->whereIn('p.fluxo_n', $l)->get(['p.fluxo_n', 'h.contrato_id']) as $x) { $ligados[(int) $x->fluxo_n] = $ligados[(int) $x->fluxo_n] ?? (int) $x->contrato_id; } }
        }

        // NF-e ABI já emitida pela reserva antiga (a nota continua valendo para o contrato gerado; não se emite outra)
        $notas = $s->hasTable('nfeabi_notas') && $idsVendidos ? $db->table('nfeabi_notas')->whereIn('id_reserva', $idsVendidos)->where('situacao', '<>', 'CANCELADA')->orderByDesc('id')->get(['id_reserva', 'situacao', 'numero'])->groupBy('id_reserva') : collect();

        // ---- avaliação de cada venda
        $vendas = [];
        foreach ($grupos as $gid => $g) {
            $vendas[] = $this->avaliar($gid, $g, compact('unis', 'espelho', 'ctrUni', 'resUni', 'gerados', 'compr', 'cliNome', 'titPorRes', 'cand', 'gruposDoCli', 'moedas', 'ligados', 'conta', 'comMoeda', 'notas', 'tabela', 'valores'));
        }
        usort($vendas, function ($a, $b) { return strnatcmp($a['unidades'][0] ?? '', $b['unidades'][0] ?? ''); });

        // ---- observações gerais: unidade vendida no novo processo que não está vendida no cadastro antigo
        $obs = [];
        $leg = $rs->keyBy(function ($r) { return mb_strtolower(trim((string) $r->no_apto)); });
        foreach ($ctrUni as $uid => $c) {
            if (($c->origem ?? 'COMERCIAL') === 'LEGADO') { continue; }
            $u = $unis->first(function ($x) use ($uid) { return (int) $x->id === (int) $uid; });
            $r = $u ? ($leg[mb_strtolower(trim((string) $u->numero))] ?? null) : null;
            if ($r && trim((string) $r->Status) !== 'Vendido') { $obs[] = 'A unidade ' . $u->numero . ' tem o contrato ' . $c->numero . ' no novo processo, mas está "' . trim((string) $r->Status) . '" no cadastro antigo.'; }
        }
        $semEstrutura = $rs->filter(function ($r) use ($unis) { return trim((string) $r->Status) !== 'Vendido' && !isset($unis[mb_strtolower(trim((string) $r->no_apto))]); })->count();
        if ($semEstrutura) { $obs[] = $semEstrutura . ' unidade(s) não vendida(s) do cadastro antigo não existem na Estruturação (não afetam esta rotina).'; }

        $tot = ['vendas' => count($vendas), 'prontas' => 0, 'pendentes' => 0, 'geradas' => 0, 'valor_prontas' => 0.0, 'valor_geradas' => 0.0, 'valor_pendentes' => 0.0];
        foreach ($vendas as $v) {
            $k = ['PRONTA' => 'prontas', 'PENDENTE' => 'pendentes', 'GERADA' => 'geradas'][$v['status']];
            $tot[$k]++; $tot['valor_' . $k] = round($tot['valor_' . $k] + $v['preco'], 2);
        }
        return ['empreendimento' => ['id' => $empId, 'codigo' => $e->codigo, 'nome' => $e->nome, 'ca_cod' => $ca], 'preparado' => $temLeg, 'tolerancia' => self::TOLERANCIA, 'totais' => $tot, 'vendas' => $vendas, 'observacoes' => $obs];
    }

    /** Compradores do grupo: reservas_comprador da principal (com percentual) ou o cliente da reserva. */
    private function clientesDoGrupo(array $g, $compr): array
    {
        $p = $g[0];
        foreach ($g as $r) { if ((int) $r->Id === (int) ($r->grupo_id ?: $r->Id)) { $p = $r; break; } }
        $l = [];
        foreach ($compr[$p->Id] ?? [] as $c) { if ((int) $c->cod_cli > 0 && !isset($l[(int) $c->cod_cli])) { $l[(int) $c->cod_cli] = ['cod' => (int) $c->cod_cli, 'pct' => (float) $c->percentual]; } }
        if (!$l && (int) $p->cod_cli > 0) { $l[(int) $p->cod_cli] = ['cod' => (int) $p->cod_cli, 'pct' => 100.0]; }
        if ($l) {   // percentuais zerados ou que não fecham 100: divide igualmente (o cadastro antigo nem sempre preenche)
            $soma = array_sum(array_column($l, 'pct'));
            if (abs($soma - 100) > 0.01) { $n = count($l); foreach ($l as $k => $x) { $l[$k]['pct'] = round(100 / $n, 4); } }
        }
        return array_values($l);
    }

    private function avaliar(int $gid, array $g, array $x): array
    {
        $pend = []; $avisos = [];
        usort($g, function ($a, $b) use ($gid) { return ((int) $a->Id === $gid ? -1 : 0) - ((int) $b->Id === $gid ? -1 : 0) ?: (int) $a->Id - (int) $b->Id; });
        $p = $g[0];
        if ((int) $p->Id !== $gid) { $pend[] = 'A unidade principal do grupo (reserva ' . $gid . ') não está vendida no cadastro antigo.'; }
        $ids = array_map(function ($r) { return (int) $r->Id; }, $g);
        $numeros = array_map(function ($r) { return trim((string) $r->no_apto); }, $g);
        $dtVenda = $this->data($p->dt_reserva) ?: $this->data($p->data_base);
        $preco = round(array_sum(array_map(function ($r) { return (float) $r->vl_negociado; }, $g)), 2);
        $permuta = round(array_sum(array_map(function ($r) { return (float) $r->vlrPermuta; }, $g)), 2);
        $clientes = $this->clientesDoGrupo($g, $x['compr']);
        foreach (array_slice($g, 1) as $r) { if ((int) $r->cod_cli > 0 && $clientes && (int) $r->cod_cli !== $clientes[0]['cod']) { $avisos[] = 'A unidade ' . trim((string) $r->no_apto) . ' do grupo tem outro cliente no cadastro antigo (' . (int) $r->cod_cli . '); vale o da principal.'; } }

        // ---- já gerada?
        $ger = null; foreach ($ids as $i) { if (isset($x['gerados'][$i])) { $ger = $x['gerados'][$i]; break; } }

        // ---- unidades no novo processo
        $uids = [];
        foreach ($g as $r) {
            $n = trim((string) $r->no_apto); $u = $x['unis'][mb_strtolower($n)] ?? null;
            if (!$u) { $pend[] = 'A unidade ' . $n . ' não existe na Estruturação do empreendimento: cadastre-a antes de gerar o contrato.'; continue; }
            $uids[(int) $r->Id] = (int) $u->id;
            if ($ger) { continue; }
            $sit = $x['espelho'][(int) $u->id]->situacao ?? null;
            $c = $x['ctrUni'][(int) $u->id] ?? null; $rv = $x['resUni'][(int) $u->id] ?? null;
            if (!$sit) { $pend[] = 'A unidade ' . $n . ' não está no espelho comercial.'; }
            elseif ($c) { $pend[] = 'A unidade ' . $n . ' já tem o contrato ' . $c->numero . ' no novo processo.'; }
            elseif ($rv) { $pend[] = 'A unidade ' . $n . ' tem a reserva ' . $rv->numero . ' em andamento no novo processo.'; }
            elseif ($sit !== 'DISPONIVEL') { $pend[] = 'A unidade ' . $n . ' está "' . (config('comercial.situacoes_unidade')[$sit] ?? $sit) . '" no espelho comercial (só unidade disponível recebe o contrato antigo).'; }
        }
        if (!$clientes) { $pend[] = 'Venda sem comprador no cadastro antigo (informe o cliente na reserva).'; }

        // ---- títulos
        $lig = collect(); foreach ($ids as $i) { $lig = $lig->merge($x['titPorRes'][$i] ?? []); }
        $deb = $lig->reject(function ($t) { return $this->credito($t); });
        if ($deb->count()) { $avisos[] = $deb->count() . ' título(s) de débito ligados à reserva foram ignorados (só crédito vira parcela).'; }
        $lig = $lig->filter(function ($t) { return $this->credito($t); });
        $zer = $lig->filter(function ($t) { return round((float) $t->Valor, 2) <= 0; });
        if ($zer->count()) { $avisos[] = $zer->count() . ' título(s) com valor zerado foram ignorados.'; $lig = $lig->reject(function ($t) { return round((float) $t->Valor, 2) <= 0; }); }
        $soma = round($lig->sum(function ($t) { return (float) $t->Valor; }), 2);
        $sug = collect(); $somaSug = 0.0; $usaSug = false; $exclusivo = true; $faltaValor = false; $sugValor = null;

        // ---- sem nenhum título e com permuta no cadastro antigo (ou venda sem valor): contrato 100% em permuta
        $modoPermuta = !$lig->count() && ($permuta > 0 || $preco <= 0);
        if ($modoPermuta) {
            $tab = round(array_sum(array_map(function ($uid) use ($x) { return (float) ($x['tabela'][$uid] ?? 0); }, $uids)), 2);
            $sugValor = $tab > 0 ? $tab : null;
            $informado = isset($x['valores'][$gid]) ? round((float) $x['valores'][$gid], 2) : null;
            $valor = $informado ?: ($ger ? round((float) $ger->preco, 2) : ($permuta > 0 ? $permuta : ($preco > 0 ? $preco : null)));
            if (!$valor || $valor <= 0) {
                $faltaValor = true;
                $pend[] = 'Venda sem títulos e sem valor no cadastro antigo: informe o valor da permuta para gerar o contrato' . ($sugValor ? ' (tabela publicada: ' . $this->brl($sugValor) . ')' : '') . '.';
            } else {
                $preco = $valor; $permuta = $valor;
                $avisos[] = 'Sem títulos no financeiro: o contrato sai com 100% em permuta (' . $this->brl($valor) . ($informado ? ', valor informado na geração' : '') . ').';
            }
        } else {
            $esperado = round($preco - $permuta, 2);   // o que os títulos precisam somar (a permuta não tem título)
            // candidatos: mesmo cliente, mesma obra, conta de receita de venda, sem id_reserva; só se o cliente tiver esta única venda na obra
            foreach ($clientes as $c) {
                if (count($x['gruposDoCli'][$c['cod']] ?? []) > 1) { $exclusivo = false; continue; }
                // título já ligado a outro contrato não é candidato; o ligado ao próprio contrato gerado continua (a reanálise refaz o mesmo retrato)
                $sug = $sug->merge(($x['cand'][$c['cod']] ?? collect())->filter(function ($t) use ($x, $ger) { $dono = $x['ligados'][(int) $t->N] ?? null; return round((float) $t->Valor, 2) > 0 && ($dono === null || ($ger && $dono === (int) $ger->contrato_id)); }));
            }
            $somaSug = round($sug->sum(function ($t) { return (float) $t->Valor; }), 2);
            if ($preco <= 0) { $pend[] = 'Venda com títulos no financeiro, mas sem valor negociado no cadastro antigo.'; }
            if ($esperado > 0 && abs($esperado - $soma) > self::TOLERANCIA && $sug->count() && abs($esperado - $soma - $somaSug) <= self::TOLERANCIA) {
                $usaSug = true; $lig = $lig->merge($sug);
                $avisos[] = $sug->count() . ' título(s) do mesmo cliente sem vínculo com a reserva (soma ' . $this->brl($somaSug) . ') entram porque fecham exatamente a diferença: ' . $sug->pluck('N')->implode(', ') . '.';
            }
            $somaUso = round($lig->sum(function ($t) { return (float) $t->Valor; }), 2);
            $rot = $permuta > 0 ? 'o valor negociado menos a permuta (' . $this->brl($permuta) . ') é ' : 'o valor negociado é ';
            if ($esperado > 0 && !$lig->count()) { $pend[] = 'Nenhum título no financeiro ligado a esta venda.' . ($sug->count() ? ' Há ' . $sug->count() . ' título(s) do cliente sem vínculo (soma ' . $this->brl($somaSug) . '), mas não fecham o valor.' : ''); }
            elseif ($preco > 0 && abs($esperado - $somaUso) > self::TOLERANCIA) {
                $pend[] = 'Os títulos somam ' . $this->brl($somaUso) . ' e ' . $rot . $this->brl($esperado) . ' (diferença de ' . $this->brl($esperado - $somaUso) . ').'
                    . ($sug->count() && !$usaSug ? ' Títulos do cliente sem vínculo: ' . $sug->count() . ' (soma ' . $this->brl($somaSug) . '), que não fecham a diferença.' : '')
                    . (!$exclusivo ? ' O cliente tem mais de uma venda nesta obra, então títulos sem vínculo não são sugeridos.' : '');
            } elseif ($preco > 0 && abs($esperado - $somaUso) > 0.004) { $avisos[] = 'Diferença de ' . $this->brl($esperado - $somaUso) . ' entre o valor negociado e os títulos (arredondamento, dentro da tolerância).'; }
            if ($permuta > 0) { $avisos[] = 'Parte do valor em permuta (' . $this->brl($permuta) . '): entra como parcela de permuta, já quitada.'; }
        }
        $outraConta = $lig->filter(function ($t) use ($x) { return (int) $t->Desp !== $x['conta']; })->count();
        if ($outraConta) { $avisos[] = $outraConta . ' título(s) em conta diferente da receita de venda (' . $x['conta'] . ').'; }
        $outros = $lig->filter(function ($t) use ($x, $ger) { $c = $x['ligados'][(int) $t->N] ?? null; return $c !== null && (!$ger || $c !== (int) $ger->contrato_id); });
        if (!$ger && $outros->count()) { $pend[] = $outros->count() . ' título(s) já pertencem a outro contrato do novo processo: ' . $outros->pluck('N')->implode(', ') . '.'; }
        if (!$dtVenda) { $avisos[] = 'Sem data de venda no cadastro antigo: vale a emissão do primeiro título.'; }
        foreach ($ids as $i) { foreach ($x['notas'][$i] ?? [] as $n) { $avisos[] = 'Já tem NF-e ABI nº ' . $n->numero . ' (' . mb_strtolower($n->situacao) . ') pela reserva antiga: o contrato gerado mostra essa nota e não deve emitir outra.'; } }

        // ---- parcelas propostas (uma por título, em ordem de vencimento)
        $lig = $lig->sort(function ($a, $b) { return strcmp((string) $a->DataVenc, (string) $b->DataVenc) ?: (int) $a->N - (int) $b->N; })->values();
        $dtVenda = $dtVenda ?: ($lig->count() ? $this->data($lig[0]->DataCom) : null);
        $parcelas = []; $pagos = 0; $recebido = 0.0; $resumo = [];
        foreach ($lig as $i => $t) {
            $tipo = $this->tipoParcela($t, $i === 0, $dtVenda);
            $valor = round((float) $t->Valor, 2); $dp = $this->data($t->DataPagto);
            $pago = $dp ? ((float) $t->ValorPagto > 0 ? round((float) $t->ValorPagto, 2) : $valor) : 0.0;
            $sit = !$dp ? 'ABERTA' : ($pago + 0.004 < $valor ? 'ABERTA' : 'RECEBIDA');
            if ($dp) { $pagos++; $recebido += $pago; }
            $parcelas[] = ['ordem' => $i + 1, 'tipo' => $tipo, 'vencimento' => $this->data($t->DataVenc), 'valor' => $valor, 'indice' => $this->indiceDe($x['comMoeda'] ? ($t->moeda_id ? (int) $t->moeda_id : null) : null, $x['moedas']), 'fluxo_n' => (int) $t->N, 'cli_cod' => (int) $t->Fornecedor ?: null,
                'situacao' => $sit, 'valor_recebido' => $pago, 'data_baixa' => $dp, 'documento' => trim((string) $t->Dpl), 'sugerido' => $usaSug && $sug->contains('N', $t->N)];
            $resumo[$tipo] = ($resumo[$tipo] ?? 0) + 1;
        }
        // permuta: parcela não financeira (sem título), já quitada pelo bem recebido na venda antiga
        if ($permuta > 0 && !$faltaValor) {
            $parcelas[] = ['ordem' => count($parcelas) + 1, 'tipo' => 'PERMUTA', 'vencimento' => $dtVenda, 'valor' => $permuta, 'indice' => null, 'fluxo_n' => null, 'cli_cod' => $clientes[0]['cod'] ?? null,
                'situacao' => 'RECEBIDA_PERMUTA', 'valor_recebido' => $permuta, 'data_baixa' => $dtVenda, 'documento' => 'PERMUTA', 'sugerido' => false];
            $resumo['PERMUTA'] = 1;
        }
        if (!$ger && array_filter($parcelas, function ($q) { return !$q['vencimento'] && $q['fluxo_n']; })) { $pend[] = 'Há título sem data de vencimento no financeiro.'; }
        $ind = array_count_values(array_filter(array_column($parcelas, 'indice')));
        arsort($ind);
        $comTitulo = array_values(array_filter($parcelas, function ($q) { return (bool) $q['fluxo_n']; }));
        if ($comTitulo && !$ind) { $avisos[] = 'Os títulos não têm moeda/índice no financeiro: o contrato fica sem índice de correção (defina-o na regra de reajuste).'; }
        $somaUso = round(array_sum(array_column($comTitulo, 'valor')), 2);

        // retrato da origem: dados da venda e dos títulos (sem a baixa, que muda no dia a dia e é trazida pela Carteira)
        $hash = hash('sha256', json_encode(['g' => array_map(function ($r) { return [(int) $r->Id, trim((string) $r->no_apto), trim((string) $r->Status), round((float) $r->vl_negociado, 2), (int) $r->cod_cli]; }, $g),
            't' => array_map(function ($q) { return [$q['fluxo_n'], $q['valor'], $q['vencimento']]; }, $parcelas)]));

        $status = $ger ? 'GERADA' : ($pend ? 'PENDENTE' : 'PRONTA');
        return ['reserva_id' => $gid, 'reservas' => $ids, 'unidades' => $numeros, 'unidade_ids' => $uids, 'clientes' => array_map(function ($c) use ($x) { return $c + ['nome' => isset($x['cliNome'][$c['cod']]) ? trim((string) $x['cliNome'][$c['cod']]) : null]; }, $clientes),
            'data_venda' => $dtVenda, 'data_base' => $this->data($p->data_base), 'entrega' => $this->data($p->entrega_data), 'comissao' => round(array_sum(array_map(function ($r) { return (float) $r->Vlr_comissao; }, $g)), 2),
            'modo' => $modoPermuta ? 'PERMUTA' : 'TITULOS', 'falta_valor' => $faltaValor, 'valor_sugerido' => $sugValor,
            'preco' => $preco, 'permuta' => $permuta, 'soma_titulos' => $somaUso, 'titulos' => count($comTitulo), 'pagos' => $pagos, 'recebido' => round($recebido, 2), 'tipos' => $resumo, 'indice' => $ind ? array_key_first($ind) : null,
            'status' => $status, 'pendencias' => $pend, 'avisos' => $avisos, 'hash_origem' => $hash, 'parcelas' => $parcelas,
            'contrato' => $ger ? ['id' => (int) $ger->contrato_id, 'numero' => $ger->numero, 'situacao' => $ger->situacao, 'origem_mudou' => $ger->principal && $ger->hash_origem !== $hash] : null];
    }

    // ================================================================== geração

    /**
     * Gera os contratos das vendas PRONTAS ($reservas = ids das reservas principais; vazio = todas as prontas).
     * Cada venda roda na sua transação; a falha de uma vai para 'falhas' e as demais seguem.
     */
    public function gerar(int $empId, array $reservas = [], array $valores = []): array
    {
        $this->exigir('contratos_legado');
        $e = $this->empAcesso($empId);
        $this->exigirOperavel($e);
        $db = $this->db(); $s = $db->getSchemaBuilder();
        if (!$s->hasTable('com_leg_contratos') || !$s->hasColumn('com_contratos', 'leg_reserva_id')) { throw new TerrenoException('A base ainda não está preparada para os contratos do cadastro antigo (migration 2027_01_19_100000_comercial_contratos_legado).'); }
        if (!$s->hasTable('fin_receber') || !$s->hasTable('fin_receber_parcelas')) { throw new TerrenoException('A base ainda não tem o Contas a Receber (fin_receber): o contrato antigo precisa nascer com o financeiro espelhado.'); }
        CentroCustoGuarda::exigir($db, $e, 'ComLegadoContratoService::gerar');
        $reservas = array_map('intval', $reservas);
        // valor de permuta informado só vale para venda pedida pelo nome (nunca para "gerar todas")
        $valores = array_intersect_key(array_combine(array_map('intval', array_keys($valores)), array_values($valores)) ?: [], array_flip($reservas));
        $a = $this->montar($e, $valores);
        $alvo = array_values(array_filter($a['vendas'], function ($v) use ($reservas) { return $v['status'] === 'PRONTA' && (!$reservas || in_array($v['reserva_id'], $reservas, true)); }));
        if ($reservas) {
            $fora = array_diff($reservas, array_column($alvo, 'reserva_id'));
            if ($fora) { throw new TerrenoException('Só vendas prontas podem ser geradas. Fora disso: reserva(s) ' . implode(', ', $fora) . '.'); }
        }
        if (!$alvo) { return ['execucao' => null, 'gerados' => [], 'falhas' => [], 'message' => 'Nenhuma venda pronta para gerar.']; }

        $agora = now();
        $exec = $s->hasTable('com_leg_execucoes') ? (int) $db->table('com_leg_execucoes')->insertGetId(['tipo' => 'CONTRATOS', 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'resumo' => json_encode(['emp_id' => $empId, 'alvo' => count($alvo)], JSON_UNESCAPED_UNICODE), 'created_at' => $agora, 'updated_at' => $agora]) : null;
        $gerados = []; $falhas = [];
        foreach ($alvo as $v) {
            try {
                $gerados[] = $this->tx(function () use ($empId, $v, $exec) { return $this->criarContrato($empId, $v, $exec); });
            } catch (TerrenoException $x) {
                $falhas[] = ['reserva_id' => $v['reserva_id'], 'unidades' => implode(' + ', $v['unidades']), 'motivo' => implode(' ', $x->erros())];
            } catch (\Throwable $x) {
                report($x);
                $falhas[] = ['reserva_id' => $v['reserva_id'], 'unidades' => implode(' + ', $v['unidades']), 'motivo' => 'Erro inesperado: ' . $x->getMessage()];
            }
        }
        if ($exec) {
            $db->table('com_leg_execucoes')->where('id', $exec)->update(['criadas' => count($gerados), 'titulos' => array_sum(array_column($gerados, 'parcelas')), 'resumo' => json_encode(['emp_id' => $empId, 'alvo' => count($alvo), 'contratos' => array_column($gerados, 'numero'), 'falhas' => $falhas], JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        }
        $msg = count($gerados) . ' contrato(s) gerado(s) do cadastro antigo' . ($gerados ? ' (' . $this->brl(array_sum(array_column($gerados, 'preco'))) . ')' : '') . '.';
        if ($falhas) { $msg .= ' ' . count($falhas) . ' venda(s) não gerada(s): ' . implode(' | ', array_map(function ($f) { return $f['unidades'] . ': ' . $f['motivo']; }, array_slice($falhas, 0, 3))) . '.'; }
        return ['execucao' => $exec, 'gerados' => $gerados, 'falhas' => $falhas, 'message' => $msg];
    }

    private function numero(int $empId): string
    {
        $db = $this->db();
        $n = (int) $db->table('com_contratos')->where('emp_id', $empId)->count() + 1;
        do { $num = 'CTR-' . $empId . '-' . str_pad((string) $n++, 5, '0', STR_PAD_LEFT); } while ($db->table('com_contratos')->where('numero', $num)->exists());
        return $num;
    }

    /** Lead do cliente do cadastro antigo: o que já tem o cli_cod ou um novo (origem LEGADO, fora do funil do empreendimento). */
    private function leadDe(int $cod): int
    {
        $db = $this->db();
        $l = $db->table('com_leads')->where('cli_cod', $cod)->orderBy('id')->value('id');
        if ($l) { return (int) $l; }
        $c = $db->table('cli')->where('Cod', $cod)->first();
        if (!$c) { throw new TerrenoException('O cliente ' . $cod . ' não existe no cadastro de clientes.'); }
        $doc = trim((string) $c->Cnpj); $dig = preg_replace('/\D+/', '', $doc);
        return (int) $db->table('com_leads')->insertGetId(['tipo_pessoa' => (strtoupper((string) $c->tipo_cli) === 'J' || strlen($dig) === 14) ? 'PJ' : 'PF', 'nome' => mb_substr(trim((string) ($c->Razao ?: $c->Nome)) ?: ('Cliente ' . $cod), 0, 150),
            'cpf_cnpj' => $doc !== '' ? mb_substr($doc, 0, 18) : null, 'telefone' => trim((string) $c->Fone) !== '' ? mb_substr(trim((string) $c->Fone), 0, 20) : null, 'email' => trim((string) $c->Email) !== '' ? mb_substr(trim((string) $c->Email), 0, 150) : null,
            'origem' => 'LEGADO', 'emp_id' => null, 'cli_cod' => $cod, 'consentimento' => 0, 'observacoes' => 'Cliente do cadastro antigo, trazido pelo contrato da base histórica.', 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function criarContrato(int $empId, array $v, ?int $exec): array
    {
        $e = $this->empAcesso($empId, true);
        $db = $this->db(); $agora = now();
        // revalida dentro da transação, com trava: venda ainda não ligada, unidades livres, títulos sem dono
        if ($db->table('com_leg_contratos')->whereIn('reserva_id', $v['reservas'])->lockForUpdate()->exists() || $db->table('com_contratos')->where('leg_reserva_id', $v['reserva_id'])->exists()) { throw new TerrenoException('Esta venda já foi gerada.'); }
        $esp = $db->table('com_unidades')->where('emp_id', $empId)->whereIn('unidade_id', array_values($v['unidade_ids']))->lockForUpdate()->get()->keyBy('unidade_id');
        foreach ($v['unidade_ids'] as $rid => $uid) {
            $l = $esp[$uid] ?? null;
            if (!$l || $l->situacao !== 'DISPONIVEL') { throw new TerrenoException('A unidade mudou de situação no espelho desde a simulação.'); }
            if ($db->table('com_contratos')->where('unidade_id', $uid)->where('situacao', '<>', 'CANCELADO')->exists()) { throw new TerrenoException('A unidade ganhou contrato desde a simulação.'); }
        }
        $ns = array_values(array_filter(array_column($v['parcelas'], 'fluxo_n')));   // a parcela de permuta não tem título
        if ($ns && ($db->table('com_recebiveis')->whereIn('fluxo_n', $ns)->exists() || $db->table('fin_receber_parcelas')->whereIn('fluxo_n', $ns)->exists())) { throw new TerrenoException('Algum título passou a pertencer a outro contrato desde a simulação.'); }
        $reais = FluxoPonte::de($db)->titulos($ns, ['N', 'Valor', 'DataVenc']);
        foreach ($v['parcelas'] as $q) {
            if (!$q['fluxo_n']) { continue; }
            $t = $reais[$q['fluxo_n']] ?? null;
            if (!$t || abs(round((float) $t->Valor, 2) - $q['valor']) > 0.004) { throw new TerrenoException('O título ' . $q['fluxo_n'] . ' mudou no financeiro desde a simulação. Simule de novo.'); }
        }

        $principal = $v['unidade_ids'][$v['reserva_id']];
        $num = $this->numero($empId);
        $ativado = ($v['data_venda'] ?: date('Y-m-d')) . ' 00:00:00';
        $comp = $v['data_base'] ?: $v['data_venda'];
        $u = $db->table('emp_unidades')->where('id', $principal)->first();
        $quadro = ['origem' => 'Cadastro antigo (reserva ' . $v['reserva_id'] . ')', 'empresa_vendedora' => ['nome' => $e->spe_razao ?: ($e->empresa_responsavel ?: $e->nome), 'cnpj' => $e->spe_cnpj], 'empreendimento' => ['codigo' => $e->codigo, 'nome' => $e->nome, 'endereco' => $e->endereco],
            'unidade' => ['numero' => $u->numero, 'area_privativa' => (float) $u->area_privativa, 'area_comum' => (float) $u->area_comum, 'area_total' => (float) $u->area_total, 'fracao_ideal' => (float) $u->fracao_ideal, 'vagas' => (int) $u->vagas, 'vaga_ident' => $u->vaga_ident],
            'unidades_do_grupo' => $v['unidades'], 'complementos' => [], 'preco' => $v['preco'], 'permuta' => $v['permuta'], 'saldo_financeiro' => round($v['preco'] - $v['permuta'], 2), 'parcelas' => [], 'indices' => ['ate_chaves' => $v['indice'], 'apos_chaves' => null, 'juros_apos_pct' => 0, 'evento_transicao' => 'ENTREGA_CHAVES'], 'garantias' => null, 'chaves_previstas' => $v['entrega']];
        foreach ($v['parcelas'] as $q) { $k = $q['tipo']; $quadro['parcelas'][$k] = $quadro['parcelas'][$k] ?? ['quantidade' => 0, 'total' => 0.0]; $quadro['parcelas'][$k]['quantidade']++; $quadro['parcelas'][$k]['total'] = round($quadro['parcelas'][$k]['total'] + $q['valor'], 2); }
        $cid = (int) $db->table('com_contratos')->insertGetId(['numero' => $num, 'emp_id' => $empId, 'unidade_id' => $principal, 'reserva_id' => null, 'proposta_id' => null, 'tabela_id' => null, 'oportunidade_id' => null, 'situacao' => 'ATIVO',
            'preco' => $v['preco'], 'permuta_valor' => $v['permuta'], 'saldo_financeiro' => round($v['preco'] - $v['permuta'], 2), 'indice_ate' => $v['indice'], 'indice_apos' => null, 'juros_apos_pct' => 0, 'evento_transicao' => 'ENTREGA_CHAVES',
            'data_chaves_prevista' => $v['entrega'], 'comissao_pct' => $v['preco'] > 0 && $v['comissao'] > 0 ? round($v['comissao'] / $v['preco'] * 100, 4) : 0, 'garantias' => null, 'complementos_ids' => '[]', 'quadro_resumo' => json_encode($quadro, JSON_UNESCAPED_UNICODE),
            'minuta_versao' => 0, 'hash_conteudo' => $v['hash_origem'], 'ativado_em' => $ativado, 'ativado_por' => mb_substr(($this->usuario() ?: 'sistema') . ' (cadastro antigo)', 0, 100),
            'motivo' => 'Contrato gerado da venda do cadastro antigo: reserva(s) ' . implode(', ', $v['reservas']) . ', unidade(s) ' . implode(' + ', $v['unidades']) . ($v['modo'] === 'PERMUTA' ? '. Venda 100% em permuta (sem títulos no financeiro).' : '.'), 'versao' => 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(),
            'created_at' => $agora, 'updated_at' => $agora, 'competencia_base' => $comp ? substr($comp, 0, 7) : null, 'origem' => 'LEGADO', 'leg_reserva_id' => $v['reserva_id']]);

        // partes (comprador do cadastro antigo; cli_cod já vinculado)
        foreach ($v['clientes'] as $c) {
            $db->table('com_contrato_partes')->insert(['contrato_id' => $cid, 'lead_id' => $this->leadDe($c['cod']), 'papel' => 'COMPRADOR', 'participacao_pct' => $c['pct'], 'cli_cod' => $c['cod']]);
        }
        // parcelas e recebíveis (um por título do fluxo; o título não é alterado)
        $cli = $v['clientes'][0]['cod'];
        foreach ($v['parcelas'] as $q) {
            $db->table('com_contrato_parcelas')->insert(['contrato_id' => $cid, 'tipo' => $q['tipo'], 'ordem' => $q['ordem'], 'vencimento' => $q['vencimento'], 'valor' => $q['valor'], 'indice' => $q['indice']]);
            $db->table('com_recebiveis')->insert(['chave' => 'C' . $cid . '-' . $q['ordem'], 'emp_id' => $empId, 'contrato_id' => $cid, 'unidade_id' => $principal, 'ordem' => $q['ordem'], 'tipo' => $q['tipo'], 'vencimento' => $q['vencimento'],
                'valor_original' => $q['valor'], 'valor_recebido' => $q['valor_recebido'], 'situacao' => $q['situacao'], 'cli_cod' => $q['cli_cod'] ?: $cli, 'fluxo_n' => $q['fluxo_n'], 'indice' => $q['indice'], 'data_baixa' => in_array($q['situacao'], ['RECEBIDA', 'RECEBIDA_PERMUTA'], true) ?$q['data_baixa'] : null, 'created_at' => $agora, 'updated_at' => $agora]);
        }
        // unidades vendidas (fluxo próprio: a matriz do funil não passa de DISPONIVEL para VENDIDA)
        foreach ($v['unidade_ids'] as $rid => $uid) {
            $l = $esp[$uid]; $motivo = 'Contrato ' . $num . ' (cadastro antigo, reserva ' . $rid . ')';
            $db->table('com_unidades')->where('id', $l->id)->update(['situacao' => 'VENDIDA', 'motivo' => mb_substr($motivo, 0, 255), 'versao' => (int) $l->versao + 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => $agora]);
            $this->registrar($empId, 'UNIDADE VENDIDA', ['situacao' => $l->situacao, 'versao' => (int) $l->versao], ['situacao' => 'VENDIDA', 'versao' => (int) $l->versao + 1], $motivo, null, null, 'UNIDADE', $uid, 'LEGADO:contrato');
            $db->table('com_leg_contratos')->insert(['emp_id' => $empId, 'contrato_id' => $cid, 'reserva_id' => $rid, 'unidade_id' => $uid, 'principal' => $rid === $v['reserva_id'] ? 1 : 0, 'hash_origem' => $v['hash_origem'], 'execucao_id' => $exec, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => $agora, 'updated_at' => $agora]);
        }
        // conferência interna antes de gravar o financeiro
        $soma = round((float) $db->table('com_contrato_parcelas')->where('contrato_id', $cid)->sum('valor'), 2);
        if (abs($soma - $v['preco']) > self::TOLERANCIA) { throw new TerrenoException('As parcelas gravadas (' . $this->brl($soma) . ') não fecham com o valor negociado (' . $this->brl($v['preco']) . ').'); }
        $fin = app(FinReceberService::class)->espelharEmTransacao($e, $cid, 'ComLegadoContratoService::gerar', 'legado');
        $this->registrar($empId, 'CONTRATO GERADO DO CADASTRO ANTIGO', null, ['numero' => $num, 'reservas' => $v['reservas'], 'unidades' => $v['unidades'], 'modo' => $v['modo'], 'preco' => $v['preco'], 'permuta' => $v['permuta'], 'parcelas' => count($v['parcelas']), 'pagas' => $v['pagos'], 'recebido' => $v['recebido'],
            'tipos' => $v['tipos'], 'avisos' => $v['avisos'], 'hash_origem' => $v['hash_origem'], 'financeiro' => ['receber_id' => $fin['receber_id'], 'parcelas' => $fin['criadas']], 'execucao' => $exec], null, null, null, 'CONTRATO', $cid, 'LEGADO:contrato');
        return ['contrato_id' => $cid, 'numero' => $num, 'reserva_id' => $v['reserva_id'], 'unidades' => implode(' + ', $v['unidades']), 'preco' => $v['preco'], 'parcelas' => count($v['parcelas']), 'pagas' => $v['pagos']];
    }

    // ================================================================== desfazer

    /**
     * Desfaz um contrato gerado do cadastro antigo (para corrigir a origem e gerar de novo). Recusa se o novo processo já
     * movimentou o contrato. Não toca no fluxo (que nunca foi alterado); o histórico (com_historicos) é preservado.
     */
    public function desfazer(int $empId, int $cid, ?string $motivo): array
    {
        $this->exigir('contratos_legado');
        $motivo = trim((string) $motivo);
        if (mb_strlen($motivo) < 10) { throw new TerrenoException('Informe o motivo (mínimo de 10 caracteres).'); }
        return $this->tx(function () use ($empId, $cid, $motivo) {
            $this->empAcesso($empId, true);
            $db = $this->db(); $s = $db->getSchemaBuilder();
            $c = $db->table('com_contratos')->where('id', $cid)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$c) { throw new TerrenoException('Contrato não encontrado.', 404); }
            if (($c->origem ?? '') !== 'LEGADO') { throw new TerrenoException('Só contratos gerados do cadastro antigo podem ser desfeitos aqui.'); }
            $bloq = [];
            $conta = function ($t, $col = 'contrato_id') use ($db, $s, $cid) { return $s->hasTable($t) ? (int) $db->table($t)->where($col, $cid)->count() : 0; };
            foreach (['com_renegociacoes' => 'renegociação', 'com_reajuste_calculos' => 'cálculo de reajuste', 'com_reajuste_eventos' => 'evento de reajuste (entrega das chaves)', 'com_reajuste_regras' => 'regra de reajuste', 'com_permutas' => 'permuta', 'com_comissoes' => 'comissão', 'com_contrato_versoes' => 'minuta', 'com_contrato_assinaturas' => 'assinatura'] as $t => $nome) {
                if ($n = $conta($t)) { $bloq[] = $n . ' ' . $nome . '(s)'; }
            }
            if ($db->table('com_recebiveis')->where('contrato_id', $cid)->where(function ($w) { $w->whereNotNull('reneg_id')->orWhere('situacao', 'SUBSTITUIDA'); })->exists()) { $bloq[] = 'recebíveis renegociados'; }
            $h = $db->table('fin_receber')->where('contrato_id', $cid)->first();
            if ($h && $s->hasTable('fin_baixas_vinculos') && $db->table('fin_baixas_vinculos as v')->join('fin_receber_parcelas as p', 'p.id', '=', 'v.parcela_id')->where('p.receber_id', $h->id)->exists()) { $bloq[] = 'baixas registradas no Contas a Receber'; }
            if ($bloq) { throw new TerrenoException('O contrato ' . $c->numero . ' já tem movimento no novo processo e não pode ser desfeito: ' . implode(', ', $bloq) . '.'); }

            $legs = $db->table('com_leg_contratos')->where('contrato_id', $cid)->get();
            $leads = $db->table('com_contrato_partes')->where('contrato_id', $cid)->pluck('lead_id')->all();
            $nRec = (int) $db->table('com_recebiveis')->where('contrato_id', $cid)->count();
            if ($h) { $db->table('fin_receber_parcelas')->where('receber_id', $h->id)->update(['substituida_por' => null]); $db->table('fin_receber_parcelas')->where('receber_id', $h->id)->delete(); $db->table('fin_receber')->where('id', $h->id)->delete(); }
            $db->table('com_recebiveis')->where('contrato_id', $cid)->delete();
            $db->table('com_contrato_parcelas')->where('contrato_id', $cid)->delete();
            $db->table('com_contrato_partes')->where('contrato_id', $cid)->delete();
            $db->table('com_leg_contratos')->where('contrato_id', $cid)->delete();
            foreach ($legs as $l) {
                $u = $db->table('com_unidades')->where('emp_id', $empId)->where('unidade_id', $l->unidade_id)->lockForUpdate()->first();
                if ($u && $u->situacao === 'VENDIDA') {
                    $db->table('com_unidades')->where('id', $u->id)->update(['situacao' => 'DISPONIVEL', 'motivo' => null, 'versao' => (int) $u->versao + 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => now()]);
                    $this->registrar($empId, 'UNIDADE DISPONÍVEL', ['situacao' => 'VENDIDA', 'versao' => (int) $u->versao], ['situacao' => 'DISPONIVEL', 'versao' => (int) $u->versao + 1], 'Contrato ' . $c->numero . ' do cadastro antigo desfeito: ' . $motivo, null, null, 'UNIDADE', (int) $l->unidade_id, 'LEGADO:contrato');
                }
            }
            $db->table('com_contratos')->where('id', $cid)->delete();
            // leads criados só para este contrato (origem LEGADO e sem outro uso) saem junto
            $soltos = 0;
            foreach (array_unique(array_map('intval', $leads)) as $lid) {
                $l = $db->table('com_leads')->where('id', $lid)->first();
                if (!$l || $l->origem !== 'LEGADO') { continue; }
                $usado = $db->table('com_contrato_partes')->where('lead_id', $lid)->exists() || $db->table('com_oportunidades')->where('lead_id', $lid)->exists() || $db->table('com_proposta_participantes')->where('lead_id', $lid)->exists() || $db->table('com_reservas')->where('lead_id', $lid)->exists() || $db->table('com_contrato_assinaturas')->where('lead_id', $lid)->exists();
                if (!$usado) { $db->table('com_leads')->where('id', $lid)->delete(); $soltos++; }
            }
            $this->registrar($empId, 'CONTRATO DO CADASTRO ANTIGO DESFEITO', ['numero' => $c->numero, 'reservas' => $legs->pluck('reserva_id')->all(), 'preco' => (float) $c->preco, 'recebiveis' => $nRec], null, $motivo, null, null, 'CONTRATO', $cid, 'LEGADO:contrato');
            return ['numero' => $c->numero, 'recebiveis' => $nRec, 'leads_removidos' => $soltos, 'message' => 'Contrato ' . $c->numero . ' desfeito: ' . $nRec . ' recebível(is) removido(s) e unidade(s) de volta a disponível. O financeiro antigo não foi alterado.'];
        });
    }

    // ================================================================== conferência

    /**
     * Confere os contratos gerados contra a origem e o financeiro. Cada item: nivel (ERRO | AVISO | INFO), contrato, mensagem.
     * Só leitura.
     */
    public function conferir(int $empId): array
    {
        $this->exigir('consultar_legado');
        $e = $this->empAcesso($empId);
        $db = $this->db(); $r = [];
        $add = function ($nivel, $ref, $msg) use (&$r) { $r[] = ['nivel' => $nivel, 'contrato' => $ref, 'mensagem' => $msg]; };
        if (!$db->getSchemaBuilder()->hasTable('com_leg_contratos')) { $add('ERRO', '-', 'A base ainda não está preparada (migration 2027_01_19_100000_comercial_contratos_legado).'); return ['itens' => $r, 'contratos' => 0]; }
        $a = $this->montar($e);
        $porRes = collect($a['vendas'])->keyBy('reserva_id');
        $cs = $db->table('com_contratos')->where('emp_id', $empId)->where('origem', 'LEGADO')->orderBy('numero')->get();
        foreach ($cs as $c) {
            $ref = $c->numero;
            $legs = $db->table('com_leg_contratos')->where('contrato_id', $c->id)->get();
            if (!$legs->count()) { $add('ERRO', $ref, 'Contrato de origem LEGADO sem vínculo com a venda antiga.'); continue; }
            $v = $porRes[(int) $c->leg_reserva_id] ?? null;
            $res = $db->table('reservas')->whereIn('Id', $legs->pluck('reserva_id')->all())->get(['Id', 'Status', 'no_apto'])->keyBy('Id');
            foreach ($legs as $l) {
                $x = $res[$l->reserva_id] ?? null;
                if (!$x) { $add('ERRO', $ref, 'A reserva ' . $l->reserva_id . ' não existe mais no cadastro antigo.'); }
                elseif (trim((string) $x->Status) !== 'Vendido') { $add('ERRO', $ref, 'A unidade ' . trim((string) $x->no_apto) . ' está "' . trim((string) $x->Status) . '" no cadastro antigo (distrato?): o contrato precisa ser revisto.'); }
                $u = $db->table('com_unidades')->where('unidade_id', $l->unidade_id)->value('situacao');
                if ($u !== 'VENDIDA') { $add('ERRO', $ref, 'A unidade do contrato está "' . $u . '" no espelho comercial (esperado: vendida).'); }
            }
            if ($c->situacao !== 'ATIVO') { $add('AVISO', $ref, 'Contrato em situação ' . $c->situacao . '.'); }
            if ($v && $v['contrato'] && $v['contrato']['origem_mudou']) {
                $atuais = array_column($v['parcelas'], 'fluxo_n');
                $meus = $db->table('com_recebiveis')->where('contrato_id', $c->id)->whereNotNull('fluxo_n')->pluck('fluxo_n')->map(function ($n) { return (int) $n; })->all();
                $novos = array_diff($atuais, $meus);
                $add('AVISO', $ref, 'A venda ou os títulos mudaram no cadastro antigo depois da geração' . ($novos ? ': ' . count($novos) . ' título(s) novo(s) ligado(s) à reserva (' . implode(', ', array_slice($novos, 0, 8)) . ')' : '') . '. Se não houver movimento no novo processo, desfaça e gere de novo.');
            }
            $soma = round((float) $db->table('com_contrato_parcelas')->where('contrato_id', $c->id)->sum('valor'), 2);
            if (abs($soma - (float) $c->preco) > self::TOLERANCIA) { $add('ERRO', $ref, 'Parcelas (' . $this->brl($soma) . ') diferentes do preço (' . $this->brl((float) $c->preco) . ').'); }
            $recs = $db->table('com_recebiveis')->where('contrato_id', $c->id)->whereNotNull('fluxo_n')->get();
            $fl = FluxoPonte::de($db)->titulos($recs->pluck('fluxo_n')->all(), ['N', 'Valor', 'DataPagto', 'ValorPagto']);
            $sumidos = 0; $alterados = 0; $baixaNova = 0;
            foreach ($recs as $x) {
                $t = $fl[$x->fluxo_n] ?? null;
                if (!$t) { $sumidos++; continue; }
                if ($x->situacao !== 'SUBSTITUIDA' && abs(round((float) $t->Valor, 2) - (float) $x->valor_original) > 0.004 && !$x->reneg_id) { $alterados++; }
                if ($x->situacao === 'ABERTA' && $this->data($t->DataPagto) && abs((float) $x->valor_recebido - (float) ($t->ValorPagto ?: $t->Valor)) > 0.004) { $baixaNova++; }
            }
            if ($sumidos) { $add('ERRO', $ref, $sumidos . ' título(s) do contrato não existem mais no financeiro.'); }
            if ($alterados) { $add('ERRO', $ref, $alterados . ' título(s) com valor diferente do recebível (alterados no financeiro antigo).'); }
            if ($baixaNova) { $add('INFO', $ref, $baixaNova . ' título(s) baixados no financeiro depois da geração: use "Sincronizar baixas" na Carteira.'); }
            try {
                $fc = app(FinReceberService::class)->conferirContrato($empId, (int) $c->id);
                foreach ($fc['divergencias'] as $d) { if (($d['gravidade'] ?? '') === 'ERRO') { $add('ERRO', $ref, 'Contas a Receber: ' . $d['detalhe']); } }
            } catch (TerrenoException $x) { $add('INFO', $ref, 'Contas a Receber não conferido: ' . implode(' ', $x->erros())); }
        }
        $pend = $a['totais']['pendentes'];
        if ($pend) { $add('INFO', '-', $pend . ' venda(s) do cadastro antigo ainda pendente(s) de correção na origem (veja a simulação).'); }
        if ($a['totais']['prontas']) { $add('INFO', '-', $a['totais']['prontas'] . ' venda(s) pronta(s) ainda não gerada(s).'); }
        if (!$r) { $add('INFO', '-', 'Tudo confere: ' . $cs->count() . ' contrato(s) do cadastro antigo batem com a origem e o financeiro.'); }
        return ['itens' => $r, 'contratos' => $cs->count()];
    }
}

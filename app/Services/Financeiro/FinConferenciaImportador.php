<?php

namespace App\Services\Financeiro;

use App\Services\Terreno\TerrenoException;

/**
 * Importa para a Conferência Financeira as divergências do cadastro legado de recebíveis (rec_*, fluxo, reservas, cli, cub).
 *
 * LEITURA no legado, GRAVAÇÃO só em fin_conferencia* (InnoDB, uma transação). Idempotente pela chave de cada pendência:
 * o que já foi importado não é regravado nem perde decisão. Sem a opção de gravar, apenas simula.
 *
 * Pendências geradas:
 *  - CUB_COTACAO        um contrato por pendência: parcelas abertas em CUB cuja quantidade gravada não fecha com a cotação do contrato;
 *  - RESIDUAL_BAIXA     título residual de baixa parcial que não confere com a divisão proporcional (config titulos_residuais);
 *  - CLIENTE_DIVERGENTE contrato de recebíveis e reserva apontam para clientes diferentes.
 */
class FinConferenciaImportador
{
    private $db;
    private $usuario;
    private $cfg;
    private $cub;

    public function __construct($db, string $usuario = 'Importação automática')
    {
        $this->db = $db;
        $this->usuario = $usuario;
        $this->cfg = config('fin_conferencia.importacao');
    }

    /** @return array ['gravou' => bool, 'itens' => [...], 'totais' => [...]] */
    public function importar(bool $gravar = false): array
    {
        $candidatas = array_merge($this->candidatasCub(), $this->candidatasResiduais(), $this->candidatasCliente());
        $existentes = $this->db->table('fin_conferencias')->pluck('id', 'chave')->all();
        $itens = [];
        foreach ($candidatas as $c) {
            $c['acao'] = isset($existentes[$c['chave']]) ? 'ja_existe' : 'criar';
            $itens[] = $c;
        }
        $criar = array_values(array_filter($itens, function ($i) { return $i['acao'] === 'criar'; }));
        if ($gravar && $criar) {
            $this->db->beginTransaction();
            try {
                foreach ($criar as $c) { $this->gravar($c); }
                $this->db->commit();
            } catch (\Throwable $e) {
                $this->db->rollBack();
                throw $e;
            }
        }
        return [
            'gravou' => $gravar && $criar,
            'itens'  => array_map(function ($i) {
                return ['chave' => $i['chave'], 'tipo' => $i['tipo'], 'titulo' => $i['titulo'], 'acao' => $i['acao'], 'parcelas' => count($i['parcelas']),
                        'diferenca' => $i['cabecalho']['diferenca'], 'historico' => count($i['historico']), 'documentos' => count($i['documentos'])];
            }, $itens),
            'totais' => [
                'candidatas' => count($itens), 'a_criar' => count($criar), 'ja_existentes' => count($itens) - count($criar),
                'parcelas' => array_sum(array_map(function ($i) { return count($i['parcelas']); }, $criar)),
                'historico' => array_sum(array_map(function ($i) { return count($i['historico']); }, $criar)),
                'documentos' => array_sum(array_map(function ($i) { return count($i['documentos']); }, $criar)),
            ],
        ];
    }

    /* ------------------------------------------------------------------ gravação (só fin_conferencia*) */

    private function gravar(array $c): void
    {
        $agora = now();
        $cab = $c['cabecalho'];
        foreach (['cliente' => 150, 'unidade' => 80, 'empreendimento' => 120] as $k => $max) {
            if (isset($cab[$k])) { $cab[$k] = mb_substr((string) $cab[$k], 0, $max); }
        }
        $id = (int) $this->db->table('fin_conferencias')->insertGetId($cab + [
            'chave' => $c['chave'], 'tipo' => $c['tipo'], 'titulo' => mb_substr($c['titulo'], 0, 160), 'resumo' => json_encode($c['resumo'], JSON_UNESCAPED_UNICODE),
            'situacao' => 'PENDENTE', 'versao' => 1, 'importado_em' => $agora, 'importado_por' => $this->usuario, 'created_at' => $agora, 'updated_at' => $agora,
        ]);
        foreach (array_chunk($c['parcelas'], 100) as $lote) {
            $this->db->table('fin_conferencia_parcelas')->insert(array_map(function ($p) use ($id) { return $p + ['conferencia_id' => $id]; }, $lote));
        }
        foreach ($c['historico'] as $h) {
            $this->db->table('fin_conferencia_historico')->insert($h + ['conferencia_id' => $id, 'created_at' => $agora]);
        }
        $this->db->table('fin_conferencia_historico')->insert([
            'conferencia_id' => $id, 'categoria' => 'IMPORTACAO', 'acao' => 'Pendência importada do cadastro legado', 'ocorrido_em' => $agora, 'para_situacao' => 'PENDENTE',
            'detalhe' => $c['chave'] . ': ' . count($c['parcelas']) . ' parcela(s), ' . count($c['historico']) . ' registro(s) de histórico e ' . count($c['documentos']) . ' documento(s) a conferir.',
            'usuario' => $this->usuario, 'created_at' => $agora,
        ]);
        foreach ($c['documentos'] as $d) {
            $this->db->table('fin_conferencia_documentos')->insert($d + ['conferencia_id' => $id, 'situacao' => 'PENDENTE']);
        }
    }

    /* ------------------------------------------------------------------ CUB */

    private function candidatasCub(): array
    {
        $tol = (float) $this->cfg['tolerancia_cub'];
        $cub = $this->cubTabela();
        $ref = $this->cfg['cub_referencia'];
        $cubRef = $cub[$ref] ?? (count($cub) ? end($cub) : 0.0);
        $rows = $this->db->table('rec_parcelas as p')
            ->join('rec_contratos as c', 'c.id', '=', 'p.contrato_id')->join('fluxo as f', 'f.N', '=', 'p.fluxo_n')
            ->where('p.ativa', 1)->whereNull('p.renegociacao_id')->where('p.tipo', '<>', 'PERMUTA')
            ->where('f.Valor', '>', 0)->whereNull('f.DataPagto')->where('c.moeda_id', 1)->where('f.valor_em_cub', '>', 0)
            ->orderBy('p.contrato_id')->orderBy('p.vencimento')->orderBy('f.N')
            ->get(['p.contrato_id', 'p.tipo', 'p.vencimento', 'p.qtd_cub as rec_qtd', 'p.updated_at as rec_atualizado', 'f.N', 'f.Dpl', 'f.Valor', 'f.valor_em_cub', 'f.created_at as fl_criado', 'f.updated_at as fl_atualizado', 'c.valor_cotacao as cot']);
        $porContrato = []; $abertas = [];
        foreach ($rows as $r) {
            $abertas[$r->contrato_id] = ($abertas[$r->contrato_id] ?? 0) + 1;
            $cot = (float) $r->cot; $valor = (float) $r->Valor; $qtd = (float) $r->valor_em_cub;
            if ($cot <= 0 || $valor <= 0 || abs($qtd * $cot / $valor - 1) <= $tol) { continue; }
            $porContrato[$r->contrato_id][] = $r;
        }
        $saida = [];
        foreach ($porContrato as $cid => $parcelas) {
            $saida[] = $this->montarCub((int) $cid, $parcelas, $cub, (float) $cubRef, (string) $ref, (int) $abertas[$cid]);
        }
        return $saida;
    }

    private function montarCub(int $cid, array $parcelas, array $cub, float $cubRef, string $ref, int $abertas): array
    {
        $ct = $this->db->table('rec_contratos')->where('id', $cid)->first();
        $reserva = $this->reserva((int) $ct->id_reserva);
        $cot = (float) $ct->valor_cotacao;
        $desde = $this->cfg['ajustes_desde'];
        $ps = []; $impl = []; $nominal = $qtdTot = $dBase = $dRef = 0.0; $ajust = 0;
        foreach ($parcelas as $r) {
            $valor = (float) $r->Valor; $qtd = (float) $r->valor_em_cub; $imp = $valor / $qtd;
            $db_ = $valor - $qtd * $cot;
            $dr = $qtd * $cubRef - $valor * $cubRef / $cot;
            $aj = (substr((string) $r->fl_criado, 0, 10) >= $desde || substr((string) $r->rec_atualizado, 0, 10) >= $desde || substr((string) $r->fl_atualizado, 0, 10) >= $desde);
            $impl[] = $imp; $nominal += $valor; $qtdTot += $qtd; $dBase += $db_; $dRef += $dr; $ajust += $aj ? 1 : 0;
            $ps[] = [
                'fluxo_n' => (int) $r->N, 'duplicata' => $r->Dpl, 'tipo' => $r->tipo, 'vencimento' => $this->data($r->vencimento), 'valor_original' => round($valor, 2),
                'qtd_cub_fluxo' => round($qtd, 8), 'qtd_cub_rec' => $r->rec_qtd === null ? null : round((float) $r->rec_qtd, 8),
                'cotacao_implicita' => round($imp, 4), 'mes_cub_implicito' => $this->mesCub($imp, $cub), 'cotacao_contratual' => round($cot, 4),
                'valor_pela_cotacao' => round($qtd * $cot, 2), 'dif_data_base' => round($db_, 2), 'dif_referencia' => round($dr, 2), 'ajustada' => $aj ? 1 : 0,
            ];
        }
        sort($impl); $med = $impl[intdiv(count($impl), 2)];
        $mc = $this->mesCub($cot, $cub); $mi = $this->mesCub($med, $cub);
        $dm = ($mc && $mi) ? $this->idx($mi) - $this->idx($mc) : null;
        $obs = [];
        if ($mi === null) { $obs[] = 'A cotação utilizada não corresponde a nenhum mês da tabela do CUB.'; }
        if ($dm !== null && abs($dm) > 1) { $obs[] = 'Diferença de ' . sprintf('%+d', $dm) . ' meses entre a cotação do contrato e a utilizada: provável recálculo posterior, não comprovado.'; }
        if ($reserva && $reserva['cod_cli'] != $ct->cod_cli) { $obs[] = 'O cliente da reserva (cód. ' . $reserva['cod_cli'] . ') é diferente do contrato de recebíveis (cód. ' . $ct->cod_cli . ').'; }
        $semQtd = count(array_filter($parcelas, function ($r) { return $r->rec_qtd === null; }));
        if ($semQtd) { $obs[] = $semQtd . ' parcela(s) sem quantidade de CUB em rec_parcelas.'; }
        $meses = array_values(array_unique(array_filter(array_merge($this->vizinhos($mc), $this->vizinhos($mi), [$ref]))));
        $unidade = $reserva ? trim($reserva['no_apto'] . ($reserva['Desc_apto'] ? ' / ' . $reserva['Desc_apto'] : '')) : null;
        $resumo = [
            'tipo' => 'CUB_COTACAO',
            'contrato' => ['id' => $cid, 'reserva' => (int) $ct->id_reserva, 'data_base' => $this->data($ct->data_base), 'cotacao_contratual' => round($cot, 4), 'mes_cub_contratual' => $mc,
                           'cotacao_utilizada' => round($med, 4), 'mes_cub_utilizado' => $mi, 'cotacao_utilizada_min' => round(min($impl), 4), 'cotacao_utilizada_max' => round(max($impl), 4),
                           'diferenca_meses' => $dm, 'desvio_pct' => round(abs($med / $cot - 1) * 100, 3)],
            'totais' => ['parcelas_cub_abertas' => $abertas, 'afetadas' => count($ps), 'nominal' => round($nominal, 2), 'qtd_cub' => round($qtdTot, 4), 'valor_pela_cotacao' => round($qtdTot * $cot, 2),
                         'dif_data_base' => round($dBase, 2), 'dif_referencia' => round($dRef, 2), 'cub_referencia' => $cubRef, 'mes_referencia' => $ref, 'ajustadas' => $ajust],
            'sentido' => $dRef < 0 ? 'Pela quantidade gravada o Werk cobra MENOS do que pela cotação do contrato.' : 'Pela quantidade gravada o Werk cobra MAIS do que pela cotação do contrato.',
            'formulas' => [
                'dif_data_base' => 'valor original das parcelas − (quantidade de CUB × cotação contratual)',
                'dif_referencia' => '(quantidade × CUB de ' . $ref . ') − (valor × CUB de ' . $ref . ' ÷ cotação contratual)',
            ],
            'meses_cub' => $meses, 'observacoes' => $obs, 'valores_auto' => new \stdClass(),
        ];
        $docs = [
            ['CONTRATO', 'Contrato de compra e venda assinado', 'Cláusulas de índice, data-base, cotação e forma de pagamento'],
            ['PROPOSTA', 'Proposta ou tabela de preços com a quantidade de CUB por parcela', 'Origem da quantidade gravada'],
            ['TABELA_CUB', 'Tabela oficial do CUB: ' . ($mc ?: '-') . ' e ' . ($mi ?: 'mês da cotação utilizada'), 'Comprovar as duas cotações'],
            ['EXTRATO', 'Extrato de parcelas entregue ao cliente', 'Valor que o cliente conhece'],
        ];
        if ($mi === null || ($dm !== null && abs($dm) > 1)) { $docs[] = ['ADITIVO', 'Aditivo, repactuação ou documento que explique a cotação utilizada', 'Diferença fora do padrão de 1 mês']; }
        if ($semQtd) { $docs[] = ['JUSTIFICATIVA', 'Justificativa da criação ou do ajuste das parcelas sem quantidade em rec_parcelas', 'Parcelas criadas ou ajustadas sem registro de quantidade']; }
        $hist = $this->eventos((int) $ct->id_reserva, $cid, array_map(function ($p) { return $p['fluxo_n']; }, $ps));
        if (array_filter($hist, function ($h) { return $h['categoria'] === 'AJUSTE_MANUAL'; })) { $docs[] = ['AJUSTES', 'Comprovantes dos lançamentos e ajustes manuais registrados', 'Ajustes feitos à mão a partir de ' . $this->cfg['ajustes_desde']]; }
        return [
            'chave' => 'CUB:contrato:' . $cid, 'tipo' => 'CUB_COTACAO',
            'titulo' => 'Contrato ' . $cid . ' · reserva ' . $ct->id_reserva . ($unidade ? ' · unidade ' . $unidade : '') . ': cotação do contrato × quantidade de CUB',
            'cabecalho' => ['contrato_id' => $cid, 'reserva_id' => (int) $ct->id_reserva, 'cli_cod' => $ct->cod_cli, 'cliente' => $this->nomeCliente($ct->cod_cli), 'unidade' => $unidade,
                            'empreendimento' => $reserva['empreendimento'] ?? null, 'parcelas_afetadas' => count($ps), 'valor_afetado' => round($nominal, 2),
                            'diferenca_base' => round($dBase, 2), 'diferenca' => round($dRef, 2)],
            'resumo' => $resumo, 'parcelas' => $ps, 'historico' => $hist, 'documentos' => $this->docs($docs),
        ];
    }

    /* ------------------------------------------------------------------ residual de baixa */

    private function candidatasResiduais(): array
    {
        $saida = [];
        foreach ((array) $this->cfg['titulos_residuais'] as $n) {
            $c = $this->montarResidual((int) $n);
            if ($c) { $saida[] = $c; }
        }
        return $saida;
    }

    private function montarResidual(int $n): ?array
    {
        $res = $this->db->table('fluxo')->where('N', $n)->first(['N', 'Dpl', 'Valor', 'DataVenc', 'valor_em_cub', 'id_reserva', 'DataPagto']);
        if (!$res || !$res->id_reserva) { return null; }
        $itemRes = $this->db->table('rec_recebimento_itens')->where('fluxo_n', $n)->where('criado', 1)->orderByDesc('id')->first(['recebimento_id']);
        if (!$itemRes) { return null; }
        $pago = null;
        foreach ($this->db->table('rec_recebimento_itens')->where('recebimento_id', $itemRes->recebimento_id)->where('criado', 0)->whereNotNull('antes')->orderBy('id')->get() as $it) {
            $f = $this->db->table('fluxo')->where('N', $it->fluxo_n)->first(['N', 'Dpl', 'Valor', 'valor_em_cub', 'id_reserva']);
            if ($f && $f->Dpl === $res->Dpl && (int) $f->id_reserva === (int) $res->id_reserva) { $pago = [$it, $f]; break; }
        }
        if (!$pago) { return null; }
        [$it, $irm] = $pago;
        $antes = json_decode((string) $it->antes, true) ?: [];
        $orig = (float) ($antes['Valor'] ?? 0); $qtdOrig = (float) ($antes['valor_em_cub'] ?? 0);
        $corr = (float) $it->corrigido; $pg = (float) $it->pago;
        if ($orig <= 0 || $corr <= 0 || $pg <= 0) { return null; }
        $prop = round($orig * $pg / $corr, 2);
        $esperado = round($orig - $prop, 2);
        $gravado = round((float) $res->Valor, 2);
        $dif = round($esperado - $gravado, 2);
        if (abs($dif) <= 0.01) { return null; }
        $rec = $this->db->table('rec_recebimentos')->where('id', $itemRes->recebimento_id)->first(['id', 'data', 'usuario']);
        $reserva = $this->reserva((int) $res->id_reserva);
        $ctId = $this->db->table('rec_contratos')->where('id_reserva', $res->id_reserva)->value('id');
        $ct = $ctId ? $this->db->table('rec_contratos')->where('id', $ctId)->first() : null;
        $passos = [];
        foreach ($this->db->table('rec_recebimento_itens as i')->join('rec_recebimentos as r', 'r.id', '=', 'i.recebimento_id')
                     ->where('r.id_reserva', $res->id_reserva)->where('i.criado', 0)->whereNotNull('i.antes')->where('i.id', '<', $it->id)->orderBy('i.id')->get(['i.fluxo_n', 'i.antes', 'i.pago', 'r.data']) as $ant) {
            $a = json_decode((string) $ant->antes, true) ?: [];
            if (($a['Dpl'] ?? null) === $res->Dpl) { $passos[] = ['rotulo' => 'Título ' . $ant->fluxo_n . ' antes da baixa de ' . $this->data($ant->data) . ' (pago R$ ' . number_format((float) $ant->pago, 2, ',', '.') . ')', 'valor' => (float) ($a['Valor'] ?? 0), 'qtd' => $a['valor_em_cub'] ?? null, 'fonte' => 'rec_recebimento_itens ' . $ant->fluxo_n, 'obs' => 'Contexto: baixa anterior do mesmo título']; }
        }
        $passos = array_merge($passos, [
            ['rotulo' => 'Título ' . $irm->N . ' antes da baixa de ' . $this->data($rec->data), 'valor' => $orig, 'qtd' => $qtdOrig ?: null, 'fonte' => 'rec_recebimento_itens (campo "antes")', 'obs' => 'Valor guardado no momento da baixa'],
            ['rotulo' => 'Valor corrigido na data da baixa', 'valor' => $corr, 'qtd' => null, 'fonte' => 'rec_recebimento_itens', 'obs' => 'Pago R$ ' . number_format($pg, 2, ',', '.') . ' = ' . number_format($pg / $corr * 100, 4, ',', '.') . '% do corrigido'],
            ['rotulo' => 'Parcela paga proporcional', 'valor' => $prop, 'qtd' => null, 'fonte' => 'cálculo', 'obs' => 'Valor × pago ÷ corrigido; o título ' . $irm->N . ' está gravado com R$ ' . number_format((float) $irm->Valor, 2, ',', '.')],
            ['rotulo' => 'Residual ESPERADO', 'valor' => $esperado, 'qtd' => $qtdOrig ? round($qtdOrig * (1 - $pg / $corr), 4) : null, 'fonte' => 'cálculo', 'obs' => 'Valor antes da baixa − parcela paga proporcional'],
            ['rotulo' => 'Residual GRAVADO (título ' . $n . ')', 'valor' => $gravado, 'qtd' => $res->valor_em_cub === null ? null : round((float) $res->valor_em_cub, 4), 'fonte' => 'fluxo', 'obs' => 'Como está no cadastro'],
            ['rotulo' => 'DIFERENÇA (esperado − gravado)', 'valor' => $dif, 'qtd' => null, 'fonte' => 'cálculo', 'obs' => 'Valor que o residual gravado diverge do proporcional'],
            ['rotulo' => 'Soma gravada dos títulos ' . $irm->N . ' + ' . $n, 'valor' => round((float) $irm->Valor + $gravado, 2), 'qtd' => null, 'fonte' => 'fluxo', 'obs' => 'Contra R$ ' . number_format($orig, 2, ',', '.') . ' do título antes da baixa'],
        ]);
        $hist = $this->eventos((int) $res->id_reserva, $ctId ? (int) $ctId : null, [$n, (int) $irm->N]);
        $docs = [
            ['RECIBO', 'Recibo ou comprovante bancário da baixa de ' . $this->data($rec->data), 'Confirmar o valor pago'],
            ['EXTRATO_TITULO', 'Extrato do título ' . $res->Dpl . ' antes da baixa, com a composição do valor', 'Origem de R$ ' . number_format($orig, 2, ',', '.')],
            ['ALTERACAO', 'Registro de quem alterou o valor do título e quando', 'Mudança de valor sem origem registrada no banco'],
            ['CONTRATO', 'Contrato de compra e venda (quantidade de CUB do título)', 'Valor devido do reforço'],
            ['BACKUPS', 'Backups dos ajustes manuais da unidade', 'Rastrear as alterações de ' . $this->cfg['ajustes_desde']],
            ['TABELA_CUB', 'Tabela oficial do CUB dos meses do contrato', 'Conferir a cotação do título'],
        ];
        return [
            'chave' => 'RESIDUAL:' . $n, 'tipo' => 'RESIDUAL_BAIXA',
            'titulo' => 'Título ' . $n . ' (' . $res->Dpl . ') · reserva ' . $res->id_reserva . ': residual da baixa de ' . $this->data($rec->data) . ' diverge R$ ' . number_format(abs($dif), 2, ',', '.'),
            'cabecalho' => ['contrato_id' => $ctId ? (int) $ctId : null, 'reserva_id' => (int) $res->id_reserva, 'fluxo_n' => $n, 'cli_cod' => $ct->cod_cli ?? ($reserva['cod_cli'] ?? null),
                            'cliente' => $this->nomeCliente($ct->cod_cli ?? ($reserva['cod_cli'] ?? null)),
                            'unidade' => $reserva ? trim($reserva['no_apto'] . ($reserva['Desc_apto'] ? ' / ' . $reserva['Desc_apto'] : '')) : null, 'empreendimento' => $reserva['empreendimento'] ?? null,
                            'parcelas_afetadas' => 1, 'valor_afetado' => $gravado, 'diferenca_base' => $dif, 'diferenca' => $dif],
            'resumo' => ['tipo' => 'RESIDUAL_BAIXA', 'titulo_fluxo' => $n, 'duplicata' => $res->Dpl, 'titulo_pago' => (int) $irm->N, 'recebimento' => (int) $rec->id, 'data_baixa' => $this->data($rec->data),
                         'valor_antes' => $orig, 'corrigido' => $corr, 'pago' => $pg, 'parcela_paga_proporcional' => $prop, 'residual_esperado' => $esperado, 'residual_gravado' => $gravado, 'diferenca' => $dif,
                         'passos' => $passos, 'meses_cub' => [], 'observacoes' => ['Também aparece como parcela afetada na pendência CUB do contrato ' . ($ctId ?: '—') . ', se houver.'],
                         'valores_auto' => ['MANTER_GRAVADO' => $gravado, 'CORRIGIR_PROPORCIONAL' => $esperado]],
            'parcelas' => [], 'historico' => $hist, 'documentos' => $this->docs($docs),
        ];
    }

    /* ------------------------------------------------------------------ cliente divergente */

    private function candidatasCliente(): array
    {
        $saida = [];
        $rows = $this->db->table('rec_contratos as c')->join('reservas as r', 'r.Id', '=', 'c.id_reserva')
            ->whereNotNull('c.cod_cli')->whereNotNull('r.cod_cli')->whereColumn('c.cod_cli', '<>', 'r.cod_cli')->orderBy('c.id')->get(['c.id', 'c.id_reserva', 'c.cod_cli as cli_contrato', 'r.cod_cli as cli_reserva']);
        foreach ($rows as $r) {
            $reserva = $this->reserva((int) $r->id_reserva);
            $porCli = [];
            foreach ($this->db->table('fluxo')->where('id_reserva', $r->id_reserva)->selectRaw('Fornecedor as cod, count(*) as qtd')->groupBy('Fornecedor')->get() as $g) {
                $porCli[] = ['cod' => (int) $g->cod, 'nome' => $this->nomeCliente($g->cod), 'titulos' => (int) $g->qtd];
            }
            $nomeC = $this->nomeCliente($r->cli_contrato); $nomeR = $this->nomeCliente($r->cli_reserva);
            $unidade = $reserva ? trim($reserva['no_apto'] . ($reserva['Desc_apto'] ? ' / ' . $reserva['Desc_apto'] : '')) : null;
            $docs = [
                ['CONTRATO', 'Contrato de compra e venda com a identificação do comprador', 'Dizer qual cliente é o comprador'],
                ['CADASTROS', 'Documento de identificação dos clientes cód. ' . $r->cli_contrato . ' e ' . $r->cli_reserva, 'Distinguir os dois cadastros'],
                ['ALTERACAO', 'Registro de quem trocou o cliente da reserva ou do contrato', 'Origem da divergência'],
            ];
            $saida[] = [
                'chave' => 'CLIENTE:contrato:' . $r->id, 'tipo' => 'CLIENTE_DIVERGENTE',
                'titulo' => 'Contrato ' . $r->id . ' · reserva ' . $r->id_reserva . ($unidade ? ' · unidade ' . $unidade : '') . ': cliente do contrato (' . $r->cli_contrato . ') ≠ cliente da reserva (' . $r->cli_reserva . ')',
                'cabecalho' => ['contrato_id' => (int) $r->id, 'reserva_id' => (int) $r->id_reserva, 'cli_cod' => $r->cli_contrato, 'cliente' => $nomeC, 'unidade' => $unidade,
                                'empreendimento' => $reserva['empreendimento'] ?? null, 'parcelas_afetadas' => 0, 'valor_afetado' => 0, 'diferenca_base' => 0, 'diferenca' => 0],
                'resumo' => ['tipo' => 'CLIENTE_DIVERGENTE', 'cliente_contrato' => ['cod' => (int) $r->cli_contrato, 'nome' => $nomeC], 'cliente_reserva' => ['cod' => (int) $r->cli_reserva, 'nome' => $nomeR],
                             'titulos_por_cliente' => $porCli, 'meses_cub' => [], 'observacoes' => ['Os títulos do fluxo desta reserva estão em nome do cliente da coluna "titulos_por_cliente".'],
                             'valores_auto' => ['MANTER_CLIENTE_CONTRATO' => (int) $r->cli_contrato, 'MANTER_CLIENTE_RESERVA' => (int) $r->cli_reserva]],
                'parcelas' => [], 'historico' => $this->eventos((int) $r->id_reserva, (int) $r->id, []), 'documentos' => $this->docs($docs),
            ];
        }
        return $saida;
    }

    /* ------------------------------------------------------------------ apoio (somente leitura no legado) */

    private function docs(array $l): array
    {
        return array_map(function ($d) { return ['codigo' => $d[0], 'descricao' => mb_substr($d[1], 0, 240), 'motivo' => mb_substr($d[2], 0, 200)]; }, $l);
    }

    private function reserva(int $id): ?array
    {
        $r = $this->db->table('reservas as r')->leftJoin('ca', 'ca.Cod', '=', 'r.centro_custo')->where('r.Id', $id)->first(['r.Id', 'r.no_apto', 'r.Desc_apto', 'r.cod_cli', 'ca.Ca as empreendimento']);
        return $r ? (array) $r : null;
    }

    private function nomeCliente($cod): ?string
    {
        if (!$cod) { return null; }
        $c = $this->db->table('cli')->where('Cod', $cod)->first(['Razao', 'Nome']);
        if (!$c) { return null; }
        $n = trim((string) $c->Razao);
        return $n !== '' ? $n : (trim((string) $c->Nome) ?: null);
    }

    private function cubTabela(): array
    {
        if ($this->cub === null) {
            $this->cub = [];
            foreach ($this->db->table('cub')->orderBy('ano')->orderBy('mes')->get(['ano', 'mes', 'valor_cub']) as $r) { $this->cub[sprintf('%04d-%02d', $r->ano, $r->mes)] = (float) $r->valor_cub; }
        }
        return $this->cub;
    }

    private function mesCub(float $v, array $cub): ?string
    {
        $b = null; $bd = INF;
        foreach ($cub as $k => $x) { $d = abs($x - $v); if ($d < $bd) { $bd = $d; $b = $k; } }
        return $bd <= 0.02 ? $b : null;
    }

    private function idx(string $m): int { return (int) substr($m, 0, 4) * 12 + (int) substr($m, 5, 2) - 1; }

    private function vizinhos(?string $m): array
    {
        if (!$m) { return []; }
        $i = $this->idx($m); $r = [];
        foreach ([-1, 0, 1] as $d) { $j = $i + $d; $r[] = sprintf('%04d-%02d', intdiv($j, 12), $j % 12 + 1); }
        return $r;
    }

    private function data($v): ?string
    {
        $s = substr((string) $v, 0, 10);
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) && (int) $m[1] > 1900 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $s : null;
    }

    /** Histórico do legado da unidade: recebimentos, ligações, vencimentos, renegociações, entregas e backups de ajuste manual. */
    private function eventos(int $reserva, ?int $contrato, array $fluxoNs): array
    {
        $desde = $this->cfg['ajustes_desde'];
        $ev = [];
        $add = function ($acao, $quando, $detalhe, $usuario, $manual, $dados = null) use (&$ev, $desde) {
            $q = $this->dataHora($quando);
            $ev[] = ['categoria' => ($manual || ($q && substr($q, 0, 10) >= $desde)) ? 'AJUSTE_MANUAL' : 'LEGADO', 'acao' => mb_substr($acao, 0, 80), 'ocorrido_em' => $q, 'detalhe' => $detalhe,
                     'usuario' => $usuario ? mb_substr((string) $usuario, 0, 80) : null, 'dados' => $dados === null ? null : json_encode($dados, JSON_UNESCAPED_UNICODE)];
        };
        $t = function (callable $f) { try { $f(); } catch (\Throwable $e) { /* tabela do legado ausente: segue sem esse histórico */ } };
        $t(function () use ($reserva, $add) {
            foreach ($this->db->table('rec_recebimentos')->where('id_reserva', $reserva)->orderBy('created_at')->get(['id', 'data', 'valor_recebido', 'usuario', 'created_at', 'estornado_em']) as $x) {
                $add('Recebimento lançado', $x->created_at, 'recebimento ' . $x->id . ': data ' . $this->data($x->data) . ', valor R$ ' . number_format((float) $x->valor_recebido, 2, ',', '.') . ($x->estornado_em ? ' (estornado)' : ''), $x->usuario, false);
            }
        });
        $t(function () use ($reserva, $add) {
            foreach ($this->db->table('rec_ligacoes')->where('id_reserva', $reserva)->selectRaw('created_at, usuario, count(*) as n')->groupBy('created_at', 'usuario')->orderBy('created_at')->get() as $x) {
                $add('Ligação de títulos à unidade', $x->created_at, $x->n . ' título(s) ligado(s)', $x->usuario, false);
            }
        });
        if ($contrato) {
            $t(function () use ($contrato, $add) {
                foreach ($this->db->table('rec_vencimentos as v')->join('rec_parcelas as q', 'q.fluxo_n', '=', 'v.fluxo_n')->where('q.contrato_id', $contrato)->orderBy('v.created_at')->get(['v.created_at', 'v.usuario', 'v.fluxo_n', 'v.de', 'v.para']) as $x) {
                    $add('Vencimento alterado', $x->created_at, 'título ' . $x->fluxo_n . ': ' . $this->data($x->de) . ' para ' . $this->data($x->para), $x->usuario, false);
                }
            });
        }
        $t(function () use ($reserva, $add) {
            foreach ($this->db->table('rec_renegociacoes')->where('id_reserva', $reserva)->get(['created_at', 'usuario', 'motivo', 'total']) as $x) {
                $add('Renegociação', $x->created_at, $x->motivo . ' (total R$ ' . number_format((float) $x->total, 2, ',', '.') . ')', $x->usuario, false);
            }
        });
        $t(function () use ($reserva, $add) {
            foreach ($this->db->table('rec_entregas')->where('id_reserva', $reserva)->get(['created_at', 'usuario', 'entrega_data', 'cancelada_em']) as $x) {
                $add('Entrega das chaves registrada', $x->created_at, 'entrega ' . $this->data($x->entrega_data) . ($x->cancelada_em ? ' (cancelada)' : ''), $x->usuario, false);
            }
        });
        $pasta = (string) $this->cfg['pasta_backups'];
        if ($pasta !== '' && is_dir($pasta)) {
            foreach (glob(rtrim($pasta, '\\/') . DIRECTORY_SEPARATOR . 'backup_*.json') ?: [] as $f) {
                $txt = @file_get_contents($f);
                if ($txt === false) { continue; }
                $achou = (bool) preg_match('/"id_reserva":\s*' . $reserva . '\b/', $txt) || (bool) preg_match('/"unidades":\s*\{[^}]*?"' . $reserva . '":/s', $txt) || (bool) preg_match('/"Id":\s*' . $reserva . '\b/', $txt);
                if (!$achou) { foreach ($fluxoNs as $n) { if (preg_match('/"N":\s*' . (int) $n . '\b/', $txt)) { $achou = true; break; } } }
                if ($achou) {
                    $g = json_decode($txt, true) ?: [];
                    $add('Backup de ajuste manual', $g['gerado'] ?? null, basename($f) . (isset($g['obs']) ? ' · ' . $g['obs'] : '') . (isset($g['desfazer']) ? ' · desfazer: ' . (is_string($g['desfazer']) ? $g['desfazer'] : json_encode($g['desfazer'], JSON_UNESCAPED_UNICODE)) : ''), null, true);
                }
            }
        }
        usort($ev, function ($a, $b) { return strcmp((string) $a['ocorrido_em'], (string) $b['ocorrido_em']); });
        return $ev;
    }

    private function dataHora($v): ?string
    {
        if (!$v) { return null; }
        try { return (new \DateTime((string) $v))->format('Y-m-d H:i:s'); } catch (\Throwable $e) { return null; }
    }
}

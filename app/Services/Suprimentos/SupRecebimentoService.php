<?php

namespace App\Services\Suprimentos;

use App\Services\Terreno\TerrenoException;

/**
 * Recebimento de mercadoria contra os pedidos EMITIDOS. O saldo de cada item do pedido (quantidade pedida − recebida) vive em
 * sup_pedido_itens.quantidade_recebida e é SEMPRE recalculado a partir dos recebimentos registrados (sup_recebimento_itens), nunca
 * incrementado: cancelar um recebimento não duplica nem perde quantidade.
 *
 * Um recebimento nasce de duas formas: sozinho (a mercadoria chegou e a nota virá) ou junto com a nota fiscal (SupNotaService).
 * Receber acima do saldo exige justificativa e a permissão "autorizar_excesso_recebimento" (limite = % da quantidade pedida);
 * preço unitário da nota diferente do pedido apenas marca a linha como divergente. A situação do pedido (recebimento) segue a regra
 * do cadastro antigo: NENHUM / PARCIAL / TOTAL / DIVERGENTE, e ENCERRADO só por decisão com justificativa.
 *
 * Enquanto o cadastro antigo ainda recebe notas (espelho ligado), reconciliarLegado() adota para sup_* a quantidade que a tela antiga
 * recebeu nos itens espelhados, para o saldo nunca ficar atrás da realidade.
 */
class SupRecebimentoService extends SupBase
{
    const EPS = 0.0005;

    private function num4($v): float { return round((float) $v, 4); }

    private function pedido(int $empId, int $pid, bool $lock = false)
    {
        $q = $this->db()->table('sup_pedidos')->where('id', $pid)->where('emp_id', $empId);
        $p = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$p) { throw new TerrenoException('Pedido não encontrado.', 404); }
        return $p;
    }

    private function numero(int $empId, $e): string
    {
        return 'RC' . $e->ca_cod . '/' . str_pad((string) SupNumeracao::proximo($this->db(), $empId, 'RECEBIMENTO'), 4, '0', STR_PAD_LEFT);
    }

    // ------------------------------------------------------------------ saldo

    /** Quantidade recebida (recebimentos registrados) de um item, sem contar um recebimento. */
    public function recebidoDoItem(int $pedidoItemId, ?int $ignorar = null): float
    {
        $q = $this->db()->table('sup_recebimento_itens as ri')->join('sup_recebimentos as r', 'r.id', '=', 'ri.recebimento_id')->where('ri.pedido_item_id', $pedidoItemId)->where('r.situacao', 'REGISTRADO');
        if ($ignorar) { $q->where('r.id', '<>', $ignorar); }
        return (float) $q->sum('ri.quantidade');
    }

    /** Recalcula quantidade_recebida dos itens e a situação de recebimento do pedido a partir dos recebimentos registrados. */
    public function recalcularPedido(int $pid): string
    {
        $db = $this->db();
        $p = $db->table('sup_pedidos')->where('id', $pid)->lockForUpdate()->first();
        $temExcesso = false; $temRecebido = false; $temSaldo = false; $n = 0;
        foreach ($db->table('sup_pedido_itens')->where('pedido_id', $pid)->lockForUpdate()->get() as $i) {
            $n++;
            $rec = $this->recebidoDoItem((int) $i->id); $q = (float) $i->quantidade;
            if ($rec > $q + self::EPS) { $temExcesso = true; }
            if ($rec > self::EPS) { $temRecebido = true; }
            if (max(0, $q - $rec) > self::EPS) { $temSaldo = true; }
            if (abs((float) $i->quantidade_recebida - $rec) > 0.00001) { $db->table('sup_pedido_itens')->where('id', $i->id)->update(['quantidade_recebida' => round($rec, 4)]); }
        }
        $div = $db->table('sup_recebimento_itens as ri')->join('sup_recebimentos as r', 'r.id', '=', 'ri.recebimento_id')->where('r.pedido_id', $pid)->where('r.situacao', 'REGISTRADO')->where('ri.divergencia_preco', 1)->exists();
        if ($p->recebimento === 'ENCERRADO') { return 'ENCERRADO'; }
        if (!$temRecebido) { $novo = 'NENHUM'; }
        elseif ($temExcesso || $div) { $novo = 'DIVERGENTE'; }
        elseif (!$temSaldo && $n) { $novo = 'TOTAL'; }
        else { $novo = 'PARCIAL'; }
        if ($novo !== $p->recebimento) { $db->table('sup_pedidos')->where('id', $pid)->update(['recebimento' => $novo, 'updated_at' => now()]); }
        return $novo;
    }

    // ------------------------------------------------------------------ reconciliação com o cadastro antigo

    /**
     * Adota o que o cadastro antigo recebeu nos itens espelhados do pedido (notas lançadas lá). Mantém UM recebimento de origem LEGADO
     * por pedido, cujas quantidades acompanham o cadastro antigo. Devolve frases do que mudou.
     */
    public function reconciliarLegado(int $pid): array
    {
        $db = $this->db(); $esp = SupLegadoEspelho::de($db);
        if (!SupLegadoEspelho::ativo()) { return []; }
        $p = $db->table('sup_pedidos')->where('id', $pid)->first();
        if (!$p || !$p->pedido_id) { return []; }
        $itens = $db->table('sup_pedido_itens')->where('pedido_id', $pid)->whereNotNull('pedido_item_id')->get();
        $leg = $esp->recebidoLegadoPorItem($itens->pluck('pedido_item_id')->all());
        $r = $db->table('sup_recebimentos')->where('pedido_id', $pid)->where('origem', 'LEGADO')->lockForUpdate()->first();
        $atual = [];
        if ($r) { $atual = $db->table('sup_recebimento_itens')->where('recebimento_id', $r->id)->pluck('quantidade', 'pedido_item_id')->map(function ($v) { return (float) $v; })->all(); }
        $notas = []; $mudou = false;
        foreach ($itens as $i) {
            $novo = round((float) ($leg[$i->pedido_item_id] ?? 0), 4); $velho = (float) ($atual[$i->id] ?? 0);
            if (abs($novo - $velho) <= self::EPS) { continue; }
            if (!$r) {
                $e = $this->emp((int) $p->emp_id);
                $rid = (int) $db->table('sup_recebimentos')->insertGetId(['emp_id' => $p->emp_id, 'pedido_id' => $pid, 'numero' => $this->numero((int) $p->emp_id, $e), 'data_recebimento' => date('Y-m-d'), 'situacao' => 'REGISTRADO', 'origem' => 'LEGADO', 'recebido_por' => 'Cadastro antigo de compras',
                    'observacao' => 'Recebimento adotado do cadastro antigo (notas lançadas na tela antiga).', 'versao' => 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
                $r = $db->table('sup_recebimentos')->where('id', $rid)->first();
            }
            $q = (float) $i->quantidade;
            $linha = ['quantidade' => $novo, 'saldo_anterior' => max(0, $q - $velho), 'saldo_posterior' => max(0, $q - $novo), 'excesso' => max(0, $novo - $q), 'valor_unit_pedido' => $q > 0 ? round((float) $i->valor_total / $q, 4) : 0];
            if (isset($atual[$i->id])) { $db->table('sup_recebimento_itens')->where('recebimento_id', $r->id)->where('pedido_item_id', $i->id)->update($linha); }
            else { $db->table('sup_recebimento_itens')->insert($linha + ['recebimento_id' => $r->id, 'pedido_item_id' => $i->id]); }
            $notas[] = '"' . $i->descricao . '": ' . number_format($novo, 4, ',', '.') . ' recebido(s) no cadastro antigo (antes ' . number_format($velho, 4, ',', '.') . ').';
            $mudou = true;
        }
        if ($mudou) {
            $this->recalcularPedido($pid);
            $this->registrar((int) $p->emp_id, 'RECEBIMENTO ADOTADO DO CADASTRO ANTIGO', null, ['pedido' => $p->numero, 'itens' => $notas], null, null, null, 'PEDIDO', $pid, 'FLUXO:legado');
        }
        return $notas;
    }

    /** Ação explícita da tela: adota o que o cadastro antigo recebeu em todos os pedidos emitidos do empreendimento. */
    public function sincronizarLegado(int $empId): array
    {
        $this->exigir('receber');
        return $this->tx(function () use ($empId) {
            $this->empAcesso($empId); $db = $this->db(); $pedidos = 0; $itens = 0;
            foreach ($db->table('sup_pedidos')->where('emp_id', $empId)->where('situacao', 'EMITIDO')->whereNotNull('pedido_id')->orderBy('id')->pluck('id') as $pid) {
                $n = $this->reconciliarLegado((int) $pid);
                if ($n) { $pedidos++; $itens += count($n); }
            }
            return ['pedidos' => $pedidos, 'itens' => $itens];
        });
    }

    // ------------------------------------------------------------------ validação das linhas (compartilhada com a nota)

    /**
     * Valida e prepara as linhas [pedido_item_id, quantidade, justificativa?, valor_unit_nota?] de UM pedido.
     * $ignorarRec: recebimento que está sendo substituído (não conta no saldo).
     */
    public function prepararLinhas($pedido, array $linhas, ?int $ignorarRec = null): array
    {
        $db = $this->db(); $erros = []; $prep = []; $acum = [];
        if ($pedido->situacao !== 'EMITIDO') { throw new TerrenoException('Só pedido emitido recebe mercadoria (este está ' . mb_strtolower(config('suprimentos.situacoes_pedido')[$pedido->situacao] ?? $pedido->situacao) . ').'); }
        if ($pedido->recebimento === 'ENCERRADO') { throw new TerrenoException('O pedido ' . $pedido->numero . ' está encerrado.'); }
        if (!$linhas) { throw new TerrenoException('Informe ao menos um item recebido.'); }
        foreach ($linhas as $n => $l) {
            $rot = 'Item ' . ($n + 1);
            $pi = $db->table('sup_pedido_itens')->where('id', (int) ($l['pedido_item_id'] ?? 0))->where('pedido_id', $pedido->id)->lockForUpdate()->first();
            if (!$pi) { $erros[] = $rot . ': o item não pertence ao pedido ' . $pedido->numero . '.'; continue; }
            $rot = $pi->descricao;
            $q = $this->num4($this->num($l['quantidade'] ?? 0));
            if ($q <= 0) { $erros[] = $rot . ': informe a quantidade recebida.'; continue; }
            $outras = $this->recebidoDoItem((int) $pi->id, $ignorarRec) + ($acum[$pi->id] ?? 0.0);
            $acum[$pi->id] = ($acum[$pi->id] ?? 0.0) + $q;
            $saldoAnt = (float) $pi->quantidade - $outras; $saldoPos = $saldoAnt - $q; $exc = max(0.0, -$saldoPos);
            $unitPed = (float) $pi->quantidade > 0 ? round((float) $pi->valor_total / (float) $pi->quantidade, 4) : (float) $pi->vlr_unit;
            $just = trim((string) ($l['justificativa'] ?? ''));
            if ($exc > self::EPS) {
                $pct = (float) $pi->quantidade > 0 ? round($exc / (float) $pi->quantidade * 100, 4) : 100.0;
                if (mb_strlen($just) < 10) { $erros[] = $rot . ': quantidade acima do saldo (' . number_format(max(0, $saldoAnt), 4, ',', '.') . '); informe a justificativa (mínimo de 10 caracteres).'; continue; }
                if (!SupPermissao::pode('autorizar_excesso_recebimento')) { $erros[] = $rot . ': receber acima do saldo exige a permissão "autorizar excesso de recebimento".'; continue; }
                $lim = SupPermissao::limite('autorizar_excesso_recebimento');
                if ($lim !== null && $pct > $lim + 0.00005) { $erros[] = $rot . ': o excesso de ' . number_format($pct, 4, ',', '.') . '% passa do seu limite (' . number_format($lim, 4, ',', '.') . '%).'; continue; }
            }
            $unitNota = isset($l['valor_unit_nota']) && $l['valor_unit_nota'] !== null && $l['valor_unit_nota'] !== '' ? round((float) $l['valor_unit_nota'], 4) : null;
            $prep[] = ['pi' => $pi, 'quantidade' => $q, 'saldo_anterior' => max(0.0, $saldoAnt), 'saldo_posterior' => max(0.0, $saldoPos), 'excesso' => $exc, 'valor_unit_pedido' => $unitPed, 'valor_unit_nota' => $unitNota,
                'divergencia_preco' => $unitNota !== null && abs($unitNota - $unitPed) > (float) config('suprimentos.tolerancia_preco_unit') ? 1 : 0, 'justificativa' => $just !== '' ? $just : null];
        }
        if ($erros) { throw new TerrenoException($erros); }
        return $prep;
    }

    /** Grava o recebimento (cabeçalho + itens) já validado. Devolve o id. Roda dentro da transação do chamador. */
    public function gravar($e, $pedido, array $prep, array $dados, ?int $notaId = null): int
    {
        $db = $this->db(); $empId = (int) $pedido->emp_id;
        $rid = (int) $db->table('sup_recebimentos')->insertGetId(['emp_id' => $empId, 'pedido_id' => $pedido->id, 'numero' => $this->numero($empId, $e), 'data_recebimento' => $dados['data'], 'situacao' => 'REGISTRADO', 'origem' => 'MODULO', 'nota_id' => $notaId,
            'recebido_por' => $this->txt($dados['recebido_por'] ?? '', 100) ?: $this->usuario(), 'observacao' => $this->txt($dados['observacao'] ?? '', 500) ?: null, 'versao' => 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($prep as $x) {
            $db->table('sup_recebimento_itens')->insert(['recebimento_id' => $rid, 'pedido_item_id' => $x['pi']->id, 'quantidade' => $x['quantidade'], 'saldo_anterior' => $x['saldo_anterior'], 'saldo_posterior' => $x['saldo_posterior'], 'excesso' => $x['excesso'],
                'valor_unit_pedido' => $x['valor_unit_pedido'], 'valor_unit_nota' => $x['valor_unit_nota'], 'divergencia_preco' => $x['divergencia_preco'], 'justificativa' => $x['justificativa']]);
        }
        $this->recalcularPedido((int) $pedido->id);
        return $rid;
    }

    // ------------------------------------------------------------------ ações

    /** Registra a chegada de mercadoria (sem nota fiscal ainda). */
    public function receber(int $empId, array $in): int
    {
        $this->exigir('receber');
        return $this->tx(function () use ($empId, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $p = $this->pedido($empId, (int) ($in['pedido_id'] ?? 0), true);
            $data = (string) ($in['data_recebimento'] ?? date('Y-m-d'));
            if (!$this->dataValida($data) || $data > date('Y-m-d')) { throw new TerrenoException('Informe a data do recebimento (válida e não futura).'); }
            $this->reconciliarLegado((int) $p->id);
            $p = $this->pedido($empId, (int) $p->id, true);
            $prep = $this->prepararLinhas($p, (array) ($in['itens'] ?? []));
            $rid = $this->gravar($e, $p, $prep, ['data' => $data, 'recebido_por' => $in['recebido_por'] ?? '', 'observacao' => $in['observacao'] ?? '']);
            $r = $this->db()->table('sup_recebimentos')->where('id', $rid)->first();
            $exc = array_sum(array_column($prep, 'excesso')) > self::EPS;
            $this->registrar_($empId, $exc ? 'RECEBIMENTO REGISTRADO COM EXCESSO' : 'RECEBIMENTO REGISTRADO', $r, $p, count($prep), $exc ? implode(' | ', array_filter(array_column($prep, 'justificativa'))) : null);
            return $rid;
        });
    }

    private function registrar_(int $empId, string $acao, $r, $p, int $itens, ?string $just): void
    {
        $this->registrar($empId, $acao, null, ['numero' => $r->numero, 'pedido' => $p->numero, 'itens' => $itens, 'nota_id' => $r->nota_id], $just, null, null, 'RECEBIMENTO', (int) $r->id);
    }

    /** Cancela um recebimento sem nota (o que tem nota só sai cancelando a nota). */
    public function cancelar(int $empId, int $rid, string $motivo): void
    {
        $this->exigir('receber');
        $this->tx(function () use ($empId, $rid, $motivo) {
            $this->empAcesso($empId); $db = $this->db();
            if (mb_strlen(trim($motivo)) < 10) { throw new TerrenoException('O cancelamento exige motivo (mínimo de 10 caracteres).'); }
            $r = $db->table('sup_recebimentos')->where('id', $rid)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$r) { throw new TerrenoException('Recebimento não encontrado.', 404); }
            if ($r->situacao !== 'REGISTRADO') { throw new TerrenoException('O recebimento já está cancelado.'); }
            if ($r->origem === 'LEGADO') { throw new TerrenoException('Este recebimento acompanha o cadastro antigo: exclua a nota lá.'); }
            if ($r->nota_id) { throw new TerrenoException('Este recebimento pertence a uma nota fiscal: cancele a nota.'); }
            $db->table('sup_recebimentos')->where('id', $rid)->update(['situacao' => 'CANCELADO', 'motivo_cancelamento' => trim($motivo), 'versao' => (int) $r->versao + 1, 'updated_at' => now()]);
            $this->pedido($empId, (int) $r->pedido_id, true); $this->recalcularPedido((int) $r->pedido_id);
            $this->registrar($empId, 'RECEBIMENTO CANCELADO', ['numero' => $r->numero], null, trim($motivo), null, null, 'RECEBIMENTO', $rid);
        });
    }

    /** Encerra o pedido (o que faltou não será mais entregue). Exige justificativa; o saldo restante deixa de ser esperado. */
    public function encerrarPedido(int $empId, int $pid, string $motivo): void
    {
        $this->exigir('receber');
        $this->tx(function () use ($empId, $pid, $motivo) {
            $this->empAcesso($empId);
            $p = $this->pedido($empId, $pid, true);
            if (mb_strlen(trim($motivo)) < 10) { throw new TerrenoException('O encerramento exige justificativa (mínimo de 10 caracteres).'); }
            if ($p->situacao !== 'EMITIDO') { throw new TerrenoException('Só pedido emitido pode ser encerrado.'); }
            if ($p->recebimento === 'ENCERRADO') { throw new TerrenoException('O pedido já está encerrado.'); }
            $db = $this->db();
            $db->table('sup_pedidos')->where('id', $pid)->update(['recebimento' => 'ENCERRADO', 'encerrado_em' => now(), 'encerrado_por' => $this->usuario(), 'encerramento_motivo' => trim($motivo), 'updated_at' => now()]);
            SupLegadoEspelho::de($db)->encerrarPedidoLegado($p, trim($motivo));
            $this->registrar($empId, 'PEDIDO ENCERRADO', ['recebimento' => $p->recebimento], ['recebimento' => 'ENCERRADO'], trim($motivo), null, null, 'PEDIDO', $pid);
        });
    }

    // ------------------------------------------------------------------ consulta

    public function listar(int $empId): array
    {
        $db = $this->db();
        $rs = $db->table('sup_recebimentos as r')->join('sup_pedidos as p', 'p.id', '=', 'r.pedido_id')->leftJoin('sup_notas as n', 'n.id', '=', 'r.nota_id')->where('r.emp_id', $empId)->orderByDesc('r.id')->limit(300)->get(['r.*', 'p.numero as pedido_numero', 'p.fornecedor_nome', 'n.numero as nota_numero']);
        $its = $db->table('sup_recebimento_itens as ri')->join('sup_pedido_itens as pi', 'pi.id', '=', 'ri.pedido_item_id')->whereIn('ri.recebimento_id', $rs->pluck('id')->all() ?: [0])->orderBy('ri.id')
            ->get(['ri.*', 'pi.descricao', 'pi.unidade'])->groupBy('recebimento_id');
        foreach ($rs as $r) { $r->itens = ($its[$r->id] ?? collect())->values()->all(); }
        return $rs->all();
    }
}

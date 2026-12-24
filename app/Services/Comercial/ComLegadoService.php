<?php

namespace App\Services\Comercial;

use App\Services\Terreno\TerrenoException;

/**
 * Carteira de vendas do cadastro antigo (reservas) em estrutura própria: com_leg_empreendimentos, com_leg_unidades, com_leg_movimentos e
 * com_leg_titulos. Tudo que vem do cadastro antigo passa por ComLegadoFonte (só leitura).
 *
 *  - importar(): IDEMPOTENTE e só ADITIVO. Cria o que falta, atualiza o que mudou (hash da origem diferente), marca como ausente o que
 *    sumiu do cadastro antigo (nunca apaga) e registra cada mudança com antes/depois. Rodar duas vezes seguidas não muda nada.
 *  - simular(): conta o que a importação faria, sem gravar.
 *  - sincronizarTitulos(): retrato dos títulos do financeiro ligados às reservas (lidos pela ponte; o fluxo não é alterado).
 *  - conferir(): relatório de divergências entre o cadastro antigo e a carteira importada (o que falta, o que mudou, totais por centro
 *    de custo, dados suspeitos). É a conferência que antecede qualquer corte.
 * Não cria contrato, proposta nem recebível: o cadastro antigo não os tem, e inventá-los poluiria o funil comercial.
 */
class ComLegadoService extends ComBase
{
    const CAMPOS = ['grupo_id', 'ca_cod', 'numero', 'descricao', 'vagas', 'area_m2', 'area_total_m2', 'valor_negociado', 'valor_permuta', 'cubs', 'data_base', 'dt_reserva', 'entrega_data', 'comissao_valor', 'status_legado', 'situacao', 'cli_cod', 'cliente_nome', 'extras'];

    private function fonte() { return ComLegadoFonte::de($this->db()); }

    private static function igual($a, $b): bool
    {
        if (($a === null || $a === '') && ($b === null || $b === '')) { return true; }
        if (is_numeric($a) && is_numeric($b)) { return abs((float) $a - (float) $b) < 0.00005; }
        return (string) $a === (string) $b;
    }

    /** Campos que mudaram: [campo => [antes, depois]]. */
    private function diferencas($atual, array $novo): array
    {
        $d = [];
        foreach (self::CAMPOS as $c) { if (!self::igual($atual->$c, $novo[$c])) { $d[$c] = [$atual->$c, $novo[$c]]; } }
        return $d;
    }

    // ------------------------------------------------------------------ simulação

    public function simular(): array
    {
        $this->exigir('consultar_legado');
        $db = $this->db(); $f = $this->fonte();
        $un = $f->unidades(); $atual = $db->table('com_leg_unidades')->get()->keyBy('reserva_id');
        $r = ['unidades_legado' => $un->count(), 'criar' => 0, 'atualizar' => 0, 'inalteradas' => 0, 'ausentes' => 0, 'movimentos_novos' => 0, 'movimentos_orfaos' => 0, 'centros' => $un->pluck('ca_cod')->unique()->count()];
        foreach ($un as $id => $n) {
            $a = $atual[$id] ?? null;
            if (!$a) { $r['criar']++; } elseif ($a->hash_origem !== $n['hash_origem'] || $a->ausente_em) { $r['atualizar']++; } else { $r['inalteradas']++; }
        }
        foreach ($atual as $id => $a) { if (!$un->has($id) && !$a->ausente_em) { $r['ausentes']++; } }
        $ja = $db->table('com_leg_movimentos')->pluck('mov_id')->flip();
        foreach ($f->movimentos($un->keys()->all()) as $m) { if ($m['orfao']) { $r['movimentos_orfaos']++; } elseif (!isset($ja[$m['mov_id']])) { $r['movimentos_novos']++; } }
        return $r;
    }

    // ------------------------------------------------------------------ importação

    public function importar(): array
    {
        $this->exigir('importar_legado');
        return $this->tx(function () {
            $db = $this->db(); $f = $this->fonte(); $agora = now();
            $un = $f->unidades();
            $exec = (int) $db->table('com_leg_execucoes')->insertGetId(['tipo' => 'IMPORTACAO', 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => $agora, 'updated_at' => $agora]);
            $hist = function ($acao, $uid, $antes, $depois) use ($db, $exec, $agora) { $db->table('com_leg_historicos')->insert(['execucao_id' => $exec, 'leg_unidade_id' => $uid, 'acao' => $acao, 'antes' => $antes === null ? null : json_encode($antes, JSON_UNESCAPED_UNICODE), 'depois' => $depois === null ? null : json_encode($depois, JSON_UNESCAPED_UNICODE), 'created_at' => $agora]); };

            // ---- centros de custo
            $centros = $f->centros($un->pluck('ca_cod')->unique()->all()); $emps = $db->table('emp_empreendimentos')->pluck('id', 'ca_cod');
            $legEmp = $db->table('com_leg_empreendimentos')->pluck('id', 'ca_cod')->all();
            foreach ($un->pluck('ca_cod')->unique() as $ca) {
                $c = $centros[$ca] ?? null;
                $dados = ['nome' => mb_substr($c ? trim((string) $c->Ca) : 'Centro de custo ' . $ca, 0, 160), 'cidade' => $c && $c->cidade ? mb_substr((string) $c->cidade, 0, 80) : null, 'uf' => $c && $c->uf ? mb_substr((string) $c->uf, 0, 2) : null, 'emp_id' => $emps[$ca] ?? null, 'updated_at' => $agora];
                if (isset($legEmp[$ca])) { $db->table('com_leg_empreendimentos')->where('id', $legEmp[$ca])->update($dados); }
                else { $legEmp[$ca] = (int) $db->table('com_leg_empreendimentos')->insertGetId($dados + ['ca_cod' => $ca, 'created_at' => $agora]); }
            }

            // ---- unidades
            $atual = $db->table('com_leg_unidades')->get()->keyBy('reserva_id');
            $cri = 0; $atu = 0; $ina = 0; $aus = 0; $ids = [];
            foreach ($un as $rid => $n) {
                $a = $atual[$rid] ?? null; $linha = $n + ['leg_emp_id' => $legEmp[$n['ca_cod']]];
                if (!$a) {
                    $uid = (int) $db->table('com_leg_unidades')->insertGetId($linha + ['versao' => 1, 'created_at' => $agora, 'updated_at' => $agora]); $ids[$rid] = $uid; $cri++;
                    $hist('CRIADA', $uid, null, array_intersect_key($n, array_flip(self::CAMPOS)));
                    continue;
                }
                $ids[$rid] = (int) $a->id;
                if ($a->hash_origem === $n['hash_origem'] && !$a->ausente_em) { $ina++; continue; }
                $dif = $this->diferencas($a, $n);
                $db->table('com_leg_unidades')->where('id', $a->id)->update($linha + ['ausente_em' => null, 'versao' => (int) $a->versao + 1, 'updated_at' => $agora]);
                $hist($a->ausente_em ? 'REAPARECEU' : 'ATUALIZADA', (int) $a->id, array_map(function ($x) { return $x[0]; }, $dif), array_map(function ($x) { return $x[1]; }, $dif));
                $atu++;
            }
            foreach ($atual as $rid => $a) {
                if (!$un->has($rid) && !$a->ausente_em) { $db->table('com_leg_unidades')->where('id', $a->id)->update(['ausente_em' => $agora, 'updated_at' => $agora]); $hist('AUSENTE', (int) $a->id, null, ['reserva_id' => (int) $rid]); $aus++; }
            }

            // ---- movimentos (só inclui; o histórico do cadastro antigo é um livro-razão)
            $ja = $db->table('com_leg_movimentos')->pluck('mov_id')->flip(); $mov = 0; $orf = 0; $lote = [];
            foreach ($f->movimentos($un->keys()->all()) as $m) {
                if ($m['orfao']) { $orf++; continue; }
                if (isset($ja[$m['mov_id']])) { continue; }
                $lote[] = ['leg_unidade_id' => $ids[$m['reserva_id']], 'mov_id' => $m['mov_id'], 'indicador' => $m['indicador'], 'cliente_nome' => $m['cliente_nome'], 'obs' => $m['obs'], 'dt_movimento' => $m['dt_movimento'], 'dt_reserva' => $m['dt_reserva'], 'status' => $m['status'], 'usuario' => $m['usuario'], 'origem_criado_em' => $m['origem_criado_em'], 'created_at' => $agora, 'updated_at' => $agora];
                $mov++;
            }
            foreach (array_chunk($lote, 300) as $l) { $db->table('com_leg_movimentos')->insert($l); }

            $resumo = ['unidades_no_legado' => $un->count(), 'centros' => count($legEmp), 'movimentos_orfaos_ignorados' => $orf];
            $db->table('com_leg_execucoes')->where('id', $exec)->update(['criadas' => $cri, 'atualizadas' => $atu, 'inalteradas' => $ina, 'ausentes' => $aus, 'movimentos' => $mov, 'resumo' => json_encode($resumo, JSON_UNESCAPED_UNICODE), 'updated_at' => $agora]);
            return ['execucao' => $exec, 'criadas' => $cri, 'atualizadas' => $atu, 'inalteradas' => $ina, 'ausentes' => $aus, 'movimentos' => $mov, 'movimentos_orfaos' => $orf, 'centros' => count($legEmp)];
        });
    }

    // ------------------------------------------------------------------ títulos do financeiro (retrato)

    public function sincronizarTitulos(): array
    {
        $this->exigir('importar_legado');
        return $this->tx(function () {
            $db = $this->db(); $agora = now();
            $porReserva = $db->table('com_leg_unidades')->whereNull('ausente_em')->pluck('id', 'reserva_id')->all();
            $tit = $this->fonte()->titulos(array_keys($porReserva));
            $atual = $db->table('com_leg_titulos')->get()->keyBy('fluxo_n'); $cri = 0; $atu = 0; $ina = 0; $aus = 0; $orfaos = 0;
            foreach ($tit as $n => $t) {
                if (!isset($porReserva[$t['reserva_id']])) { $orfaos++; continue; }
                $dados = ['leg_unidade_id' => $porReserva[$t['reserva_id']], 'doc' => $t['doc'], 'tipo' => $t['tipo'], 'vencimento' => $t['vencimento'], 'valor' => $t['valor'], 'data_pagto' => $t['data_pagto'], 'valor_pago' => $t['valor_pago'], 'situacao' => $t['situacao']];
                $a = $atual[$n] ?? null;
                if (!$a) { $db->table('com_leg_titulos')->insert($dados + ['fluxo_n' => $n, 'retrato_em' => $agora, 'created_at' => $agora, 'updated_at' => $agora]); $cri++; continue; }
                $muda = $a->ausente_em !== null;
                foreach ($dados as $c => $v) { if (!self::igual($a->$c, $v)) { $muda = true; } }
                if ($muda) { $db->table('com_leg_titulos')->where('id', $a->id)->update($dados + ['ausente_em' => null, 'retrato_em' => $agora, 'updated_at' => $agora]); $atu++; } else { $ina++; }
            }
            foreach ($atual as $n => $a) { if (!$tit->has($n) && !$a->ausente_em) { $db->table('com_leg_titulos')->where('id', $a->id)->update(['ausente_em' => $agora, 'updated_at' => $agora]); $aus++; } }
            $db->table('com_leg_execucoes')->insert(['tipo' => 'TITULOS', 'criadas' => $cri, 'atualizadas' => $atu, 'inalteradas' => $ina, 'ausentes' => $aus, 'titulos' => $tit->count(), 'resumo' => json_encode(['titulos_de_reserva_nao_importada' => $orfaos], JSON_UNESCAPED_UNICODE), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => $agora, 'updated_at' => $agora]);
            return ['criados' => $cri, 'atualizados' => $atu, 'inalterados' => $ina, 'ausentes' => $aus, 'titulos' => $tit->count(), 'de_reserva_nao_importada' => $orfaos];
        });
    }

    // ------------------------------------------------------------------ conferência

    /** Divergências entre o cadastro antigo e a carteira importada. Cada item: nivel (ERRO | AVISO | INFO), area, ref, mensagem. */
    public function conferir(): array
    {
        $this->exigir('consultar_legado');
        $db = $this->db(); $f = $this->fonte(); $r = [];
        $add = function ($nivel, $area, $ref, $msg) use (&$r) { $r[] = ['nivel' => $nivel, 'area' => $area, 'ref' => $ref, 'mensagem' => $msg]; };
        $un = $f->unidades(); $imp = $db->table('com_leg_unidades')->get()->keyBy('reserva_id');
        if ($imp->isEmpty()) { $add('ERRO', 'Importação', '-', 'A carteira ainda não foi importada.'); }
        foreach ($un as $id => $n) {
            $a = $imp[$id] ?? null;
            if (!$a) { $add('ERRO', 'Unidades', 'reserva ' . $id, 'Unidade ' . $n['numero'] . ' (centro ' . $n['ca_cod'] . ') existe no cadastro antigo e não foi importada.'); continue; }
            if ($a->hash_origem !== $n['hash_origem']) { $add('AVISO', 'Unidades', 'reserva ' . $id, 'A unidade ' . $n['numero'] . ' mudou no cadastro antigo desde a última importação (importe de novo).'); }
            elseif ($a->ausente_em) { $add('AVISO', 'Unidades', 'reserva ' . $id, 'A unidade ' . $n['numero'] . ' voltou ao cadastro antigo (importe de novo).'); }
        }
        foreach ($imp as $id => $a) { if (!$un->has($id)) { $add($a->ausente_em ? 'INFO' : 'AVISO', 'Unidades', 'reserva ' . $id, 'A unidade ' . $a->numero . ' não existe mais no cadastro antigo' . ($a->ausente_em ? ' (já marcada como ausente).' : ' (importe para marcá-la como ausente).')); } }
        // totais por centro de custo: lidos direto do cadastro antigo, independentes da importação
        $tot = $f->totaisPorCentro(); $leg = $db->table('com_leg_unidades')->whereNull('ausente_em')->selectRaw("ca_cod, COUNT(*) as n, COALESCE(SUM(valor_negociado), 0) as vl, SUM(situacao = 'VENDIDA') as vend")->groupBy('ca_cod')->get()->keyBy('ca_cod');
        foreach ($tot as $ca => $t) {
            $i = $leg[$ca] ?? null;
            if (!$i) { $add('ERRO', 'Totais', 'centro ' . $ca, 'O centro ' . $ca . ' tem ' . $t['unidades'] . ' unidade(s) no cadastro antigo e nenhuma importada.'); continue; }
            if ((int) $i->n !== $t['unidades'] || (int) $i->vend !== $t['vendidas']) { $add('ERRO', 'Totais', 'centro ' . $ca, 'Unidades: cadastro antigo ' . $t['unidades'] . ' (' . $t['vendidas'] . ' vendidas) × importadas ' . $i->n . ' (' . $i->vend . ' vendidas).'); }
            if (abs((float) $i->vl - $t['valor']) > 0.01) { $add('ERRO', 'Totais', 'centro ' . $ca, 'Valor negociado: cadastro antigo R$ ' . number_format($t['valor'], 2, ',', '.') . ' × importado R$ ' . number_format((float) $i->vl, 2, ',', '.') . '.'); }
        }
        // movimentos
        $movs = $f->movimentos($un->keys()->all()); $orf = $movs->where('orfao', true)->count(); $esperado = $movs->count() - $orf; $got = (int) $db->table('com_leg_movimentos')->count();
        if ($got !== $esperado) { $add($got < $esperado ? 'ERRO' : 'AVISO', 'Movimentos', '-', 'Movimentos: ' . $esperado . ' no cadastro antigo × ' . $got . ' importados.'); }
        if ($orf) { $add('AVISO', 'Movimentos', '-', $orf . ' movimento(s) do cadastro antigo apontam para reserva que não existe e não foram importados.'); }
        // títulos
        $porReserva = $db->table('com_leg_unidades')->whereNull('ausente_em')->pluck('id', 'reserva_id')->all(); $tit = $f->titulos(array_keys($porReserva)); $retr = $db->table('com_leg_titulos')->get()->keyBy('fluxo_n');
        $faltam = $tit->filter(function ($t, $n) use ($retr) { return !$retr->has($n); })->count(); $mudou = 0;
        foreach ($tit as $n => $t) { $a = $retr[$n] ?? null; if ($a && ($a->situacao !== $t['situacao'] || abs((float) $a->valor - $t['valor']) > 0.005)) { $mudou++; } }
        if ($faltam) { $add('AVISO', 'Títulos', '-', $faltam . ' título(s) do financeiro ligados a reservas ainda não constam no retrato (sincronize os títulos).'); }
        if ($mudou) { $add('AVISO', 'Títulos', '-', $mudou . ' título(s) mudaram no financeiro (valor ou baixa) desde o último retrato.'); }
        // qualidade dos dados de origem (não é erro da importação, mas precisa de decisão antes do corte)
        foreach ($un as $id => $n) {
            if ($n['situacao'] === 'VENDIDA' && !$n['cli_cod']) { $add('AVISO', 'Qualidade', 'reserva ' . $id, 'Unidade ' . $n['numero'] . ' vendida sem cliente vinculado.'); }
            if ($n['situacao'] === 'VENDIDA' && (float) $n['valor_negociado'] <= 0) { $add('AVISO', 'Qualidade', 'reserva ' . $id, 'Unidade ' . $n['numero'] . ' vendida com valor negociado zerado.'); }
            if ($n['situacao'] === 'OUTRA') { $add('AVISO', 'Qualidade', 'reserva ' . $id, 'Unidade ' . $n['numero'] . ' com status desconhecido: "' . $n['status_legado'] . '".'); }
        }
        foreach ($un->groupBy(function ($n) { return $n['ca_cod'] . '|' . mb_strtolower($n['numero']); }) as $k => $g) { if ($g->count() > 1) { $add('AVISO', 'Qualidade', $k, 'Número de unidade repetido no mesmo centro de custo: ' . $g->pluck('reserva_id')->implode(', ') . '.'); } }
        $dif = $un->filter(function ($n) { return $n['grupo_id'] && $n['grupo_id'] !== $n['reserva_id']; })->count();
        if ($dif) { $add('INFO', 'Qualidade', '-', $dif . ' unidade(s) pertencem a um grupo (grupo_id diferente do id): vagas e boxes vendidos junto com outra unidade.'); }
        return $r;
    }

    // ------------------------------------------------------------------ consulta

    public function painel(): array
    {
        $this->exigir('consultar_legado');
        $db = $this->db();
        $emps = $db->table('com_leg_empreendimentos as e')->leftJoin('com_leg_unidades as u', function ($j) { $j->on('u.leg_emp_id', '=', 'e.id')->whereNull('u.ausente_em'); })
            ->selectRaw("e.id, e.ca_cod, e.nome, e.cidade, e.uf, e.emp_id, COUNT(u.id) as unidades, SUM(u.situacao = 'VENDIDA') as vendidas, SUM(u.situacao = 'DISPONIVEL') as disponiveis, SUM(u.situacao = 'RESERVADA') as reservadas, COALESCE(SUM(CASE WHEN u.situacao = 'VENDIDA' THEN u.valor_negociado END), 0) as vgv_vendido, COALESCE(SUM(u.valor_negociado), 0) as vgv_total")
            ->groupBy('e.id', 'e.ca_cod', 'e.nome', 'e.cidade', 'e.uf', 'e.emp_id')->orderBy('e.nome')->get();
        $tit = $db->table('com_leg_titulos as t')->join('com_leg_unidades as u', 'u.id', '=', 't.leg_unidade_id')->whereNull('t.ausente_em')->selectRaw("u.leg_emp_id as eid, COUNT(*) as n, COALESCE(SUM(CASE WHEN t.situacao = 'ABERTA' THEN t.valor END), 0) as aberto, COALESCE(SUM(CASE WHEN t.situacao = 'PAGA' THEN COALESCE(t.valor_pago, t.valor) END), 0) as pago")->groupBy('u.leg_emp_id')->get()->keyBy('eid');
        foreach ($emps as $e) { $t = $tit[$e->id] ?? null; $e->titulos = $t ? (int) $t->n : 0; $e->a_receber = $t ? round((float) $t->aberto, 2) : 0.0; $e->recebido = $t ? round((float) $t->pago, 2) : 0.0; }
        $ult = $db->table('com_leg_execucoes')->orderByDesc('id')->limit(10)->get();
        return ['empreendimentos' => $emps->all(), 'execucoes' => $ult->all(), 'totais' => ['unidades' => (int) $emps->sum('unidades'), 'vendidas' => (int) $emps->sum('vendidas'), 'vgv_vendido' => round((float) $emps->sum('vgv_vendido'), 2), 'a_receber' => round((float) $emps->sum('a_receber'), 2)]];
    }

    public function unidades(int $legEmpId): array
    {
        $this->exigir('consultar_legado');
        $db = $this->db();
        if (!$db->table('com_leg_empreendimentos')->where('id', $legEmpId)->exists()) { throw new TerrenoException('Empreendimento não encontrado na carteira.', 404); }
        $us = $db->table('com_leg_unidades')->where('leg_emp_id', $legEmpId)->orderBy('numero')->get();
        $tit = $db->table('com_leg_titulos')->whereIn('leg_unidade_id', $us->pluck('id')->all() ?: [0])->whereNull('ausente_em')->selectRaw("leg_unidade_id as uid, COUNT(*) as n, COALESCE(SUM(CASE WHEN situacao = 'ABERTA' THEN valor END), 0) as aberto")->groupBy('leg_unidade_id')->get()->keyBy('uid');
        foreach ($us as $u) { $t = $tit[$u->id] ?? null; $u->titulos = $t ? (int) $t->n : 0; $u->a_receber = $t ? round((float) $t->aberto, 2) : 0.0; }
        return $us->all();
    }

    public function detalheUnidade(int $legUnidadeId): array
    {
        $this->exigir('consultar_legado');
        $db = $this->db();
        $u = $db->table('com_leg_unidades')->where('id', $legUnidadeId)->first();
        if (!$u) { throw new TerrenoException('Unidade não encontrada na carteira.', 404); }
        return ['unidade' => $u, 'movimentos' => $db->table('com_leg_movimentos')->where('leg_unidade_id', $legUnidadeId)->orderByDesc('dt_movimento')->orderByDesc('mov_id')->get()->all(),
            'titulos' => $db->table('com_leg_titulos')->where('leg_unidade_id', $legUnidadeId)->orderBy('vencimento')->get()->all(),
            'historico' => $db->table('com_leg_historicos')->where('leg_unidade_id', $legUnidadeId)->orderByDesc('id')->limit(50)->get()->all()];
    }
}

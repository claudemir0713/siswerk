<?php

namespace App\Services\Execucao;

use App\Services\Terreno\TerrenoException;

/**
 * Reprogramação do cronograma PRESERVANDO a linha de base original: as datas e o plano mensal V1 nunca mudam. Uma reprogramação
 * aprovada atualiza só a programação vigente (inicio_prog/fim_prog das atividades) e cria uma nova versão COMPLETA do plano mensal
 * (atividades não alteradas são copiadas; as alteradas redistribuem apenas o saldo a executar, mantendo o já executado). Quem solicita
 * não aprova (administradores isentos). Cada versão fica registrada, com o antes e o depois de cada atividade.
 */
class ExeReprogramacaoService extends ExeBase
{
    public function listar(int $empId): array
    {
        $db = $this->db(); $r = [];
        $itens = $db->table('exe_reprogramacao_itens as i')->join('exe_reprogramacoes as r', 'r.id', '=', 'i.reprogramacao_id')->where('r.emp_id', $empId)->orderBy('i.id')->get(['i.*'])->groupBy('reprogramacao_id');
        foreach ($db->table('exe_reprogramacoes')->where('emp_id', $empId)->orderByDesc('id')->get() as $x) { $x->itens = ($itens[$x->id] ?? collect())->all(); $r[] = $x; }
        return $r;
    }

    private function vigente(array $a): array
    {
        return [$a['inicio_prog'] ?: $a['inicio_base'], $a['fim_prog'] ?: $a['fim_base']];
    }

    /** $in: reprogramacao_id (opcional, rascunho), causa, motivo, itens[{atividade_id, inicio, fim}], v. */
    public function salvar(int $empId, array $in): int
    {
        $this->exigir('reprogramar');
        return $this->tx(function () use ($empId, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $lb = app(ExeLinhaBaseService::class)->vigente($empId, true);
            if (!$lb) { throw new TerrenoException('Gere a linha de base antes de reprogramar.'); }
            $rid = (int) ($in['reprogramacao_id'] ?? 0); $r = null;
            if ($rid) {
                $r = $db->table('exe_reprogramacoes')->where('id', $rid)->where('emp_id', $empId)->lockForUpdate()->first();
                if (!$r) { throw new TerrenoException('Reprogramação não encontrada.', 404); }
                if ($r->situacao !== 'RASCUNHO') { throw new TerrenoException('Só reprogramação em elaboração pode ser alterada.'); }
                if ((int) ($in['v'] ?? 0) !== (int) $r->v) { throw new TerrenoException('A reprogramação foi alterada por outra pessoa. Recarregue e tente de novo.'); }
            } elseif ($db->table('exe_reprogramacoes')->where('emp_id', $empId)->where('linha_base_id', $lb->id)->where('situacao', 'RASCUNHO')->exists()) {
                throw new TerrenoException('Já existe uma reprogramação em elaboração: conclua ou cancele antes de abrir outra.');
            }
            $erros = []; $causas = config('execucao.causas_reprogramacao');
            $causa = (string) ($in['causa'] ?? ''); if (!isset($causas[$causa])) { $erros[] = 'Informe a causa da reprogramação.'; }
            $motivo = $this->txt($in['motivo'] ?? '', 2000); if (mb_strlen((string) $motivo) < 10) { $erros[] = 'Descreva o motivo (mín. 10 caracteres).'; }
            $itens = []; $vistos = [];
            foreach ((array) ($in['itens'] ?? []) as $x) {
                $aid = (int) ($x['atividade_id'] ?? 0); if (isset($vistos[$aid])) { $erros[] = 'Atividade repetida na reprogramação.'; continue; } $vistos[$aid] = 1;
                $a = $db->table('exe_atividades')->where('id', $aid)->where('linha_base_id', $lb->id)->first();
                if (!$a) { $erros[] = 'Atividade inválida (ou de linha de base superada).'; continue; }
                if (in_array($a->situacao, ['CANCELADA', 'CONCLUIDA'], true)) { $erros[] = 'A atividade ' . $a->codigo . ' está ' . mb_strtolower(config('execucao.situacoes_atividade')[$a->situacao]) . ' e não é reprogramada.'; continue; }
                $ini = (string) ($x['inicio'] ?? ''); $fim = (string) ($x['fim'] ?? '');
                if (!$this->dataValida($ini) || !$this->dataValida($fim) || $fim < $ini) { $erros[] = 'Datas inválidas para ' . $a->codigo . '.'; continue; }
                [$vi, $vf] = $this->vigente((array) $a);
                if ($vi === $ini && $vf === $fim) { $erros[] = 'A atividade ' . $a->codigo . ' não teve mudança de datas.'; continue; }
                $itens[] = ['atividade_id' => $aid, 'inicio_anterior' => $vi, 'fim_anterior' => $vf, 'inicio_novo' => $ini, 'fim_novo' => $fim];
            }
            if (!$itens && empty($in['itens'])) { $erros[] = 'Informe ao menos uma atividade com novas datas.'; }
            if ($erros) { throw new TerrenoException(array_values(array_unique($erros))); }
            $todas = $db->table('exe_atividades')->where('linha_base_id', $lb->id)->where('situacao', '<>', 'CANCELADA')->get(['id', 'fim_base', 'fim_prog']); $novo = []; foreach ($itens as $i) { $novo[$i['atividade_id']] = $i['fim_novo']; }
            $fimAtual = max(array_map(function ($a) { return $a->fim_prog ?: $a->fim_base; }, $todas->all())); $fimNovo = max(array_map(function ($a) use ($novo) { return $novo[$a->id] ?? ($a->fim_prog ?: $a->fim_base); }, $todas->all()));
            $atraso = round((int) (new \DateTime($fimAtual))->diff(new \DateTime($fimNovo))->days * ($fimNovo >= $fimAtual ? 1 : -1), 1);
            $dados = ['causa' => $causa, 'motivo' => $motivo, 'itens_qtd' => count($itens), 'atraso_termino_dias' => $atraso, 'updated_at' => now()];
            if ($r) { $db->table('exe_reprogramacoes')->where('id', $rid)->update($dados + ['v' => (int) $r->v + 1]); $db->table('exe_reprogramacao_itens')->where('reprogramacao_id', $rid)->delete(); }
            else { $rid = (int) $db->table('exe_reprogramacoes')->insertGetId($dados + ['emp_id' => $empId, 'linha_base_id' => $lb->id, 'versao' => (int) $lb->plano_versao, 'situacao' => 'RASCUNHO', 'solicitada_por_id' => auth()->id(), 'solicitada_por' => $this->usuario(), 'v' => 1, 'created_at' => now()]); }
            $db->table('exe_reprogramacao_itens')->insert(array_map(function ($i) use ($rid) { return $i + ['reprogramacao_id' => $rid]; }, $itens));
            $this->registrar($empId, $r ? 'REPROGRAMAÇÃO ALTERADA' : 'REPROGRAMAÇÃO SOLICITADA', null, ['causa' => $causa, 'atividades' => count($itens), 'atraso_termino_dias' => $atraso], $motivo, null, null, 'REPROGRAMACAO', $rid);
            return $rid;
        });
    }

    /** acao: aprovar | rejeitar | cancelar. */
    public function acao(int $empId, int $rid, string $acao, array $in): array
    {
        $perm = ['aprovar' => 'aprovar_reprogramacao', 'rejeitar' => 'aprovar_reprogramacao', 'cancelar' => 'reprogramar'][$acao] ?? null;
        if (!$perm) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($perm);
        return $this->tx(function () use ($empId, $rid, $acao, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $r = $db->table('exe_reprogramacoes')->where('id', $rid)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$r) { throw new TerrenoException('Reprogramação não encontrada.', 404); }
            if ($r->situacao !== 'RASCUNHO') { throw new TerrenoException('A reprogramação já está ' . mb_strtolower(['APROVADA' => 'aprovada', 'REJEITADA' => 'rejeitada', 'CANCELADA' => 'cancelada'][$r->situacao] ?? $r->situacao) . '.'); }
            if ((int) ($in['v'] ?? 0) !== (int) $r->v) { throw new TerrenoException('A reprogramação foi alterada por outra pessoa. Recarregue e tente de novo.'); }
            $just = $this->txt($in['justificativa'] ?? ($in['parecer'] ?? ''), 1000);
            if ($acao === 'cancelar' || $acao === 'rejeitar') {
                if ($acao === 'rejeitar' && !ExePermissao::admin() && (int) auth()->id() === (int) $r->solicitada_por_id) { throw new TerrenoException('Quem solicitou a reprogramação não a decide (segregação de funções).'); }
                if (mb_strlen((string) $just) < 10) { throw new TerrenoException('Informe a justificativa (mín. 10 caracteres).'); }
                $sit = $acao === 'cancelar' ? 'CANCELADA' : 'REJEITADA';
                $db->table('exe_reprogramacoes')->where('id', $rid)->update(['situacao' => $sit, 'parecer' => $just, 'decidida_por_id' => auth()->id(), 'decidida_por' => $this->usuario(), 'decidida_em' => now(), 'v' => (int) $r->v + 1, 'updated_at' => now()]);
                $this->registrar($empId, 'REPROGRAMAÇÃO ' . $sit, ['situacao' => 'RASCUNHO'], ['situacao' => $sit], $just, null, null, 'REPROGRAMACAO', $rid);
                return ['message' => $acao === 'cancelar' ? 'Reprogramação cancelada.' : 'Reprogramação rejeitada.'];
            }
            if (!ExePermissao::admin() && (int) auth()->id() === (int) $r->solicitada_por_id) { throw new TerrenoException('Quem solicitou a reprogramação não a aprova (segregação de funções).'); }
            $lb = $db->table('exe_linhas_base')->where('id', $r->linha_base_id)->lockForUpdate()->first();
            if (!$lb || $lb->situacao !== 'VIGENTE') { throw new TerrenoException('A linha de base da reprogramação foi superada.'); }
            if ((int) $lb->plano_versao !== (int) $r->versao) { throw new TerrenoException('Outra reprogramação foi aprovada antes: refaça esta sobre a programação vigente.'); }
            $itens = $db->table('exe_reprogramacao_itens')->where('reprogramacao_id', $rid)->get(); $hoje = date('Y-m-d'); $tol = (float) config('execucao.tolerancia_qtd'); $erros = []; $novo = (int) $lb->plano_versao + 1;
            $ativ = $db->table('exe_atividades')->where('linha_base_id', $lb->id)->lockForUpdate()->get()->keyBy('id'); $plano = []; $mudou = [];
            foreach ($itens as $i) {
                $a = $ativ[$i->atividade_id] ?? null; if (!$a || in_array($a->situacao, ['CANCELADA', 'CONCLUIDA'], true)) { $erros[] = 'A atividade ' . ($a ? $a->codigo : $i->atividade_id) . ' não pode mais ser reprogramada (' . ($a ? mb_strtolower(config('execucao.situacoes_atividade')[$a->situacao]) : 'inexistente') . ').'; continue; }
                [$vi, $vf] = $this->vigente((array) $a); if ($vi !== $i->inicio_anterior || $vf !== $i->fim_anterior) { $erros[] = 'As datas vigentes de ' . $a->codigo . ' mudaram desde a solicitação.'; continue; }
                $prev = (float) $a->qtd_prevista; $exec = $db->table('exe_apontamentos')->where('atividade_id', $a->id)->where('situacao', 'APROVADO')->selectRaw("DATE_FORMAT(data, '%Y-%m') as c, SUM(quantidade) as q")->groupBy('c')->pluck('q', 'c')->all();
                $acum = array_sum(array_map('floatval', $exec)); $resto = max(0.0, round($prev - $acum, 4)); $meses = array_map('floatval', $exec);
                if ($resto > $tol) {
                    $ini = max($i->inicio_novo, $hoje);
                    if ($i->fim_novo < $ini) { $erros[] = 'O novo fim de ' . $a->codigo . ' não pode ser anterior a hoje enquanto houver saldo a executar.'; continue; }
                    foreach (ExeLinhaBaseService::distribuir($ini, $i->fim_novo, $resto) as $m) { $meses[$m['competencia']] = ($meses[$m['competencia']] ?? 0.0) + $m['qtd_prevista']; }
                }
                ksort($meses); $acP = 0.0; $n = count($meses); $k = 0; $rows = [];
                foreach ($meses as $c => $q) { $k++; $p = $prev > 0 ? round(100 * $q / $prev, 4) : 0.0; if ($k === $n && $resto > $tol && $prev > 0) { $p = round(100 - $acP, 4); } $acP += $p; $rows[] = ['competencia' => $c, 'qtd_prevista' => round($q, 4), 'perc_previsto' => $p]; }
                $plano[$a->id] = $rows; $mudou[$a->id] = $i;
            }
            if ($erros) { throw new TerrenoException(array_merge(['Não é possível aprovar a reprogramação:'], array_values(array_unique($erros)))); }
            $base = $db->table('exe_plano_mensal')->where('linha_base_id', $lb->id)->where('versao', (int) $lb->plano_versao)->get()->groupBy('atividade_id'); $ins = [];
            foreach ($ativ as $aid => $a) {
                $rows = $plano[$aid] ?? null;
                if ($rows === null) { $rows = ($base[$aid] ?? collect())->map(function ($x) { return ['competencia' => $x->competencia, 'qtd_prevista' => (float) $x->qtd_prevista, 'perc_previsto' => (float) $x->perc_previsto]; })->all(); }
                foreach ($rows as $x) { $ins[] = $x + ['emp_id' => $empId, 'linha_base_id' => $lb->id, 'atividade_id' => $aid, 'versao' => $novo, 'created_at' => now(), 'updated_at' => now()]; }
            }
            foreach (array_chunk($ins, 300) as $lote) { $db->table('exe_plano_mensal')->insert($lote); }
            foreach ($mudou as $aid => $i) { $db->table('exe_atividades')->where('id', $aid)->update(['inicio_prog' => $i->inicio_novo, 'fim_prog' => $i->fim_novo, 'updated_at' => now()]); }
            $db->table('exe_linhas_base')->where('id', $lb->id)->update(['plano_versao' => $novo, 'updated_at' => now()]);
            $hash = hash('sha256', json_encode([(int) $lb->id, $novo, $itens->map(function ($i) { return [(int) $i->atividade_id, $i->inicio_anterior, $i->fim_anterior, $i->inicio_novo, $i->fim_novo]; })->all()]));
            $db->table('exe_reprogramacoes')->where('id', $rid)->update(['situacao' => 'APROVADA', 'hash_conteudo' => $hash, 'parecer' => $just, 'decidida_por_id' => auth()->id(), 'decidida_por' => $this->usuario(), 'decidida_em' => now(), 'v' => (int) $r->v + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'REPROGRAMAÇÃO APROVADA — NOVA VERSÃO DO PLANO', ['plano_versao' => (int) $lb->plano_versao], ['plano_versao' => $novo, 'atividades' => count($mudou), 'atraso_termino_dias' => (float) $r->atraso_termino_dias, 'sha256' => $hash], $just, null, null, 'REPROGRAMACAO', $rid);
            return ['message' => 'Reprogramação aprovada: plano mensal V' . $novo . ' vigente. A linha de base original foi preservada.'];
        });
    }
}

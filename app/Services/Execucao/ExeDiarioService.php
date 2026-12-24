<?php

namespace App\Services\Execucao;

use App\Services\Terreno\TerrenoException;

/**
 * Diário de obra e apontamentos. Fluxo: rascunho → envio → conferência → aprovação (devolução volta a rascunho, com justificativa).
 * Quem elaborou não confere nem aprova (administradores isentos). O avanço físico nasce SÓ dos apontamentos de diário aprovado: não há
 * edição direta. Apontamento acima do quantitativo previsto (acumulado) exige justificativa ao lançar e, na aprovação, alçada
 * (permissão autorizar_excedente, limite em % do previsto). Diário aprovado é imutável (hash).
 */
class ExeDiarioService extends ExeBase
{
    public function listar(int $empId, int $limite = 90): array
    {
        $db = $this->db(); $r = [];
        $diarios = $db->table('exe_diarios')->where('emp_id', $empId)->orderByDesc('data')->limit($limite)->get();
        if (!$diarios->count()) { return []; }
        $ids = $diarios->pluck('id')->all();
        $ap = $db->table('exe_apontamentos')->whereIn('diario_id', $ids)->orderBy('id')->get()->groupBy('diario_id');
        $vi = $db->table('exe_diario_visitas')->whereIn('diario_id', $ids)->orderBy('id')->get()->groupBy('diario_id');
        $oc = $db->table('exe_diario_ocorrencias')->whereIn('diario_id', $ids)->orderBy('id')->get()->groupBy('diario_id');
        foreach ($diarios as $d) {
            $d->apontamentos = ($ap[$d->id] ?? collect())->all(); $d->visitas = ($vi[$d->id] ?? collect())->all(); $d->ocorrencias = ($oc[$d->id] ?? collect())->all();
            $d->horas_improdutivas = round((float) collect($d->ocorrencias)->sum('horas_improdutivas'), 2);
            $r[] = $d;
        }
        return $r;
    }

    private function diario(int $empId, int $did, bool $lock = false)
    {
        $q = $this->db()->table('exe_diarios')->where('id', $did)->where('emp_id', $empId);
        $d = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$d) { throw new TerrenoException('Diário não encontrado.', 404); }
        return $d;
    }

    private function exigirRascunho($d): void
    {
        if ($d->situacao !== 'RASCUNHO') { throw new TerrenoException('O diário está ' . mb_strtolower(config('execucao.situacoes_diario')[$d->situacao]) . ' e não aceita alterações. Devolva-o para elaboração.'); }
    }

    private function segregar($d, string $oque): void
    {
        if (config('execucao.segregacao_diario') && !ExePermissao::admin() && (int) auth()->id() === (int) $d->elaborado_por_id) {
            throw new TerrenoException('Quem elaborou o diário não pode ' . $oque . ' (segregação de funções).');
        }
    }

    public function criar(int $empId, string $data): int
    {
        $this->exigir('elaborar_diario');
        return $this->tx(function () use ($empId, $data) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            if (!$this->dataValida($data)) { throw new TerrenoException('Informe uma data válida para o diário.'); }
            if ($data > date('Y-m-d')) { throw new TerrenoException('Não é possível criar diário de data futura.'); }
            $db = $this->db();
            if (!app(ExeLinhaBaseService::class)->vigente($empId)) { throw new TerrenoException('Gere a linha de base antes de elaborar o diário.'); }
            if ($db->table('exe_diarios')->where('emp_id', $empId)->where('data', $data)->exists()) { throw new TerrenoException('Já existe diário para ' . date('d/m/Y', strtotime($data)) . '.'); }
            $id = (int) $db->table('exe_diarios')->insertGetId(['emp_id' => $empId, 'data' => $data, 'situacao' => 'RASCUNHO', 'elaborado_por_id' => auth()->id(), 'elaborado_por' => $this->usuario(), 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'DIÁRIO CRIADO', null, ['data' => $data], null, null, null, 'DIARIO', $id);
            return $id;
        });
    }

    public function salvar(int $empId, int $did, array $in): int
    {
        $this->exigir('elaborar_diario');
        return $this->tx(function () use ($empId, $did, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $d = $this->diario($empId, $did, true); $this->exigirRascunho($d);
            if ((int) ($in['versao'] ?? 0) !== (int) $d->versao) { throw new TerrenoException('O diário foi alterado por outra pessoa. Recarregue e tente de novo.'); }
            $erros = []; $cl = config('execucao.climas');
            foreach (['clima_manha', 'clima_tarde'] as $k) { if (($in[$k] ?? '') !== '' && !isset($cl[$in[$k]])) { $erros[] = 'Clima inválido.'; } }
            $temp = ($in['temperatura'] ?? '') !== '' ? round($this->num($in['temperatura']), 1) : null; if ($temp !== null && ($temp < -20 || $temp > 60)) { $erros[] = 'Temperatura fora do intervalo esperado.'; }
            $n = []; foreach (['efetivo_proprio', 'efetivo_terceiros', 'equipamentos_ativos'] as $k) { $v = ($in[$k] ?? '') !== '' ? (int) $in[$k] : 0; if ($v < 0 || $v > 9999) { $erros[] = 'Efetivo/equipamentos inválido.'; } $n[$k] = $v; }
            if ($erros) { throw new TerrenoException($erros); }
            $dados = ['clima_manha' => ($in['clima_manha'] ?? '') ?: null, 'clima_tarde' => ($in['clima_tarde'] ?? '') ?: null, 'temperatura' => $temp, 'resumo' => $this->txt($in['resumo'] ?? '', 4000), 'observacoes' => $this->txt($in['observacoes'] ?? '', 4000)] + $n;
            $db = $this->db(); $db->table('exe_diarios')->where('id', $did)->update($dados + ['versao' => (int) $d->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'DIÁRIO ALTERADO', null, $dados, null, null, null, 'DIARIO', $did);
            return $did;
        });
    }

    /** Soma de quantidade apontada da atividade (situações dadas), fora o apontamento/diário indicado. */
    private function acumulado(int $atividadeId, array $situacoes, int $exetoApontamento = 0, int $exetoDiario = 0): float
    {
        $q = $this->db()->table('exe_apontamentos')->where('atividade_id', $atividadeId)->whereIn('situacao', $situacoes);
        if ($exetoApontamento) { $q->where('id', '<>', $exetoApontamento); }
        if ($exetoDiario) { $q->where('diario_id', '<>', $exetoDiario); }
        return (float) $q->sum('quantidade');
    }

    /** Cria (sem apontamento_id) ou altera um apontamento do diário em elaboração. */
    public function salvarApontamento(int $empId, int $did, array $in): int
    {
        $this->exigir('elaborar_diario');
        return $this->tx(function () use ($empId, $did, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $d = $this->diario($empId, $did, true); $this->exigirRascunho($d);
            $apid = (int) ($in['apontamento_id'] ?? 0); $ap = null;
            if ($apid) { $ap = $db->table('exe_apontamentos')->where('id', $apid)->where('diario_id', $did)->first(); if (!$ap) { throw new TerrenoException('Apontamento não encontrado.', 404); } }
            $a = $db->table('exe_atividades')->where('id', (int) ($ap ? $ap->atividade_id : ($in['atividade_id'] ?? 0)))->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$a) { throw new TerrenoException('Atividade não encontrada.', 404); }
            $erros = [];
            $lb = $db->table('exe_linhas_base')->where('id', $a->linha_base_id)->first();
            if (!$lb || $lb->situacao !== 'VIGENTE') { $erros[] = 'A atividade pertence a uma linha de base superada.'; }
            if (!in_array($a->situacao, config('execucao.atividade_planejavel'), true)) { $erros[] = 'Só atividade liberada ou em execução recebe apontamento (a atividade ' . $a->codigo . ' está ' . mb_strtolower(config('execucao.situacoes_atividade')[$a->situacao] ?? $a->situacao) . ').'; }
            foreach (app(ExeAlteracaoService::class)->bloqueios((int) $a->id) as $m) { $erros[] = $m; }
            $qtd = round($this->num($in['quantidade'] ?? 0), 4); if ($qtd <= 0) { $erros[] = 'Informe a quantidade executada (maior que zero).'; }
            $h = ($in['horas'] ?? '') !== '' ? round($this->num($in['horas']), 2) : 0.0; if ($h < 0 || $h > 9999) { $erros[] = 'Horas inválidas.'; }
            $eq = ($in['equipe_id'] ?? '') !== '' ? (int) $in['equipe_id'] : null; $qp = ($in['equipamento_id'] ?? '') !== '' ? (int) $in['equipamento_id'] : null;
            if ($eq && !$db->table('exe_equipes')->where('id', $eq)->where('emp_id', $empId)->where('ativa', 1)->exists()) { $erros[] = 'Equipe inválida ou inativa.'; }
            if ($qp && !$db->table('exe_equipamentos')->where('id', $qp)->where('emp_id', $empId)->where('ativo', 1)->exists()) { $erros[] = 'Equipamento inválido ou inativo.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $tol = (float) config('execucao.tolerancia_qtd'); $prev = (float) $a->qtd_prevista;
            $outros = $this->acumulado((int) $a->id, ['RASCUNHO', 'ENVIADO', 'APROVADO'], $apid);
            $exc = max(0.0, round($outros + $qtd - $prev, 4)); $exc = min($exc, $qtd); $just = $this->txt($in['justificativa_excedente'] ?? '', 500);
            if ($exc > $tol && mb_strlen((string) $just) < 10) {
                throw new TerrenoException('Com este apontamento o acumulado de ' . $a->codigo . ' (' . rtrim(rtrim(number_format($outros + $qtd, 4, ',', '.'), '0'), ',') . ') passa do previsto (' . rtrim(rtrim(number_format($prev, 4, ',', '.'), '0'), ',') . ' ' . $a->und . '): informe a justificativa (mín. 10 caracteres). A aprovação exigirá alçada.');
            }
            $dados = ['atividade_id' => $a->id, 'quantidade' => $qtd, 'horas' => $h, 'equipe_id' => $eq, 'equipamento_id' => $qp, 'local_descricao' => $this->txt($in['local_descricao'] ?? '', 200), 'observacao' => $this->txt($in['observacao'] ?? '', 1000), 'excedente_qtd' => $exc > $tol ? $exc : 0, 'justificativa_excedente' => $exc > $tol ? $just : null, 'updated_at' => now()];
            if ($ap) { $db->table('exe_apontamentos')->where('id', $apid)->update($dados); $id = $apid; }
            else { $id = (int) $db->table('exe_apontamentos')->insertGetId($dados + ['emp_id' => $empId, 'diario_id' => $did, 'data' => $d->data, 'situacao' => 'RASCUNHO', 'criado_por_id' => auth()->id(), 'criado_por' => $this->usuario(), 'created_at' => now()]); }
            $db->table('exe_diarios')->where('id', $did)->update(['versao' => (int) $d->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, $ap ? 'APONTAMENTO ALTERADO' : 'APONTAMENTO REGISTRADO', $ap ? ['quantidade' => (float) $ap->quantidade] : null, ['atividade' => $a->codigo, 'quantidade' => $qtd, 'horas' => $h, 'excedente' => $dados['excedente_qtd']], $dados['justificativa_excedente'], null, null, 'DIARIO', $did);
            return $id;
        });
    }

    /** tipo: apontamento | visita | ocorrencia. */
    public function remover(int $empId, int $did, string $tipo, int $id): void
    {
        $this->exigir('elaborar_diario');
        $tab = ['apontamento' => 'exe_apontamentos', 'visita' => 'exe_diario_visitas', 'ocorrencia' => 'exe_diario_ocorrencias'][$tipo] ?? null;
        if (!$tab) { throw new TerrenoException('Item inválido.'); }
        $this->tx(function () use ($empId, $did, $tab, $tipo, $id) {
            $e = $this->empAcesso($empId, true); $d = $this->diario($empId, $did, true); $this->exigirRascunho($d);
            $db = $this->db(); $x = $db->table($tab)->where('id', $id)->where('diario_id', $did)->first();
            if (!$x) { throw new TerrenoException('Item não encontrado.', 404); }
            $db->table($tab)->where('id', $id)->delete();
            $db->table('exe_diarios')->where('id', $did)->update(['versao' => (int) $d->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, strtoupper($tipo) . ' REMOVIDO DO DIÁRIO', (array) $x, null, null, null, null, 'DIARIO', $did);
        });
    }

    public function visita(int $empId, int $did, array $in): int
    {
        $this->exigir('elaborar_diario');
        return $this->tx(function () use ($empId, $did, $in) {
            $e = $this->empAcesso($empId, true); $d = $this->diario($empId, $did, true); $this->exigirRascunho($d);
            $nome = $this->txt($in['nome'] ?? '', 120); $erros = [];
            if (mb_strlen((string) $nome) < 3) { $erros[] = 'Informe o nome do visitante.'; }
            foreach (['entrada', 'saida'] as $k) { if (($in[$k] ?? '') !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $in[$k])) { $erros[] = 'Horário inválido (use HH:MM).'; } }
            if ($erros) { throw new TerrenoException($erros); }
            $id = (int) $this->db()->table('exe_diario_visitas')->insertGetId(['emp_id' => $empId, 'diario_id' => $did, 'nome' => $nome, 'empresa' => $this->txt($in['empresa'] ?? '', 120), 'finalidade' => $this->txt($in['finalidade'] ?? '', 200), 'entrada' => ($in['entrada'] ?? '') ?: null, 'saida' => ($in['saida'] ?? '') ?: null, 'created_at' => now(), 'updated_at' => now()]);
            $this->db()->table('exe_diarios')->where('id', $did)->update(['versao' => (int) $d->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'VISITA REGISTRADA NO DIÁRIO', null, ['nome' => $nome], null, null, null, 'DIARIO', $did);
            return $id;
        });
    }

    public function ocorrencia(int $empId, int $did, array $in): int
    {
        $this->exigir('elaborar_diario');
        return $this->tx(function () use ($empId, $did, $in) {
            $e = $this->empAcesso($empId, true); $d = $this->diario($empId, $did, true); $this->exigirRascunho($d);
            $db = $this->db(); $erros = [];
            $tipo = (string) ($in['tipo'] ?? ''); if (!isset(config('execucao.tipos_ocorrencia')[$tipo])) { $erros[] = 'Informe o tipo da ocorrência.'; }
            $desc = $this->txt($in['descricao'] ?? '', 500); if (mb_strlen((string) $desc) < 5) { $erros[] = 'Descreva a ocorrência (mín. 5 caracteres).'; }
            $h = ($in['horas_improdutivas'] ?? '') !== '' ? round($this->num($in['horas_improdutivas']), 2) : 0.0; if ($h < 0 || $h > 999) { $erros[] = 'Horas improdutivas inválidas.'; }
            $aid = ($in['atividade_id'] ?? '') !== '' ? (int) $in['atividade_id'] : null;
            if ($aid && !$db->table('exe_atividades')->where('id', $aid)->where('emp_id', $empId)->exists()) { $erros[] = 'Atividade inválida.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $id = (int) $db->table('exe_diario_ocorrencias')->insertGetId(['emp_id' => $empId, 'diario_id' => $did, 'tipo' => $tipo, 'descricao' => $desc, 'atividade_id' => $aid, 'horas_improdutivas' => $h, 'created_at' => now(), 'updated_at' => now()]);
            $db->table('exe_diarios')->where('id', $did)->update(['versao' => (int) $d->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'OCORRÊNCIA REGISTRADA NO DIÁRIO', null, ['tipo' => $tipo, 'horas' => $h], $desc, null, null, 'DIARIO', $did);
            return $id;
        });
    }

    /** acao: enviar | conferir | devolver | aprovar | excluir. */
    public function acao(int $empId, int $did, string $acao, array $in): array
    {
        $perm = ['enviar' => 'elaborar_diario', 'excluir' => 'elaborar_diario', 'conferir' => 'conferir_diario', 'aprovar' => 'aprovar_diario'][$acao] ?? null;
        if ($acao === 'devolver') { $perm = 'conferir_diario'; }
        if (!$perm) { throw new TerrenoException('Ação inválida.'); }
        return $this->tx(function () use ($empId, $did, $acao, $in, $perm) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $d = $this->diario($empId, $did, true);
            if ($acao === 'devolver') { $perm = $d->situacao === 'CONFERIDO' ? 'aprovar_diario' : 'conferir_diario'; }
            $this->exigir($perm);
            if ((int) ($in['versao'] ?? 0) !== (int) $d->versao) { throw new TerrenoException('O diário foi alterado por outra pessoa. Recarregue e tente de novo.'); }
            $just = $this->txt($in['justificativa'] ?? ($in['parecer'] ?? ''), 500); $rot = config('execucao.situacoes_diario'); $v = (int) $d->versao + 1;
            if ($acao === 'excluir') {
                $this->exigirRascunho($d);
                foreach (['exe_apontamentos', 'exe_diario_visitas', 'exe_diario_ocorrencias'] as $t) { $db->table($t)->where('diario_id', $did)->delete(); }
                $db->table('exe_diarios')->where('id', $did)->delete();
                $this->registrar($empId, 'DIÁRIO EXCLUÍDO', ['data' => $d->data], null, $just, null, null, 'DIARIO', $did);
                return ['message' => 'Diário excluído.'];
            }
            if ($acao === 'enviar') {
                $this->exigirRascunho($d);
                $aps = $db->table('exe_apontamentos')->where('diario_id', $did)->get(); $erros = [];
                if (!$aps->count() && mb_strlen((string) $d->resumo) < 10) { $erros[] = 'O diário precisa ter apontamentos ou o resumo dos serviços.'; }
                if (!$d->clima_manha || !$d->clima_tarde) { $erros[] = 'Informe o clima da manhã e da tarde.'; }
                foreach ($aps->groupBy('atividade_id') as $aid => $g) {
                    $a = $db->table('exe_atividades')->where('id', $aid)->lockForUpdate()->first();
                    if (!$a || !in_array($a->situacao, config('execucao.atividade_planejavel'), true)) { $erros[] = 'A atividade ' . ($a ? $a->codigo : $aid) . ' não está mais liberada para execução.'; }
                }
                if ($erros) { throw new TerrenoException(array_merge(['Não é possível enviar o diário:'], $erros)); }
                $db->table('exe_apontamentos')->where('diario_id', $did)->update(['situacao' => 'ENVIADO', 'updated_at' => now()]);
                $db->table('exe_diarios')->where('id', $did)->update(['situacao' => 'ENVIADO', 'enviado_por_id' => auth()->id(), 'enviado_em' => now(), 'versao' => $v, 'updated_at' => now()]);
                $this->registrar($empId, 'DIÁRIO ENVIADO PARA CONFERÊNCIA', ['situacao' => 'RASCUNHO'], ['situacao' => 'ENVIADO', 'apontamentos' => $aps->count()], null, null, null, 'DIARIO', $did);
                return ['message' => 'Diário enviado para conferência.'];
            }
            if ($acao === 'conferir') {
                if ($d->situacao !== 'ENVIADO') { throw new TerrenoException('Só diário enviado pode ser conferido (está ' . mb_strtolower($rot[$d->situacao]) . ').'); }
                $this->segregar($d, 'conferi-lo');
                $db->table('exe_diarios')->where('id', $did)->update(['situacao' => 'CONFERIDO', 'conferido_por_id' => auth()->id(), 'conferido_por' => $this->usuario(), 'conferido_em' => now(), 'parecer_conferencia' => $just, 'versao' => $v, 'updated_at' => now()]);
                $this->registrar($empId, 'DIÁRIO CONFERIDO', ['situacao' => 'ENVIADO'], ['situacao' => 'CONFERIDO'], $just, null, null, 'DIARIO', $did);
                return ['message' => 'Diário conferido: segue para a aprovação.'];
            }
            if ($acao === 'devolver') {
                if (!in_array($d->situacao, ['ENVIADO', 'CONFERIDO'], true)) { throw new TerrenoException('Só diário enviado ou conferido pode ser devolvido.'); }
                if (mb_strlen((string) $just) < 10) { throw new TerrenoException('Informe o motivo da devolução (mín. 10 caracteres).'); }
                $db->table('exe_apontamentos')->where('diario_id', $did)->update(['situacao' => 'RASCUNHO', 'updated_at' => now()]);
                $db->table('exe_diarios')->where('id', $did)->update(['situacao' => 'RASCUNHO', 'devolucoes' => (int) $d->devolucoes + 1, 'conferido_por_id' => null, 'conferido_por' => null, 'conferido_em' => null, 'parecer_conferencia' => null, 'versao' => $v, 'updated_at' => now()]);
                $this->registrar($empId, 'DIÁRIO DEVOLVIDO PARA ELABORAÇÃO', ['situacao' => $d->situacao], ['situacao' => 'RASCUNHO'], $just, null, null, 'DIARIO', $did);
                return ['message' => 'Diário devolvido para elaboração.'];
            }
            // aprovar
            if ($d->situacao !== 'CONFERIDO') { throw new TerrenoException('Só diário conferido pode ser aprovado (está ' . mb_strtolower($rot[$d->situacao]) . ').'); }
            $this->segregar($d, 'aprová-lo');
            $aps = $db->table('exe_apontamentos')->where('diario_id', $did)->orderBy('id')->get(); $tol = (float) config('execucao.tolerancia_qtd'); $erros = []; $efeitos = [];
            foreach ($aps->groupBy('atividade_id') as $aid => $g) {
                $a = $db->table('exe_atividades')->where('id', $aid)->lockForUpdate()->first();
                if (!$a || !in_array($a->situacao, config('execucao.atividade_planejavel'), true)) { $erros[] = 'A atividade ' . ($a ? $a->codigo : $aid) . ' não está mais liberada para execução.'; continue; }
                $acum = $this->acumulado((int) $aid, ['APROVADO'], 0, $did); $prev = (float) $a->qtd_prevista; $corrente = $acum; $maxPct = 0.0; $marcar = [];
                foreach ($g as $ap) { $corrente += (float) $ap->quantidade; $excRun = $corrente - $prev; if ($excRun > $tol) { $pct = $prev > 0 ? round(100 * $excRun / $prev, 2) : 100.0; $marcar[$ap->id] = $pct; $maxPct = max($maxPct, $pct); } }
                if ($marcar) {
                    if (!ExePermissao::pode('autorizar_excedente')) { $erros[] = 'A atividade ' . $a->codigo . ' passa do previsto em ' . number_format($maxPct, 2, ',', '.') . '% e você não tem alçada para autorizar o excedente.'; }
                    else { $lim = ExePermissao::limite('autorizar_excedente'); if ($lim !== null && $maxPct > $lim + 0.00001) { $erros[] = 'A atividade ' . $a->codigo . ' passa do previsto em ' . number_format($maxPct, 2, ',', '.') . '%, acima da sua alçada (' . number_format($lim, 2, ',', '.') . '%).'; } }
                }
                $efeitos[] = [$a, $corrente, $marcar];
            }
            if ($erros) { throw new TerrenoException(array_merge(['Não é possível aprovar o diário:'], array_values(array_unique($erros)))); }
            foreach ($efeitos as [$a, $total, $marcar]) {
                foreach ($marcar as $apid => $pct) { $db->table('exe_apontamentos')->where('id', $apid)->update(['excedente_pct' => $pct, 'excedente_autorizado_por_id' => auth()->id(), 'excedente_autorizado_por' => $this->usuario()]); }
                $novo = $total >= (float) $a->qtd_prevista - $tol ? 'CONCLUIDA' : 'EM_EXECUCAO';
                if ($novo !== $a->situacao) { $db->table('exe_atividades')->where('id', $a->id)->update(['situacao' => $novo, 'versao' => (int) $a->versao + 1, 'updated_at' => now()]); $this->registrar($empId, $novo === 'CONCLUIDA' ? 'ATIVIDADE CONCLUÍDA PELO AVANÇO' : 'ATIVIDADE EM EXECUÇÃO', ['situacao' => $a->situacao], ['situacao' => $novo, 'acumulado' => round($total, 4)], null, null, null, 'ATIVIDADE', (int) $a->id); }
            }
            $hash = hash('sha256', json_encode([$d->data, $d->resumo, $aps->map(function ($x) { return [(int) $x->atividade_id, round((float) $x->quantidade, 4), round((float) $x->horas, 2), $x->equipe_id, $x->equipamento_id]; })->all()]));
            $db->table('exe_apontamentos')->where('diario_id', $did)->update(['situacao' => 'APROVADO', 'updated_at' => now()]);
            $db->table('exe_diarios')->where('id', $did)->update(['situacao' => 'APROVADO', 'aprovado_por_id' => auth()->id(), 'aprovado_por' => $this->usuario(), 'aprovado_em' => now(), 'parecer_aprovacao' => $just, 'hash_conteudo' => $hash, 'versao' => $v, 'updated_at' => now()]);
            $this->registrar($empId, 'DIÁRIO APROVADO — AVANÇO FÍSICO REGISTRADO', ['situacao' => 'CONFERIDO'], ['situacao' => 'APROVADO', 'apontamentos' => $aps->count(), 'sha256' => $hash], $just, null, null, 'DIARIO', $did);
            return ['message' => 'Diário aprovado: os apontamentos viraram avanço físico.'];
        });
    }
}

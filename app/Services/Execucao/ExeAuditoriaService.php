<?php

namespace App\Services\Execucao;

use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Storage;

/**
 * Auditoria do módulo Execução e Diário de Obra: consulta filtrada da trilha (exe_historicos) e CONFERÊNCIA DE INTEGRIDADE, somente
 * leitura. Recalcula os hashes da linha de base, dos planos semanais comprometidos, dos diários aprovados, dos fechamentos de avanço e
 * das reprogramações; confere o plano mensal original, arquivos de fotos (existência e SHA-256), segregação de funções, excedentes sem
 * autorizador, atividades concluídas sem o executado, projetos superados em atividades liberadas, alterações liberadas sem nova versão,
 * impedimentos validados por quem tratou e decisões sem justificativa. Cada execução fica na trilha com o resultado.
 */
class ExeAuditoriaService extends ExeBase
{
    public function historico(int $empId, array $f = [], int $limite = 300)
    {
        $esc = function ($v) { return str_replace(['%', '_'], ['\%', '\_'], (string) $v); };
        $q = $this->db()->table('exe_historicos')->where('emp_id', $empId)->orderByDesc('id')->limit(max(1, min($limite, 5000)));
        if (!empty($f['entidade'])) { $q->where('entidade', (string) $f['entidade']); }
        if (!empty($f['usuario'])) { $q->where('usuario', 'like', '%' . $esc($f['usuario']) . '%'); }
        if (!empty($f['acao'])) { $q->where('acao', 'like', '%' . $esc($f['acao']) . '%'); }
        if (!empty($f['de'])) { $q->where('created_at', '>=', $f['de'] . ' 00:00:00'); }
        if (!empty($f['ate'])) { $q->where('created_at', '<=', $f['ate'] . ' 23:59:59'); }
        return $q->get();
    }

    public function consultar(int $empId, array $f): array
    {
        $this->exigir('auditar'); $this->empAcesso($empId);
        foreach (['de', 'ate'] as $k) { if (!empty($f[$k]) && !$this->dataValida((string) $f[$k])) { throw new TerrenoException('Data de filtro inválida.'); } }
        return ['itens' => $this->historico($empId, $f, 300)->all(), 'entidades' => $this->db()->table('exe_historicos')->where('emp_id', $empId)->whereNotNull('entidade')->distinct()->orderBy('entidade')->pluck('entidade')->all()];
    }

    /** Executa as conferências: ['problemas' => [[area, ref, mensagem]], 'verificacoes' => n, 'arquivos' => n]. */
    public function conferir(int $empId): array
    {
        $this->exigir('auditar'); $this->empAcesso($empId);
        $db = $this->db(); $p = []; $n = 0; $arq = 0; $adm = config('execucao.administradores'); $tol = (float) config('execucao.tolerancia_qtd'); $disco = Storage::disk('local');
        $add = function ($area, $ref, $msg) use (&$p) { $p[] = ['area' => $area, 'ref' => $ref, 'mensagem' => $msg]; };
        $segr = function ($a, $b) use ($adm) { return $a && $b && (int) $a === (int) $b && !in_array((int) $a, $adm, true); };

        // linhas de base: hash do conteúdo original e plano mensal V1
        foreach ($db->table('exe_linhas_base')->where('emp_id', $empId)->get() as $lb) {
            $n++; $ativ = $db->table('exe_atividades')->where('linha_base_id', $lb->id)->get()->all();
            usort($ativ, function ($a, $b) { return strnatcmp($a->codigo, $b->codigo); });
            $rows = array_map(function ($a) { return [$a->codigo, $a->und, round((float) $a->qtd_prevista, 4), round((float) $a->valor_previsto, 2), $a->inicio_base, $a->fim_base]; }, $ativ);
            if (hash('sha256', json_encode([(int) $lb->orc_id, $lb->hash_orcamento, $rows])) !== $lb->hash_conteudo) { $add('Linha de base', 'V' . $lb->versao, 'O conteúdo original (atividades, quantidades, valores ou datas base) não confere com o hash registrado.'); }
            foreach ($db->table('exe_plano_mensal')->where('linha_base_id', $lb->id)->where('versao', 1)->selectRaw('atividade_id, SUM(perc_previsto) as s')->groupBy('atividade_id')->get() as $x) { if (abs((float) $x->s - 100) > 0.05) { $add('Plano mensal', 'V' . $lb->versao, 'O plano mensal original da atividade ' . $x->atividade_id . ' soma ' . number_format((float) $x->s, 2, ',', '.') . '% (esperado 100%).'); } }
        }
        // semanas comprometidas
        foreach ($db->table('exe_semanas')->where('emp_id', $empId)->whereIn('situacao', ['COMPROMETIDA', 'ENCERRADA'])->get() as $s) {
            $n++; $it = $db->table('exe_semana_itens')->where('semana_id', $s->id)->orderBy('atividade_id')->orderBy('dia')->get()->map(function ($x) { return [(int) $x->atividade_id, $x->dia, round((float) $x->qtd_planejada, 4)]; })->all();
            if (hash('sha256', json_encode([$s->inicio, $it])) !== $s->hash_conteudo) { $add('Plano semanal', $s->inicio, 'Os compromissos da semana foram alterados depois de comprometidos (hash não confere).'); }
        }
        foreach ($db->table('exe_semana_itens')->where('emp_id', $empId)->selectRaw('atividade_id, SUM(qtd_planejada) as s')->groupBy('atividade_id')->get() as $x) {
            $n++; $a = $db->table('exe_atividades')->where('id', $x->atividade_id)->first(['codigo', 'qtd_prevista']); if ($a && (float) $x->s > (float) $a->qtd_prevista + $tol) { $add('Plano semanal', $a->codigo, 'Compromissos semanais (' . round((float) $x->s, 4) . ') acima da quantidade prevista (' . round((float) $a->qtd_prevista, 4) . ').'); }
        }
        // diários e apontamentos
        foreach ($db->table('exe_diarios')->where('emp_id', $empId)->get() as $g) {
            $n++; $aps = $db->table('exe_apontamentos')->where('diario_id', $g->id)->orderBy('id')->get(); $ref = date('d/m/Y', strtotime($g->data));
            if ($g->situacao === 'APROVADO') {
                $h = hash('sha256', json_encode([$g->data, $g->resumo, $aps->map(function ($x) { return [(int) $x->atividade_id, round((float) $x->quantidade, 4), round((float) $x->horas, 2), $x->equipe_id, $x->equipamento_id]; })->all()]));
                if ($h !== $g->hash_conteudo) { $add('Diário', $ref, 'O diário aprovado foi alterado (hash não confere).'); }
                if ($aps->where('situacao', '<>', 'APROVADO')->count()) { $add('Diário', $ref, 'Diário aprovado com apontamento que não está aprovado.'); }
                if ($segr($g->elaborado_por_id, $g->aprovado_por_id)) { $add('Segregação', $ref, 'Quem elaborou o diário também o aprovou.'); }
                if ($g->conferido_por_id && $segr($g->elaborado_por_id, $g->conferido_por_id)) { $add('Segregação', $ref, 'Quem elaborou o diário também o conferiu.'); }
            } elseif ($aps->where('situacao', 'APROVADO')->count()) { $add('Diário', $ref, 'Apontamento aprovado em diário que não está aprovado.'); }
        }
        foreach ($db->table('exe_apontamentos')->where('emp_id', $empId)->where('situacao', 'APROVADO')->where('excedente_qtd', '>', 0)->get() as $x) { $n++; if (!$x->excedente_autorizado_por_id) { $add('Excedente', 'apontamento ' . $x->id, 'Apontamento acima do previsto aprovado sem autorizador registrado.'); } }
        // atividades
        $apr = $db->table('exe_apontamentos')->where('emp_id', $empId)->where('situacao', 'APROVADO')->selectRaw('atividade_id, SUM(quantidade) as q')->groupBy('atividade_id')->pluck('q', 'atividade_id')->all();
        foreach ($db->table('exe_atividades')->where('emp_id', $empId)->get() as $a) {
            $n++; $acum = (float) ($apr[$a->id] ?? 0);
            if ($a->situacao === 'CONCLUIDA' && $acum < (float) $a->qtd_prevista - $tol) { $add('Atividades', $a->codigo, 'Concluída com ' . round($acum, 4) . ' executado de ' . round((float) $a->qtd_prevista, 4) . ' previsto.'); }
            if (in_array($a->situacao, ['EM_EXECUCAO', 'CONCLUIDA'], true) && $acum <= 0) { $add('Atividades', $a->codigo, 'Em execução/concluída sem apontamento aprovado.'); }
            if (in_array($a->situacao, ['LIBERADA', 'EM_EXECUCAO'], true) && $a->projeto_versao_id && $db->table('emp_projeto_versoes')->where('id', $a->projeto_versao_id)->value('status') !== config('execucao.status_versao_liberada')) { $add('Projeto', $a->codigo, 'A versão de projeto que liberou a atividade foi superada: confirme a execução com a versão vigente.'); }
            if (in_array($a->situacao, ['LIBERADA', 'EM_EXECUCAO', 'CONCLUIDA'], true) && !$a->responsavel_id) { $add('Atividades', $a->codigo, 'Atividade liberada sem responsável.'); }
        }
        // fechamentos de avanço
        foreach ($db->table('exe_avancos')->where('emp_id', $empId)->get() as $f) {
            $n++; $it = $db->table('exe_avanco_itens')->where('avanco_id', $f->id)->orderBy('id')->get()->map(function ($x) { return [(int) $x->atividade_id, round((float) $x->qtd_acumulada, 4), round((float) $x->perc_realizado, 2), round((float) $x->perc_planejado, 2)]; })->all();
            if (hash('sha256', json_encode([$f->competencia, $f->data_corte, (int) $f->linha_base_id, $it])) !== $f->hash_conteudo) { $add('Avanço', $f->competencia . ' V' . $f->versao, 'O fechamento foi alterado (hash não confere).'); }
        }
        // fotos
        foreach ($db->table('exe_fotos')->where('emp_id', $empId)->limit(2000)->get() as $x) {
            $n++; $arq++;
            if (!$disco->exists($x->caminho)) { $add('Fotos', $x->legenda, 'Arquivo não encontrado no armazenamento.'); continue; }
            if (hash_file('sha256', $disco->path($x->caminho)) !== $x->hash_sha256) { $add('Fotos', $x->legenda, 'O arquivo foi alterado (SHA-256 não confere).'); }
        }
        // alterações de projeto, impedimentos, reprogramações
        foreach ($db->table('exe_alteracoes')->where('emp_id', $empId)->get() as $a) {
            $n++;
            if ($a->situacao === 'LIBERADA' && (!$a->projeto_versao_nova_id || ($a->projeto_versao_base_id && (int) $a->projeto_versao_nova_id <= (int) $a->projeto_versao_base_id))) { $add('Alterações', $a->codigo, 'Liberada sem uma nova versão de projeto posterior à vigente na aprovação.'); }
            if (in_array($a->situacao, ['APROVADA', 'LIBERADA', 'REPROVADA'], true) && $segr($a->solicitada_por_id, $a->decidida_por_id)) { $add('Segregação', $a->codigo, 'Quem solicitou a alteração também a decidiu.'); }
            if (in_array($a->situacao, ['APROVADA', 'LIBERADA'], true) && ($a->impacto_prazo_dias === null || $a->impacto_custo === null)) { $add('Alterações', $a->codigo, 'Aprovada sem análise de prazo e custo.'); }
        }
        foreach ($db->table('exe_impedimentos')->where('emp_id', $empId)->where('situacao', 'ENCERRADO')->get() as $i) { $n++; if ($segr($i->responsavel_id, $i->encerrado_por_id)) { $add('Segregação', $i->codigo, 'Quem tratou o impedimento também o validou.'); } }
        $aplicado = [];
        foreach ($db->table('exe_reprogramacoes')->where('emp_id', $empId)->where('situacao', 'APROVADA')->orderBy('id')->get() as $r) {
            $n++; $itens = $db->table('exe_reprogramacao_itens')->where('reprogramacao_id', $r->id)->orderBy('id')->get();
            $h = hash('sha256', json_encode([(int) $r->linha_base_id, (int) $r->versao + 1, $itens->map(function ($i) { return [(int) $i->atividade_id, $i->inicio_anterior, $i->fim_anterior, $i->inicio_novo, $i->fim_novo]; })->all()]));
            if ($h !== $r->hash_conteudo) { $add('Reprogramação', 'Plano V' . ($r->versao + 1), 'A reprogramação aprovada foi alterada (hash não confere).'); }
            if ($segr($r->solicitada_por_id, $r->decidida_por_id)) { $add('Segregação', 'Plano V' . ($r->versao + 1), 'Quem solicitou a reprogramação também a aprovou.'); }
            foreach ($itens as $i) { $aplicado[$i->atividade_id] = [$i->inicio_novo, $i->fim_novo]; }
        }
        foreach ($aplicado as $aid => [$ini, $fim]) { $a = $db->table('exe_atividades')->where('id', $aid)->first(['codigo', 'inicio_prog', 'fim_prog']); if ($a && ($a->inicio_prog !== $ini || $a->fim_prog !== $fim)) { $add('Reprogramação', $a->codigo, 'A programação vigente diverge da última reprogramação aprovada.'); } }
        // alocações: efetivo da equipe no período
        $al = $db->table('exe_alocacoes')->where('emp_id', $empId)->where('situacao', 'ATIVA')->where('recurso', 'EQUIPE')->get();
        foreach ($al as $a) { $n++; $soma = $al->filter(function ($b) use ($a) { return $b->equipe_id == $a->equipe_id && $b->inicio <= $a->fim && $b->fim >= $a->inicio; })->sum('quantidade'); $ef = (int) $db->table('exe_equipes')->where('id', $a->equipe_id)->value('efetivo'); if ($soma > $ef) { $add('Recursos', 'alocação ' . $a->id, 'A equipe ficou com ' . $soma . ' pessoas alocadas no período (efetivo ' . $ef . ').'); } }
        // decisões sem justificativa na trilha
        foreach (['ATIVIDADE CANCELADA', 'ATIVIDADE: LIBERAÇÃO REVOGADA', 'DIÁRIO DEVOLVIDO PARA ELABORAÇÃO', 'IMPEDIMENTO CANCELADO', 'ALTERAÇÃO REPROVADA', 'ALTERAÇÃO CANCELADA', 'REPROGRAMAÇÃO REJEITADA', 'REPROGRAMAÇÃO CANCELADA', 'RESTRIÇÃO ELIMINADA', 'RESTRIÇÃO CANCELADA', 'FOTO REMOVIDA', 'AVANÇO REFEITO'] as $acao) {
            $n++; $sem = (int) $db->table('exe_historicos')->where('emp_id', $empId)->where('acao', $acao)->where(function ($w) { $w->whereNull('justificativa')->orWhere('justificativa', ''); })->count();
            if ($sem) { $add('Trilha', $acao, $sem . ' registro(s) sem justificativa.'); }
        }
        $this->registrar($empId, 'AUDITORIA: CONFERÊNCIA DE INTEGRIDADE', null, ['verificacoes' => $n, 'arquivos' => $arq, 'problemas' => count($p)], count($p) ? count($p) . ' problema(s) encontrado(s)' : 'Sem problemas', null, null, 'AUDITORIA', null, 'MANUAL');
        return ['problemas' => $p, 'verificacoes' => $n, 'arquivos' => $arq, 'executada_em' => date('Y-m-d H:i:s')];
    }
}

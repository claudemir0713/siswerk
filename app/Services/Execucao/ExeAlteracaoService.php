<?php

namespace App\Services\Execucao;

use App\Services\Terreno\TerrenoException;

/**
 * Alterações de projeto na execução. Fluxo: solicitada → em análise (prazo, custo, cobrança, disciplina) → em aprovação → aprovada
 * (alçada em R$ sobre o impacto de custo; quem solicitou não aprova) → liberada (SÓ com uma NOVA versão aprovada do projeto,
 * posterior à última aprovada quando a alteração foi aprovada). Enquanto não liberada, a atividade vinculada não recebe plano
 * semanal nem apontamentos (quando "bloqueia execução"). Alteração cobrada do cliente exige unidade e valor.
 */
class ExeAlteracaoService extends ExeBase
{
    public function listar(int $empId): array
    {
        return $this->db()->table('exe_alteracoes')->where('emp_id', $empId)->orderByRaw("FIELD(situacao,'SOLICITADA','EM_ANALISE','EM_APROVACAO','APROVADA','LIBERADA','REPROVADA','CANCELADA')")->orderByDesc('id')->get()->all();
    }

    /** Mensagens de bloqueio da atividade por alterações ainda não liberadas. */
    public function bloqueios(int $atividadeId): array
    {
        $r = [];
        foreach ($this->db()->table('exe_alteracoes')->where('atividade_id', $atividadeId)->where('bloqueia_execucao', 1)->whereIn('situacao', config('execucao.alteracao_abertas'))->get(['codigo', 'situacao']) as $a) {
            $r[] = 'Alteração de projeto ' . $a->codigo . ' (' . mb_strtolower(config('execucao.situacoes_alteracao')[$a->situacao]) . ') ainda não liberou a execução da atividade.';
        }
        return $r;
    }

    private function alt(int $empId, int $id)
    {
        $a = $this->db()->table('exe_alteracoes')->where('id', $id)->where('emp_id', $empId)->lockForUpdate()->first();
        if (!$a) { throw new TerrenoException('Alteração não encontrada.', 404); }
        return $a;
    }

    private function ultimaAprovada(int $projetoId): ?int
    {
        $v = $this->db()->table('emp_projeto_versoes')->where('projeto_id', $projetoId)->where('status', config('execucao.status_versao_liberada'))->orderByDesc('id')->value('id');
        return $v ? (int) $v : null;
    }

    public function criar(int $empId, array $in): int
    {
        $this->exigir('solicitar_alteracao');
        return $this->tx(function () use ($empId, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $erros = [];
            $tit = $this->txt($in['titulo'] ?? '', 150); if (mb_strlen((string) $tit) < 5) { $erros[] = 'Informe o título (mín. 5 caracteres).'; }
            $desc = $this->txt($in['descricao'] ?? '', 3000); if (mb_strlen((string) $desc) < 10) { $erros[] = 'Descreva a alteração (mín. 10 caracteres).'; }
            $og = (string) ($in['origem'] ?? ''); if (!isset(config('execucao.origens_alteracao')[$og])) { $erros[] = 'Informe a origem.'; }
            $aid = ($in['atividade_id'] ?? '') !== '' ? (int) $in['atividade_id'] : null; $pid = ($in['projeto_id'] ?? '') !== '' ? (int) $in['projeto_id'] : null; $uid = ($in['unidade_id'] ?? '') !== '' ? (int) $in['unidade_id'] : null;
            if ($aid && !$db->table('exe_atividades')->where('id', $aid)->where('emp_id', $empId)->exists()) { $erros[] = 'Atividade inválida.'; }
            if ($pid && !$db->table('emp_projetos')->where('id', $pid)->where('emp_id', $empId)->exists()) { $erros[] = 'Projeto inválido.'; }
            if ($uid && !$db->table('emp_unidades')->where('id', $uid)->where('emp_id', $empId)->exists()) { $erros[] = 'Unidade inválida.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $n = (int) $db->table('exe_alteracoes')->where('emp_id', $empId)->count() + 1; $cod = 'ALT-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
            while ($db->table('exe_alteracoes')->where('emp_id', $empId)->where('codigo', $cod)->exists()) { $n++; $cod = 'ALT-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT); }
            $id = (int) $db->table('exe_alteracoes')->insertGetId(['emp_id' => $empId, 'codigo' => $cod, 'titulo' => $tit, 'descricao' => $desc, 'origem' => $og, 'atividade_id' => $aid, 'projeto_id' => $pid, 'unidade_id' => $uid, 'bloqueia_execucao' => array_key_exists('bloqueia_execucao', $in) ? (int) !!$in['bloqueia_execucao'] : 1, 'situacao' => 'SOLICITADA', 'solicitada_por_id' => auth()->id(), 'solicitada_por' => $this->usuario(), 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'ALTERAÇÃO DE PROJETO SOLICITADA', null, ['codigo' => $cod, 'titulo' => $tit, 'origem' => $og], $desc, null, null, 'ALTERACAO', $id);
            return $id;
        });
    }

    /** acao: analisar | enviar_aprovacao | aprovar | reprovar | liberar | cancelar. */
    public function acao(int $empId, int $id, string $acao, array $in): array
    {
        $perm = ['analisar' => 'analisar_alteracao', 'enviar_aprovacao' => 'analisar_alteracao', 'aprovar' => 'aprovar_alteracao', 'reprovar' => 'aprovar_alteracao', 'liberar' => 'liberar_alteracao', 'cancelar' => 'solicitar_alteracao'][$acao] ?? null;
        if (!$perm) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($perm);
        return $this->tx(function () use ($empId, $id, $acao, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $a = $this->alt($empId, $id); $rot = config('execucao.situacoes_alteracao');
            if ((int) ($in['versao'] ?? 0) !== (int) $a->versao) { throw new TerrenoException('A alteração foi alterada por outra pessoa. Recarregue e tente de novo.'); }
            $v = (int) $a->versao + 1; $just = $this->txt($in['justificativa'] ?? ($in['parecer'] ?? ''), 1000);
            $upd = function (array $d, string $acaoTxt, $novo, ?string $obs = null) use ($db, $id, $v, $empId, $a) { $db->table('exe_alteracoes')->where('id', $id)->update($d + ['versao' => $v, 'updated_at' => now()]); $this->registrar($empId, $acaoTxt, ['situacao' => $a->situacao], $novo, $obs, null, null, 'ALTERACAO', $id); };
            if ($acao === 'analisar') {
                if (!in_array($a->situacao, ['SOLICITADA', 'EM_ANALISE'], true)) { throw new TerrenoException('Alteração ' . mb_strtolower($rot[$a->situacao]) . ' não aceita análise.'); }
                $erros = [];
                $dias = ($in['impacto_prazo_dias'] ?? '') !== '' ? round($this->num($in['impacto_prazo_dias']), 1) : null; if ($dias === null || $dias < -9999 || $dias > 9999) { $erros[] = 'Informe o impacto no prazo (dias, 0 se não houver).'; }
                $custo = ($in['impacto_custo'] ?? '') !== '' ? round($this->num($in['impacto_custo']), 2) : null; if ($custo === null || $custo < -1e12 || $custo > 1e12) { $erros[] = 'Informe o impacto no custo (R$, 0 se não houver).'; }
                $cob = (string) ($in['cobranca'] ?? ''); if (!isset(config('execucao.cobrancas')[$cob])) { $erros[] = 'Informe quem arca com o custo (cobrança).'; }
                $pid = ($in['projeto_id'] ?? '') !== '' ? (int) $in['projeto_id'] : (int) $a->projeto_id; if (!$pid || !$db->table('emp_projetos')->where('id', $pid)->where('emp_id', $empId)->exists()) { $erros[] = 'Informe o projeto (disciplina) que receberá a nova versão.'; }
                $uid = ($in['unidade_id'] ?? '') !== '' ? (int) $in['unidade_id'] : ($a->unidade_id ? (int) $a->unidade_id : null);
                if ($uid && !$db->table('emp_unidades')->where('id', $uid)->where('emp_id', $empId)->exists()) { $erros[] = 'Unidade inválida.'; }
                $cv = ($in['cobranca_valor'] ?? '') !== '' ? round($this->num($in['cobranca_valor']), 2) : ($cob === 'CLIENTE' ? $custo : null);
                if ($cob === 'CLIENTE') { if (!$uid) { $erros[] = 'Cobrança ao cliente exige a unidade.'; } if ($cv === null || $cv <= 0) { $erros[] = 'Cobrança ao cliente exige valor maior que zero.'; } } else { $cv = null; }
                if (mb_strlen((string) $just) < 10) { $erros[] = 'Registre o parecer da análise (mín. 10 caracteres).'; }
                if ($erros) { throw new TerrenoException($erros); }
                $upd(['situacao' => 'EM_ANALISE', 'impacto_prazo_dias' => $dias, 'impacto_custo' => $custo, 'cobranca' => $cob, 'cobranca_valor' => $cv, 'projeto_id' => $pid, 'unidade_id' => $uid, 'parecer_analise' => $just, 'analisada_por_id' => auth()->id(), 'analisada_por' => $this->usuario()], 'ALTERAÇÃO ANALISADA', ['prazo_dias' => $dias, 'custo' => $custo, 'cobranca' => $cob], $just);
                return ['message' => 'Análise registrada.'];
            }
            if ($acao === 'enviar_aprovacao') {
                if ($a->situacao !== 'EM_ANALISE') { throw new TerrenoException('Só alteração analisada vai para aprovação.'); }
                if ($a->impacto_prazo_dias === null || $a->impacto_custo === null || !$a->cobranca || !$a->projeto_id) { throw new TerrenoException('Complete a análise de prazo, custo, cobrança e projeto.'); }
                $upd(['situacao' => 'EM_APROVACAO'], 'ALTERAÇÃO ENVIADA PARA APROVAÇÃO', ['situacao' => 'EM_APROVACAO']);
                return ['message' => 'Enviada para aprovação.'];
            }
            if ($acao === 'aprovar' || $acao === 'reprovar') {
                if ($a->situacao !== 'EM_APROVACAO') { throw new TerrenoException('Só alteração em aprovação pode ser ' . ($acao === 'aprovar' ? 'aprovada' : 'reprovada') . '.'); }
                if (!ExePermissao::admin() && (int) auth()->id() === (int) $a->solicitada_por_id) { throw new TerrenoException('Quem solicitou a alteração não pode decidi-la (segregação de funções).'); }
                if ($acao === 'reprovar') {
                    if (mb_strlen((string) $just) < 10) { throw new TerrenoException('Informe o motivo da reprovação (mín. 10 caracteres).'); }
                    $upd(['situacao' => 'REPROVADA', 'parecer_decisao' => $just, 'decidida_por_id' => auth()->id(), 'decidida_por' => $this->usuario(), 'decidida_em' => now()], 'ALTERAÇÃO REPROVADA', ['situacao' => 'REPROVADA'], $just);
                    return ['message' => 'Alteração reprovada.'];
                }
                $lim = ExePermissao::limite('aprovar_alteracao');
                if ($lim !== null && abs((float) $a->impacto_custo) > $lim + 0.005) { throw new TerrenoException('O impacto de custo (R$ ' . number_format(abs((float) $a->impacto_custo), 2, ',', '.') . ') está acima da sua alçada (R$ ' . number_format($lim, 2, ',', '.') . ').'); }
                $upd(['situacao' => 'APROVADA', 'projeto_versao_base_id' => $this->ultimaAprovada((int) $a->projeto_id), 'parecer_decisao' => $just, 'decidida_por_id' => auth()->id(), 'decidida_por' => $this->usuario(), 'decidida_em' => now()], 'ALTERAÇÃO APROVADA', ['situacao' => 'APROVADA', 'custo' => (float) $a->impacto_custo], $just);
                return ['message' => 'Alteração aprovada: falta a nova versão de projeto para liberar a execução.'];
            }
            if ($acao === 'liberar') {
                if ($a->situacao !== 'APROVADA') { throw new TerrenoException('Só alteração aprovada pode ser liberada.'); }
                $nova = $this->ultimaAprovada((int) $a->projeto_id);
                if (!$nova || ($a->projeto_versao_base_id && $nova <= (int) $a->projeto_versao_base_id)) { throw new TerrenoException('A execução só é liberada com uma NOVA versão aprovada do projeto (posterior à vigente na aprovação da alteração).'); }
                $upd(['situacao' => 'LIBERADA', 'projeto_versao_nova_id' => $nova, 'liberada_por_id' => auth()->id(), 'liberada_por' => $this->usuario(), 'liberada_em' => now()], 'ALTERAÇÃO LIBERADA PARA EXECUÇÃO', ['situacao' => 'LIBERADA', 'projeto_versao_nova_id' => $nova], $just);
                return ['message' => 'Alteração liberada para execução.'];
            }
            if (!in_array($a->situacao, config('execucao.alteracao_abertas'), true)) { throw new TerrenoException('Alteração ' . mb_strtolower($rot[$a->situacao]) . ' não pode ser cancelada.'); }
            if (mb_strlen((string) $just) < 10) { throw new TerrenoException('Informe a justificativa do cancelamento (mín. 10 caracteres).'); }
            $upd(['situacao' => 'CANCELADA'], 'ALTERAÇÃO CANCELADA', ['situacao' => 'CANCELADA'], $just);
            return ['message' => 'Alteração cancelada.'];
        });
    }
}

<?php

namespace App\Services\Execucao;

use App\Services\Terreno\TerrenoException;

/**
 * Restrições das atividades (projeto, material, equipe, equipamento, frente de serviço e segurança). Restrição ABERTA e
 * bloqueadora impede a atividade de entrar no plano semanal (e de ser comprometida). Eliminar exige a tratativa registrada.
 */
class ExeRestricaoService extends ExeBase
{
    public function listar(int $empId): array
    {
        return $this->db()->table('exe_restricoes')->where('emp_id', $empId)->orderByRaw("FIELD(situacao,'ABERTA','ELIMINADA','CANCELADA')")->orderByDesc('id')->get()->all();
    }

    /** Restrições bloqueadoras abertas da atividade. */
    public function bloqueios(int $atividadeId): array
    {
        return $this->db()->table('exe_restricoes')->where('atividade_id', $atividadeId)->where('situacao', 'ABERTA')->where('bloqueadora', 1)->get()->all();
    }

    public function criar(int $empId, array $in): int
    {
        $this->exigir('gerir_restricoes');
        return $this->tx(function () use ($empId, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $erros = [];
            $a = $db->table('exe_atividades')->where('id', (int) ($in['atividade_id'] ?? 0))->where('emp_id', $empId)->first();
            if (!$a) { throw new TerrenoException('Atividade não encontrada.', 404); }
            $lb = $db->table('exe_linhas_base')->where('id', $a->linha_base_id)->first();
            if (!$lb || $lb->situacao !== 'VIGENTE') { $erros[] = 'A atividade pertence a uma linha de base superada.'; }
            if (in_array($a->situacao, ['CANCELADA', 'CONCLUIDA'], true)) { $erros[] = 'Atividade ' . mb_strtolower(config('execucao.situacoes_atividade')[$a->situacao]) . ' não recebe novas restrições.'; }
            $tipo = (string) ($in['tipo'] ?? '');
            if (!isset(config('execucao.tipos_restricao')[$tipo])) { $erros[] = 'Informe o tipo da restrição.'; }
            $desc = $this->txt($in['descricao'] ?? '', 300);
            if (mb_strlen((string) $desc) < 5) { $erros[] = 'Descreva a restrição (mín. 5 caracteres).'; }
            $prazo = ($in['prazo'] ?? '') !== '' ? (string) $in['prazo'] : null;
            if ($prazo !== null && !$this->dataValida($prazo)) { $erros[] = 'Prazo inválido.'; }
            $rid = ($in['responsavel_id'] ?? '') !== '' ? (int) $in['responsavel_id'] : null; $rnome = null;
            if ($rid) { $rnome = $this->nomeUsuarioDaBase($rid); if (!$rnome) { $erros[] = 'Responsável inválido para esta empresa.'; } }
            if ($erros) { throw new TerrenoException($erros); }
            $bloq = array_key_exists('bloqueadora', $in) ? (int) !!$in['bloqueadora'] : 1;
            $id = (int) $db->table('exe_restricoes')->insertGetId(['emp_id' => $empId, 'atividade_id' => $a->id, 'tipo' => $tipo, 'descricao' => $desc, 'bloqueadora' => $bloq, 'situacao' => 'ABERTA', 'prazo' => $prazo,
                'responsavel_id' => $rid, 'responsavel' => $rnome, 'criada_por_id' => auth()->id(), 'criada_por' => $this->usuario(), 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'RESTRIÇÃO REGISTRADA', null, ['atividade' => $a->codigo, 'tipo' => $tipo, 'bloqueadora' => $bloq, 'descricao' => $desc], null, null, null, 'RESTRICAO', $id);
            return $id;
        });
    }

    /** acao: eliminar | cancelar. Exige tratativa/justificativa. */
    public function acao(int $empId, int $rid, string $acao, array $in): array
    {
        if (!in_array($acao, ['eliminar', 'cancelar'], true)) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir('gerir_restricoes');
        return $this->tx(function () use ($empId, $rid, $acao, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db();
            $r = $db->table('exe_restricoes')->where('id', $rid)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$r) { throw new TerrenoException('Restrição não encontrada.', 404); }
            if ($r->situacao !== 'ABERTA') { throw new TerrenoException('Só restrição aberta pode ser ' . ($acao === 'eliminar' ? 'eliminada' : 'cancelada') . '.'); }
            if ((int) ($in['versao'] ?? 0) !== (int) $r->versao) { throw new TerrenoException('A restrição foi alterada por outra pessoa. Recarregue e tente de novo.'); }
            $t = $this->txt($in[$acao === 'eliminar' ? 'tratativa' : 'justificativa'] ?? ($in['tratativa'] ?? ($in['justificativa'] ?? '')), 500);
            if (mb_strlen((string) $t) < 10) { throw new TerrenoException('Informe ' . ($acao === 'eliminar' ? 'como a restrição foi eliminada' : 'a justificativa do cancelamento') . ' (mín. 10 caracteres).'); }
            $sit = $acao === 'eliminar' ? 'ELIMINADA' : 'CANCELADA';
            $db->table('exe_restricoes')->where('id', $rid)->update(['situacao' => $sit, 'tratativa' => $t, 'encerrada_por_id' => auth()->id(), 'encerrada_por' => $this->usuario(), 'encerrada_em' => now(), 'versao' => (int) $r->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, $acao === 'eliminar' ? 'RESTRIÇÃO ELIMINADA' : 'RESTRIÇÃO CANCELADA', ['situacao' => 'ABERTA'], ['situacao' => $sit], $t, null, null, 'RESTRICAO', $rid);
            return ['message' => $acao === 'eliminar' ? 'Restrição eliminada.' : 'Restrição cancelada.'];
        });
    }
}

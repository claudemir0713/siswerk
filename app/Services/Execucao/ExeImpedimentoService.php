<?php

namespace App\Services\Execucao;

use App\Services\Terreno\TerrenoException;

/**
 * Impedimentos da obra: causa, impacto (dias, horas, caminho crítico), responsável, prazo e ação corretiva. Fluxo: registrado →
 * em tratamento (responsável, prazo e ação) → validação (solução) → encerrado. Quem trata não valida (administradores isentos).
 */
class ExeImpedimentoService extends ExeBase
{
    public function listar(int $empId): array
    {
        $hoje = date('Y-m-d');
        return array_map(function ($i) use ($hoje) {
            $i->vencido = $i->prazo && $i->prazo < $hoje && in_array($i->situacao, ['REGISTRADO', 'EM_TRATAMENTO', 'VALIDACAO'], true);
            $i->dias_aberto = in_array($i->situacao, ['ENCERRADO', 'CANCELADO'], true) ? null : (int) (new \DateTime(substr($i->created_at, 0, 10)))->diff(new \DateTime($hoje))->days;
            return $i;
        }, $this->db()->table('exe_impedimentos')->where('emp_id', $empId)->orderByRaw("FIELD(situacao,'REGISTRADO','EM_TRATAMENTO','VALIDACAO','ENCERRADO','CANCELADO')")->orderByRaw("FIELD(prioridade,'CRITICA','ALTA','MEDIA','BAIXA')")->orderByDesc('id')->get()->all());
    }

    private function imp(int $empId, int $id)
    {
        $i = $this->db()->table('exe_impedimentos')->where('id', $id)->where('emp_id', $empId)->lockForUpdate()->first();
        if (!$i) { throw new TerrenoException('Impedimento não encontrado.', 404); }
        return $i;
    }

    public function criar(int $empId, array $in): int
    {
        $this->exigir('gerir_impedimentos');
        return $this->tx(function () use ($empId, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $erros = [];
            $tipo = (string) ($in['tipo'] ?? ''); if (!isset(config('execucao.tipos_ocorrencia')[$tipo])) { $erros[] = 'Informe o tipo do impedimento.'; }
            $pri = (string) ($in['prioridade'] ?? 'MEDIA'); if (!isset(config('execucao.prioridades')[$pri])) { $erros[] = 'Prioridade inválida.'; }
            $desc = $this->txt($in['descricao'] ?? '', 600); if (mb_strlen((string) $desc) < 10) { $erros[] = 'Descreva o impedimento (mín. 10 caracteres).'; }
            $causa = $this->txt($in['causa'] ?? '', 300); if (mb_strlen((string) $causa) < 3) { $erros[] = 'Informe a causa.'; }
            $dias = ($in['impacto_dias'] ?? '') !== '' ? round($this->num($in['impacto_dias']), 1) : 0.0; $horas = ($in['impacto_horas'] ?? '') !== '' ? round($this->num($in['impacto_horas']), 2) : 0.0;
            if ($dias < 0 || $dias > 9999 || $horas < 0 || $horas > 999999) { $erros[] = 'Impacto inválido.'; }
            $aid = ($in['atividade_id'] ?? '') !== '' ? (int) $in['atividade_id'] : null;
            if ($aid && !$db->table('exe_atividades')->where('id', $aid)->where('emp_id', $empId)->exists()) { $erros[] = 'Atividade inválida.'; }
            $did = ($in['diario_id'] ?? '') !== '' ? (int) $in['diario_id'] : null;
            if ($did && !$db->table('exe_diarios')->where('id', $did)->where('emp_id', $empId)->exists()) { $erros[] = 'Diário inválido.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $n = (int) $db->table('exe_impedimentos')->where('emp_id', $empId)->count() + 1; $cod = 'IMP-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
            while ($db->table('exe_impedimentos')->where('emp_id', $empId)->where('codigo', $cod)->exists()) { $n++; $cod = 'IMP-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT); }
            $id = (int) $db->table('exe_impedimentos')->insertGetId(['emp_id' => $empId, 'codigo' => $cod, 'atividade_id' => $aid, 'diario_id' => $did, 'tipo' => $tipo, 'prioridade' => $pri, 'descricao' => $desc, 'causa' => $causa, 'impacto_dias' => $dias, 'impacto_horas' => $horas, 'caminho_critico' => !empty($in['caminho_critico']) ? 1 : 0, 'situacao' => 'REGISTRADO', 'criado_por_id' => auth()->id(), 'criado_por' => $this->usuario(), 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'IMPEDIMENTO REGISTRADO', null, ['codigo' => $cod, 'tipo' => $tipo, 'prioridade' => $pri, 'impacto_dias' => $dias], $desc, null, null, 'IMPEDIMENTO', $id);
            return $id;
        });
    }

    /** acao: tratar | enviar_validacao | validar | rejeitar | cancelar. */
    public function acao(int $empId, int $id, string $acao, array $in): array
    {
        $perm = ['tratar' => 'gerir_impedimentos', 'enviar_validacao' => 'gerir_impedimentos', 'cancelar' => 'gerir_impedimentos', 'validar' => 'validar_impedimento', 'rejeitar' => 'validar_impedimento'][$acao] ?? null;
        if (!$perm) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($perm);
        return $this->tx(function () use ($empId, $id, $acao, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $i = $this->imp($empId, $id); $rot = config('execucao.situacoes_impedimento');
            if ((int) ($in['versao'] ?? 0) !== (int) $i->versao) { throw new TerrenoException('O impedimento foi alterado por outra pessoa. Recarregue e tente de novo.'); }
            $v = (int) $i->versao + 1; $just = $this->txt($in['justificativa'] ?? '', 500);
            $muda = function (array $d, string $acaoTxt, $novo, ?string $obs = null) use ($db, $id, $v, $empId, $i) { $db->table('exe_impedimentos')->where('id', $id)->update($d + ['versao' => $v, 'updated_at' => now()]); $this->registrar($empId, $acaoTxt, ['situacao' => $i->situacao], $novo, $obs, null, null, 'IMPEDIMENTO', $id); };
            if ($acao === 'tratar') {
                if (!in_array($i->situacao, ['REGISTRADO', 'EM_TRATAMENTO'], true)) { throw new TerrenoException('Impedimento ' . mb_strtolower($rot[$i->situacao]) . ' não aceita tratativa.'); }
                $erros = []; $rid = ($in['responsavel_id'] ?? '') !== '' ? (int) $in['responsavel_id'] : null; $rn = null;
                if (!$rid) { $erros[] = 'Informe o responsável.'; } else { $rn = $this->nomeUsuarioDaBase($rid); if (!$rn) { $erros[] = 'Responsável inválido para esta empresa.'; } }
                $prazo = (string) ($in['prazo'] ?? ''); if (!$this->dataValida($prazo)) { $erros[] = 'Informe o prazo.'; }
                $ac = $this->txt($in['acao_corretiva'] ?? ($in['acao'] ?? ''), 1000); if (mb_strlen((string) $ac) < 10) { $erros[] = 'Descreva a ação corretiva (mín. 10 caracteres).'; }
                if ($erros) { throw new TerrenoException($erros); }
                $muda(['situacao' => 'EM_TRATAMENTO', 'responsavel_id' => $rid, 'responsavel' => $rn, 'prazo' => $prazo, 'acao' => $ac], 'IMPEDIMENTO EM TRATAMENTO', ['situacao' => 'EM_TRATAMENTO', 'responsavel' => $rn, 'prazo' => $prazo], $ac);
                return ['message' => 'Impedimento em tratamento.'];
            }
            if ($acao === 'enviar_validacao') {
                if ($i->situacao !== 'EM_TRATAMENTO') { throw new TerrenoException('Só impedimento em tratamento vai para validação.'); }
                $sol = $this->txt($in['solucao'] ?? '', 1000); if (mb_strlen((string) $sol) < 10) { throw new TerrenoException('Descreva a solução aplicada (mín. 10 caracteres).'); }
                $muda(['situacao' => 'VALIDACAO', 'solucao' => $sol], 'IMPEDIMENTO ENVIADO PARA VALIDAÇÃO', ['situacao' => 'VALIDACAO'], $sol);
                return ['message' => 'Enviado para validação.'];
            }
            if ($acao === 'validar' || $acao === 'rejeitar') {
                if ($i->situacao !== 'VALIDACAO') { throw new TerrenoException('Só impedimento em validação pode ser ' . ($acao === 'validar' ? 'encerrado' : 'rejeitado') . '.'); }
                if (!ExePermissao::admin() && (int) auth()->id() === (int) $i->responsavel_id) { throw new TerrenoException('Quem trata o impedimento não pode validá-lo (segregação de funções).'); }
                if ($acao === 'rejeitar') {
                    if (mb_strlen((string) $just) < 10) { throw new TerrenoException('Informe o motivo da rejeição (mín. 10 caracteres).'); }
                    $muda(['situacao' => 'EM_TRATAMENTO'], 'IMPEDIMENTO: SOLUÇÃO REJEITADA', ['situacao' => 'EM_TRATAMENTO'], $just);
                    return ['message' => 'Solução rejeitada: volta para tratamento.'];
                }
                $muda(['situacao' => 'ENCERRADO', 'encerrado_por_id' => auth()->id(), 'encerrado_por' => $this->usuario(), 'encerrado_em' => now()], 'IMPEDIMENTO ENCERRADO', ['situacao' => 'ENCERRADO'], $just);
                return ['message' => 'Impedimento encerrado.'];
            }
            if (in_array($i->situacao, ['ENCERRADO', 'CANCELADO'], true)) { throw new TerrenoException('Impedimento ' . mb_strtolower($rot[$i->situacao]) . ' não pode ser cancelado.'); }
            if (mb_strlen((string) $just) < 10) { throw new TerrenoException('Informe a justificativa do cancelamento (mín. 10 caracteres).'); }
            $muda(['situacao' => 'CANCELADO'], 'IMPEDIMENTO CANCELADO', ['situacao' => 'CANCELADO'], $just);
            return ['message' => 'Impedimento cancelado.'];
        });
    }
}

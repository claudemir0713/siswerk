<?php

namespace App\Services\Projetos;

use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;

/** Compatibilizacao em kanban: movimentacao com as regras de cada etapa e evidencias. */
class PrjCompatService extends PrjBase
{
    /**
     * Move o conflito de etapa. Em correcao exige responsavel; Validacao exige a solucao; Encerrado exige a versao corretiva
     * ou o motivo do encerramento sem solucao. Pode receber ajustes no mesmo envio (solucao, responsavel, versao, motivo).
     */
    public function mover(int $id, int $cid, string $etapa, array $in): void
    {
        $this->exigir('compatibilizar');
        if (!in_array($etapa, config('projetos.etapas_compat'), true)) {
            throw new TerrenoException('Etapa inválida.');
        }
        $this->tx(function () use ($id, $cid, $etapa, $in) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            $c = $db->table('emp_compatibilizacoes')->where('id', $cid)->where('emp_id', $id)->lockForUpdate()->first();
            if (!$c) {
                throw new TerrenoException('Conflito não encontrado.', 404);
            }
            if ($c->etapa === $etapa) {
                return;
            }
            $d = ['etapa' => $etapa, 'situacao' => $etapa === 'Encerrado' ? 'Resolvida' : 'Aberta'];
            foreach (['solucao' => 2000, 'responsavel' => 120, 'motivo_encerramento' => 255] as $k => $max) {
                $d[$k] = array_key_exists($k, $in) ? $this->txt($in[$k], $max) : $c->$k;
            }
            $d['versao_corretiva_id'] = $c->versao_corretiva_id;
            if (!empty($in['versao_corretiva_id'])) {
                if (!$db->table('emp_projeto_versoes')->where('id', (int) $in['versao_corretiva_id'])->where('emp_id', $id)->exists()) {
                    throw new TerrenoException('Versão corretiva inválida.');
                }
                $d['versao_corretiva_id'] = (int) $in['versao_corretiva_id'];
            }
            if ($etapa === 'Em correção' && empty($d['responsavel'])) {
                throw new TerrenoException('Defina o responsável pela correção antes de mover para "Em correção".');
            }
            if (in_array($etapa, ['Validação', 'Encerrado'], true) && mb_strlen((string) $d['solucao']) < 10 && $etapa === 'Validação') {
                throw new TerrenoException('Registre a solução (mínimo de 10 caracteres) antes de mover para "Validação".');
            }
            if ($etapa === 'Encerrado' && !$d['versao_corretiva_id'] && mb_strlen((string) $d['motivo_encerramento']) < 10) {
                throw new TerrenoException('Para encerrar informe a versão corretiva ou o motivo do encerramento sem solução (mínimo de 10 caracteres).');
            }
            $db->table('emp_compatibilizacoes')->where('id', $cid)->update($d + ['updated_at' => now()]);
            $this->registrar($id, 'CONFLITO ' . ($c->numero ?: '#' . $cid) . ' MOVIDO', ['etapa' => $c->etapa], ['etapa' => $etapa], $etapa === 'Encerrado' ? ($d['motivo_encerramento'] ?: 'Corrigido na versão ' . $d['versao_corretiva_id']) : null);
        });
    }

    public function anexarEvidencia(int $id, int $cid, ?string $descricao, UploadedFile $arq): void
    {
        $this->exigir('compatibilizar');
        $this->validarArq($arq);
        $this->tx(function ($desfazer) use ($id, $cid, $descricao, $arq) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            $c = $db->table('emp_compatibilizacoes')->where('id', $cid)->where('emp_id', $id)->first();
            if (!$c) {
                throw new TerrenoException('Conflito não encontrado.', 404);
            }
            $g = $this->guardar($arq, $id, 'evidencias', $desfazer);
            $db->table('prj_evidencias')->insert(['emp_id' => $id, 'compat_id' => $cid, 'descricao' => $this->txt($descricao, 255), 'caminho' => $g['caminho'], 'nome_arquivo' => $g['nome'], 'usuario' => $this->usuario()]);
            $this->registrar($id, 'EVIDÊNCIA ANEXADA', null, ['conflito' => $c->numero, 'arquivo' => $g['nome']]);
        });
    }
}

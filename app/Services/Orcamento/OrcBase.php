<?php

namespace App\Services\Orcamento;

use App\Services\Empreendimento\EmpBase;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Auth;

/**
 * Base dos servicos do Orcamento Executivo e Planejamento. Reaproveita de EmpBase/TerrenoBase a conexao da empresa, o usuario,
 * a conversao numerica, a transacao com compensacao e a leitura do empreendimento; troca permissao e historico (orc_historicos)
 * e acrescenta acesso por empreendimento, bloqueio de edicao de versoes submetidas e leitura do pacote executivo (somente leitura).
 */
abstract class OrcBase extends EmpBase
{
    protected function exigir(string $acao): void
    {
        OrcPermissao::exigir($acao);
    }

    /** Auditoria: usuario, data (created_at), IP, dados anteriores/novos e justificativa. */
    public function registrar(int $empId, string $acao, $anterior = null, $novo = null, ?string $justificativa = null, ?string $etapaAnt = null, ?string $etapaNova = null, ?int $orcId = null): int
    {
        return (int) $this->db()->table('orc_historicos')->insertGetId([
            'emp_id'           => $empId,
            'orc_id'           => $orcId,
            'acao'             => mb_substr($acao, 0, 80),
            'dados_anteriores' => $anterior === null ? null : json_encode($anterior, JSON_UNESCAPED_UNICODE),
            'dados_novos'      => $novo === null ? null : json_encode($novo, JSON_UNESCAPED_UNICODE),
            'justificativa'    => $justificativa,
            'usuario_id'       => Auth::id(),
            'usuario'          => $this->usuario(),
            'ip'               => request()->ip(),
        ]);
    }

    protected function empAcesso(int $id, bool $lock = false)
    {
        $e = $this->emp($id, $lock);
        if (!OrcPermissao::podeEmp($id)) {
            throw new TerrenoException('Você não tem acesso a este empreendimento.', 403);
        }
        return $e;
    }

    /** Orcamento (versao) do empreendimento; opcionalmente travado para escrita. */
    protected function orc(int $empId, int $orcId, bool $lock = false)
    {
        $q = $this->db()->table('orc_orcamentos')->where('id', $orcId)->where('emp_id', $empId);
        $o = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$o) {
            throw new TerrenoException('Orçamento não encontrado.', 404);
        }
        return $o;
    }

    /** Versao submetida, aprovada, reprovada ou superada e imutavel: so se altera criando nova revisao. */
    protected function editavel($o): void
    {
        if ($o->situacao !== 'RASCUNHO') {
            throw new TerrenoException('A versão V' . $o->versao . ' está ' . mb_strtolower(config('orcamento.situacoes')[$o->situacao] ?? $o->situacao) . ' e não pode ser alterada. Crie uma nova revisão.');
        }
    }

    protected function tocar(int $orcId): void
    {
        $this->db()->table('orc_orcamentos')->where('id', $orcId)->update(['dados_em' => now(), 'updated_at' => now()]);
    }

    /** Pacote executivo vinculado (somente leitura). */
    protected function pacote(int $pacoteId)
    {
        return $this->db()->table('prj_pacotes')->where('id', $pacoteId)->first();
    }

    /** Impressao digital do pacote: ids e hashes dos itens congelados. */
    protected function hashPacote(int $pacoteId): string
    {
        $linhas = $this->db()->table('prj_pacote_itens')->where('pacote_id', $pacoteId)->orderBy('id')->get(['id', 'tipo', 'versao_id', 'hash_sha256'])->map(function ($i) {
            return $i->id . '|' . $i->tipo . '|' . $i->versao_id . '|' . $i->hash_sha256;
        })->implode("\n");
        return hash('sha256', $pacoteId . "\n" . $linhas);
    }

    protected function dec($v, int $c = 4): float
    {
        return round((float) $v, $c);
    }
}

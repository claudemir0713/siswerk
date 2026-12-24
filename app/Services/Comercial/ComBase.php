<?php

namespace App\Services\Comercial;

use App\Services\Empreendimento\EmpBase;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Auth;

/**
 * Base dos servicos do Comercial e Vendas. Reaproveita de EmpBase/TerrenoBase a conexao da empresa, o usuario, a conversao
 * numerica, a transacao com compensacao e a leitura do empreendimento; troca permissao e historico (com_historicos) e
 * acrescenta acesso por empreendimento e a verificacao de liberacao comercial.
 */
abstract class ComBase extends EmpBase
{
    protected function exigir(string $acao): void
    {
        ComPermissao::exigir($acao);
    }

    public function registrar(int $empId, string $acao, $anterior = null, $novo = null, ?string $justificativa = null, ?string $etapaAnt = null, ?string $etapaNova = null, ?string $entidade = null, ?int $entidadeId = null, ?string $origem = null): int
    {
        return (int) $this->db()->table('com_historicos')->insertGetId([
            'emp_id'           => $empId,
            'entidade'         => $entidade,
            'entidade_id'      => $entidadeId,
            'acao'             => mb_substr($acao, 0, 80),
            'origem'           => $origem,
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
        if (!ComPermissao::podeEmp($id)) {
            throw new TerrenoException('Você não tem acesso a este empreendimento.', 403);
        }
        return $e;
    }

    /** Empreendimento liberado comercialmente pela Estruturacao (destino COMERCIAL). */
    public function liberadoComercial(int $empId): bool
    {
        return $this->db()->table('emp_liberacoes')->where('emp_id', $empId)->where('destino', 'COMERCIAL')->where('situacao', 'LIBERADA')->exists();
    }

    protected function exigirOperavel($e): void
    {
        if ($e->status === 'CANCELADO') {
            throw new TerrenoException('O empreendimento está cancelado e não aceita operações comerciais.');
        }
    }
}

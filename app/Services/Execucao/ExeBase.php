<?php

namespace App\Services\Execucao;

use App\Services\Empreendimento\EmpBase;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Auth;

/**
 * Base dos servicos de Execução e Diário de Obra. Reaproveita de EmpBase/TerrenoBase a conexao da empresa, o usuario, a conversao
 * numerica, a transacao com compensacao e a leitura do empreendimento; troca permissao e historico (com_historicos) e
 * acrescenta acesso por empreendimento e a verificacao de liberacao comercial.
 */
abstract class ExeBase extends EmpBase
{
    protected function exigir(string $acao): void
    {
        ExePermissao::exigir($acao);
    }

    public function registrar(int $empId, string $acao, $anterior = null, $novo = null, ?string $justificativa = null, ?string $etapaAnt = null, ?string $etapaNova = null, ?string $entidade = null, ?int $entidadeId = null, ?string $origem = null): int
    {
        return (int) $this->db()->table('exe_historicos')->insertGetId([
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
        if (!ExePermissao::podeEmp($id)) {
            throw new TerrenoException('Você não tem acesso a este empreendimento.', 403);
        }
        return $e;
    }


    protected function exigirOperavel($e): void
    {
        if ($e->status === 'CANCELADO') {
            throw new TerrenoException('O empreendimento está cancelado e não aceita operações comerciais.');
        }
    }

    /** Nome do usuário (central) se ele pertence à empresa ativa; null caso contrário. */
    protected function nomeUsuarioDaBase(int $uid): ?string
    {
        return \Illuminate\Support\Facades\DB::connection(config('database.default'))->table('users')->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
            ->where('bases.base', (string) session('base'))->where('users.id', $uid)->value('users.name');
    }
}

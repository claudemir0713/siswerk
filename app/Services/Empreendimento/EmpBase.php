<?php

namespace App\Services\Empreendimento;

use App\Services\Terreno\TerrenoBase;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Auth;

/**
 * Base dos servicos da Estruturacao do Empreendimento: reaproveita do modulo de Terrenos a conexao da empresa, o usuario,
 * a conversao numerica, a validacao de datas e a transacao com compensacao (TerrenoBase); troca permissao e historico.
 */
abstract class EmpBase extends TerrenoBase
{
    protected function exigir(string $acao): void
    {
        EmpPermissao::exigir($acao);
    }

    /** Empreendimento da base ativa (opcionalmente travado para escrita). */
    protected function emp(int $id, bool $lock = false)
    {
        $q = $this->db()->table('emp_empreendimentos')->where('id', $id);
        $e = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$e) {
            throw new TerrenoException('Empreendimento não encontrado.', 404);
        }
        return $e;
    }

    /** Empreendimento liberado ou cancelado nao aceita alteracoes de estrutura. */
    protected function exigirAberto($e): void
    {
        if ($e->status !== 'ATIVO') {
            throw new TerrenoException('O empreendimento está ' . ($e->status === 'LIBERADO' ? 'liberado' : 'encerrado') . ' e não aceita alterações de estruturação.');
        }
    }

    /** Auditoria: etapa, decisao, responsavel, data (created_at), justificativa, usuario e IP. */
    public function registrar(int $empId, string $acao, $anterior = null, $novo = null, ?string $justificativa = null, ?string $etapaAnt = null, ?string $etapaNova = null): int
    {
        return (int) $this->db()->table('emp_historicos')->insertGetId([
            'emp_id'           => $empId,
            'acao'             => mb_substr($acao, 0, 80),
            'etapa_anterior'   => $etapaAnt,
            'etapa_nova'       => $etapaNova,
            'dados_anteriores' => $anterior === null ? null : json_encode($anterior, JSON_UNESCAPED_UNICODE),
            'dados_novos'      => $novo === null ? null : json_encode($novo, JSON_UNESCAPED_UNICODE),
            'justificativa'    => $justificativa,
            'usuario_id'       => Auth::id(),
            'usuario'          => $this->usuario(),
            'ip'               => request()->ip(),
        ]);
    }

    /** Valida o arquivo enviado (extensao e tamanho) e devolve a extensao em minusculas. */
    protected function validarArquivo($arq): string
    {
        $ext = strtolower($arq->getClientOriginalExtension());
        if (!$arq->isValid() || !in_array($ext, config('empreendimento.anexo.extensoes'), true)) {
            throw new TerrenoException('Arquivo inválido. Extensões aceitas: ' . implode(', ', config('empreendimento.anexo.extensoes')) . '.');
        }
        if ($arq->getSize() > config('empreendimento.anexo.max_kb') * 1024) {
            throw new TerrenoException('O arquivo excede o limite de ' . (config('empreendimento.anexo.max_kb') / 1024) . ' MB.');
        }
        return $ext;
    }

    protected function nomeArquivo($arq): string
    {
        return mb_substr(preg_replace('/[\r\n"]/', '', $arq->getClientOriginalName()), 0, 255);
    }
}

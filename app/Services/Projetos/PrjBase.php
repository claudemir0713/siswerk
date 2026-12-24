<?php

namespace App\Services\Projetos;

use App\Services\Empreendimento\EmpBase;
use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Base dos servicos de Projetos, Compatibilizacao e Licencas. Reaproveita da Estruturacao (EmpBase) a conexao da empresa, o
 * usuario, a conversao numerica, a validacao de datas, a transacao com compensacao e a leitura do empreendimento; troca a
 * permissao e o historico (prj_historicos) e acrescenta acesso por empreendimento e guarda de arquivos com SHA-256.
 */
abstract class PrjBase extends EmpBase
{
    protected function exigir(string $acao): void
    {
        PrjPermissao::exigir($acao);
    }

    /** Auditoria: usuario, data (created_at), IP, dados anteriores/novos e justificativa. */
    public function registrar(int $empId, string $acao, $anterior = null, $novo = null, ?string $justificativa = null, ?string $etapaAnt = null, ?string $etapaNova = null): int
    {
        return (int) $this->db()->table('prj_historicos')->insertGetId([
            'emp_id'           => $empId,
            'acao'             => mb_substr($acao, 0, 80),
            'dados_anteriores' => $anterior === null ? null : json_encode($anterior, JSON_UNESCAPED_UNICODE),
            'dados_novos'      => $novo === null ? null : json_encode($novo, JSON_UNESCAPED_UNICODE),
            'justificativa'    => $justificativa,
            'usuario_id'       => Auth::id(),
            'usuario'          => $this->usuario(),
            'ip'               => request()->ip(),
        ]);
    }

    /** Empreendimento da base ativa, com checagem de acesso por empreendimento. */
    protected function empAcesso(int $id, bool $lock = false)
    {
        $e = $this->emp($id, $lock);
        if (!PrjPermissao::podeEmp($id)) {
            throw new TerrenoException('Você não tem acesso a este empreendimento.', 403);
        }
        return $e;
    }

    /** Empreendimento cancelado nao recebe novas alteracoes do modulo. */
    protected function exigirNaoCancelado($e): void
    {
        if ($e->status === 'CANCELADO') {
            throw new TerrenoException('O empreendimento está cancelado e não aceita alterações.');
        }
    }

    protected function validarArq($arq): string
    {
        $ext = strtolower($arq->getClientOriginalExtension());
        if (!$arq->isValid() || !in_array($ext, config('projetos.anexo.extensoes'), true)) {
            throw new TerrenoException('Arquivo inválido ("' . $arq->getClientOriginalName() . '"). Extensões aceitas: ' . implode(', ', config('projetos.anexo.extensoes')) . '.');
        }
        if ($arq->getSize() > config('projetos.anexo.max_kb') * 1024) {
            throw new TerrenoException('O arquivo "' . $arq->getClientOriginalName() . '" excede o limite de ' . (config('projetos.anexo.max_kb') / 1024) . ' MB.');
        }
        return $ext;
    }

    /** Guarda o arquivo (disco privado), calcula o SHA-256 e registra o desfazer. Nunca sobrescreve: nome aleatorio. */
    protected function guardar(UploadedFile $arq, int $empId, string $pasta, callable $desfazer): array
    {
        $ext = $this->validarArq($arq);
        $hash = hash_file('sha256', $arq->getRealPath());
        $caminho = $arq->storeAs('empreendimentos/' . session('base') . '/' . $empId . '/' . $pasta, bin2hex(random_bytes(10)) . '.' . $ext, 'local');
        $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
        return ['caminho' => $caminho, 'nome' => $this->nomeArquivo($arq), 'tamanho' => (int) $arq->getSize(), 'hash' => $hash];
    }

    /** Verifica se o arquivo gravado continua identico (SHA-256) ao registrado. */
    protected function arquivoIntegro(string $caminho, string $hash): bool
    {
        $disco = Storage::disk('local');
        return $disco->exists($caminho) && hash_file('sha256', $disco->path($caminho)) === $hash;
    }
}

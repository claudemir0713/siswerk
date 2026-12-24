<?php

namespace App\Http\Controllers\Orcamento;

use App\Http\Controllers\Controller;
use App\Jobs\Sinapi\SinapiVerificarPublicacaoJob;
use App\Services\Orcamento\OrcPermissao;
use App\Services\Sinapi\SinapiPublicacaoService;
use App\Services\Terreno\TerrenoException;
use App\Support\BaseEmpresa;
use Illuminate\Http\Request;

/**
 * Painel da automacao mensal do SINAPI (Orcamento Executivo). Toda gravacao e AJAX (JSON); a regra esta em app/Services/Sinapi e as
 * etapas pesadas rodam nos jobs da fila "sinapi". Acesso: menu liberado + empresa do usuario + permissao por acao (orc_permissoes).
 */
class SinapiAutomacaoController extends Controller
{
    private function executar(callable $acao)
    {
        try {
            if (!OrcPermissao::empresaValida()) {
                throw new TerrenoException('Empresa não autorizada para este usuário.', 403);
            }
            return response()->json(['ok' => true] + (array) $acao());
        } catch (TerrenoException $e) {
            return response()->json(['ok' => false, 'erros' => $e->erros()], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['ok' => false, 'erros' => ['Não foi possível concluir a operação: ' . $e->getMessage()]], 500);
        }
    }

    private function exigir(string $acao): void
    {
        if (!OrcPermissao::menuLiberado('orc.sinapi.index') || !OrcPermissao::pode($acao)) {
            throw new TerrenoException('Você não tem permissão para esta ação nesta empresa.', 403);
        }
    }

    private function svc(): SinapiPublicacaoService
    {
        return new SinapiPublicacaoService((string) session('base'));
    }

    public function index()
    {
        abort_unless(BaseEmpresa::valida((string) session('base')) && OrcPermissao::empresaValida() && OrcPermissao::menuLiberado('orc.sinapi.index')
            && OrcPermissao::pode('sinapi_ver'), 403, 'Você não tem permissão para acessar a automação do SINAPI nesta empresa.');
        $c = 'orcamento';
        return view('orcamento.sinapi', [
            'perm' => [
                'executar' => OrcPermissao::pode('sinapi_executar'), 'aprovar' => OrcPermissao::pode('sinapi_aprovar'), 'configurar' => OrcPermissao::pode('sinapi_config'),
            ],
            'estados' => config('sinapi.estados'), 'regimes' => config($c . '.sinapi.regimes'), 'uf' => config('sinapi.uf'),
            'async' => config('sinapi.fila.conexao') !== null,
        ]);
    }

    public function dados(Request $r)
    {
        return $this->executar(function () use ($r) {
            $this->exigir('sinapi_ver');
            return $this->svc()->painel($r->filled('pub') ? (int) $r->query('pub') : null);
        });
    }

    public function detalhe($pid)
    {
        return $this->executar(function () use ($pid) {
            $this->exigir('sinapi_ver');
            return $this->svc()->detalhe((int) $pid);
        });
    }

    public function diferencas(Request $r, $pid)
    {
        return $this->executar(function () use ($r, $pid) {
            $this->exigir('sinapi_ver');
            return $this->svc()->diferencas((int) $pid, $r->query());
        });
    }

    public function itens(Request $r)
    {
        return $this->executar(function () use ($r) {
            $this->exigir('sinapi_ver');
            return $this->svc()->itensPublicados($r->query());
        });
    }

    public function verificar()
    {
        return $this->executar(function () {
            $this->exigir('sinapi_executar');
            // com QUEUE_CONNECTION=sync o job roda agora; com fila real, apenas entra na fila "sinapi"
            $svc = $this->svc();
            $antes = $svc->ultimoLogId();
            dispatch(new SinapiVerificarPublicacaoJob((string) session('base')));
            if (config('sinapi.fila.conexao') !== null) {
                return ['message' => 'Verificação enviada para a fila "' . config('sinapi.fila.nome') . '". Acompanhe o andamento no painel.'];
            }
            return ['message' => $svc->ultimoLogDesde($antes) ?: 'Verificação executada.'];
        });
    }

    public function importarLink(Request $r)
    {
        return $this->executar(function () use ($r) {
            $this->exigir('sinapi_executar');
            $id = $this->svc()->importarPorLink((string) $r->input('url'), (string) $r->input('competencia'));
            return ['id' => $id, 'message' => config('sinapi.fila.conexao') !== null ? 'Link recebido: o download foi enviado para a fila.' : 'Link recebido e processado.'];
        });
    }

    public function importarManual(Request $r)
    {
        return $this->executar(function () use ($r) {
            $this->exigir('sinapi_executar');
            $arq = $r->file('arquivo');
            if (!$arq) {
                throw new TerrenoException('Selecione o arquivo ZIP ou XLSX oficial do SINAPI.');
            }
            $id = $this->svc()->importarManual($arq, (string) $r->input('competencia'));
            return ['id' => $id, 'message' => 'Arquivo enviado para validação.'];
        });
    }

    public function aprovar(Request $r, $pid)
    {
        return $this->executar(function () use ($r, $pid) {
            $this->exigir('sinapi_aprovar');
            $this->svc()->aprovar((int) $pid, (string) $r->input('justificativa', ''), $r->boolean('ciente'));
            return ['message' => 'Aprovada. A importação e a publicação foram iniciadas.'];
        });
    }

    public function cancelar(Request $r, $pid)
    {
        return $this->executar(function () use ($r, $pid) {
            $this->exigir('sinapi_aprovar');
            $this->svc()->cancelar((int) $pid, (string) $r->input('justificativa', ''));
            return ['message' => 'Publicação cancelada.'];
        });
    }

    public function excluir(Request $r, $pid)
    {
        return $this->executar(function () use ($r, $pid) {
            $this->exigir('sinapi_aprovar');
            $this->svc()->excluir((int) $pid, (string) $r->input('justificativa', ''));
            return ['message' => 'Processo excluído, com registros e arquivos.'];
        });
    }

    public function reprocessar($pid)
    {
        return $this->executar(function () use ($pid) {
            $this->exigir('sinapi_executar');
            $this->svc()->reprocessar((int) $pid);
            return ['message' => 'Etapa com falha reprocessada.'];
        });
    }

    public function configurar(Request $r)
    {
        return $this->executar(function () use ($r) {
            $this->exigir('sinapi_config');
            $this->svc()->salvarConfig($r->all());
            return ['message' => 'Configurações salvas.'];
        });
    }
}

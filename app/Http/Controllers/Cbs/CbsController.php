<?php

namespace App\Http\Controllers\Cbs;

use App\Http\Controllers\Controller;
use App\Services\Cbs\CbsDocumentoService;
use App\Services\Cbs\CbsException;
use App\Services\Cbs\CbsService;
use App\Services\Financeiro\FinanceiroEscopo;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Apuracao CBS (debitos e creditos) da Receita Federal. Controller leve: confere a permissao de menu (cbs.index),
 * valida a entrada e traduz CbsException em JSON. Toda a regra esta em App\Services\Cbs\*.
 */
class CbsController extends Controller
{
    private function permitir(): CbsService
    {
        FinanceiroEscopo::autorizar('cbs.index');
        abort_unless(session('base'), 403, 'Nenhuma empresa selecionada.');

        return new CbsService();
    }

    private function executar(Closure $acao): JsonResponse
    {
        try {
            return response()->json($acao());
        } catch (CbsException $e) {
            return response()->json(['ok' => false, 'mensagem' => $e->getMessage()], 422);
        }
    }

    public function index()
    {
        $svc = $this->permitir();

        return view('cbs.painel', [
            'instalado' => $svc->instalado(),
            'situacoes' => CbsService::SITUACOES,
        ]);
    }

    public function dados(string $aba): JsonResponse
    {
        $svc = $this->permitir();
        abort_unless($svc->instalado(), 404);

        return $this->executar(fn () => match ($aba) {
            'resumo' => $svc->resumo(),
            'itens' => ['itens' => $svc->itens(request()->only(['tipo', 'pa', 'busca', 'so_saldo']))],
            'solicitacoes' => ['solicitacoes' => $svc->solicitacoes()],
            default => abort(404),
        });
    }

    public function salvarCredencial(Request $r): JsonResponse
    {
        $svc = $this->permitir();
        $d = $r->validate(['cnpj' => ['required', 'regex:/^\D*(\d\D*){14}$/'], 'client_id' => 'required|string|max:150', 'client_secret' => 'required|string|max:500', 'validar' => 'nullable|boolean']);

        return $this->executar(function () use ($svc, $d) {
            $r = $svc->salvarCredencial($d['cnpj'], $d['client_id'], $d['client_secret'], !isset($d['validar']) || (bool) $d['validar']);

            return ['ok' => true] + $r + ['mensagem' => $r['validada'] ? 'Credenciais salvas e validadas na Receita.'
                : 'Credenciais salvas, mas ainda não validadas. '.$r['aviso'].' Use "Testar credencial atual" mais tarde.'];
        });
    }

    public function testarCredencial(): JsonResponse
    {
        $svc = $this->permitir();

        return $this->executar(function () use ($svc) {
            $svc->testarCredencial();

            return ['ok' => true, 'mensagem' => 'A Receita aceitou as credenciais.'];
        });
    }

    public function consultar(Request $r): JsonResponse
    {
        $svc = $this->permitir();
        $d = $r->validate(['tipo' => 'required|in:debito,credito,ambos']);

        return $this->executar(function () use ($svc, $d) {
            $tipos = $d['tipo'] === 'ambos' ? ['debito', 'credito'] : [$d['tipo']];
            $enviadas = [];
            $avisos = [];
            foreach ($tipos as $t) {
                try {
                    $svc->solicitar($t);
                    $enviadas[] = $t === 'debito' ? 'débitos' : 'créditos';
                } catch (CbsException $e) {
                    if (count($tipos) === 1) {
                        throw $e;
                    }
                    $avisos[] = $e->getMessage();
                }
            }
            if (!$enviadas) {
                throw new CbsException(implode(' ', $avisos));
            }

            return ['ok' => true, 'mensagem' => 'Consulta de '.implode(' e ', $enviadas).' enviada à Receita. O processamento pode levar até 4 horas; a tela é atualizada sozinha.', 'avisos' => $avisos];
        });
    }

    /** Baixa de novo (ate 48 h) o retorno de uma consulta concluida, guarda o original e reimporta. */
    public function rebaixar(int $id): JsonResponse
    {
        $svc = $this->permitir();

        return $this->executar(function () use ($svc, $id) {
            $n = $svc->rebaixar($id);

            return ['ok' => true, 'mensagem' => "Arquivo baixado e guardado. $n documento(s) importado(s)."];
        });
    }

    /** Entrega o arquivo original guardado (disco privado), da base em uso. */
    public function arquivo(int $id)
    {
        $svc = $this->permitir();
        $caminho = $svc->arquivoGuardado($id);
        abort_unless($caminho, 404, 'Arquivo não encontrado.');

        return Storage::disk('local')->download($caminho, 'cbs-'.basename($caminho), ['Content-Type' => 'application/json']);
    }

    public function documento(int $id): JsonResponse
    {
        $this->permitir();

        return $this->executar(fn () => (new CbsDocumentoService((string) session('base')))->detalhe($id));
    }

    public function anexarXml(Request $r, int $id): JsonResponse
    {
        $this->permitir();
        $r->validate(['arquivo' => 'required|file|max:5120']);

        return $this->executar(function () use ($r, $id) {
            $nasNotas = (new CbsDocumentoService((string) session('base')))->anexarXml($id, (string) file_get_contents($r->file('arquivo')->getRealPath()));

            return ['ok' => true, 'mensagem' => 'XML anexado.'.($nasNotas ? ' Também ficou disponível para importar em Notas de Compra.' : '')];
        });
    }

    /** Busca o XML na SEFAZ; a ciencia so e enviada quando o usuario pede, e exige tambem a permissao de Notas de Compra. */
    public function sefaz(Request $r, int $id): JsonResponse
    {
        $this->permitir();
        FinanceiroEscopo::autorizar('nfc.listAll');
        $d = $r->validate(['ciencia' => 'required|boolean']);

        return $this->executar(fn () => ['ok' => true] + (new CbsDocumentoService((string) session('base')))->buscarNaSefaz($id, (bool) $d['ciencia']));
    }

    /** Acompanha as pendentes e importa as concluidas (nao consome a cota de consultas). */
    public function atualizar(): JsonResponse
    {
        $svc = $this->permitir();

        return $this->executar(function () use ($svc) {
            $r = $svc->atualizar();

            return ['ok' => true, 'mensagem' => $r['importadas'] ? $r['importadas'].' consulta(s) importada(s).' : 'Nenhuma consulta concluída no momento.'] + $r;
        });
    }
}

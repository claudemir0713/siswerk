<?php

namespace App\Http\Controllers\nfse;

use App\Http\Controllers\Controller;
use App\Services\Financeiro\FinanceiroEscopo;
use App\Services\Nfse\NfseDistribuicaoService;
use App\Services\Nfse\NfseEntradaService;
use App\Services\Nfse\NfseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tela das NFS-e recebidas (empresa como tomadora). Usa a permissao de menu da NFS-e (nfse.index). */
class NfseRecebidaController extends Controller
{
    /** Item proprio no menu Compras (nfse.recebidas); quem ja tem a NFS-e continua acessando. */
    private function servico(): NfseDistribuicaoService
    {
        try {
            FinanceiroEscopo::autorizar('nfse.recebidas');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            FinanceiroEscopo::autorizar('nfse.index');
        }
        abort_unless(session('base'), 403, 'Nenhuma empresa selecionada.');

        return new NfseDistribuicaoService((string) session('base'));
    }

    public function index()
    {
        return view('nfse.recebidas', ['instalado' => $this->servico()->instalado()]);
    }

    public function dados(Request $r): JsonResponse
    {
        $svc = $this->servico();
        abort_unless($svc->instalado(), 404);

        return response()->json($svc->listar($r->only(['busca', 'de', 'ate', 'ativas', 'pagina'])));
    }

    /** Poucos lotes por requisicao; a tela repete enquanto houver mais, mostrando o andamento. */
    public function buscar(): JsonResponse
    {
        $svc = $this->servico();
        try {
            return response()->json(['ok' => true] + $svc->sincronizar(3));
        } catch (NfseException $e) {
            return response()->json(['ok' => false, 'mensagem' => $e->getMessage()], 422);
        }
    }

    /** Lancar a nota exige tambem a permissao de Notas de Compra. */
    private function entrada(): NfseEntradaService
    {
        $this->servico();
        FinanceiroEscopo::autorizar('nfc.listAll');

        return new NfseEntradaService((string) session('base'));
    }

    public function preparar(int $id): JsonResponse
    {
        $svc = $this->entrada();
        try {
            return response()->json($svc->preparar($id));
        } catch (NfseException $e) {
            return response()->json(['ok' => false, 'mensagem' => $e->getMessage()], 422);
        }
    }

    /** Nao grava a nota: deixa o payload na sessao e devolve o endereco da tela de nova nota ja preenchida. */
    public function montar(Request $r, int $id): JsonResponse
    {
        $svc = $this->entrada();
        $d = $r->validate(['produto' => 'required|integer', 'conta' => 'required|integer', 'ca' => 'required|integer', 'cadastrar_fornecedor' => 'nullable|boolean',
            'parcelas' => 'required|array|min:1|max:36', 'parcelas.*.dpl' => 'nullable|string|max:13', 'parcelas.*.vencimento' => 'required|date_format:Y-m-d', 'parcelas.*.valor' => 'required|numeric']);
        try {
            $m = $svc->montar($id, $d);
        } catch (NfseException $e) {
            return response()->json(['ok' => false, 'mensagem' => $e->getMessage()], 422);
        }
        session()->put('nfc_xml_payload_'.$m['token'], $m['payload']);

        return response()->json(['ok' => true, 'url' => url('nfc/novo').'?xml='.urlencode($m['token'])]);
    }

    public function xml(int $id)
    {
        $n = $this->servico()->xml($id);
        abort_unless($n, 404);

        return response($n->xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="nfse-'.$n->chave.'.xml"', 'X-Content-Type-Options' => 'nosniff']);
    }
}

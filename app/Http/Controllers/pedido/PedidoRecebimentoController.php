<?php

namespace App\Http\Controllers\pedido;

use App\Http\Controllers\Controller;
use App\Services\Pedido\PedidoRecebimentoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Tela do pedido ("Notas e recebimentos"), apoio de vinculo nota x pedido (/nfc) e anexos PDF/DANFE por nota.
 * A regra de saldo/status fica em PedidoRecebimentoService; nada aqui duplica financeiro.
 */
class PedidoRecebimentoController extends Controller
{
    private function db()
    {
        return DB::connection(session('base'));
    }

    private function falha(string $msg, int $status = 422)
    {
        return response()->json(['ok' => false, 'erros' => [$msg]], $status);
    }

    /* ----------------------------- tela do pedido ----------------------------- */

    public function detalhe(Request $request)
    {
        $id = (int) $request->query('id');
        $pedido = $this->db()->table('pedido')->where('id', $id)->first();
        if (!$pedido) {
            return redirect()->route('pedido.listAll');
        }
        return view('pedido.detalhe', ['pedidoId' => $id]);
    }

    public function dados($id, PedidoRecebimentoService $svc)
    {
        try {
            return response()->json(['ok' => true] + $svc->resumo((int) $id));
        } catch (\Throwable $e) {
            return $this->falha($e->getMessage(), 404);
        }
    }

    public function encerrar($id, Request $request, PedidoRecebimentoService $svc)
    {
        try {
            $svc->encerrar((int) $id, (string) $request->justificativa);
            return response()->json(['ok' => true]);
        } catch (\Throwable $e) {
            return $this->falha($e->getMessage());
        }
    }

    public function reabrir($id, Request $request, PedidoRecebimentoService $svc)
    {
        try {
            $svc->reabrir((int) $id, (string) $request->justificativa);
            return response()->json(['ok' => true]);
        } catch (\Throwable $e) {
            return $this->falha($e->getMessage());
        }
    }

    /* ----------------------------- apoio ao vinculo na nota ----------------------------- */

    /** Opcoes de pedido (fornecedor + produto + saldo). Nunca escolhe sozinho. */
    public function candidatos(Request $request, PedidoRecebimentoService $svc)
    {
        $lista = $svc->candidatos((int) $request->fornecedor, (array) $request->produtos, $request->ca ? (int) $request->ca : null, $request->nfc_id ? (int) $request->nfc_id : null);
        return response()->json(['ok' => true, 'candidatos' => $lista]);
    }

    /** Pre-validacao (sem gravar): erros, excessos que pedem justificativa e divergencias de preco. */
    public function validar(Request $request, PedidoRecebimentoService $svc)
    {
        $v = $svc->validarRequisicao($request, $request->nfc_id ? (int) $request->nfc_id : null);
        unset($v['links']);
        return response()->json(['ok' => true] + $v);
    }

    /* ----------------------------- anexos PDF / DANFE ----------------------------- */

    private function notaExiste(int $nfcId): bool
    {
        return $this->db()->table('nfc')->where('Id', $nfcId)->exists();
    }

    public function anexoLista($nfc)
    {
        $anexos = $this->db()->table('nfc_anexos')->where('nfc_id', (int) $nfc)->orderBy('id')->get(['id', 'nome_original', 'tamanho', 'created_at']);
        return response()->json(['ok' => true, 'anexos' => $anexos]);
    }

    public function anexoUpload($nfc, Request $request, PedidoRecebimentoService $svc)
    {
        $nfcId = (int) $nfc;
        if (!$this->notaExiste($nfcId)) {
            return $this->falha('Nota não encontrada.', 404);
        }
        $arquivos = $request->file('arquivos');
        if (!$arquivos) {
            return $this->falha('Selecione um ou mais arquivos PDF.');
        }
        $arquivos = is_array($arquivos) ? $arquivos : [$arquivos];
        $erros = [];
        $salvos = 0;
        $dir = 'nfc_anexos/' . $nfcId;
        foreach ($arquivos as $arq) {
            $nome = $arq->getClientOriginalName();
            if (!$arq->isValid()) { $erros[] = "{$nome}: falha no envio."; continue; }
            if ($arq->getSize() > 10 * 1024 * 1024) { $erros[] = "{$nome}: maior que 10 MB."; continue; }
            $conteudo = file_get_contents($arq->getRealPath());
            if (strncmp($conteudo, '%PDF', 4) !== 0) {
                $erros[] = "{$nome}: não é um PDF. O XML fiscal é importado pela tela de importação, não como anexo.";
                continue;
            }
            $hash = hash('sha256', $conteudo);
            if ($this->db()->table('nfc_anexos')->where('nfc_id', $nfcId)->where('hash_sha256', $hash)->exists()) {
                $erros[] = "{$nome}: este PDF já está anexado a esta nota.";
                continue;
            }
            $rel = $dir . '/' . $hash . '.pdf';
            $abs = storage_path('app/' . $rel);
            if (!is_dir(dirname($abs))) { mkdir(dirname($abs), 0775, true); }
            file_put_contents($abs, $conteudo);
            $this->db()->table('nfc_anexos')->insert([
                'nfc_id' => $nfcId, 'tipo' => 'DANFE_PDF', 'nome_original' => mb_substr($nome, 0, 200), 'caminho' => $rel, 'hash_sha256' => $hash,
                'tamanho' => strlen($conteudo), 'usuario_id' => Auth::id(), 'created_at' => now(),
            ]);
            $salvos++;
        }
        if ($salvos) {
            $nota = $this->db()->table('nfc')->where('Id', $nfcId)->first();
            foreach ($svc->pedidosDaNota($nfcId) as $pedidoId) {
                $svc->historico($pedidoId, $nfcId, 'ANEXO', "{$salvos} PDF(s) anexado(s) à NF " . ($nota->nr_nota ?? $nfcId) . '.');
            }
        }
        return response()->json(['ok' => $salvos > 0, 'salvos' => $salvos, 'erros' => $erros], $salvos ? 200 : 422);
    }

    public function anexoBaixar($id)
    {
        $a = $this->db()->table('nfc_anexos')->where('id', (int) $id)->first();
        $abs = $a ? storage_path('app/' . $a->caminho) : null;
        if (!$a || !is_file($abs)) {
            abort(404);
        }
        return response()->file($abs, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="' . addslashes($a->nome_original) . '"']);
    }

    public function anexoExcluir(Request $request)
    {
        $a = $this->db()->table('nfc_anexos')->where('id', (int) $request->id)->first();
        if (!$a) {
            return $this->falha('Anexo não encontrado.', 404);
        }
        $abs = storage_path('app/' . $a->caminho);
        if (is_file($abs)) { @unlink($abs); }
        $this->db()->table('nfc_anexos')->where('id', $a->id)->delete();
        return response()->json(['ok' => true]);
    }
}

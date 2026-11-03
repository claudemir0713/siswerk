<?php

namespace App\Http\Controllers\nfc;

use App\Http\Controllers\Controller;
use App\Services\Fiscal\SefazDistribuicaoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Certificado A1 e "Buscar na SEFAZ" (/nfc). Toda a regra fica em SefazDistribuicaoService;
 * a importacao de um documento recebido reaproveita o fluxo de 4 etapas (NfcXmlController::processarConteudo).
 */
class SefazController extends Controller
{
    private function falha(string $msg, int $status = 422)
    {
        return response()->json(['ok' => false, 'erros' => [$msg]], $status);
    }

    public function status(SefazDistribuicaoService $svc)
    {
        return response()->json(['ok' => true] + $svc->status());
    }

    public function salvarCertificado(Request $request, SefazDistribuicaoService $svc)
    {
        $arq = $request->file('certificado');
        if (!$arq || !$arq->isValid()) {
            return $this->falha('Selecione o arquivo do certificado (.pfx ou .p12).');
        }
        if (!in_array(strtolower($arq->getClientOriginalExtension()), ['pfx', 'p12'], true)) {
            return $this->falha('O certificado A1 precisa ser um arquivo .pfx ou .p12.');
        }
        if ($arq->getSize() > 512 * 1024) {
            return $this->falha('Arquivo grande demais para um certificado A1.');
        }
        $senha = (string) $request->input('senha');
        if ($senha === '') {
            return $this->falha('Informe a senha do certificado.');
        }
        try {
            $status = $svc->salvarCertificado(file_get_contents($arq->getRealPath()), $senha, (int) $request->input('ambiente', 1));
            return response()->json(['ok' => true] + $status);
        } catch (\RuntimeException $e) {
            return $this->falha($e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Certificado A1: ' . get_class($e));      // sem mensagem: pode conter trecho da senha/arquivo
            return $this->falha('Não foi possível salvar o certificado.', 500);
        }
    }

    public function removerCertificado(SefazDistribuicaoService $svc)
    {
        $svc->remover();
        return response()->json(['ok' => true] + $svc->status());
    }

    public function consultar(SefazDistribuicaoService $svc)
    {
        try {
            $r = $svc->consultar();
            return response()->json(['ok' => true] + $r + ['status_cert' => $svc->status()]);
        } catch (\RuntimeException $e) {
            return response()->json(['ok' => false, 'erros' => [$e->getMessage()], 'status_cert' => $svc->status()], 422);
        } catch (\Throwable $e) {
            Log::error('Consulta SEFAZ: ' . $e->getMessage());
            return $this->falha('Falha inesperada na consulta à SEFAZ: ' . mb_substr($e->getMessage(), 0, 200), 500);
        }
    }

    public function documentos(Request $request, SefazDistribuicaoService $svc)
    {
        $r = $svc->documentos([
            'busca' => $request->query('busca'), 'de' => $request->query('de'), 'ate' => $request->query('ate'), 'ocultar' => $request->boolean('ocultar'),
            'pagina' => $request->query('pagina', 1), 'por_pagina' => $request->query('por_pagina', 50), 'so_chaves' => $request->boolean('so_chaves'),
        ]);
        return response()->json(['ok' => true] + $r + ['status_cert' => $svc->status()]);
    }

    public function manifestarLote(Request $request, SefazDistribuicaoService $svc)
    {
        $chaves = array_values(array_filter((array) $request->input('chaves'), function ($c) { return preg_match('/^\d{44}$/', (string) $c); }));
        if (!$chaves) {
            return $this->falha('Nenhuma chave válida selecionada.');
        }
        try {
            return response()->json(['ok' => true] + $svc->manifestarLote($chaves));
        } catch (\Throwable $e) {
            Log::error('Manifestacao em lote SEFAZ: ' . $e->getMessage());
            return $this->falha('Falha inesperada ao manifestar: ' . mb_substr($e->getMessage(), 0, 200), 500);
        }
    }

    public function manifestar(Request $request, SefazDistribuicaoService $svc)
    {
        try {
            $r = $svc->manifestarCiencia((string) $request->chave);
            return response()->json(['ok' => true] + $r);
        } catch (\RuntimeException $e) {
            return $this->falha($e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Manifestacao SEFAZ: ' . $e->getMessage());
            return $this->falha('Falha inesperada ao manifestar.', 500);
        }
    }

    /** Busca o XML de uma nota especifica pela chave (independe do NSU). */
    public function buscarChave(Request $request, SefazDistribuicaoService $svc)
    {
        try {
            return response()->json(['ok' => true] + $svc->consultarChave((string) $request->chave));
        } catch (\RuntimeException $e) {
            return $this->falha($e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Consulta SEFAZ por chave: ' . $e->getMessage());
            return $this->falha('Falha inesperada na consulta da nota: ' . mb_substr($e->getMessage(), 0, 200), 500);
        }
    }

    /** Leva o XML completo recebido para o fluxo de importacao (mesmas validacoes do upload manual). */
    public function importar(Request $request, SefazDistribuicaoService $svc, NfcXmlController $xml)
    {
        $chave = (string) $request->chave;
        if (!preg_match('/^\d{44}$/', $chave)) {
            return $this->falha('Chave inválida.');
        }
        $conteudo = $svc->xmlCompleto($chave);
        if ($conteudo === null) {
            return $this->falha('O XML completo ainda não foi recebido. Manifeste a ciência da operação e consulte a SEFAZ novamente.');
        }
        return $xml->processarConteudo($conteudo);
    }
}

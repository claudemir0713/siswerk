<?php

namespace App\Http\Controllers\Suprimentos;

use App\Http\Controllers\Controller;
use App\Services\Suprimentos\SupCupomService;
use App\Services\Terreno\TerrenoException;
use Illuminate\Http\Request;

/** Lançamento simples por foto do cupom fiscal: página pública do celular (link com prazo) e conferência no sistema. */
class SupCupomController extends Controller
{
    private function json(callable $acao)
    {
        try {
            return response()->json(['ok' => true] + (array) $acao());
        } catch (TerrenoException $e) {
            return response()->json(['ok' => false, 'erros' => $e->erros()], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422);
        }
    }

    // ------------------------------------------------------------------------------------------ público (celular, sem login)

    private function paginaErro(string $msg, int $codigo)
    {
        return response('<!DOCTYPE html><html lang="pt-BR"><meta charset="utf-8"><meta name="robots" content="noindex"><meta name="viewport" content="width=device-width,initial-scale=1"><body style="font-family:Arial,sans-serif;background:#f4f6fa;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0"><div style="background:#fff;border-radius:16px;padding:28px 24px;max-width:360px;margin:16px;text-align:center;box-shadow:0 6px 24px rgba(0,0,0,.08)"><div style="font-size:42px">🔒</div><h2 style="margin:8px 0 6px;color:#1b2a3d">Link indisponível</h2><p style="color:#5b6b80;line-height:1.5;margin:0">' . e($msg) . '</p></div></body></html>', $codigo)
            ->header('X-Robots-Tag', 'noindex')->header('Cache-Control', 'no-store');
    }

    public function publico(Request $r, string $token)
    {
        try {
            [$db, $l] = SupCupomService::abrirLink($token);
        } catch (TerrenoException $e) {
            return $this->paginaErro($e->getMessage(), $e->getCode() >= 400 ? $e->getCode() : 404);
        }
        $ctx = SupCupomService::contexto($db, $l, null);
        return response()->view('suprimentos.cupom_publico', ['token' => $token, 'ctx' => $ctx])->header('X-Robots-Tag', 'noindex')->header('Cache-Control', 'no-store');
    }

    /** O celular leu o QR Code: devolve o que a chave diz (fornecedor cadastrado, número, série) e se o cupom já foi enviado. */
    public function publicoChave(Request $r, string $token)
    {
        return $this->json(function () use ($r, $token) {
            [$db, $l] = SupCupomService::abrirLink($token);
            $c = SupCupomService::chaveDoTexto((string) $r->input('texto'));
            if ($c === null) { throw new TerrenoException('Este QR Code não é de um cupom fiscal. Digite os dados do cupom.'); }
            return ['chave' => SupCupomService::lerChave($db, (int) $l->emp_id, $c) + SupCupomService::dadosDoQr((string) $r->input('texto'))];
        });
    }

    /** CNPJ digitado ou lido do cupom (opcional): devolve o nome pelo cadastro daqui ou pela consulta pública. */
    public function publicoCnpj(Request $r, string $token)
    {
        return $this->json(function () use ($r, $token) {
            [$db] = SupCupomService::abrirLink($token);
            return ['cnpj' => SupCupomService::lerCnpj($db, (string) $r->input('cnpj'))];
        });
    }

    public function publicoEnviar(Request $r, string $token)
    {
        return $this->json(function () use ($r, $token) {
            [$db, $l] = SupCupomService::abrirLink($token);
            $id = SupCupomService::receber($db, $l, $r->only(['valor', 'emissao', 'nome', 'descricao', 'fornecedor', 'chave', 'numero', 'cnpj', 'conta_id']), $r->file('foto'), $r->ip());
            return ['id' => $id, 'mensagem' => 'Cupom enviado. O financeiro vai conferir e lançar.'];
        });
    }

    // ------------------------------------------------------------------------------------------ com login

    public function gerarLink(Request $r, SupCupomService $svc, $id)
    {
        return $this->json(function () use ($r, $svc, $id) {
            $g = $svc->gerarLink((int) $id, $r->input('rotulo'), (int) ($r->input('horas') ?: 24));
            return ['url' => url('/cupom/' . $g['token']), 'expira_em' => $g['expira_em']];
        });
    }

    public function cancelarLinks(SupCupomService $svc, $id)
    {
        return $this->json(fn () => ['cancelados' => $svc->cancelarLinks((int) $id)]);
    }

    public function listar(Request $r, SupCupomService $svc, $id)
    {
        return $this->json(function () use ($r, $svc, $id) {
            $s = strtoupper((string) $r->query('situacao', 'PENDENTE'));
            return $svc->listar((int) $id, in_array($s, ['PENDENTE', 'LANCADO', 'RECUSADO', 'TODOS'], true) ? $s : 'PENDENTE');
        });
    }

    public function fornecedores(Request $r, SupCupomService $svc, $id)
    {
        return $this->json(fn () => ['itens' => $svc->buscarFornecedor((int) $id, (string) $r->query('q'))]);
    }

    public function eliminar(Request $r, SupCupomService $svc, $id)
    {
        return $this->json(function () use ($r, $svc, $id) {
            $x = $svc->eliminar((int) $id, (array) $r->input('ids'));
            return $x + ['mensagem' => $x['eliminados'] . ' cupom(ns) eliminado(s).' . ($x['ignorados'] ? ' ' . $x['ignorados'] . ' não podia(m) ser eliminado(s).' : '')];
        });
    }

    public function cadastro(Request $r, SupCupomService $svc, $id, $cid)
    {
        return $this->json(fn () => $svc->cadastroDoCupom((int) $id, (int) $cid, $r->boolean('raiz')));
    }

    public function cadastrarFornecedor(Request $r, SupCupomService $svc, $id, $cid)
    {
        return $this->json(fn () => $svc->cadastrarFornecedor((int) $id, (int) $cid, $r->only('nome')));
    }

    public function foto(SupCupomService $svc, $id, $cid)
    {
        try {
            [$bin, $mime] = $svc->foto((int) $id, (int) $cid);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        return response($bin, 200, ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function lancar(Request $r, SupCupomService $svc, $id, $cid)
    {
        return $this->json(function () use ($r, $svc, $id, $cid) {
            $fn = $svc->lancar((int) $id, (int) $cid, $r->only(['fornecedor_cli', 'conta_id', 'valor', 'emissao', 'vencimento']));
            return ['fluxo_n' => $fn, 'mensagem' => 'Cupom lançado no financeiro.'];
        });
    }

    public function recusar(Request $r, SupCupomService $svc, $id, $cid)
    {
        return $this->json(function () use ($r, $svc, $id, $cid) {
            $svc->recusar((int) $id, (int) $cid, (string) $r->input('motivo'));
            return ['mensagem' => 'Cupom recusado.'];
        });
    }
}

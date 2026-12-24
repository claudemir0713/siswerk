<?php

namespace App\Http\Controllers\Suprimentos;

use App\Http\Controllers\Controller;
use App\Services\Suprimentos\SupAutorizacao;
use App\Services\Suprimentos\SupNotaService;
use App\Services\Suprimentos\SupPermissao;
use App\Services\Terreno\TerrenoException;
use App\Support\BaseEmpresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Autorização de pagamento das notas de compra: pedido ao diretor (link online / e-mail), tela de autorizações,
 * decisão pelo link (sem login) ou pelo sistema, impressão da autorização e parâmetro que bloqueia o pagamento sem aprovação.
 * As regras ficam em App\Services\Suprimentos\SupAutorizacao.
 */
class SupAutorizacaoController extends Controller
{
    private function db()
    {
        $base = (string) session('base');
        abort_unless(BaseEmpresa::valida($base) && SupPermissao::empresaValida(), 403, 'Você não tem permissão para acessar esta tela nesta empresa.');
        return SupAutorizacao::conexao($base);
    }

    private function json(callable $acao)
    {
        try {
            return response()->json(['ok' => true] + (array) $acao());
        } catch (TerrenoException $e) {
            return response()->json(['ok' => false, 'erros' => $e->erros()], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422);
        }
    }

    // ------------------------------------------------------------------------------------------ com login

    /** Tela de autorizações do sistema (diretor): pendentes com tudo para decidir e o histórico. */
    public function index()
    {
        $db = $this->db();
        abort_unless(SupPermissao::pode('solicitar_autorizacao') || SupPermissao::pode('autorizar_pagamento') || SupPermissao::pode('configurar_autorizacao'), 403, 'Você não tem permissão para esta tela. Peça ao administrador para liberar em Permissões (seção Recebimento e notas).');
        $itens = SupAutorizacao::disponivel($db) ? SupAutorizacao::lista($db) : [];
        foreach ($itens as &$i) {
            $i['detalhe'] = $i['situacao'] === 'PENDENTE' && $i['nota'] ? SupAutorizacao::detalhe($db, $i['nota']) : null;
        }
        unset($i);
        return view('suprimentos.autorizacao', [
            'modo' => 'sistema', 'itens' => $itens, 'token' => null, 'disponivel' => SupAutorizacao::disponivel($db),
            'param' => SupAutorizacao::parametroLigado($db), 'podeDecidir' => SupPermissao::pode('autorizar_pagamento'), 'podeConfigurar' => SupPermissao::pode('configurar_autorizacao'),
            'empresa' => (string) (session('empresa_nome') ?? ''),
        ]);
    }

    /** Diretores que podem receber o pedido: usuários com a permissão "autorizar_pagamento" nesta empresa. */
    public function diretores(Request $r, $id)
    {
        return $this->json(function () use ($id) {
            SupPermissao::exigir('solicitar_autorizacao');
            $db = $this->db();
            $uids = $db->table('sup_permissoes')->where('acao', 'autorizar_pagamento')->pluck('usuario_id')->all();
            $lista = $uids ? DB::connection(config('database.default'))->table('users')->whereIn('id', $uids)->where('ativo', 'S')->orderBy('name')->get(['id', 'name', 'email'])->all() : [];
            return ['diretores' => $lista];
        });
    }

    /** Gera o pedido de autorização das notas escolhidas e devolve o link (e envia o e-mail, se pedido). */
    public function solicitar(Request $r, $id)
    {
        return $this->json(function () use ($r, $id) {
            SupPermissao::exigir('solicitar_autorizacao');
            abort_unless(SupPermissao::podeEmp((int) $id), 403);
            $db = $this->db();
            $dir = (int) $r->input('diretor_id');
            $temPerm = $db->table('sup_permissoes')->where('acao', 'autorizar_pagamento')->where('usuario_id', $dir)->exists();
            $u = $temPerm ? DB::connection(config('database.default'))->table('users')->where('id', $dir)->first(['id', 'name', 'email']) : null;
            if (!$u) { throw new TerrenoException('Escolha um diretor que tenha a permissão "autorizar pagamento" nesta empresa.'); }
            $base = (string) session('base');
            $res = SupAutorizacao::solicitar($db, $base, (int) $id, (array) $r->input('nota_ids', []), ['id' => (int) $u->id, 'nome' => $u->name, 'email' => $u->email], (int) ($r->input('dias') ?: 7), ['id' => Auth::id(), 'nome' => (string) Auth::user()->name]);
            $link = url('/autorizar/' . $res['token']);
            $email = null;
            if ($r->boolean('enviar_email')) {
                if (!$u->email) { $email = ['ok' => false, 'msg' => 'O diretor não tem e-mail cadastrado.']; }
                else {
                    try {
                        $diasV = (int) ($r->input('dias') ?: 7);
                        $dados = ['nome' => $u->name, 'notas' => $res['notas'], 'total' => array_sum(array_column($res['notas'], 'total')), 'link' => $link, 'dias' => $diasV, 'ate' => now()->addDays($diasV)->format('d/m/Y'), 'solicitante' => (string) Auth::user()->name, 'empresa' => (string) (session('empresa_nome') ?? '')];
                        $html = view('suprimentos.email_autorizacao', $dados)->render();
                        $texto = 'Olá, ' . $u->name . '. ' . Auth::user()->name . ' pediu a sua autorização de pagamento de ' . count($res['notas']) . ' nota(s), total R$ ' . number_format($dados['total'], 2, ',', '.') . '. Abra o link para ver o DANFE, o pedido, o orçamento e a solicitação, e aprovar ou recusar: ' . $link . ' (vale por ' . $diasV . ' dia(s)).';
                        Mail::html($html, function ($m) use ($u, $texto) { $m->to($u->email, $u->name)->subject('Autorização de pagamento pendente'); $m->getSymfonyMessage()->text($texto); });
                        $email = ['ok' => true, 'msg' => 'E-mail enviado para ' . $u->email . '.'];
                    } catch (\Throwable $e) {
                        report($e);
                        $email = ['ok' => false, 'msg' => 'Não foi possível enviar o e-mail (confira a configuração de e-mail do servidor). O link foi gerado normalmente.'];
                    }
                }
            }
            $texto = 'Olá, ' . $u->name . '. Há ' . count($res['notas']) . ' nota(s) de compra aguardando a sua autorização de pagamento. Veja o DANFE, o pedido, o orçamento e a solicitação e aprove: ' . $link;
            return ['link' => $link, 'texto' => $texto, 'notas' => $res['notas'], 'email' => $email, 'diretor' => $u->name];
        });
    }

    public function decidir(Request $r, $aid)
    {
        return $this->json(function () use ($r, $aid) {
            SupPermissao::exigir('autorizar_pagamento');
            $db = $this->db();
            $a = $db->table('sup_autorizacoes')->where('id', (int) $aid)->first();
            if (!$a || !SupPermissao::podeEmp((int) $a->emp_id)) { throw new TerrenoException('Autorização não encontrada.', 404); }
            SupAutorizacao::confirmarSenha((int) Auth::id(), (string) $r->input('senha'), (int) $aid);
            $res = SupAutorizacao::decidir($db, (int) $aid, $r->input('decisao') === 'RECUSADA' ? 'RECUSADA' : 'APROVADA', $r->input('motivo'), 'SISTEMA', Auth::id(), (string) Auth::user()->name, $r->ip());
            return ['resultado' => $res];
        });
    }

    /** Reenvia um pedido pendente ao diretor: gera um link novo (o anterior deixa de valer) e renova a validade. */
    public function reenviar(Request $r, $aid)
    {
        return $this->json(function () use ($r, $aid) {
            SupPermissao::exigir('solicitar_autorizacao');
            $db = $this->db();
            $a = $db->table('sup_autorizacoes')->where('id', (int) $aid)->first();
            if (!$a || !SupPermissao::podeEmp((int) $a->emp_id)) { throw new TerrenoException('Autorização não encontrada.', 404); }
            $dias = (int) ($r->input('dias') ?: 7);
            $res = SupAutorizacao::reenviar($db, (string) session('base'), (int) $aid, $dias);
            $u = DB::connection(config('database.default'))->table('users')->where('id', $res['destinatario_id'])->first(['id', 'name', 'email']);
            $nome = $u->name ?? $res['destinatario_nome'];
            $mail = ($u->email ?? null) ?: $res['destinatario_email'];
            $link = url('/autorizar/' . $res['token']);
            $total = array_sum(array_column($res['notas'], 'total'));
            $email = null;
            if ($r->boolean('enviar_email')) {
                if (!$mail) { $email = ['ok' => false, 'msg' => 'O diretor não tem e-mail cadastrado.']; }
                else {
                    try {
                        $dados = ['nome' => $nome, 'notas' => $res['notas'], 'total' => $total, 'link' => $link, 'dias' => $dias, 'ate' => now()->addDays($dias)->format('d/m/Y'), 'solicitante' => (string) Auth::user()->name, 'empresa' => (string) (session('empresa_nome') ?? '')];
                        $html = view('suprimentos.email_autorizacao', $dados)->render();
                        $texto = 'Olá, ' . $nome . '. Lembrete: ' . Auth::user()->name . ' aguarda a sua autorização de pagamento de ' . count($res['notas']) . ' nota(s), total R$ ' . number_format($total, 2, ',', '.') . '. Abra o link para ver o DANFE, o pedido, o orçamento e a solicitação, e aprovar ou recusar: ' . $link . ' (vale por ' . $dias . ' dia(s)).';
                        Mail::html($html, function ($m) use ($mail, $nome, $texto) { $m->to($mail, $nome)->subject('Lembrete: autorização de pagamento pendente'); $m->getSymfonyMessage()->text($texto); });
                        $email = ['ok' => true, 'msg' => 'E-mail reenviado para ' . $mail . '.'];
                    } catch (\Throwable $e) {
                        report($e);
                        $email = ['ok' => false, 'msg' => 'Não foi possível enviar o e-mail (confira a configuração de e-mail do servidor). O link novo foi gerado normalmente.'];
                    }
                }
            }
            $texto = 'Olá, ' . $nome . '. Lembrete: há ' . count($res['notas']) . ' nota(s) de compra aguardando a sua autorização de pagamento. Veja o DANFE, o pedido, o orçamento e a solicitação e aprove: ' . $link;
            return ['link' => $link, 'texto' => $texto, 'notas' => $res['notas'], 'email' => $email, 'diretor' => $nome];
        });
    }

    /** Aprova ou recusa várias autorizações de uma vez, pedindo a senha uma única vez. */
    public function decidirLote(Request $r)
    {
        return $this->json(function () use ($r) {
            SupPermissao::exigir('autorizar_pagamento');
            $db = $this->db();
            $ids = array_map('intval', (array) $r->input('ids', []));
            foreach ($db->table('sup_autorizacoes')->whereIn('id', $ids ?: [0])->get(['id', 'emp_id']) as $a) {
                if (!SupPermissao::podeEmp((int) $a->emp_id)) { throw new TerrenoException('Autorização não encontrada.', 404); }
            }
            SupAutorizacao::confirmarSenha((int) Auth::id(), (string) $r->input('senha'), 0);
            return SupAutorizacao::decidirLote($db, $ids, $r->input('decisao') === 'RECUSADA' ? 'RECUSADA' : 'APROVADA', $r->input('motivo'), 'SISTEMA', Auth::id(), (string) Auth::user()->name, $r->ip());
        });
    }

    public function cancelar(Request $r, $aid)
    {
        return $this->json(function () use ($r, $aid) {
            SupPermissao::exigir('solicitar_autorizacao');
            $db = $this->db();
            $a = $db->table('sup_autorizacoes')->where('id', (int) $aid)->first();
            if (!$a || !SupPermissao::podeEmp((int) $a->emp_id)) { throw new TerrenoException('Autorização não encontrada.', 404); }
            SupAutorizacao::cancelar($db, (int) $aid, $r->input('motivo'));
            return [];
        });
    }

    public function parametro(Request $r)
    {
        return $this->json(function () use ($r) {
            SupPermissao::exigir('configurar_autorizacao');
            $db = $this->db();
            if (!SupAutorizacao::disponivel($db)) { throw new TerrenoException('As tabelas de autorização ainda não foram criadas nesta empresa.'); }
            SupAutorizacao::definirParametro($db, $r->boolean('ligado'));
            return ['ligado' => SupAutorizacao::parametroLigado($db)];
        });
    }

    /** Autorização de pagamento para imprimir (com ou sem aprovação digital). */
    public function imprimir($id, $nid)
    {
        abort_unless((SupPermissao::pode('solicitar_autorizacao') || SupPermissao::pode('autorizar_pagamento')) && SupPermissao::podeEmp((int) $id), 403, 'Você não tem permissão para imprimir a autorização. Peça ao administrador para liberar em Permissões.');
        $db = $this->db();
        $nota = SupAutorizacao::nota($db, (int) $id, (int) $nid);
        abort_unless($nota, 404);
        $ult = SupAutorizacao::disponivel($db) ? ($db->table('sup_autorizacoes')->where('nota_id', $nota->id)->whereIn('situacao', ['APROVADA', 'PENDENTE', 'RECUSADA'])->orderByRaw("FIELD(situacao,'APROVADA','PENDENTE','RECUSADA')")->orderByDesc('id')->first()) : null;
        return view('suprimentos.autorizacao_imprimir', ['nota' => $nota, 'det' => SupAutorizacao::detalhe($db, $nota), 'aut' => $ult, 'emitidoPor' => (string) Auth::user()->name]);
    }

    // ------------------------------------------------------------------------------------------ pelo link, sem login

    private function lote(string $token): array
    {
        [$base, $hash] = SupAutorizacao::lerToken($token);
        $db = SupAutorizacao::conexao($base);
        return [$db, $hash, SupAutorizacao::doLote($db, $hash)];
    }

    private function paginaErro(string $msg, int $codigo)
    {
        return response('<!DOCTYPE html><html lang="pt-BR"><meta charset="utf-8"><meta name="robots" content="noindex"><meta name="viewport" content="width=device-width,initial-scale=1"><body style="font-family:Arial;background:#eef1f5;margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center"><div style="background:#fff;padding:32px 36px;border-radius:14px;max-width:460px;box-shadow:0 4px 20px rgba(0,0,0,.1);text-align:center"><h2 style="margin:0 0 10px">Autorização de pagamento</h2><p style="color:#444">' . e($msg) . '</p></div></body></html>', $codigo)->header('X-Robots-Tag', 'noindex');
    }

    public function publico(Request $r, string $token)
    {
        try {
            [$db, $hash, $itens] = $this->lote($token);
        } catch (TerrenoException $e) {
            return $this->paginaErro($e->getMessage(), $e->getCode() >= 400 ? $e->getCode() : 404);
        }
        foreach ($itens as &$i) {
            $i['detalhe'] = $i['nota'] ? SupAutorizacao::detalhe($db, $i['nota']) : null;
        }
        unset($i);
        $dest = $itens[0]['a']->destinatario_nome ?? '';
        return response()->view('suprimentos.autorizacao', ['modo' => 'link', 'itens' => $itens, 'token' => $token, 'disponivel' => true, 'param' => false, 'podeDecidir' => true, 'podeConfigurar' => false, 'empresa' => '', 'destinatario' => $dest])
            ->header('X-Robots-Tag', 'noindex')->header('Cache-Control', 'no-store');
    }

    public function publicoDecidir(Request $r, string $token, $aid)
    {
        return $this->json(function () use ($r, $token, $aid) {
            [$db, $hash, $itens] = $this->lote($token);
            $alvo = null;
            foreach ($itens as $i) { if ((int) $i['a']->id === (int) $aid) { $alvo = $i['a']; } }
            if (!$alvo) { throw new TerrenoException('Autorização não encontrada neste link.', 404); }
            SupAutorizacao::confirmarSenha($alvo->destinatario_id ? (int) $alvo->destinatario_id : null, (string) $r->input('senha'), (int) $aid);
            $res = SupAutorizacao::decidir($db, (int) $aid, $r->input('decisao') === 'RECUSADA' ? 'RECUSADA' : 'APROVADA', $r->input('motivo'), 'LINK', $alvo->destinatario_id ? (int) $alvo->destinatario_id : null, (string) $alvo->destinatario_nome, $r->ip(), $hash);
            return ['resultado' => $res];
        });
    }

    /** DANFE de conferência (mPDF) de nota manual ou do cadastro antigo, aberto pelo link sem login. */
    private function danfeManualPdf(array $d)
    {
        $html = view('suprimentos.danfe_manual', $d)->render();
        $dir = storage_path('app/mpdf'); if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $mpdf = new \Mpdf\Mpdf(['format' => 'A4', 'margin_left' => 8, 'margin_right' => 8, 'margin_top' => 8, 'margin_bottom' => 12, 'tempDir' => $dir]);
        $leg = !empty($d['legado']);
        $mpdf->SetTitle('DANFE manual – NF ' . $d['nota']->numero);
        $mpdf->SetWatermarkText($leg ? 'CADASTRO ANTIGO' : 'LANÇAMENTO MANUAL', 0.07);
        $mpdf->showWatermarkText = true;
        $mpdf->SetFooter('NF ' . $d['nota']->numero . ' · ' . ($leg ? 'cadastro antigo' : 'lançamento manual') . '||Página {PAGENO}/{nbpg}');
        $mpdf->WriteHTML($html);
        return response($mpdf->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="danfe-manual-' . preg_replace('/\W+/', '', (string) $d['nota']->numero) . '.pdf"', 'X-Robots-Tag' => 'noindex']);
    }

    /** Pelo link: decide várias notas do mesmo lote de uma vez, com uma única senha do diretor. */
    public function publicoDecidirLote(Request $r, string $token)
    {
        return $this->json(function () use ($r, $token) {
            [$db, $hash, $itens] = $this->lote($token);
            $pedidas = array_map('intval', (array) $r->input('ids', []));
            $ids = []; $dest = null;
            foreach ($itens as $i) {
                if (in_array((int) $i['a']->id, $pedidas, true)) { $ids[] = (int) $i['a']->id; $dest = $dest ?: $i['a']->destinatario_id; }
            }
            if (!$ids) { throw new TerrenoException('Nenhuma das notas marcadas pertence a este link.', 404); }
            SupAutorizacao::confirmarSenha($dest ? (int) $dest : null, (string) $r->input('senha'), 0);
            $nome = (string) ($itens[0]['a']->destinatario_nome ?? 'Destinatário do link');
            return SupAutorizacao::decidirLote($db, $ids, $r->input('decisao') === 'RECUSADA' ? 'RECUSADA' : 'APROVADA', $r->input('motivo'), 'LINK', $dest ? (int) $dest : null, $nome, $r->ip(), $hash);
        });
    }

    public function publicoDanfe(Request $r, string $token, $aid)
    {
        try {
            [$db, $hash, $itens] = $this->lote($token);
            $nota = null;
            foreach ($itens as $i) { if ((int) $i['a']->id === (int) $aid) { $nota = $i['nota']; } }
            if ($nota && (!empty($nota->legado) || ($nota->origem ?? '') === 'MANUAL')) {
                // nota manual ou do cadastro antigo: não há XML, então sai o DANFE de conferência marcado como tal
                return $this->danfeManualPdf(SupAutorizacao::danfeDados($db, $nota));
            }
            if (!$nota || !$nota->xml_caminho || !Storage::disk('local')->exists($nota->xml_caminho)) { throw new TerrenoException('Esta nota não tem XML guardado para o DANFE.', 404); }
            $c = Storage::disk('local')->get($nota->xml_caminho);
            if (hash('sha256', $c) !== $nota->xml_hash) { throw new TerrenoException('O XML guardado não confere com o SHA-256 registrado.', 409); }
            $x = app(SupNotaService::class)->raizNfe($c);
        } catch (TerrenoException $e) {
            return $this->paginaErro($e->getMessage(), $e->getCode() >= 400 ? $e->getCode() : 404);
        }
        return response()->view('suprimentos.danfe', ['x' => $x])->header('X-Robots-Tag', 'noindex');
    }
}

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

    private function exigirAcesso(): void
    {
        abort_unless(SupPermissao::pode('solicitar_autorizacao') || SupPermissao::pode('autorizar_pagamento') || SupPermissao::pode('configurar_autorizacao'), 403, 'Você não tem permissão para esta tela. Peça ao administrador para liberar em Permissões (seção Recebimento e notas).');
    }

    /** Tela de autorizações do sistema: só a moldura; a lista vem por AJAX (autorizacoesDados), já filtrada. */
    public function index()
    {
        $db = $this->db();
        $this->exigirAcesso();
        $disp = SupAutorizacao::disponivel($db);
        return view('suprimentos.autorizacoes', [
            'disponivel' => $disp, 'param' => $disp ? SupAutorizacao::parametroLigado($db) : false,
            'podeDecidir' => SupPermissao::pode('autorizar_pagamento'), 'podeSolicitar' => SupPermissao::pode('solicitar_autorizacao'), 'podeConfigurar' => SupPermissao::pode('configurar_autorizacao'),
            'emps' => $disp ? $db->table('emp_empreendimentos')->whereIn('id', $db->table('sup_autorizacoes')->select('emp_id')->distinct())->orderBy('codigo')->get(['id', 'codigo', 'nome']) : collect(),
        ]);
    }

    /** Lista filtrada (JSON): sit=PENDENTE,VENCIDA..., q, de, ate, emp. Devolve também a contagem por situação. */
    public function dados(Request $r)
    {
        return $this->json(function () use ($r) {
            $db = $this->db();
            $this->exigirAcesso();
            if (!SupAutorizacao::disponivel($db)) { return ['linhas' => [], 'contagem' => [], 'total' => 0]; }
            $agora = now()->format('Y-m-d H:i:s');
            $sitExpr = "CASE WHEN situacao = 'PENDENTE' AND expira_em < '" . $agora . "' THEN 'VENCIDA' ELSE situacao END";
            $contagem = ['PENDENTE' => 0, 'APROVADA' => 0, 'RECUSADA' => 0, 'VENCIDA' => 0, 'CANCELADA' => 0];
            foreach ($db->table('sup_autorizacoes')->selectRaw($sitExpr . ' as s, count(*) as c')->groupByRaw($sitExpr)->get() as $c) { $contagem[$c->s] = (int) $c->c; }
            $q = $db->table('sup_autorizacoes')->selectRaw('sup_autorizacoes.*, ' . $sitExpr . ' as sit_calc');
            $sits = array_values(array_intersect(array_map('trim', explode(',', (string) $r->input('sit', 'PENDENTE'))), array_keys($contagem)));
            if ($sits) { $q->whereRaw($sitExpr . ' in (' . implode(',', array_fill(0, count($sits), '?')) . ')', $sits); }
            if ($r->filled('emp')) { $q->where('emp_id', (int) $r->input('emp')); }
            if ($r->filled('de')) { $q->where('solicitada_em', '>=', substr((string) $r->input('de'), 0, 10) . ' 00:00:00'); }
            if ($r->filled('ate')) { $q->where('solicitada_em', '<=', substr((string) $r->input('ate'), 0, 10) . ' 23:59:59'); }
            $q->orderByRaw("FIELD(situacao,'PENDENTE','APROVADA','RECUSADA','CANCELADA')")->orderByDesc('id');
            $busca = mb_strtolower(trim((string) $r->input('q')));
            $emps = $db->table('emp_empreendimentos')->get(['id', 'codigo', 'nome'])->keyBy('id');
            $linhas = [];
            $regs = $q->limit(400)->get();
            // Notas em lote (sem montar o DANFE de cada uma): sup_notas de uma vez e, do cadastro antigo, só nfc + fornecedor.
            $ids = $regs->pluck('nota_id')->map(fn ($v) => (int) $v)->unique();
            $novas = $ids->filter(fn ($v) => !SupAutorizacao::ehLegado($v) && !SupAutorizacao::ehContrato($v) && !SupAutorizacao::ehManual($v))->values()->all();
            $notas = $novas ? $db->table('sup_notas')->whereIn('id', $novas)->get()->keyBy('id')->all() : [];
            foreach ($ids->filter(fn ($v) => SupAutorizacao::ehManual($v)) as $v) {   // títulos lançados direto no Financeiro
                $nt = SupAutorizacao::nota($db, (int) ($regs->firstWhere('nota_id', $v)->emp_id ?? 0), $v);
                if ($nt) { $notas[$v] = $nt; }
            }
            foreach ($ids->filter(fn ($v) => SupAutorizacao::ehContrato($v)) as $v) {   // medições/parcelas de contrato
                $nc = SupAutorizacao::nota($db, 0, $v);
                if ($nc) { $notas[$v] = $nc; }
            }
            $velhas = $ids->filter(fn ($v) => SupAutorizacao::ehLegado($v))->map(fn ($v) => $v - SupAutorizacao::LEGADO)->values()->all();
            if ($velhas) {
                $nfc = $db->table('nfc')->whereIn('Id', $velhas)->get(['Id', 'nr_nota', 'nr_serie', 'id_fornecedor', 'dt_emissao', 'vl_total'])->keyBy('Id');
                $forn = $db->table('cli')->whereIn('Cod', $nfc->pluck('id_fornecedor')->filter()->unique()->all() ?: [0])->pluck('Razao', 'Cod')->all();
                foreach ($nfc as $f) {
                    $notas[SupAutorizacao::LEGADO + (int) $f->Id] = (object) ['numero' => (string) $f->nr_nota, 'serie' => $f->nr_serie, 'fornecedor_nome' => trim((string) ($forn[$f->id_fornecedor] ?? '')), 'emissao' => $f->dt_emissao, 'valor_total' => (float) $f->vl_total];
                }
            }
            foreach ($regs as $a) {
                $n = $notas[(int) $a->nota_id] ?? null;
                if (!$n) { continue; }
                $e = $emps[$a->emp_id] ?? null;
                $l = [
                    'id' => (int) $a->id, 'sit' => $a->sit_calc, 'nota_id' => (int) $a->nota_id, 'numero' => $n->numero . ($n->serie ? '/' . $n->serie : ''), 'rotulo' => SupAutorizacao::rotuloNota($n), 'fornecedor' => (string) $n->fornecedor_nome,
                    'valor' => (float) $n->valor_total, 'emissao' => $n->emissao, 'emp' => $e ? trim($e->codigo . ' ' . $e->nome) : '', 'emp_id' => (int) $a->emp_id,
                    'sol_por' => $a->solicitada_por, 'sol_em' => $a->solicitada_em, 'dest' => $a->destinatario_nome, 'expira' => $a->expira_em,
                    'dec_por' => $a->decidida_por, 'dec_em' => $a->decidida_em, 'via' => $a->decidida_via, 'codigo' => $a->codigo, 'motivo' => $a->motivo,
                ];
                if ($busca !== '' && mb_strpos(mb_strtolower(implode(' ', [$l['numero'], $l['fornecedor'], $l['emp'], $l['sol_por'], $l['dest'], $l['codigo']])), $busca) === false) { continue; }
                $linhas[] = $l;
            }
            return ['linhas' => $linhas, 'contagem' => $contagem, 'total' => count($linhas), 'param' => SupAutorizacao::parametroLigado($db)];
        });
    }

    /** Conteúdo do detalhe de uma autorização (HTML das seções), carregado só quando a pessoa abre. */
    public function detalhe($aid)
    {
        return $this->json(function () use ($aid) {
            $db = $this->db();
            $this->exigirAcesso();
            $a = $db->table('sup_autorizacoes')->where('id', (int) $aid)->first();
            if (!$a || !SupPermissao::podeEmp((int) $a->emp_id)) { throw new TerrenoException('Autorização não encontrada.', 404); }
            $n = SupAutorizacao::nota($db, (int) $a->emp_id, (int) $a->nota_id);
            if (!$n) { throw new TerrenoException('Nota não encontrada.', 404); }
            $detalhe = SupAutorizacao::detalhe($db, $n);
            $temXml = (bool) $n->xml_caminho;
            $semXml = !$temXml && (!empty($n->legado) || ($n->origem ?? '') === 'MANUAL');
            $ehContrato = ($n->origem ?? '') === 'CONTRATO';
            $urlDanfe = route('sup.nota.danfe.lancada', [$a->emp_id, $a->nota_id]);
            $html = view('suprimentos._autorizacao_resumo_secoes', compact('n', 'detalhe', 'temXml', 'semXml', 'urlDanfe', 'ehContrato'))->render();
            return ['html' => $html];
        });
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

    /**
     * Títulos marcados no Financeiro (fluxo.N) -> [empreendimento, ids de nota da autorização]. Resolve cada título para a nota do plano, a
     * medição de contrato, a nota do cadastro antigo ou, se foi lançado direto no Financeiro, para o próprio título (MANUAL + N).
     * @return array{0: int, 1: int[]}
     */
    private function resolverTitulos($db, array $ns): array
    {
        $ns = array_slice(array_values(array_unique(array_filter(array_map('intval', $ns)))), 0, 60);
        if (!$ns) { throw new TerrenoException('Marque na grade os títulos que vão para autorização.'); }
        if (!SupAutorizacao::disponivel($db)) { throw new TerrenoException('As tabelas de autorização ainda não foram criadas nesta empresa.'); }
        $ids = [];
        $emps = [];
        $semEmp = [];   // título => rótulo, dos que não acharam empreendimento pelo centro de custo
        foreach ($ns as $n) {
            $f = $db->table('fluxo')->where('N', $n)->first();
            if (!$f) { throw new TerrenoException('Título ' . $n . ' não encontrado.', 404); }
            $rot = 'Título ' . (trim((string) $f->Dpl) !== '' ? $f->Dpl : $n);
            if ((float) $f->Valor >= 0) { throw new TerrenoException($rot . ' é um crédito: só débitos (pagamentos) precisam de autorização.'); }
            if (!empty($f->DataPagto)) { throw new TerrenoException($rot . ' já está baixado.'); }
            $nid = null; $emp = null;
            $pl = $db->table('sup_nota_parcelas as p')->join('sup_notas as nt', 'nt.id', '=', 'p.nota_id')->where('p.fluxo_n', $n)->where('nt.situacao', 'LANCADA')->first(['nt.id', 'nt.emp_id']);
            if ($pl) { $nid = (int) $pl->id; $emp = (int) $pl->emp_id; }
            if (!$nid) {
                $ct = $db->table('sup_contrato_parcelas as p')->join('sup_contratos as c', 'c.id', '=', 'p.contrato_id')->where('p.fluxo_n', $n)->first(['p.id', 'c.emp_id']);
                if ($ct) { $nid = SupAutorizacao::CONTRATO + (int) $ct->id; $emp = (int) $ct->emp_id; }
            }
            if (!$nid) {
                $e = $f->CodCa ? $db->table('emp_empreendimentos')->where('ca_cod', $f->CodCa)->value('id') : null;
                if (!$e) { $semEmp[$n] = $rot; continue; }   // centro de custo sem empreendimento: usa o empreendimento dos demais títulos marcados
                $emp = (int) $e;
                $nid = (!empty($f->id_nfc) && SupAutorizacao::nota($db, $emp, SupAutorizacao::LEGADO + (int) $f->id_nfc)) ? SupAutorizacao::LEGADO + (int) $f->id_nfc : SupAutorizacao::MANUAL + $n;
            }
            abort_unless(SupPermissao::podeEmp($emp), 403, 'Você não tem permissão neste empreendimento.');
            $emps[$emp] = true; $ids[$nid] = true;
        }
        if ($semEmp) {
            // sem empreendimento pelo centro de custo: usa o dos outros títulos marcados ou, se não houver, o primeiro empreendimento que a pessoa pode acessar
            $emp = $emps ? (int) array_key_first($emps) : 0;
            if (!$emp) {
                foreach ($db->table('emp_empreendimentos')->orderBy('id')->pluck('id') as $eid) { if (SupPermissao::podeEmp((int) $eid)) { $emp = (int) $eid; break; } }
            }
            if (!$emp) { throw new TerrenoException('Não há empreendimento liberado para você nesta empresa.'); }
            $emps[$emp] = true;
            foreach (array_keys($semEmp) as $n) { $ids[SupAutorizacao::MANUAL + (int) $n] = true; }
        }
        if (count($emps) > 1) { throw new TerrenoException('Os títulos marcados são de empreendimentos diferentes. Marque os de um empreendimento por vez.'); }
        return [(int) array_key_first($emps), array_keys($ids)];
    }

    /** Pedido de autorização a partir do Financeiro: título(s) marcado(s) -> link ao diretor (via=link) ou folha para assinar (via=papel). */
    public function solicitarTitulos(Request $r)
    {
        $res = $this->json(function () use ($r) {
            SupPermissao::exigir('solicitar_autorizacao');
            [$emp, $ids] = $this->resolverTitulos($this->db(), (array) $r->input('ns', []));
            return ['emp' => $emp, 'ids' => $ids];
        });
        $d = $res->getData(true);
        if (empty($d['ok'])) { return $res; }
        $r->merge(['nota_ids' => $d['ids']]);
        return $r->input('via') === 'papel' ? $this->imprimirAssinar($r, $d['emp']) : $this->solicitar($r, $d['emp']);
    }

    /** Autorização por impressão: registra as notas como autorizadas em papel e devolve o endereço do PDF com as folhas para o diretor assinar. */
    public function imprimirAssinar(Request $r, $id)
    {
        return $this->json(function () use ($r, $id) {
            SupPermissao::exigir('solicitar_autorizacao');
            abort_unless(SupPermissao::podeEmp((int) $id), 403);
            $db = $this->db();
            $dir = (int) $r->input('diretor_id');
            $temPerm = $db->table('sup_permissoes')->where('acao', 'autorizar_pagamento')->where('usuario_id', $dir)->exists();
            $u = $temPerm ? DB::connection(config('database.default'))->table('users')->where('id', $dir)->first(['id', 'name', 'email']) : null;
            if (!$u) { throw new TerrenoException('Escolha o diretor que vai assinar (precisa ter a permissão "autorizar pagamento" nesta empresa).'); }
            $ids = SupAutorizacao::registrarImpressa($db, (int) $id, (array) $r->input('nota_ids', []), ['id' => (int) $u->id, 'nome' => $u->name, 'email' => $u->email], ['id' => Auth::id(), 'nome' => (string) Auth::user()->name]);
            $notas = [];
            foreach ($db->table('sup_autorizacoes')->whereIn('id', $ids)->orderBy('id')->get(['nota_id']) as $x) {
                $n = SupAutorizacao::nota($db, (int) $id, (int) $x->nota_id);
                if ($n) { $notas[] = ['rotulo' => SupAutorizacao::rotuloNota($n), 'fornecedor' => (string) $n->fornecedor_nome, 'total' => (float) $n->valor_total]; }
            }
            return ['url' => url('/suprimentos/' . (int) $id . '/autorizacoes/folhas?aids=' . implode(',', $ids)), 'qtd' => count($ids), 'diretor' => $u->name, 'notas' => $notas];
        });
    }

    /** Folha assinada de volta: a autorização pendente por impressão passa a aprovada (libera o pagamento). */
    public function assinada(Request $r, $aid)
    {
        return $this->json(function () use ($r, $aid) {
            SupPermissao::exigir('solicitar_autorizacao');
            $db = $this->db();
            $a = $db->table('sup_autorizacoes')->where('id', (int) $aid)->first();
            if (!$a || !SupPermissao::podeEmp((int) $a->emp_id)) { throw new TerrenoException('Autorização não encontrada.', 404); }
            return ['resultado' => SupAutorizacao::registrarAssinada($db, (int) $aid, Auth::id(), (string) Auth::user()->name, $r->ip(), (string) $r->input('obs'))];
        });
    }

    /** PDF das folhas de autorização por impressão (uma por autorização registrada). */
    public function folhas(Request $r, $id)
    {
        abort_unless((SupPermissao::pode('solicitar_autorizacao') || SupPermissao::pode('autorizar_pagamento')) && SupPermissao::podeEmp((int) $id), 403, 'Você não tem permissão para imprimir a autorização.');
        $db = $this->db();
        $aids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $r->query('aids')))))), 0, 60);
        $folhas = [];
        foreach ($db->table('sup_autorizacoes')->whereIn('id', $aids ?: [0])->where('emp_id', (int) $id)->orderBy('id')->get() as $a) {
            $nota = SupAutorizacao::nota($db, (int) $id, (int) $a->nota_id);
            if ($nota) { $folhas[] = ['nota' => $nota, 'det' => SupAutorizacao::detalhe($db, $nota), 'aut' => $a]; }
        }
        abort_unless($folhas, 404);
        return $this->autorizacaoPdf($folhas, 'autorizacoes-de-pagamento.pdf', 'Autorizações de pagamento (' . count($folhas) . ')');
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

    /** Autorização(ões) de pagamento em PDF (mPDF); mais de uma sai 4 por folha. */
    private function autorizacaoPdf(array $folhas, string $arquivo, string $titulo)
    {
        $html = view('suprimentos.autorizacao_pdf', ['folhas' => $folhas, 'por' => (int) request()->query('por')])->render();

        return \App\Support\PdfSaida::html($html, $arquivo, $titulo, ['margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 10, 'shrink_tables_to_fit' => 0]);
    }

    /** Autorização de pagamento para imprimir (com ou sem aprovação digital). */
    public function imprimir($id, $nid)
    {
        abort_unless((SupPermissao::pode('solicitar_autorizacao') || SupPermissao::pode('autorizar_pagamento')) && SupPermissao::podeEmp((int) $id), 403, 'Você não tem permissão para imprimir a autorização. Peça ao administrador para liberar em Permissões.');
        $db = $this->db();
        $nota = SupAutorizacao::nota($db, (int) $id, (int) $nid);
        abort_unless($nota, 404);
        $ult = SupAutorizacao::disponivel($db) ? ($db->table('sup_autorizacoes')->where('nota_id', $nota->id)->whereIn('situacao', ['APROVADA', 'PENDENTE', 'RECUSADA'])->orderByRaw("FIELD(situacao,'APROVADA','PENDENTE','RECUSADA')")->orderByDesc('id')->first()) : null;
        return $this->autorizacaoPdf([['nota' => $nota, 'det' => SupAutorizacao::detalhe($db, $nota), 'aut' => $ult]], 'autorizacao-nf-' . preg_replace('/\W+/', '', (string) $nota->numero) . '.pdf', 'Autorização de pagamento – NF ' . $nota->numero);
    }

    /** Imprime de uma vez as autorizações dos títulos escolhidos no Financeiro (fluxo.N), uma folha por nota, para anexar ao fechamento de caixa. */
    public function imprimirLote(Request $r)
    {
        abort_unless(SupPermissao::pode('solicitar_autorizacao') || SupPermissao::pode('autorizar_pagamento'), 403, 'Você não tem permissão para imprimir a autorização. Peça ao administrador para liberar em Permissões (seção Recebimento e notas).');
        $db = $this->db();
        $ns = array_slice(array_values(array_unique(array_filter(array_map('intval', (array) $r->input('ns', []))))), 0, 120);
        if (!$ns || !SupAutorizacao::disponivel($db)) { return $this->paginaErro('Nenhum título selecionado.', 404); }
        $notas = [];   // nota_id => emp_id
        foreach ($db->table('sup_nota_parcelas as p')->join('sup_notas as n', 'n.id', '=', 'p.nota_id')->whereIn('p.fluxo_n', $ns)->where('n.situacao', 'LANCADA')->get(['n.id', 'n.emp_id']) as $l) { $notas[(int) $l->id] = (int) $l->emp_id; }
        foreach ($db->table('sup_contrato_parcelas as p')->join('sup_contratos as c', 'c.id', '=', 'p.contrato_id')->whereIn('p.fluxo_n', $ns)->get(['p.id', 'c.emp_id']) as $l) { $notas[SupAutorizacao::CONTRATO + (int) $l->id] = (int) $l->emp_id; }   // medições/parcelas de contrato
        $velhas = $db->table('fluxo')->whereIn('N', $ns)->whereNotNull('id_nfc')->pluck('id_nfc')->map(fn ($v) => SupAutorizacao::LEGADO + (int) $v)->all();
        if ($velhas) {
            foreach ($db->table('sup_autorizacoes')->whereIn('nota_id', $velhas)->get(['nota_id', 'emp_id']) as $l) { $notas[(int) $l->nota_id] = (int) $l->emp_id; }
        }
        foreach ($db->table('sup_autorizacoes')->whereIn('nota_id', array_map(fn ($v) => SupAutorizacao::MANUAL + $v, $ns))->get(['nota_id', 'emp_id']) as $l) { $notas[(int) $l->nota_id] = (int) $l->emp_id; }   // títulos lançados direto no Financeiro
        $folhas = [];
        foreach ($notas as $nid => $emp) {
            if (!SupPermissao::podeEmp($emp)) { continue; }
            $nota = SupAutorizacao::nota($db, $emp, $nid);
            if (!$nota) { continue; }
            $ult = $db->table('sup_autorizacoes')->where('nota_id', $nota->id)->whereIn('situacao', ['APROVADA', 'PENDENTE', 'RECUSADA'])->orderByRaw("FIELD(situacao,'APROVADA','PENDENTE','RECUSADA')")->orderByDesc('id')->first();
            $folhas[] = ['nota' => $nota, 'det' => SupAutorizacao::detalhe($db, $nota), 'aut' => $ult];
        }
        // cupons fiscais enviados pelo celular e já lançados: mesma folha, sem pedido nem solicitação
        try {
            if (\Illuminate\Support\Facades\Schema::connection($db->getName())->hasTable('sup_cupons')) {
                foreach ($db->table('sup_cupons')->whereIn('fluxo_n', $ns)->where('situacao', 'LANCADO')->orderBy('fluxo_n')->get() as $cp) {
                    if (isset($notas[SupAutorizacao::MANUAL + (int) $cp->fluxo_n])) { continue; }   // o título já saiu com a folha do pedido de autorização
                    if (!SupPermissao::podeEmp((int) $cp->emp_id)) { continue; }
                    $f = SupAutorizacao::cupomFolha($db, $cp);
                    if ($f) { $folhas[] = $f; }
                }
            }
        } catch (\Throwable $e) { report($e); }
        if (!$folhas) { return $this->paginaErro('Os títulos marcados não são de notas de compra nem de medições/parcelas de contrato do Suprimentos (lançamentos manuais, ou notas ainda não lançadas, não têm folha de autorização). Marque outros títulos e tente de novo.', 404); }
        return $this->autorizacaoPdf($folhas, 'autorizacoes-de-pagamento.pdf', 'Autorizações de pagamento (' . count($folhas) . ')');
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
        return \App\Support\PdfSaida::danfeXml($x);
    }
}

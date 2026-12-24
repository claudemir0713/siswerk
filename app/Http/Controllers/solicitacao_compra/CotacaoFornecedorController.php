<?php

namespace App\Http\Controllers\solicitacao_compra;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cotacao para os fornecedores: folha em PDF (mPDF), planilha Excel e link publico de preenchimento.
 * As telas logadas usam a base da sessao; o link publico leva a base dentro do token ({base}.{id}.{segredo}, so o hash fica guardado).
 */
class CotacaoFornecedorController extends Controller
{
    private function conexao()
    {
        return session()->has('base') ? session('base') : config('database.default');
    }

    private function idsDe(Request $r, $id): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $r->query('ids', $id))))));
        return $ids ?: [(int) $id];
    }

    /** Itens em aberto das solicitacoes + cabecalho. Mesma regra da tela de cotacao. */
    private function carregar(string $conexao, array $ids): array
    {
        $db = DB::connection($conexao);
        $sols = [];
        $itens = collect();
        foreach ($ids as $sid) {
            $s = $db->table('solicitacao_compras')->where('id', $sid)->first(['id', 'nr_solicitacao', 'id_centro_custo', 'data_necessidade', 'status']);
            if (!$s || in_array($s->status, ['PEDIDO GERADO', 'CANCELADO'], true)) {
                continue;
            }
            $sols[] = $s;
            foreach ($db->table('solicitacao_compra_items')->where('solicitacao_compra_id', $sid)->where('quantidade_saldo', '>', 0)->orderBy('id')->get(['id', 'descricao', 'und', 'quantidade_saldo']) as $it) {
                $it->nr = $s->nr_solicitacao;
                $itens->push($it);
            }
        }
        $obra = $sols ? $db->table('ca')->whereIn('Cod', array_unique(array_map(function ($x) { return $x->id_centro_custo; }, $sols)))->pluck('Ca')->implode(' · ') : '';
        $empresa = $db->table('empresa')->orderBy('id')->first();
        return compact('sols', 'itens', 'obra', 'empresa');
    }

    private function fornecedoresDe(string $conexao, Request $r): array
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $r->query('forn', '')))));
        if (!$ids) {
            return [];
        }
        $nomes = DB::connection($conexao)->table('cli')->whereIn('Cod', $ids)->pluck('Razao', 'Cod');
        $out = [];
        foreach ($ids as $i) {
            $out[] = $nomes[$i] ?? ('Fornecedor ' . $i);
        }
        return array_slice($out, 0, 6);
    }

    private function titulo(array $d): string
    {
        $nrs = collect($d['sols'])->pluck('nr_solicitacao')->implode(', ');
        return 'Cotação · Solicitação ' . $nrs;
    }

    private function renderPdf(array $d, ?string $forn): string
    {
        $logo = public_path('img/logo.png');
        $d['logoPathPdf'] = file_exists($logo) ? 'file:///' . str_replace('\\', '/', $logo) : null;
        $d['titulo'] = $this->titulo($d);
        $d['fornecedor'] = $forn;
        $html = view('solicitacao_compra.cotacao_pdf', $d)->render();
        $mpdf = new \Mpdf\Mpdf(['mode' => 'utf-8', 'format' => 'A4', 'orientation' => 'P', 'margin_left' => 8, 'margin_right' => 8, 'margin_top' => 8, 'margin_bottom' => 15, 'default_font' => 'dejavusans']);
        $mpdf->SetTitle($d['titulo']);
        $mpdf->SetHTMLFooter('<table width="100%" style="border-top:1px solid #ccc;font-size:8px;color:#666;padding-top:4px"><tr><td width="50%">Gerado em: ' . date('d/m/Y H:i:s') . '</td><td width="50%" style="text-align:right">Pagina {PAGENO} de {nbpg}</td></tr></table>');
        $mpdf->WriteHTML($html);
        return $mpdf->Output('x.pdf', 'S');
    }

    private function renderXlsx(array $d, ?string $forn): string
    {
        $ss = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sh = $ss->getActiveSheet();
        $sh->setTitle('Cotacao');
        $sh->setCellValue('A1', $this->titulo($d));
        $sh->setCellValue('A2', ($d['empresa']->razao ?? '') . ($d['obra'] ? ' · ' . $d['obra'] : ''));
        $sh->setCellValue('A3', ($forn ? 'Fornecedor: ' . $forn . ' · ' : '') . 'Informe o preço unitário (R$) de cada item na última coluna.');
        if (!$forn) {
            $sh->setCellValue('A4', 'Fornecedor:');
            $sh->getStyle('A4')->getFont()->setBold(true);
            $sh->mergeCells('B4:E4');
            $sh->getStyle('B4:E4')->getBorders()->getBottom()->setBorderStyle('thin');
        }
        $cab = ['Cód.', 'Item', 'Und', 'Qtd', 'Preço unit. (R$)'];
        foreach ($cab as $i => $t) {
            $sh->setCellValueByColumnAndRow($i + 1, 5, $t);
        }
        $l = 6;
        foreach ($d['itens'] as $it) {
            $sh->setCellValueByColumnAndRow(1, $l, (int) $it->id);
            $sh->setCellValueByColumnAndRow(2, $l, $it->descricao);
            $sh->setCellValueByColumnAndRow(3, $l, $it->und);
            $sh->setCellValueByColumnAndRow(4, $l, (float) $it->quantidade_saldo);
            $l++;
        }
        $sh->getStyle('A5:E5')->getFont()->setBold(true);
        $sh->getStyle('A5:E5')->getFill()->setFillType('solid')->getStartColor()->setRGB('E8EEF7');
        $sh->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        if ($l > 6) {
            $sh->getStyle('A5:E' . ($l - 1))->getBorders()->getAllBorders()->setBorderStyle('thin');
            $sh->getStyle('E6:E' . ($l - 1))->getNumberFormat()->setFormatCode('#,##0.00');
        }
        foreach (['A' => 8, 'B' => 55, 'C' => 8, 'D' => 12, 'E' => 22] as $c => $w) {
            $sh->getColumnDimension($c)->setWidth($w);
        }
        if (!$forn) {
            $sh->setCellValue('A' . ($l + 1), 'Os preços informados são:  (   ) COM CBS/IPI incluso     (   ) SEM CBS/IPI (será acrescentado)');
            $sh->getStyle('A' . ($l + 1))->getFont()->setBold(true);
            $sh->setCellValue('A' . ($l + 2), 'Frete:  (   ) COM frete  Valor R$ ____________     (   ) SEM frete');
            $sh->setCellValue('A' . ($l + 4), 'Atenção: o frete será rateado entre os itens (proporcional ao valor) e faz parte do custo de cada produto.');
            $sh->setCellValue('A' . ($l + 5), 'Se não for informado CBS/IPI nem frete, o preço unitário informado será considerado o valor final que a empresa vai pagar (impostos e frete inclusos).');
            $sh->getStyle('A' . ($l + 4) . ':A' . ($l + 5))->getFont()->setItalic(true);
            $sh->getStyle('A' . ($l + 2))->getFont()->setBold(true);
        }
        $sh->freezePane('A6');
        ob_start();
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($ss))->save('php://output');
        return ob_get_clean();
    }

    /** Uma folha por fornecedor (um fornecedor nao ve o outro): 1 = arquivo direto; varios = ZIP; nenhum = folha em branco. */
    private function entregar(Request $r, $id, string $ext, callable $gerar, string $mime)
    {
        $conexao = $this->conexao();
        $d = $this->carregar($conexao, $this->idsDe($r, $id));
        if (!$d['sols']) {
            return redirect()->route('solicitacaoCompra.index')->with('error', 'Nenhuma solicitacao aberta para cotar.');
        }
        $forn = $this->fornecedoresDe($conexao, $r);
        $base = 'cotacao-' . $d['sols'][0]->id;
        if (count($forn) <= 1) {
            $nome = $base . ($forn ? '-' . Str::slug($forn[0]) : '') . '.' . $ext;
            return response($gerar($d, $forn[0] ?? null), 200)->header('Content-Type', $mime)->header('Content-Disposition', ($ext === 'pdf' ? 'inline' : 'attachment') . '; filename="' . $nome . '"');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'cot');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::OVERWRITE);
        foreach ($forn as $k => $f) {
            $zip->addFromString($base . '-' . ($k + 1) . '-' . Str::slug($f) . '.' . $ext, $gerar($d, $f));
        }
        $zip->close();
        return response()->download($tmp, $base . '-' . $ext . '.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend(true);
    }

    public function pdf(Request $r, $id)
    {
        return $this->entregar($r, $id, 'pdf', function ($d, $f) { return $this->renderPdf($d, $f); }, 'application/pdf');
    }

    public function excel(Request $r, $id)
    {
        return $this->entregar($r, $id, 'xlsx', function ($d, $f) { return $this->renderXlsx($d, $f); }, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    /** Cria o link do fornecedor (um por fornecedor da cotacao). */
    public function criarLink(Request $r, $id)
    {
        $conexao = $this->conexao();
        $ids = $this->idsDe($r, $id);
        $d = $this->carregar($conexao, $ids);
        if (!$d['sols']) {
            return response()->json(['type' => 'warning', 'title' => 'Atenção', 'html' => 'Nenhuma solicitação aberta para cotar.'], 422);
        }
        $fid = (int) $r->input('fornecedor_id');
        $forn = $fid ? DB::connection($conexao)->table('cli')->where('Cod', $fid)->first(['Cod', 'Razao', 'Email', 'Fone']) : null;
        if (!$forn) {
            return response()->json(['type' => 'warning', 'title' => 'Atenção', 'html' => 'Escolha o fornecedor antes de gerar o link.'], 422);
        }
        $segredo = Str::random(40);
        $solIds = implode(',', array_map(function ($s) { return $s->id; }, $d['sols']));
        // um unico link por fornecedor em cada cotacao: se ja existe, so troca o segredo (o link antigo deixa de valer; respostas ficam)
        $linhasForn = DB::connection($conexao)->table('solicitacao_cotacao_links')->where('solicitacao_ids', $solIds)->where('fornecedor_id', $forn->Cod)->get();
        $idMantido = $this->mantidos($linhasForn)[(string) $forn->Cod] ?? null;
        $existente = $idMantido ? $linhasForn->firstWhere('id', $idMantido) : null;
        if ($existente && !$r->boolean('confirmar')) {
            return response()->json(['type' => 'existe', 'fornecedor' => $forn->Razao, 'respondido' => (bool) $existente->respondido_em, 'gerado' => $existente->created_at ? date('d/m/Y H:i', strtotime($existente->created_at)) : '']);
        }
        if ($existente) {
            $lid = $existente->id;
            DB::connection($conexao)->table('solicitacao_cotacao_links')->where('id', $lid)->update([
                'token_hash' => hash('sha256', $segredo),
                'expira_em' => now()->addDays(15),
                'usuario_id' => Auth::id(),
                'updated_at' => now(),
            ] + (property_exists($existente, 'aberto_vezes') ? ['aberto_primeira_em' => null, 'aberto_ultima_em' => null, 'aberto_vezes' => 0] : []) + (property_exists($existente, 'email_enviado_vezes') ? ['email_enviado_em' => null, 'email_enviado_para' => null, 'email_enviado_vezes' => 0] : []));
        } else {
            $lid = DB::connection($conexao)->table('solicitacao_cotacao_links')->insertGetId([
                'solicitacao_ids' => $solIds,
                'fornecedor_id' => $forn->Cod,
                'fornecedor_nome' => $forn->Razao,
                'token_hash' => hash('sha256', $segredo),
                'expira_em' => now()->addDays(15),
                'usuario_id' => Auth::id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $url = route('cotacaoFornecedor.form', ['token' => $conexao . '.' . $lid . '.' . $segredo]);
        $email = trim((string) $forn->Email);
        $fone = preg_replace('/\D/', '', (string) $forn->Fone);
        if ($fone !== '' && strlen($fone) <= 11) {
            $fone = '55' . $fone;
        }
        return response()->json([
            'type' => 'success', 'url' => $url, 'lid' => $lid, 'fornecedor' => $forn->Razao, 'validade' => now()->addDays(15)->format('d/m/Y'),
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '', 'fone' => strlen($fone) >= 12 ? $fone : '',
            'empresa' => (string) ($d['empresa']->razao ?? ''), 'obra' => $d['obra'],
        ]);
    }

    /** Manda o link por e-mail para o e-mail cadastrado do fornecedor. */
    public function enviarLinkEmail(Request $r, $id)
    {
        $url = (string) $r->input('url');
        $lid = (int) $r->input('lid');
        $conexao = $this->conexao();
        $link = DB::connection($conexao)->table('solicitacao_cotacao_links')->where('id', $lid)->first();
        $forn = $link ? DB::connection($conexao)->table('cli')->where('Cod', $link->fornecedor_id)->first(['Email']) : null;
        $email = $forn ? trim((string) $forn->Email) : '';
        $outro = trim((string) $r->input('email'));   // endereço digitado na tela (ex.: para testar como o e-mail chega)
        if ($outro !== '' && filter_var($outro, FILTER_VALIDATE_EMAIL)) $email = $outro;
        if (!$link || !filter_var($email, FILTER_VALIDATE_EMAIL) || strpos($url, '/cotacao-fornecedor/') === false) {
            return response()->json(['type' => 'warning', 'title' => 'Atenção', 'html' => 'Informe um e-mail válido.'], 422);
        }
        $d = $this->carregar($conexao, $this->idsDe($r, $id));
        $empresa = (string) ($d['empresa']->razao ?? '');
        $validade = date('d/m/Y', strtotime($link->expira_em));
        $fornecedor = trim((string) DB::connection($conexao)->table('cli')->where('Cod', $link->fornecedor_id)->value('Razao'));
        $dados = ['empresa' => $empresa, 'fornecedor' => $fornecedor, 'obra' => (string) $d['obra'], 'qtdItens' => $d['itens']->count(), 'validade' => $validade, 'url' => $url];
        $texto = "Olá, " . $fornecedor . "\n\n" . $empresa . " solicita sua cotação de preços" . ($dados['obra'] !== '' ? " para a obra " . $dados['obra'] : '') . ".\nAcesse o link, informe o preço unitário de cada item e envie:\n\n" . $url . "\n\nInforme se os preços são com ou sem CBS/IPI e se há frete.\nO link vale até " . $validade . ".";
        try {
            // E-mail em HTML com a logo embutida (anexo inline), para aparecer mesmo sem acesso ao nosso servidor.
            \Illuminate\Support\Facades\Mail::send([], [], function ($m) use ($email, $empresa, $dados, $texto) {
                $logo = $m->embed(public_path('img/logo-werk-branco.png'));
                $m->to($email)->subject('Solicitação de cotação - ' . $empresa);
                $m->html(view('email.cotacao_fornecedor', $dados + ['logo' => $logo])->render());
                $m->text($texto);
            });
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['type' => 'error', 'title' => 'Erro', 'html' => 'Não foi possível enviar o e-mail agora.'], 500);
        }
        $quando = now();
        try {
            if (property_exists($link, 'email_enviado_vezes')) {
                DB::connection($conexao)->table('solicitacao_cotacao_links')->where('id', $lid)->update([
                    'email_enviado_em' => $quando, 'email_enviado_para' => mb_substr($email, 0, 150),
                    'email_enviado_vezes' => DB::raw('COALESCE(email_enviado_vezes, 0) + 1'),
                ]);
            }
        } catch (\Throwable $e) {
            report($e); // o e-mail ja foi; o registro e acessorio
        }
        return response()->json(['type' => 'success', 'email' => $email, 'quando' => $quando->format('d/m/Y H:i')]);
    }

    /**
     * Regime do fornecedor para a CBS. REGULAR = gera credito (obrigado a CBS); SIMPLES / MEI = sem credito; ? = nao foi possivel saber.
     * O campo contribuinte_ibs do cadastro (marcado a mao) vale como correcao: marcado = REGULAR. Senao consulta o CNPJ (BrasilAPI) e guarda 30 dias.
     */
    public function regime(Request $r, $id)
    {
        $conexao = $this->conexao();
        $fid = (int) $r->query('forn');
        $cli = DB::connection($conexao)->table('cli')->where('Cod', $fid)->first();
        if (!$cli) {
            return response()->json(['regime' => '?', 'origem' => 'sem cadastro']);
        }
        if (isset($cli->contribuinte_ibs) && (int) $cli->contribuinte_ibs === 1) {
            return response()->json(['regime' => 'REGULAR', 'origem' => 'cadastro']);
        }
        $cnpj = preg_replace('/\D/', '', (string) ($cli->Cnpj ?? ''));
        if (strlen($cnpj) !== 14) {
            return response()->json(['regime' => '?', 'origem' => 'sem CNPJ no cadastro']);
        }
        $reg = \Illuminate\Support\Facades\Cache::get('cbs_regime_' . $cnpj);
        if (!$reg) {
            try {
                $resp = \Illuminate\Support\Facades\Http::timeout(8)->acceptJson()->get('https://brasilapi.com.br/api/cnpj/v1/' . $cnpj);
                if ($resp->ok()) {
                    $j = $resp->json();
                    $reg = !empty($j['opcao_pelo_mei']) ? 'MEI' : (!empty($j['opcao_pelo_simples']) ? 'SIMPLES' : 'REGULAR');
                    \Illuminate\Support\Facades\Cache::put('cbs_regime_' . $cnpj, $reg, now()->addDays(30));
                }
            } catch (\Throwable $e) {
                $reg = null;
            }
        }
        return response()->json(['regime' => $reg ?: '?', 'origem' => $reg ? 'consulta do CNPJ' : 'consulta indisponível']);
    }

    /** Em cada fornecedor mantem o link que ja tem resposta (o mais recente) ou, se nenhum respondeu, o mais recente. [fornecedor_id => id] */
    private function mantidos($rows): array
    {
        $m = [];
        foreach ($rows->sortByDesc('id') as $row) {
            $k = (string) $row->fornecedor_id;
            if (!isset($m[$k])) {
                $m[$k] = $row;
            } elseif ($row->respondido_em && !$m[$k]->respondido_em) {
                $m[$k] = $row;
            }
        }
        return array_map(function ($x) { return $x->id; }, $m);
    }

    /** Exclui os links duplicados (mesmo fornecedor), mantendo o que tem resposta ou o mais recente. */
    public function limparDuplicados(Request $r, $id)
    {
        $conexao = $this->conexao();
        $sols = implode(',', $this->idsDe($r, $id));
        $rows = DB::connection($conexao)->table('solicitacao_cotacao_links')->where('solicitacao_ids', $sols)->get();
        $manter = array_values($this->mantidos($rows));
        $apagar = $rows->pluck('id')->diff($manter)->values()->all();
        if ($apagar) {
            DB::connection($conexao)->table('solicitacao_cotacao_links')->whereIn('id', $apagar)->delete();
        }
        return response()->json(['type' => 'success', 'excluidos' => count($apagar)]);
    }

    /** Links ja gerados para estas solicitacoes (o link em si nao e guardado, so o hash: da para ver o estado, nao reabrir). */
    public function links(Request $r, $id)
    {
        $conexao = $this->conexao();
        $sols = implode(',', $this->idsDe($r, $id));
        $rows = DB::connection($conexao)->table('solicitacao_cotacao_links')->where('solicitacao_ids', $sols)->orderByDesc('id')->get();
        try {
            $nomes = DB::table('users')->whereIn('id', $rows->pluck('usuario_id')->filter()->unique()->all())->pluck('name', 'id');
        } catch (\Throwable $e) {
            $nomes = collect();
        }
        $out = [];
        $manter = $this->mantidos($rows);
        $duplicados = $rows->count() - count($manter);
        foreach ($rows as $row) {
            if (($manter[(string) $row->fornecedor_id] ?? null) !== $row->id) {
                continue; // duplicado: mostra so o que vale de cada fornecedor
            }
            $exp = $row->expira_em ? strtotime($row->expira_em) : null;
            $out[] = [
                'id' => $row->id,
                'fornecedor_id' => (string) $row->fornecedor_id,
                'fornecedor' => $row->fornecedor_nome,
                'status' => $row->respondido_em ? 'respondido' : (($exp && $exp < time()) ? 'expirado' : 'aguardando'),
                'gerado' => $row->created_at ? date('d/m/Y H:i', strtotime($row->created_at)) : '',
                'respondido' => $row->respondido_em ? date('d/m/Y H:i', strtotime($row->respondido_em)) : '',
                'validade' => $exp ? date('d/m/Y', $exp) : '',
                'usuario' => $nomes[$row->usuario_id] ?? '',
                'abriu' => !empty($row->aberto_vezes),
                'aberto_primeira' => !empty($row->aberto_primeira_em) ? date('d/m/Y H:i', strtotime($row->aberto_primeira_em)) : '',
                'aberto_ultima' => !empty($row->aberto_ultima_em) ? date('d/m/Y H:i', strtotime($row->aberto_ultima_em)) : '',
                'aberto_vezes' => (int) ($row->aberto_vezes ?? 0),
                'email_enviado' => !empty($row->email_enviado_vezes),
                'email_enviado_em' => !empty($row->email_enviado_em) ? date('d/m/Y H:i', strtotime($row->email_enviado_em)) : '',
                'email_enviado_para' => (string) ($row->email_enviado_para ?? ''),
                'email_enviado_vezes' => (int) ($row->email_enviado_vezes ?? 0),
            ];
        }
        return response()->json(['links' => $out, 'duplicados' => $duplicados]);
    }

    /** CBS/IPI e frete vao gravados no inicio de "obs" ([CBS/IPI: COM] [FRETE: COM 150,00] / [FRETE: SEM]); a tabela nao tem coluna propria. */
    private function separarTags($obs): array
    {
        $obs = (string) $obs;
        $imp = '';
        $frete = '';
        $recusou = false;
        if (preg_match('/^\[NAO COTA\]\s*/', $obs, $m)) {
            $recusou = true;
            $obs = substr($obs, strlen($m[0]));
        }
        if (preg_match('/^\[CBS\/IPI: (COM|SEM)\]\s*/', $obs, $m)) {
            $imp = $m[1];
            $obs = substr($obs, strlen($m[0]));
        }
        if (preg_match('/^\[FRETE: (COM|SEM)(?: ([0-9.,]+))?\]\s*/', $obs, $m)) {
            $frete = $m[1] . (!empty($m[2]) ? ' ' . $m[2] : '');
            $obs = substr($obs, strlen($m[0]));
        }
        return ['imp' => $imp, 'frete' => $frete, 'obs' => $obs, 'recusou' => $recusou];
    }

    /** Respostas ja enviadas pelos fornecedores para estas solicitacoes. */
    public function respostas(Request $r, $id)
    {
        $conexao = $this->conexao();
        $ids = $this->idsDe($r, $id);
        $sols = implode(',', $ids);
        $rows = DB::connection($conexao)->table('solicitacao_cotacao_links')->where('solicitacao_ids', $sols)->whereNotNull('respondido_em')->orderBy('respondido_em')->get();
        $out = [];
        foreach ($rows as $row) {
            $t = $this->separarTags($row->obs);
            $out[] = [
                'recusou' => $t['recusou'],
                'impostos' => $t['imp'],
                'frete' => $t['frete'],
                'link' => $row->id,
                'fornecedor_id' => (string) $row->fornecedor_id,
                'fornecedor' => $row->fornecedor_nome,
                'precos' => json_decode((string) $row->precos, true) ?: new \stdClass(),
                'prazo' => $row->prazo_entrega,
                'cond' => $row->cond_pagamento,
                'obs' => $t['obs'],
                'em' => date('d/m/Y H:i', strtotime($row->respondido_em)),
            ];
        }
        $pendentes = DB::connection($conexao)->table('solicitacao_cotacao_links')->where('solicitacao_ids', $sols)->whereNull('respondido_em')->count();
        return response()->json(['respostas' => $out, 'pendentes' => $pendentes]);
    }

    /* ---------------- publico (sem login) ---------------- */

    private function linkDoToken(string $token)
    {
        $p = explode('.', $token, 3);
        if (count($p) !== 3 || !ctype_digit($p[1])) {
            return null;
        }
        [$base, $lid, $segredo] = $p;
        $cfg = config('database.connections.' . $base);
        if (!$cfg || ($cfg['driver'] ?? '') !== 'mysql') {
            return null;
        }
        try {
            $link = DB::connection($base)->table('solicitacao_cotacao_links')->where('id', $lid)->first();
        } catch (\Throwable $e) {
            return null;
        }
        if (!$link || !hash_equals($link->token_hash, hash('sha256', $segredo))) {
            return null;
        }
        return [$base, $link];
    }

    /**
     * Anota que o fornecedor abriu o link (primeira, ultima e quantas vezes). Nao conta robos nem a previa do WhatsApp/e-mail,
     * e abrir de novo em menos de 10 minutos conta como a mesma visita. Nunca quebra a pagina: sem as colunas, simplesmente nao registra.
     */
    private function registrarAbertura(string $base, $link): void
    {
        try {
            $ua = (string) request()->userAgent();
            if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|whatsapp|facebookexternalhit|telegram|skype|curl|wget|python|headless|monitor|safelinks|proofpoint|mimecast/i', $ua)) {
                return;
            }
            if (!property_exists($link, 'aberto_vezes')) {
                return; // base sem as colunas
            }
            $agora = now();
            if ($link->aberto_ultima_em && strtotime($link->aberto_ultima_em) > $agora->copy()->subMinutes(10)->timestamp) {
                return;
            }
            DB::connection($base)->table('solicitacao_cotacao_links')->where('id', $link->id)->update([
                'aberto_primeira_em' => $link->aberto_primeira_em ?: $agora,
                'aberto_ultima_em' => $agora,
                'aberto_vezes' => DB::raw('COALESCE(aberto_vezes, 0) + 1'),
            ]);
        } catch (\Throwable $e) {
            // o registro e acessorio
        }
    }

    public function form(string $token)
    {
        $x = $this->linkDoToken($token);
        if (!$x) {
            return response()->view('solicitacao_compra.cotacao_publica', ['erro' => 'Link inválido.'], 404);
        }
        [$base, $link] = $x;
        if ($link->expira_em && strtotime($link->expira_em) < time()) {
            return response()->view('solicitacao_compra.cotacao_publica', ['erro' => 'Este link expirou. Peça um novo ao comprador.'], 410);
        }
        $d = $this->carregar($base, array_map('intval', explode(',', $link->solicitacao_ids)));
        if (!$d['sols']) {
            return response()->view('solicitacao_compra.cotacao_publica', ['erro' => 'Esta cotação já foi encerrada.'], 410);
        }
        $this->registrarAbertura($base, $link);
        return view('solicitacao_compra.cotacao_publica', array_merge($d, ['link' => $link, 'token' => $token, 'precos' => json_decode((string) $link->precos, true) ?: [], 'recusou' => $this->separarTags($link->obs)['recusou'], 'impostos' => $this->separarTags($link->obs)['imp'], 'frete' => $this->separarTags($link->obs)['frete'], 'obsTxt' => $this->separarTags($link->obs)['obs'], 'erro' => null, 'enviado' => session('enviado')]));
    }

    public function enviar(Request $r, string $token)
    {
        $x = $this->linkDoToken($token);
        if (!$x) {
            abort(404);
        }
        [$base, $link] = $x;
        if ($link->expira_em && strtotime($link->expira_em) < time()) {
            abort(410);
        }
        $d = $this->carregar($base, array_map('intval', explode(',', $link->solicitacao_ids)));
        $validos = $d['itens']->pluck('id')->map(function ($v) { return (int) $v; })->all();
        if ($r->input('nao_cota') === '1') {
            DB::connection($base)->table('solicitacao_cotacao_links')->where('id', $link->id)->update([
                'precos' => json_encode([]),
                'prazo_entrega' => null,
                'cond_pagamento' => null,
                'obs' => '[NAO COTA] ' . Str::limit(trim((string) $r->input('obs')), 470, ''),
                'respondido_em' => now(),
                'updated_at' => now(),
            ]);
            return redirect()->route('cotacaoFornecedor.form', ['token' => $token])->with('enviado', 0);
        }
        $precos = [];
        foreach ((array) $r->input('p', []) as $iid => $v) {
            $v = trim((string) $v);
            if ($v === '' || !in_array((int) $iid, $validos, true)) {
                continue;
            }
            $n = (float) str_replace(',', '.', str_replace('.', '', $v));
            if ($n > 0) {
                $precos[(int) $iid] = number_format($n, 2, ',', '');
            }
        }
        if (!$precos) {
            return back()->with('erro', 'Informe o preço de ao menos um item.')->withInput();
        }
        $fr = (string) $r->input('frete');
        if (!in_array($fr, ['COM', 'SEM'], true)) {
            return back()->with('erro', 'Informe se tem frete ou não.')->withInput();
        }
        $vfr = '';
        if ($fr === 'COM') {
            $n = (float) str_replace(',', '.', str_replace('.', '', trim((string) $r->input('frete_valor'))));
            $vfr = $n > 0 ? ' ' . number_format($n, 2, ',', '') : '';
        }
        $imp = (string) $r->input('impostos');
        if (!in_array($imp, ['COM', 'SEM'], true)) {
            return back()->with('erro', 'Informe se os preços são COM ou SEM CBS/IPI.')->withInput();
        }
        DB::connection($base)->table('solicitacao_cotacao_links')->where('id', $link->id)->update([
            'precos' => json_encode($precos),
            'prazo_entrega' => Str::limit(trim((string) $r->input('prazo')), 100, ''),
            'cond_pagamento' => Str::limit(trim((string) $r->input('cond')), 100, ''),
            'obs' => '[CBS/IPI: ' . $imp . '] [FRETE: ' . $fr . $vfr . '] ' . Str::limit(trim((string) $r->input('obs')), 440, ''),
            'respondido_em' => now(),
            'updated_at' => now(),
        ]);
        return redirect()->route('cotacaoFornecedor.form', ['token' => $token])->with('enviado', count($precos));
    }
}

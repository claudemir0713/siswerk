<?php

namespace App\Services\Suprimentos;

use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Cotação e mapa comparativo. A cotação nasce de itens de solicitações ATIVAS (um item em uma cotação viva por vez), convida
 * fornecedores (cli.Forn = -1), recebe propostas por item (com documento e SHA-256), vira mapa comparativo e termina em ADJUDICAÇÃO
 * por item, aprovada por alçada (valor, preço acima do orçado e vencedor acima do menor preço) com segregação de funções. Mínimo de
 * propostas válidas configurável (dispensa só com permissão e justificativa). O score do mapa apoia, mas a decisão é humana: vencedor
 * que não é o menor preço exige justificativa. As tabelas cotacao* do cadastro antigo só servem de referência de preço.
 */
class SupCotacaoService extends SupBase
{
    private function cot(int $empId, int $id, bool $lock = false)
    {
        $q = $this->db()->table('sup_cotacoes')->where('id', $id)->where('emp_id', $empId);
        $c = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$c) { throw new TerrenoException('Cotação não encontrada.', 404); }
        return $c;
    }

    private function nome(string $s): string { return mb_strtolower(config('suprimentos.situacoes_cotacao')[$s] ?? $s); }
    private function cents($v): int { return (int) round(((float) $v) * 100); }
    private function reais($c): float { return round($c / 100, 2); }

    private function numero(int $empId): string
    {
        $n = (int) $this->db()->table('sup_cotacoes')->where('emp_id', $empId)->count() + 1;
        do { $num = 'SUPC-' . $empId . '-' . str_pad((string) $n++, 5, '0', STR_PAD_LEFT); } while ($this->db()->table('sup_cotacoes')->where('numero', $num)->exists());
        return $num;
    }

    public static function totalLinha(float $q, float $unit, float $desc, float $ipi): float
    {
        return round($q * $unit * (1 - $desc / 100) * (1 + $ipi / 100), 2);
    }

    // ------------------------------------------------------------------ itens elegíveis e criação

    /** Itens de solicitações ATIVAS ainda sem cotação viva (ainda em fase de compra no cadastro legado). */
    public function itensDisponiveis(int $empId): array
    {
        $db = $this->db();
        $vivos = $db->table('sup_cotacao_itens as i')->join('sup_cotacoes as c', 'c.id', '=', 'i.cotacao_id')->where('c.emp_id', $empId)->whereIn('c.situacao', config('suprimentos.cotacoes_vivas'))->pluck('c.numero', 'i.sol_item_id')->all();
        $rows = $db->table('sup_solicitacao_itens as i')->join('sup_solicitacoes as s', 's.id', '=', 'i.sup_solicitacao_id')->join('sup_plano_itens as p', 'p.id', '=', 'i.plano_item_id')
            ->where('s.emp_id', $empId)->where('s.situacao', 'ATIVA')->whereIn('s.atendimento', ['PENDENTE', 'PARCIAL'])->where('i.situacao', '<>', 'CANCELADO')->where('i.quantidade_saldo', '>', 0)->orderBy('s.id')->orderBy('i.id')
            ->get(['i.id', DB::raw('LEAST(i.quantidade, i.quantidade_saldo) as quantidade'), 's.numero as solicitacao', 'p.descricao', 'p.unidade', 'p.prod_id', 'p.mes']);
        $out = [];
        foreach ($rows as $r) { $out[] = ['id' => (int) $r->id, 'solicitacao' => $r->solicitacao, 'descricao' => $r->descricao, 'unidade' => $r->unidade, 'quantidade' => (float) $r->quantidade, 'mes' => $r->mes, 'prod_id' => $r->prod_id ? (int) $r->prod_id : null, 'cotacao' => $vivos[$r->id] ?? null]; }
        return $out;
    }

    private function refLegado($prodId): array
    {
        if (!$prodId) { return [null, null]; }
        try {
            $r = $this->db()->table('cotacao_item_fornecedor')->where('id_produto', $prodId)->where('vlr_unt', '>', 0)->orderByDesc('data_status')->orderByDesc('Id')->first(['vlr_unt', 'data_status']);
            return $r ? [(float) $r->vlr_unt, $r->data_status ? substr($r->data_status, 0, 10) : null] : [null, null];
        } catch (\Throwable $e) { return [null, null]; }
    }

    public function criar(int $empId, array $in): int
    {
        $this->exigir('cotar');
        return $this->tx(function () use ($empId, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db();
            $desc = $this->txt($in['descricao'] ?? '', 150);
            $prazo = (string) ($in['prazo_resposta'] ?? '');
            $erros = [];
            if (!$desc) { $erros[] = 'Informe a descrição da cotação.'; }
            if ($prazo !== '' && (!$this->dataValida($prazo) || $prazo < date('Y-m-d'))) { $erros[] = 'O prazo de resposta deve ser uma data válida, a partir de hoje.'; }
            $ids = array_values(array_unique(array_map('intval', (array) ($in['itens'] ?? []))));
            if (!$ids) { $erros[] = 'Selecione ao menos um item de solicitação.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $disp = []; foreach ($this->itensDisponiveis($empId) as $d) { $disp[$d['id']] = $d; }
            $linhas = [];
            foreach ($ids as $sid) {
                if (!isset($disp[$sid])) { throw new TerrenoException('O item #' . $sid . ' não está disponível (solicitação cancelada, já em pedido ou de outro empreendimento).'); }
                if ($disp[$sid]['cotacao']) { throw new TerrenoException('"' . $disp[$sid]['descricao'] . '" já está na cotação ' . $disp[$sid]['cotacao'] . '.'); }
                $x = $db->table('sup_solicitacao_itens as i')->join('sup_plano_itens as p', 'p.id', '=', 'i.plano_item_id')->where('i.id', $sid)->first([DB::raw($disp[$sid]['quantidade'] . ' as quantidade'), 'p.id as pid', 'p.descricao', 'p.unidade', 'p.prod_id', 'p.qtd_orcada', 'p.valor_estimado']);
                $unit = (float) $x->qtd_orcada > 0 ? (float) $x->valor_estimado / (float) $x->qtd_orcada : 0;
                [$ref, $refData] = $this->refLegado($x->prod_id);
                $linhas[] = ['sol_item_id' => $sid, 'plano_item_id' => $x->pid, 'prod_id' => $x->prod_id, 'descricao' => $x->descricao, 'unidade' => $x->unidade, 'quantidade' => $x->quantidade, 'valor_orcado_unit' => round($unit, 6), 'ref_legado_unit' => $ref, 'ref_legado_data' => $refData];
            }
            $orcado = array_sum(array_map(function ($l) { return round((float) $l['quantidade'] * (float) $l['valor_orcado_unit'], 2); }, $linhas));
            $cid = (int) $db->table('sup_cotacoes')->insertGetId(['numero' => $this->numero($empId), 'emp_id' => $empId, 'descricao' => $desc, 'situacao' => 'RASCUNHO', 'prazo_resposta' => $prazo ?: null, 'min_propostas' => (int) config('suprimentos.min_propostas'), 'valor_orcado' => round($orcado, 2), 'versao' => 1, 'criado_por_id' => auth()->id(), 'criado_por' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($linhas as $l) { $db->table('sup_cotacao_itens')->insert($l + ['cotacao_id' => $cid]); }
            $this->registrar($empId, 'COTAÇÃO CRIADA', null, ['descricao' => $desc, 'itens' => count($linhas), 'valor_orcado' => round($orcado, 2)], null, null, null, 'COTACAO', $cid);
            return $cid;
        });
    }

    // ------------------------------------------------------------------ fornecedores

    public function buscarFornecedores(string $q): array
    {
        $q = trim($q); if (mb_strlen($q) < 2) { return []; }
        $esc = str_replace(['%', '_'], ['\%', '\_'], $q);
        $dig = preg_replace('/\D+/', '', $q);
        $palavras = array_values(array_filter(preg_split('/\s+/', $esc), function ($p) { return $p !== ''; }));
        $qb = $this->db()->table('cli')->where('Forn', -1)->where(function ($w) use ($palavras, $esc, $dig) {
            // cada palavra digitada precisa aparecer na razão social ou no nome fantasia (ordem livre)
            $w->where(function ($n) use ($palavras) { foreach ($palavras as $p) { $n->where(function ($z) use ($p) { $z->where('Razao', 'like', '%' . $p . '%')->orWhere('Nome', 'like', '%' . $p . '%'); }); } });
            if (strlen($dig) >= 3) { $w->orWhere('Cnpj', 'like', '%' . $dig . '%'); }
            $w->orWhere('Cnpj', 'like', '%' . $esc . '%');
            if (ctype_digit($dig) && $dig !== '' && strlen($dig) <= 9) { $w->orWhere('Cod', $dig); }
        });
        // quem começa com o que foi digitado vem primeiro
        return $qb->orderByRaw('CASE WHEN Razao LIKE ? THEN 0 WHEN Nome LIKE ? THEN 1 ELSE 2 END', [$esc . '%', $esc . '%'])->orderBy('Razao')->limit(20)->get(['Cod', 'Razao', 'Nome', 'Cnpj'])->all();
    }

    public function convidar(int $empId, int $cid, int $cli, ?string $justificativaIrregular = null): void
    {
        $this->exigir('cotar');
        $this->tx(function () use ($empId, $cid, $cli, $justificativaIrregular) {
            $this->empAcesso($empId);
            $db = $this->db(); $c = $this->cot($empId, $cid, true);
            if (!in_array($c->situacao, ['RASCUNHO', 'ABERTA'], true)) { throw new TerrenoException('A cotação está ' . $this->nome($c->situacao) . ': não aceita novos fornecedores.'); }
            $f = $db->table('cli')->where('Cod', $cli)->first(['Cod', 'Razao', 'Forn']);
            if (!$f || (int) $f->Forn !== -1) { throw new TerrenoException('Fornecedor não encontrado no cadastro (marcado como fornecedor).'); }
            if ($db->table('sup_cotacao_fornecedores')->where('cotacao_id', $cid)->where('fornecedor_cli', $cli)->exists()) { throw new TerrenoException('Este fornecedor já foi convidado.'); }
            app(SupFornecedorService::class)->exigirApto($empId, $cli, 'convite à cotação', $justificativaIrregular);
            $id = (int) $db->table('sup_cotacao_fornecedores')->insertGetId(['cotacao_id' => $cid, 'fornecedor_cli' => $cli, 'nome' => mb_substr($f->Razao, 0, 150), 'situacao' => 'CONVIDADO', 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'COTAÇÃO: FORNECEDOR CONVIDADO', null, ['fornecedor' => $f->Razao, 'cli' => $cli], null, null, null, 'COTACAO', $cid);
        });
    }

    public function removerFornecedor(int $empId, int $cid, int $fid): void
    {
        $this->exigir('cotar');
        $this->tx(function () use ($empId, $cid, $fid) {
            $this->empAcesso($empId);
            $db = $this->db(); $c = $this->cot($empId, $cid, true);
            if ($c->situacao !== 'RASCUNHO') { throw new TerrenoException('Só se remove fornecedor com a cotação em rascunho (depois de aberta, ele pode declinar).'); }
            $f = $db->table('sup_cotacao_fornecedores')->where('id', $fid)->where('cotacao_id', $cid)->first();
            if (!$f) { throw new TerrenoException('Fornecedor não encontrado na cotação.', 404); }
            $db->table('sup_cotacao_fornecedores')->where('id', $fid)->delete();
            $this->registrar($empId, 'COTAÇÃO: FORNECEDOR REMOVIDO', ['fornecedor' => $f->nome], null, null, null, null, 'COTACAO', $cid);
        });
    }

    // ------------------------------------------------------------------ propostas

    public function registrarProposta(int $empId, int $cid, int $fid, array $in): void
    {
        $this->exigir('cotar');
        $this->tx(function () use ($empId, $cid, $fid, $in) {
            $this->empAcesso($empId);
            $db = $this->db(); $c = $this->cot($empId, $cid, true);
            if ($c->situacao !== 'ABERTA') { throw new TerrenoException('A cotação está ' . $this->nome($c->situacao) . ': só recebe propostas quando aberta.'); }
            $f = $db->table('sup_cotacao_fornecedores')->where('id', $fid)->where('cotacao_id', $cid)->lockForUpdate()->first();
            if (!$f) { throw new TerrenoException('Fornecedor não está convidado nesta cotação.', 404); }
            if (!empty($in['declinar'])) {
                $m = trim((string) ($in['motivo_declinio'] ?? ''));
                if (mb_strlen($m) < 5) { throw new TerrenoException('Informe o motivo do declínio.'); }
                $db->table('sup_cotacao_precos')->where('cotacao_fornecedor_id', $fid)->delete();
                $db->table('sup_cotacao_fornecedores')->where('id', $fid)->update(['situacao' => 'DECLINOU', 'motivo_declinio' => $m, 'respondida_em' => now(), 'revisao' => (int) $f->revisao + 1, 'updated_at' => now()]);
                $this->registrar($empId, 'COTAÇÃO: FORNECEDOR DECLINOU', ['situacao' => $f->situacao], ['fornecedor' => $f->nome], $m, null, null, 'COTACAO', $cid);
                return;
            }
            $erros = [];
            $prazo = $in['prazo_entrega_dias'] ?? ''; $val = (string) ($in['validade_proposta'] ?? '');
            if ($prazo === '' || !ctype_digit((string) $prazo) || (int) $prazo > 720) { $erros[] = 'Informe o prazo de entrega em dias (0 a 720).'; }
            if ($val !== '' && (!$this->dataValida($val) || $val < date('Y-m-d'))) { $erros[] = 'A validade da proposta deve ser uma data válida a partir de hoje.'; }
            $frete = $this->num($in['frete_valor'] ?? 0); if ($frete < 0) { $erros[] = 'O frete não pode ser negativo.'; }
            $itens = $db->table('sup_cotacao_itens')->where('cotacao_id', $cid)->get()->keyBy('id');
            $linhas = (array) ($in['precos'] ?? []); $novos = [];
            foreach ($linhas as $iid => $l) {
                $it = $itens[(int) $iid] ?? null;
                if (!$it) { $erros[] = 'Item #' . $iid . ' não pertence à cotação.'; continue; }
                $un = $this->num($l['vlr_unit'] ?? 0); $ds = $this->num($l['desconto_pct'] ?? 0); $ip = $this->num($l['ipi_pct'] ?? 0);
                if ($un <= 0) { continue; }
                if ($ds < 0 || $ds >= 100) { $erros[] = $it->descricao . ': desconto entre 0 e 99,99%.'; continue; }
                if ($ip < 0 || $ip > 100) { $erros[] = $it->descricao . ': IPI entre 0 e 100%.'; continue; }
                $novos[(int) $iid] = ['cotacao_item_id' => (int) $iid, 'cotacao_fornecedor_id' => $fid, 'vlr_unit' => round($un, 4), 'desconto_pct' => round($ds, 4), 'ipi_pct' => round($ip, 4), 'total' => self::totalLinha((float) $it->quantidade, round($un, 4), $ds, $ip), 'obs' => $this->txt($l['obs'] ?? '', 200)];
            }
            if (!$novos) { $erros[] = 'Informe o preço de ao menos um item.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $ant = $db->table('sup_cotacao_precos')->where('cotacao_fornecedor_id', $fid)->get(['cotacao_item_id', 'vlr_unit', 'total'])->all();
            $db->table('sup_cotacao_precos')->where('cotacao_fornecedor_id', $fid)->delete();
            foreach ($novos as $n) { $db->table('sup_cotacao_precos')->insert($n); }
            $db->table('sup_cotacao_fornecedores')->where('id', $fid)->update(['situacao' => 'RESPONDEU', 'prazo_entrega_dias' => (int) $prazo, 'cond_pgto' => $this->txt($in['cond_pgto'] ?? '', 120), 'validade_proposta' => $val ?: null, 'frete_valor' => round($frete, 2), 'obs' => $this->txt($in['obs'] ?? '', 1000), 'motivo_declinio' => null, 'respondida_em' => now(), 'revisao' => (int) $f->revisao + 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => now()]);
            $this->registrar($empId, $f->revisao ? 'COTAÇÃO: PROPOSTA REVISADA' : 'COTAÇÃO: PROPOSTA REGISTRADA', ['itens' => count($ant), 'total' => round(array_sum(array_map(function ($x) { return (float) $x->total; }, $ant)), 2)], ['fornecedor' => $f->nome, 'itens' => count($novos), 'total' => round(array_sum(array_column($novos, 'total')), 2), 'frete' => round($frete, 2), 'revisao' => (int) $f->revisao + 1], null, null, null, 'COTACAO', $cid);
        });
    }

    public function anexarProposta(int $empId, int $cid, int $fid, UploadedFile $arq): void
    {
        $this->exigir('cotar');
        $cfg = config('suprimentos.anexo_proposta');
        $ext = strtolower($arq->getClientOriginalExtension());
        if (!$arq->isValid() || !in_array($ext, $cfg['extensoes'], true)) { throw new TerrenoException('Arquivo inválido. Aceitos: ' . implode(', ', $cfg['extensoes']) . '.'); }
        if ($arq->getSize() > $cfg['max_kb'] * 1024) { throw new TerrenoException('O arquivo excede ' . ($cfg['max_kb'] / 1024) . ' MB.'); }
        $this->tx(function ($desfazer) use ($empId, $cid, $fid, $arq, $ext) {
            $this->empAcesso($empId);
            $c = $this->cot($empId, $cid, true);
            if (!in_array($c->situacao, ['ABERTA', 'EM_ANALISE'], true)) { throw new TerrenoException('A cotação está ' . $this->nome($c->situacao) . ': não recebe documentos.'); }
            if (!$this->db()->table('sup_cotacao_fornecedores')->where('id', $fid)->where('cotacao_id', $cid)->exists()) { throw new TerrenoException('Fornecedor não está nesta cotação.', 404); }
            $hash = hash_file('sha256', $arq->getRealPath());
            $caminho = $arq->storeAs('empreendimentos/' . session('base') . '/' . $empId . '/cotacoes/' . $cid, bin2hex(random_bytes(10)) . '.' . $ext, 'local');
            $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            $this->db()->table('sup_cotacao_documentos')->insert(['cotacao_fornecedor_id' => $fid, 'nome_arquivo' => mb_substr($this->nomeArquivo($arq), 0, 200), 'caminho' => $caminho, 'hash_sha256' => $hash, 'tamanho' => (int) $arq->getSize(), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
            $this->registrar($empId, 'COTAÇÃO: DOCUMENTO DA PROPOSTA ANEXADO', null, ['sha256' => $hash], null, null, null, 'COTACAO', $cid);
        });
    }

    public function documento(int $empId, int $docId)
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $d = $this->db()->table('sup_cotacao_documentos as d')->join('sup_cotacao_fornecedores as f', 'f.id', '=', 'd.cotacao_fornecedor_id')->join('sup_cotacoes as c', 'c.id', '=', 'f.cotacao_id')->where('d.id', $docId)->where('c.emp_id', $empId)->first(['d.*']);
        if (!$d || !Storage::disk('local')->exists($d->caminho)) { throw new TerrenoException('Documento não encontrado.', 404); }
        return $d;
    }

    // ------------------------------------------------------------------ mapa comparativo

    /** Mapa calculado: por item e por fornecedor, com menor preço, % sobre o orçado, rank e score de apoio. */
    public function mapa(int $cid): array
    {
        $db = $this->db(); $cfg = config('suprimentos.criterios'); $pesoSoma = max(1, array_sum($cfg));
        $its = $db->table('sup_cotacao_itens')->where('cotacao_id', $cid)->orderBy('id')->get();
        $fs = $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $cid)->orderBy('id')->get();
        $prs = $db->table('sup_cotacao_precos')->whereIn('cotacao_item_id', $its->pluck('id')->all() ?: [0])->get()->groupBy('cotacao_item_id');
        $docs = $db->table('sup_cotacao_documentos')->whereIn('cotacao_fornecedor_id', $fs->pluck('id')->all() ?: [0])->orderBy('id')->get(['id', 'cotacao_fornecedor_id', 'nome_arquivo', 'hash_sha256', 'usuario', 'created_at'])->groupBy('cotacao_fornecedor_id');
        $validos = $fs->where('situacao', 'RESPONDEU')->pluck('id')->all();
        $tot = []; $qtd = [];
        $itens = [];
        foreach ($its as $i) {
            $p = []; $menor = null;
            foreach ($prs[$i->id] ?? [] as $x) { if (!in_array($x->cotacao_fornecedor_id, $validos)) { continue; } $p[$x->cotacao_fornecedor_id] = $x; if ($menor === null || $this->cents($x->total) < $menor) { $menor = $this->cents($x->total); } }
            $row = ['id' => (int) $i->id, 'descricao' => $i->descricao, 'unidade' => $i->unidade, 'quantidade' => (float) $i->quantidade, 'orcado_unit' => (float) $i->valor_orcado_unit, 'orcado_total' => round((float) $i->quantidade * (float) $i->valor_orcado_unit, 2), 'ref_legado_unit' => $i->ref_legado_unit !== null ? (float) $i->ref_legado_unit : null, 'ref_legado_data' => $i->ref_legado_data, 'menor_total' => $menor === null ? null : $this->reais($menor), 'propostas' => []];
            foreach ($p as $fid => $x) {
                $efet = (float) $i->quantidade > 0 ? (float) $x->total / (float) $i->quantidade : 0; $t = $this->cents($x->total);
                $row['propostas'][$fid] = ['vlr_unit' => (float) $x->vlr_unit, 'desconto_pct' => (float) $x->desconto_pct, 'ipi_pct' => (float) $x->ipi_pct, 'total' => (float) $x->total, 'unit_efetivo' => round($efet, 4), 'menor' => $t === $menor, 'acima_menor_pct' => $menor > 0 ? round(($t - $menor) / $menor * 100, 4) : 0, 'acima_orcado_pct' => (float) $i->valor_orcado_unit > 0.0000001 ? round(($efet - (float) $i->valor_orcado_unit) / (float) $i->valor_orcado_unit * 100, 4) : null, 'obs' => $x->obs];
                $tot[$fid] = ($tot[$fid] ?? 0) + $t; $qtd[$fid] = ($qtd[$fid] ?? 0) + 1;
            }
            $itens[] = $row;
        }
        $completos = []; foreach ($fs as $f) { if (($qtd[$f->id] ?? 0) === count($its) && count($its)) { $completos[$f->id] = $tot[$f->id]; } }
        $menorTotal = $completos ? min($completos) : null; $prazos = array_filter(array_map(function ($f) use ($completos) { return isset($completos[$f->id]) && $f->prazo_entrega_dias !== null ? (int) $f->prazo_entrega_dias : null; }, $fs->all()), function ($v) { return $v !== null; }); $menorPrazo = $prazos ? max(1, min($prazos)) : null;
        $forn = []; $qual = $db->table('sup_fornecedores')->whereIn('fornecedor_cli', $fs->pluck('fornecedor_cli')->all() ?: [0])->get()->keyBy('fornecedor_cli'); $fornSvc = app(SupFornecedorService::class);
        foreach ($fs as $f) {
            $subt = $tot[$f->id] ?? 0; $comp = isset($completos[$f->id]); $frete = $this->cents($f->frete_valor); $total = $subt + $frete;
            $score = null;
            if ($comp && $menorTotal) {
                $menorGeral = min(array_map(function ($ff) use ($completos, $fs) { $fr = $this->cents($fs->firstWhere('id', $ff)->frete_valor); return $completos[$ff] + $fr; }, array_keys($completos)));
                $sp = $menorGeral / max(1, $total) * 100; $sz = ($menorPrazo && (int) $f->prazo_entrega_dias > 0) ? $menorPrazo / (int) $f->prazo_entrega_dias * 100 : 100;
                $score = round(($cfg['preco'] * $sp + $cfg['prazo'] * $sz) / $pesoSoma, 2);
            }
            $forn[] = ['id' => (int) $f->id, 'fornecedor_cli' => (int) $f->fornecedor_cli, 'nome' => $f->nome, 'situacao' => $f->situacao, 'prazo_entrega_dias' => $f->prazo_entrega_dias, 'cond_pgto' => $f->cond_pgto, 'validade_proposta' => $f->validade_proposta, 'frete_valor' => (float) $f->frete_valor, 'obs' => $f->obs, 'motivo_declinio' => $f->motivo_declinio, 'revisao' => (int) $f->revisao, 'itens_cotados' => (int) ($qtd[$f->id] ?? 0), 'completo' => $comp, 'subtotal' => $this->reais($subt), 'total' => $this->reais($total), 'score' => $score, 'qualificacao' => isset($qual[$f->fornecedor_cli]) ? $qual[$f->fornecedor_cli]->situacao : null, 'nota_media' => isset($qual[$f->fornecedor_cli]) && $qual[$f->fornecedor_cli]->nota_media !== null ? (float) $qual[$f->fornecedor_cli]->nota_media : null, 'irregular' => count($fornSvc->pendencias((int) $f->fornecedor_cli)) > 0, 'documentos' => ($docs[$f->id] ?? collect())->values()->all()];
        }
        usort($forn, function ($a, $b) { return [$b['score'] ?? -1, $a['total']] <=> [$a['score'] ?? -1, $b['total']]; });
        $rank = 0; foreach ($forn as $k => $f) { $forn[$k]['posicao'] = $f['score'] !== null ? ++$rank : null; }
        return ['itens' => $itens, 'fornecedores' => $forn, 'validas' => count($validos), 'completas' => count($completos)];
    }

    // ------------------------------------------------------------------ ações

    public function acao(int $empId, int $cid, string $acao, array $in = []): array
    {
        $perm = ['abrir' => 'cotar', 'fechar' => 'cotar', 'reabrir' => 'cotar', 'cancelar' => 'cotar', 'adjudicar' => 'adjudicar', 'aprovar' => 'aprovar_cotacao', 'reprovar' => 'aprovar_cotacao'];
        if (!isset($perm[$acao])) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($perm[$acao]);
        return $this->tx(function () use ($empId, $cid, $acao, $in) {
            $e = $this->empAcesso($empId); $db = $this->db(); $cfg = config('suprimentos'); $uid = (int) auth()->id(); $adm = in_array($uid, $cfg['administradores'], true);
            $c = $this->cot($empId, $cid, true);
            $up = ['versao' => (int) $c->versao + 1, 'updated_at' => now()]; $hist = ''; $just = null; $msg = '';
            $exige = function (array $de) use ($c) { if (!in_array($c->situacao, $de, true)) { throw new TerrenoException('A cotação está ' . $this->nome($c->situacao) . ': esta etapa não está disponível agora.'); } };
            switch ($acao) {
                case 'abrir':
                    $exige(['RASCUNHO']); $this->exigirOperavel($e);
                    $n = (int) $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $cid)->count();
                    if ($n < 1) { throw new TerrenoException('Convide ao menos um fornecedor.'); }
                    $just = trim((string) ($in['dispensa'] ?? ''));
                    if ($n < (int) $c->min_propostas) {
                        if (!SupPermissao::pode('excecao_cotacao')) { throw new TerrenoException('São exigidos ao menos ' . $c->min_propostas . ' fornecedores convidados (há ' . $n . ') e você não pode dispensar o mínimo.'); }
                        if (mb_strlen($just) < 10) { throw new TerrenoException('Convidar menos de ' . $c->min_propostas . ' fornecedores exige justificativa (mínimo de 10 caracteres).'); }
                        $up['dispensa_minimo'] = $just;
                    } else { $just = null; }
                    $prazo = (string) ($in['prazo_resposta'] ?? $c->prazo_resposta ?? '');
                    if ($prazo === '' || !$this->dataValida($prazo) || $prazo < date('Y-m-d')) { throw new TerrenoException('Informe o prazo de resposta (data válida a partir de hoje).'); }
                    $up += ['situacao' => 'ABERTA', 'prazo_resposta' => $prazo]; $hist = 'COTAÇÃO: ABERTA AOS FORNECEDORES'; break;
                case 'fechar':
                    $exige(['ABERTA']);
                    $m = $this->mapa($cid);
                    if (!$m['completas']) { throw new TerrenoException('Nenhum fornecedor respondeu todos os itens: não há como comparar.'); }
                    $just = trim((string) ($in['dispensa'] ?? ''));
                    if ($m['validas'] < (int) $c->min_propostas) {
                        if (!SupPermissao::pode('excecao_cotacao')) { throw new TerrenoException('São exigidas ao menos ' . $c->min_propostas . ' propostas válidas (há ' . $m['validas'] . ') e você não pode dispensar o mínimo.'); }
                        if (mb_strlen($just) < 10) { throw new TerrenoException('Fechar com menos de ' . $c->min_propostas . ' propostas exige justificativa (mínimo de 10 caracteres).'); }
                        $up['dispensa_minimo'] = trim(($c->dispensa_minimo ? $c->dispensa_minimo . ' | ' : '') . $just);
                    } else { $just = null; }
                    $up['situacao'] = 'EM_ANALISE'; $hist = 'COTAÇÃO: FECHADA PARA ANÁLISE'; $msg = ' ' . $m['validas'] . ' proposta(s) válida(s), ' . $m['completas'] . ' completa(s).'; break;
                case 'reabrir':
                    $exige(['EM_ANALISE']);
                    $just = trim((string) ($in['motivo'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('Reabrir exige motivo (mínimo de 10 caracteres).'); }
                    $up['situacao'] = 'ABERTA'; $hist = 'COTAÇÃO: REABERTA'; break;
                case 'cancelar':
                    $exige(['RASCUNHO', 'ABERTA', 'EM_ANALISE', 'AGUARDA_APROVACAO']);
                    $just = trim((string) ($in['motivo'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('O cancelamento exige motivo (mínimo de 10 caracteres).'); }
                    $db->table('sup_cotacao_adjudicacoes')->where('cotacao_id', $cid)->delete();
                    $up += ['situacao' => 'CANCELADA', 'motivo' => $just]; $hist = 'COTAÇÃO: CANCELADA'; break;
                case 'adjudicar':
                    $exige(['EM_ANALISE']);
                    $r = $this->propor($c, (array) ($in['itens'] ?? []));
                    foreach ($db->table('sup_cotacao_adjudicacoes as a')->join('sup_cotacao_fornecedores as ff', 'ff.id', '=', 'a.cotacao_fornecedor_id')->where('a.cotacao_id', $cid)->distinct()->pluck('ff.fornecedor_cli') as $cliV) { app(SupFornecedorService::class)->exigirApto($empId, (int) $cliV, 'adjudicação', $in['justificativa_irregular'] ?? null); }
                    $up += ['situacao' => 'AGUARDA_APROVACAO', 'valor_adjudicado' => $r['total'], 'acima_orcado_pct' => $r['max_orcado'], 'nao_menor_pct' => $r['max_menor'], 'alcadas' => json_encode($r['alcadas'], JSON_UNESCAPED_UNICODE), 'adjudicada_por_id' => $uid, 'adjudicada_por' => $this->usuario()];
                    $hist = 'COTAÇÃO: ADJUDICAÇÃO PROPOSTA'; $msg = ' Total R$ ' . number_format($r['total'], 2, ',', '.') . '. Alçadas exigidas: ' . implode('; ', array_map(function ($a) use ($cfg) { return $cfg['tipos_alcada'][$a['tipo']] . ' ' . ($a['tipo'] === 'VALOR' ? 'R$ ' . number_format($a['valor'], 2, ',', '.') : number_format($a['valor'], 2, ',', '.') . '%'); }, $r['alcadas'])) . '.'; $just = null; break;
                case 'aprovar':
                    $exige(['AGUARDA_APROVACAO']);
                    $just = trim((string) ($in['parecer'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('Registre o parecer da aprovação (mínimo de 10 caracteres).'); }
                    if ($cfg['segregacao_aprovacao'] && (int) $c->adjudicada_por_id === $uid && !$adm) { throw new TerrenoException('Quem propôs a adjudicação não pode aprová-la (segregação de funções).'); }
                    $al = app(SupAlcadaService::class);
                    foreach ((array) json_decode((string) $c->alcadas, true) as $a) { if (!$al->podeAprovar($empId, $a['tipo'], (float) $a['valor'], $uid)) { throw new TerrenoException('Você não tem alçada "' . $cfg['tipos_alcada'][$a['tipo']] . '" para ' . ($a['tipo'] === 'VALOR' ? 'R$ ' . number_format($a['valor'], 2, ',', '.') : number_format($a['valor'], 2, ',', '.') . '%') . '.'); } }
                    $this->revalidarAdjudicacao($c);
                    foreach ($db->table('sup_cotacao_adjudicacoes as a')->join('sup_cotacao_fornecedores as ff', 'ff.id', '=', 'a.cotacao_fornecedor_id')->where('a.cotacao_id', $cid)->distinct()->pluck('ff.fornecedor_cli') as $cliV) { app(SupFornecedorService::class)->exigirApto($empId, (int) $cliV, 'aprovação da adjudicação', $in['justificativa_irregular'] ?? null); }
                    $hash = hash('sha256', json_encode($db->table('sup_cotacao_adjudicacoes')->where('cotacao_id', $cid)->orderBy('cotacao_item_id')->get(['cotacao_item_id', 'cotacao_fornecedor_id', 'quantidade', 'vlr_unit', 'valor_item', 'frete_rateado', 'valor_total'])->all()));
                    $up += ['situacao' => 'ADJUDICADA', 'hash_adjudicacao' => $hash, 'decidido_por_id' => $uid, 'decidido_por' => $this->usuario(), 'decidido_em' => now(), 'parecer' => $just]; $hist = 'COTAÇÃO: ADJUDICAÇÃO APROVADA'; $msg = ' Hash ' . substr($hash, 0, 12) . '…'; break;
                case 'reprovar':
                    $exige(['AGUARDA_APROVACAO']);
                    $just = trim((string) ($in['parecer'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('A reprovação exige parecer (mínimo de 10 caracteres).'); }
                    $db->table('sup_cotacao_adjudicacoes')->where('cotacao_id', $cid)->delete();
                    $up += ['situacao' => 'EM_ANALISE', 'valor_adjudicado' => 0, 'acima_orcado_pct' => 0, 'nao_menor_pct' => 0, 'alcadas' => null, 'decidido_por_id' => $uid, 'decidido_por' => $this->usuario(), 'decidido_em' => now(), 'parecer' => $just]; $hist = 'COTAÇÃO: ADJUDICAÇÃO REPROVADA'; break;
            }
            $db->table('sup_cotacoes')->where('id', $cid)->update($up);
            $this->registrar($empId, $hist, ['situacao' => $c->situacao], array_diff_key($up, ['versao' => 1, 'updated_at' => 1]), $just, null, null, 'COTACAO', $cid);
            return ['message' => 'Cotação atualizada: ' . $this->nome($up['situacao'] ?? $c->situacao) . '.' . $msg];
        });
    }

    /** Calcula e grava a proposta de adjudicação. $sel: [cotacao_item_id => ['fornecedor_id' => cotacao_fornecedor_id, 'justificativa' => texto]]. */
    private function propor($c, array $sel): array
    {
        $db = $this->db(); $cid = (int) $c->id;
        $m = $this->mapa($cid); $its = $m['itens']; $forn = []; foreach ($m['fornecedores'] as $f) { $forn[$f['id']] = $f; }
        $erros = []; $linhas = []; $porForn = [];
        foreach ($its as $i) {
            $s = $sel[$i['id']] ?? null; $fid = (int) ($s['fornecedor_id'] ?? 0);
            if (!$fid) { $erros[] = $i['descricao'] . ': escolha o fornecedor vencedor.'; continue; }
            $p = $i['propostas'][$fid] ?? null;
            if (!$p) { $erros[] = $i['descricao'] . ': o fornecedor escolhido não tem proposta válida para este item.'; continue; }
            $just = trim((string) ($s['justificativa'] ?? ''));
            if ($p['acima_menor_pct'] > 0.00005 && mb_strlen($just) < 10) { $erros[] = $i['descricao'] . ': o vencedor não é o menor preço (' . number_format($p['acima_menor_pct'], 2, ',', '.') . '% acima). Justifique (mínimo de 10 caracteres).'; continue; }
            $linhas[] = ['item' => $i, 'fid' => $fid, 'p' => $p, 'just' => $just ?: null];
            $porForn[$fid] = ($porForn[$fid] ?? 0) + $this->cents($p['total']);
        }
        if ($erros) { throw new TerrenoException($erros); }
        // frete rateado pelo peso do que o fornecedor ganhou sobre tudo o que cotou
        $rat = []; foreach ($porForn as $fid => $ganho) { $sub = $this->cents($forn[$fid]['subtotal']); $fr = $this->cents($forn[$fid]['frete_valor']); $rat[$fid] = $sub > 0 ? (int) round($fr * $ganho / $sub) : 0; }
        $ultimo = []; foreach ($linhas as $k => $l) { $ultimo[$l['fid']] = $k; }
        $db->table('sup_cotacao_adjudicacoes')->where('cotacao_id', $cid)->delete();
        $total = 0; $maxO = 0.0; $maxM = 0.0; $restoFrete = $rat; $ganhoAcum = [];
        foreach ($linhas as $k => $l) {
            $fid = $l['fid']; $vi = $this->cents($l['p']['total']);
            $fr = $ultimo[$fid] === $k ? $restoFrete[$fid] : (int) round($rat[$fid] * $vi / max(1, $porForn[$fid])); $restoFrete[$fid] -= $fr;
            $ao = $l['p']['acima_orcado_pct'] !== null && $l['p']['acima_orcado_pct'] > 0 ? $l['p']['acima_orcado_pct'] : 0.0; $am = $l['p']['acima_menor_pct'] > 0 ? $l['p']['acima_menor_pct'] : 0.0;
            $maxO = max($maxO, $ao); $maxM = max($maxM, $am); $total += $vi + $fr;
            $db->table('sup_cotacao_adjudicacoes')->insert(['cotacao_id' => $cid, 'cotacao_item_id' => $l['item']['id'], 'cotacao_fornecedor_id' => $fid, 'quantidade' => $l['item']['quantidade'], 'vlr_unit' => $l['p']['vlr_unit'], 'valor_item' => $this->reais($vi), 'frete_rateado' => $this->reais($fr), 'valor_total' => $this->reais($vi + $fr), 'acima_orcado_pct' => round($ao, 4), 'acima_menor_pct' => round($am, 4), 'justificativa' => $l['just']]);
        }
        $alc = [['tipo' => 'VALOR', 'valor' => $this->reais($total)]];
        if ($maxO > 0.00005) { $alc[] = ['tipo' => 'ACIMA_ORCADO', 'valor' => round($maxO, 4)]; }
        if ($maxM > 0.00005) { $alc[] = ['tipo' => 'NAO_MENOR_PRECO', 'valor' => round($maxM, 4)]; }
        return ['total' => $this->reais($total), 'max_orcado' => round($maxO, 4), 'max_menor' => round($maxM, 4), 'alcadas' => $alc];
    }

    /** Na aprovação: as propostas escolhidas precisam continuar válidas (ninguém mexeu na cotação depois da proposta). */
    private function revalidarAdjudicacao($c): void
    {
        $db = $this->db();
        foreach ($db->table('sup_cotacao_adjudicacoes')->where('cotacao_id', $c->id)->get() as $a) {
            $p = $db->table('sup_cotacao_precos')->where('cotacao_item_id', $a->cotacao_item_id)->where('cotacao_fornecedor_id', $a->cotacao_fornecedor_id)->first();
            $f = $db->table('sup_cotacao_fornecedores')->where('id', $a->cotacao_fornecedor_id)->value('situacao');
            if (!$p || $f !== 'RESPONDEU' || abs((float) $p->vlr_unit - (float) $a->vlr_unit) > 0.00005) { throw new TerrenoException('A proposta do fornecedor vencedor mudou depois da adjudicação proposta. Reprove e proponha de novo.'); }
        }
    }

    // ------------------------------------------------------------------ consulta

    public function listar(int $empId): array
    {
        $db = $this->db();
        $cs = $db->table('sup_cotacoes')->where('emp_id', $empId)->orderByDesc('id')->limit(200)->get();
        foreach ($cs as $c) {
            $c->mapa = $this->mapa((int) $c->id);
            $c->alcadas = $c->alcadas ? json_decode($c->alcadas, true) : [];
            $c->adjudicacoes = $db->table('sup_cotacao_adjudicacoes')->where('cotacao_id', $c->id)->orderBy('cotacao_item_id')->get()->all();
        }
        return $cs->all();
    }
}

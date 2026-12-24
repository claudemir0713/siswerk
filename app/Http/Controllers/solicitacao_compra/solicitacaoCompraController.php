<?php

namespace App\Http\Controllers\solicitacao_compra;

use App\Http\Controllers\Controller;
use App\Models\ca;
use App\Models\clientes;
use App\Models\conta;
use App\Models\pedido;
use App\Models\proGrupo;
use App\Models\und_medida;
use App\Services\Produto\ProdutoSincronizadoService;
use App\Models\pedido_item;
use App\Models\solicitacao_compra;
use App\Models\solicitacao_compra_item;
use App\Models\solicitacao_compra_item_anexo;
use App\Services\BotCompras\Avisos;
use App\Services\BotCompras\Formato;
use App\Services\SolicitacaoCompraNumeracao;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

Paginator::useBootstrap();

class solicitacaoCompraController extends Controller
{
    private function conexao()
    {
        return session()->has('base') ? session('base') : config('database.default');
    }

    public function index(Request $request)
    {
        $conexao = $this->conexao();
        $query = DB::connection($conexao)->table('solicitacao_compras as s')->leftJoin('ca as c', 'c.Cod', '=', 's.id_centro_custo')->select('s.id', 's.nr_solicitacao', 's.data_solicitacao', 's.data_necessidade', 's.status', 's.obs', 's.id_centro_custo', 's.id_conta', 'c.Ca as centro_custo_nome', DB::raw('(SELECT COUNT(*) FROM solicitacao_compra_items i WHERE i.solicitacao_compra_id = s.id) as qtd_itens'), DB::raw('(SELECT COUNT(*) FROM solicitacao_compra_items i WHERE i.solicitacao_compra_id = s.id AND i.quantidade_saldo > 0) as qtd_pendentes'), $this->sqlTemPedido(), DB::raw('(SELECT MAX(p.data_entrega) FROM pedido p WHERE p.solicitacao_compra_id = s.id) as entrega_geral'));
        if (!empty($request->nr_solicitacao)) $query->where('s.nr_solicitacao', 'like', '%' . $request->nr_solicitacao . '%');
        if (!empty($request->status)) $query->where('s.status', $request->status);
        if (!empty($request->data_solicitacao)) $query->whereDate('s.data_solicitacao', $request->data_solicitacao);
        if (!empty($request->obs)) $query->where('s.obs', 'like', '%' . $request->obs . '%');
        if (!empty($request->id_centro_custo)) $query->where('s.id_centro_custo', $request->id_centro_custo);
        $obras = DB::connection($conexao)->table('ca')->where('tipo_ca', 'D')->orderBy('Ca')->get(['Cod', 'Ca']);
        $solicitacoes = $query->orderBy('s.id', 'desc')->paginate(20)->appends($request->query());
        $qtdAguardando = DB::connection($conexao)->table('solicitacao_compras')->whereIn('status', ['SOLICITADO', 'EM ANALISE', 'PARCIAL'])->count();
        return view('solicitacao_compra.index', compact('solicitacoes', 'qtdAguardando', 'obras'));
    }
    /** Celular/tablet Android pelo User-Agent. `?tela=1` na URL desliga o desvio e abre a tela pedida. */
    private function ehCelular(Request $request): bool
    {
        return (bool) preg_match('/Mobi|Android|iPhone|iPod/i', (string) $request->userAgent());
    }

    public function minhas(Request $request)
    {
        if ($this->ehCelular($request) && !$request->boolean('tela')) {
            return redirect()->route('solicitacaoCompra.almoxarifado');
        }
        $conexao = $this->conexao();
        $query = DB::connection($conexao)->table('solicitacao_compras as s')
            ->leftJoin('ca as c', 'c.Cod', '=', 's.id_centro_custo')
            ->select(
                's.id', 's.nr_solicitacao', 's.data_solicitacao', 's.data_necessidade',
                's.status', 's.obs', 's.id_centro_custo', 's.id_conta',
                'c.Ca as centro_custo_nome',
                DB::raw('(SELECT COUNT(*) FROM solicitacao_compra_items i WHERE i.solicitacao_compra_id = s.id) as qtd_itens'),
                $this->sqlTemPedido(),
                DB::raw('(SELECT MAX(p.data_entrega) FROM pedido p WHERE p.solicitacao_compra_id = s.id) as entrega_geral')
            );

        if (!empty($request->nr_solicitacao)) $query->where('s.nr_solicitacao', 'like', '%' . $request->nr_solicitacao . '%');
        if (!empty($request->status)) $query->where('s.status', $request->status);
        if (!empty($request->data_solicitacao)) $query->whereDate('s.data_solicitacao', $request->data_solicitacao);
        if (!empty($request->obs)) $query->where('s.obs', 'like', '%' . $request->obs . '%');
        if (!empty($request->id_centro_custo)) $query->where('s.id_centro_custo', $request->id_centro_custo);
        $obras = DB::connection($conexao)->table('ca')->where('tipo_ca', 'D')->orderBy('Ca')->get(['Cod', 'Ca']);

        $solicitacoes = $query->orderBy('s.id', 'desc')->paginate(20)->appends($request->query());
        return view('solicitacao_compra.minhas', compact('solicitacoes', 'obras'));
    }

    public function create()
    {
        $conexao = $this->conexao();
        $centros_custo = ca::where('tipo_ca', 'D')->orderBy('Ca')->get();
        $contas = conta::orderBy('Conta')->get();
        $proximoNrSolicitacao = null; // gerado ao salvar, conforme o centro de custo
        return view('solicitacao_compra.create', array_merge(compact('centros_custo', 'contas', 'proximoNrSolicitacao'), $this->dadosCadastroRapidoProduto()));
    }

    /** Mapa de cotacao simples (uma ou varias solicitacoes): fornecedores nas colunas, itens nas linhas; os pedidos saem pelo mesmo gerarPedidos() do pedido direto. */
    public function cotacao($id)
    {
        $conexao = $this->conexao();
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) request('ids', $id))))));
        if (!$ids) $ids = [(int) $id];
        $sols = [];
        $itens = collect();
        foreach ($ids as $sid) {
            $s = $this->buscarSolicitacao($conexao, $sid);
            if (!$s || in_array($s->status, ['PEDIDO GERADO', 'CANCELADO'], true)) continue;
            $sols[] = $s;
            foreach (DB::connection($conexao)->table('solicitacao_compra_items')->where('solicitacao_compra_id', $sid)->where('quantidade_saldo', '>', 0)->orderBy('id')->get(['id', 'descricao', 'und', 'quantidade_saldo']) as $it) {
                $it->sid = (int) $sid;
                $it->nr = $s->nr_solicitacao;
                $itens->push($it);
            }
        }
        if (!$sols) return redirect()->route('solicitacaoCompra.index')->with('error', 'Nenhuma solicitacao aberta para cotar.');
        $solicitacao = $sols[0];
        $fornecedores = clientes::where('Forn', -1)->orderBy('Razao')->get(['Cod', 'Razao']);
        $obra = DB::connection($conexao)->table('ca')->whereIn('Cod', array_unique(array_map(function ($x) { return $x->id_centro_custo; }, $sols)))->pluck('Ca')->implode(' · ');
        $emp = DB::connection($conexao)->table('empresa')->orderBy('id')->first();
        $cbsAliq = isset($emp->cbs_aliquota) ? (float) $emp->cbs_aliquota : 8.8;
        $cbsCredita = isset($emp->cbs_credita) ? (bool) $emp->cbs_credita : true;
        return view('solicitacao_compra.cotacao', compact('solicitacao', 'sols', 'itens', 'fornecedores', 'obra', 'cbsAliq', 'cbsCredita'));
    }

    /** Tela simples para o almoxarifado pedir material (celular, tablet ou computador). Grava pelo mesmo store(). */
    /** Conta padrao por subgrupo/grupo de produto (tabela prod_grupo_conta). Devolve [gru|sub => conta] e [produto => [gru, sub]] dos produtos pedidos. */
    private function contasPorGrupo(string $conexao, array $produtoIds): array
    {
        $mapa = [];
        $prod = [];
        try {
            if (!\Illuminate\Support\Facades\Schema::connection($conexao)->hasTable('prod_grupo_conta')) return [$mapa, $prod];
            $mapa = DB::connection($conexao)->table('prod_grupo_conta')->get()->mapWithKeys(function ($r) { return [$r->gru_cod . '|' . $r->sub_cod => (string) $r->id_conta]; })->all();
            $ids = array_values(array_unique(array_filter(array_map('intval', $produtoIds))));
            if ($mapa && $ids) {
                foreach (DB::connection($conexao)->table('prod')->whereIn('Id', $ids)->get(['Id', 'gru_cod', 'sub_cod']) as $p) $prod[(int) $p->Id] = [(int) $p->gru_cod, (int) $p->sub_cod];
            }
        } catch (\Throwable $e) {
            report($e);
        }
        return [$mapa, $prod];
    }

    /** Conta do item pelo produto: subgrupo primeiro, depois o grupo. '' = nenhuma cadastrada. */
    private function contaDoProduto($produtoId, array $mapa, array $prod): string
    {
        $g = $prod[(int) $produtoId] ?? null;
        if (!$g) return '';
        return (string) ($mapa[$g[0] . '|' . $g[1]] ?? $mapa[$g[0] . '|0'] ?? '');
    }

    public function almoxarifado(Request $request)
    {
        if (!$this->ehCelular($request) && !$request->boolean('tela')) {
            return redirect()->route('solicitacaoCompra.minhas');
        }
        $conexao = $this->conexao();
        $obras = DB::connection($conexao)->table('ca')->where('tipo_ca', 'D')->orderBy('Ca')->get(['Cod', 'Ca']);
        $recentes = DB::connection($conexao)->table('solicitacao_compras as s')
            ->leftJoin('ca as c', 'c.Cod', '=', 's.id_centro_custo')
            ->where('s.usuario_id', Auth::id())
            ->select('s.id', 's.nr_solicitacao', 's.data_solicitacao', 's.data_necessidade', 's.status', 'c.Ca as obra',
                DB::raw('(SELECT COUNT(*) FROM solicitacao_compra_items i WHERE i.solicitacao_compra_id = s.id) as qtd_itens'))
            ->orderByDesc('s.id')->limit(15)->get();
        $hoje = date('Y-m-d');
        $prazo = date('Y-m-d', strtotime('+7 days'));
        return view('solicitacao_compra.almoxarifado', compact('obras', 'recentes', 'hoje', 'prazo'));
    }

    /**
     * Busca de produto da tela do almoxarifado: qualquer parte, em qualquer ordem ("barra 5/8 3mt" acha "BARRA DE ANCORAGEM 5/8 3M").
     * Fracao (5/8) vale inteira; medida (3mt, 3m, 3 metros) aceita as variacoes; palavra vale como pedaco ("barr").
     * Se nada casa, ignora as palavras que nao existem no cadastro e avisa quais foram.
     */
    public function produtosAlmoxarifado(Request $request)
    {
        $termo = trim((string) $request->termo);
        $tokens = $this->tokensAlmoxarifado($termo);
        if (!$tokens) return response()->json(['success' => true, 'produtos' => [], 'ignorados' => []]);
        $db = DB::connection($this->conexao());
        $escapa = function ($t) { return '%' . addcslashes($t, '%_\\') . '%'; };
        $buscar = function (array $toks) use ($db, $escapa) {
            $q = $db->table('prod')->select('Id', 'Descricao', 'und');
            foreach ($toks as $t) $q->where('Descricao', 'like', $escapa($t['sql']));
            $lista = [];
            foreach ($q->limit(3000)->get() as $p) {
                $d = $this->normalizarBusca((string) $p->Descricao);
                $pontos = 0; $ultimo = -1; $ok = true;
                foreach ($toks as $i => $t) {
                    if (!preg_match('#' . $t['re'] . '#u', $d, $m, PREG_OFFSET_CAPTURE)) { $ok = false; break; }
                    $pos = $m[0][1];
                    if ($pos > $ultimo) $pontos += 1;
                    if ($i === 0 && $pos === 0) $pontos += 3;
                    $ultimo = $pos;
                }
                if (!$ok) continue;
                $p->pontos = $pontos - strlen($d) / 200;
                $lista[] = $p;
            }
            usort($lista, function ($a, $b) { return [$b->pontos, $a->Descricao] <=> [$a->pontos, $b->Descricao]; });
            return array_slice($lista, 0, 30);
        };
        $res = $buscar($tokens);
        $ignorados = [];
        if (!$res && count($tokens) > 1) {
            $uteis = [];
            foreach ($tokens as $t) {
                if ($db->table('prod')->where('Descricao', 'like', $escapa($t['sql']))->exists()) $uteis[] = $t; else $ignorados[] = $t['raw'];
            }
            $atuais = $tokens;
            if ($uteis && count($uteis) < count($tokens)) { $atuais = $uteis; $res = $buscar($uteis); } else { $ignorados = []; }
            // Ainda sem resultado: solta uma palavra por vez (as ultimas palavras primeiro, medidas por ultimo).
            if (!$res && count($atuais) > 1) {
                $ordem = array_keys($atuais);
                usort($ordem, function ($a, $b) use ($atuais) { return [empty($atuais[$a]['w']) ? 1 : 0, -$a] <=> [empty($atuais[$b]['w']) ? 1 : 0, -$b]; });
                foreach ($ordem as $i) {
                    $sem = $atuais; unset($sem[$i]);
                    $r = $buscar(array_values($sem));
                    if ($r) { $res = $r; $ignorados[] = $atuais[$i]['raw']; break; }
                }
            }
        }
        if (!$res && ctype_digit($termo)) {
            $res = $db->table('prod')->select('Id', 'Descricao', 'und')->where('Id', $termo)->limit(1)->get()->all();
        }
        $out = array_map(function ($p) { return ['Id' => $p->Id, 'Descricao' => $p->Descricao, 'und' => $p->und]; }, $res);
        return response()->json(['success' => true, 'produtos' => $out, 'ignorados' => $ignorados]);
    }

    private function tokensAlmoxarifado(string $termo): array
    {
        $tokens = [];
        $conectivos = ['de', 'da', 'do', 'das', 'dos', 'com', 'para', 'sem', 'em', 'e', 'a', 'o'];
        foreach (preg_split('/[\s;]+/u', $this->normalizarBusca($termo), -1, PREG_SPLIT_NO_EMPTY) as $bruto) {
            $p = trim($bruto, '.,:-()"\'');
            if ($p === '' || in_array($p, $conectivos, true)) continue;
            if (preg_match('#^\d+/\d+$#', $p)) {
                $tokens[] = ['raw' => $p, 'sql' => $p, 're' => '(?<![\d/])' . preg_quote($p, '#') . '(?![\d/])'];
            } elseif (preg_match('#^(\d+(?:[.,]\d+)?)\s*(mts?|m|metros?|cm|mm|kg|lts?|l|un|pc|pca)$#u', $p, $m)) {
                $num = preg_replace('/[.,]/', '[.,]', $m[1]);
                $unid = in_array($m[2], ['m', 'mt', 'mts', 'metro', 'metros'], true) ? '(?:mts?|m|metros?)' : preg_quote($m[2], '#');
                $tokens[] = ['raw' => $p, 'sql' => $m[1], 're' => '(?<![\d.,/])' . $num . '\s*' . $unid . '(?![a-z0-9])'];
            } elseif (preg_match('#^\d+(?:[.,]\d+)?$#', $p)) {
                $num = preg_replace('/[.,]/', '[.,]', $p);
                $tokens[] = ['raw' => $p, 'sql' => $p, 're' => '(?<![\d.,/])' . $num . '(?!\d|[.,]\d)'];
            } else {
                if (mb_strlen($p) < 2) continue;
                if (mb_strlen($p) > 4 && mb_substr($p, -1) === 's') $p = mb_substr($p, 0, -1);
                $tokens[] = ['raw' => $p, 'sql' => $p, 're' => preg_quote($p, '#'), 'w' => true];
            }
        }
        return array_slice($tokens, 0, 8);
    }

    /** Listas do modal "Cadastro rapido de produto": as mesmas do prod/novo. */
    private function dadosCadastroRapidoProduto(): array
    {
        return [
            'proGrupo' => proGrupo::orderBy('gru_des')->get(),
            'und_medida' => und_medida::orderBy('descricao')->get(),
            'basesSincronizadas' => app(ProdutoSincronizadoService::class)->nomesBases(),
        ];
    }

    public function pesquisarProdutos(Request $request)
    {
        $termo = trim((string) $request->termo);
        $query = DB::connection($this->conexao())->table('prod')->select('Id', 'Descricao', 'und');
        if ($termo === '') return response()->json(['success'=>true, 'produtos'=>$query->orderBy('Descricao')->limit(50)->get()]);
        // Busca por palavra: "tijolo ceramico 6 furos" tambem acha "TIJOLOS".
        // Quem casa mais palavras vem primeiro.
        $palavras = $this->palavrasBusca($termo);
        $query->where(function ($q) use ($termo, $palavras) {
            $q->where('Id', 'like', '%' . $termo . '%')->orWhere('Descricao', 'like', '%' . $termo . '%');
            // Todas as palavras relevantes precisam aparecer (AND); conectivos ja saem de palavrasBusca.
            if ($palavras) $q->orWhere(function ($w) use ($palavras) {
                foreach ($palavras as $palavra) $w->where('Descricao', 'like', '%' . $palavra . '%');
            });
        });
        $termoNormalizado = $this->normalizarBusca($termo);
        $produtos = $query->limit(2000)->get()->filter(function ($produto) use ($termo, $termoNormalizado, $palavras) {
            // Confere em PHP sem acento/caixa, independente da collation do banco.
            if (strpos((string) $produto->Id, $termo) !== false) return true;
            $descricao = $this->normalizarBusca((string) $produto->Descricao);
            if (strpos($descricao, $termoNormalizado) !== false) return true;
            foreach ($palavras as $palavra) if (strpos($descricao, (string) $palavra) === false) return false;
            return (bool) $palavras;
        })->map(function ($produto) use ($termo, $termoNormalizado, $palavras) {
            $descricao = $this->normalizarBusca((string) $produto->Descricao);
            $pontos = (string) $produto->Id === $termo ? 100 : 0;
            if (strpos($descricao, $termoNormalizado) !== false) $pontos += 10;
            foreach ($palavras as $posicao => $palavra) {
                // Numero so conta inteiro ("6" nao casa com "0,6"); a primeira palavra
                // costuma ser o material ("tijolo", "cimento") e vale mais.
                if (is_numeric($palavra)) $pontos += preg_match('/(^|[^0-9])' . preg_quote($palavra, '/') . '([^0-9]|$)/', $descricao) ? 0.5 : 0;
                elseif (strpos($descricao, $palavra) !== false) $pontos += $posicao === 0 ? 3 : 1;
            }
            $produto->pontos = $pontos;
            return $produto;
        })->sort(function ($a, $b) { return [$b->pontos, $a->Descricao] <=> [$a->pontos, $b->Descricao]; })->take(50)->values();
        return response()->json(['success'=>true, 'produtos'=>$produtos]);
    }

    private function normalizarBusca(string $texto): string
    {
        $texto = mb_strtolower(trim($texto), 'UTF-8');
        return strtr($texto, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ü'=>'u','ç'=>'c']);
    }

    /** Palavras do termo sem preposicoes; plural vira singular ("tijolos" -> "tijolo"). */
    private function palavrasBusca(string $termo): array
    {
        $palavras = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', $this->normalizarBusca($termo), -1, PREG_SPLIT_NO_EMPTY) as $palavra) {
            if (in_array($palavra, ['de', 'da', 'do', 'das', 'dos', 'com', 'para', 'sem', 'em'], true)) continue;
            if (mb_strlen($palavra) < 2 && !is_numeric($palavra)) continue;
            if (mb_strlen($palavra) > 4 && mb_substr($palavra, -1) === 's') $palavra = mb_substr($palavra, 0, -1);
            $palavras[$palavra] = true;
        }
        return array_keys($palavras);
    }

    public function store(Request $request)
    {
        // A conta e opcional: quando quem pede nao sabe, quem compra define na analise.
        $validator = Validator::make($request->all(), ['id_centro_custo'=>'required', 'data_solicitacao'=>'required|date', 'data_necessidade'=>'required|date', 'itens'=>'required|array|min:1', 'itens.*.descricao'=>'required', 'itens.*.und'=>'required', 'itens.*.quantidade'=>'required', 'itens.*.imagem'=>'nullable|file|mimes:jpg,jpeg,png,webp,pdf|mimetypes:image/jpeg,image/png,image/webp,application/pdf|max:'.self::IMAGEM_MAX_KB], self::MENSAGENS_IMAGEM);
        if ($validator->fails()) return response()->json(['type'=>'error','title'=>'Erro','html'=>$validator->errors()->first(),'acao'=>'','timer'=>3000], 200);
        $conexao = $this->conexao();
        DB::connection($conexao)->beginTransaction();
        try {
            // Numero por centro de custo (2004/0004), gerado so aqui, com a linha do centro bloqueada.
            $gerado = SolicitacaoCompraNumeracao::proximo(DB::connection($conexao), $request->id_centro_custo);
            $numero = $gerado['numero'];
            $solicitacao = new solicitacao_compra();
            $solicitacao->setConnection($conexao);
            $solicitacao->nr_solicitacao = $numero;
            $solicitacao->codigo_centro = $gerado['codigo_centro'];
            $solicitacao->sequencia_centro = $gerado['sequencia'];
            $solicitacao->id_centro_custo = $request->id_centro_custo;
            $solicitacao->id_conta = $request->id_conta ?: null;
            $solicitacao->data_solicitacao = $request->data_solicitacao;
            $solicitacao->data_necessidade = $request->data_necessidade;
            $solicitacao->status = 'SOLICITADO';
            $solicitacao->obs = $request->obs ?: null;
            $solicitacao->usuario_id = Auth::id();
            $solicitacao->enviada_em = date('Y-m-d H:i:s');
            $solicitacao->save();
            foreach ($request->itens as $item) {
                $quantidade = $this->normalizarNumero($item['quantidade'] ?? 0);
                if ($quantidade <= 0) throw new \Exception('Quantidade invalida para o item ' . ($item['descricao'] ?? '') . '.');
                $novo = new solicitacao_compra_item();
                $novo->setConnection($conexao);
                $novo->solicitacao_compra_id = $solicitacao->id;
                $novo->produto_id = !empty($item['produto_id']) ? $item['produto_id'] : null;
                $novo->descricao = $item['descricao'];
                $novo->und = $item['und'];
                $novo->quantidade = $quantidade;
                $novo->quantidade_atendida = 0;
                $novo->quantidade_saldo = $quantidade;
                $novo->data_necessidade = !empty($item['data_necessidade']) ? $item['data_necessidade'] : $request->data_necessidade;
                $novo->status = 'PENDENTE';
                $novo->obs = !empty($item['obs']) ? $item['obs'] : null;
                $novo->save();
                $this->gravarImagemItem($conexao, $novo->id, $item);
            }
            DB::connection($conexao)->commit();
            app(Avisos::class)->novaSolicitacao($conexao, (int) $solicitacao->id);
            return response()->json(['type'=>'success','title'=>'Sucesso','html'=>'Solicitacao ' . $numero . ' salva com sucesso.','acao'=>'voltar','timer'=>1200], 200);
        } catch (\Exception $e) {
            DB::connection($conexao)->rollBack();
            return response()->json(['type'=>'error','title'=>'Erro','html'=>$e->getMessage(),'acao'=>'','timer'=>3000], 200);
        }
    }

    private const IMAGEM_MAX_KB = 5120;
    private const MENSAGENS_IMAGEM = [
        'itens.*.imagem.mimes' => 'O anexo do item deve ser imagem (JPG, PNG, WEBP) ou PDF.',
        'itens.*.imagem.mimetypes' => 'O anexo do item deve ser imagem (JPG, PNG, WEBP) ou PDF.',
        'itens.*.imagem.max' => 'O anexo do item deve ter no máximo 5 MB.',
        'itens.*.imagem.file' => 'Não foi possível enviar o anexo do item.',
        'itens.*.imagem.uploaded' => 'Não foi possível enviar o anexo do item (arquivo maior que o limite do servidor).',
    ];

    /** Uma imagem por item: enviar substitui a atual; `remover_imagem` apaga sem substituir. */
    private function gravarImagemItem($conexao, $itemId, array $item): void
    {
        $arquivo = $item['imagem'] ?? null;
        $remover = !empty($item['remover_imagem']);
        if (!($arquivo instanceof UploadedFile) && !$remover) return;

        if ($arquivo instanceof UploadedFile) {
            $mimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
            $extensao = $mimes[$arquivo->getMimeType()] ?? null;
            if (!$extensao) throw new \Exception('O anexo do item deve ser imagem (JPG, PNG, WEBP) ou PDF.');
            $caminho = $arquivo->storeAs('solicitacao_compra/' . $this->conexao() . '/' . $itemId, \Illuminate\Support\Str::uuid() . '.' . $extensao, 'local');
            if (!$caminho) throw new \Exception('Não foi possível gravar a imagem do item.');
        }

        $this->apagarImagensItens($conexao, [$itemId]);

        if ($arquivo instanceof UploadedFile) {
            $anexo = new solicitacao_compra_item_anexo();
            $anexo->setConnection($conexao);
            $anexo->solicitacao_compra_item_id = $itemId;
            $anexo->disco = 'local';
            $anexo->caminho = $caminho;
            $anexo->nome_original = mb_substr($arquivo->getClientOriginalName(), 0, 255);
            $anexo->mime = $arquivo->getMimeType();
            $anexo->tamanho = (int) $arquivo->getSize();
            $anexo->usuario_id = Auth::id();
            $anexo->save();
        }
    }

    private function apagarImagensItens($conexao, array $itemIds): void
    {
        if (!$itemIds) return;
        $anexos = DB::connection($conexao)->table('solicitacao_compra_item_anexos')->whereIn('solicitacao_compra_item_id', $itemIds)->get(['id', 'disco', 'caminho']);
        foreach ($anexos as $anexo) {
            try { Storage::disk($anexo->disco)->delete($anexo->caminho); } catch (\Exception $e) { /* arquivo ja ausente */ }
        }
        DB::connection($conexao)->table('solicitacao_compra_item_anexos')->whereIn('id', $anexos->pluck('id')->all())->delete();
    }

    /** [item_id => anexo] (a imagem mais recente de cada item). Com $base64, o anexo traz `data_uri` para o PDF. */
    private function imagensPorItem($conexao, array $itemIds, bool $base64 = false): array
    {
        if (!$itemIds) return [];
        $mapa = [];
        $anexos = DB::connection($conexao)->table('solicitacao_compra_item_anexos')->whereIn('solicitacao_compra_item_id', $itemIds)->orderBy('id')->get();
        foreach ($anexos as $anexo) {
            if ($base64 && $anexo->mime !== 'application/pdf') {
                try { $anexo->data_uri = 'data:' . $anexo->mime . ';base64,' . base64_encode(Storage::disk($anexo->disco)->get($anexo->caminho)); } catch (\Exception $e) { continue; }
            }
            $mapa[$anexo->solicitacao_compra_item_id] = $anexo;
        }
        return $mapa;
    }

    /** Entrega a imagem por rota autenticada; o arquivo nao e publico. */
    public function imagemItem($id)
    {
        $anexo = DB::connection($this->conexao())->table('solicitacao_compra_item_anexos')->where('id', $id)->first();
        if (!$anexo || !Storage::disk($anexo->disco)->exists($anexo->caminho)) abort(404);
        return response(Storage::disk($anexo->disco)->get($anexo->caminho), 200, [
            'Content-Type' => $anexo->mime,
            'Content-Disposition' => 'inline; filename="' . addslashes((string) $anexo->nome_original) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private const MSG_BLOQUEADA = 'Esta solicitação não pode ser alterada porque o pedido de compra já foi gerado.';

    /** Coluna `tem_pedido` das listagens (alias `s` = solicitacao_compras); mesma regra de pedidoJaGerado(). */
    private function sqlTemPedido()
    {
        return DB::raw('(CASE WHEN EXISTS (SELECT 1 FROM pedido p WHERE p.solicitacao_compra_id = s.id) OR EXISTS (SELECT 1 FROM pedido_items pi INNER JOIN solicitacao_compra_items si ON si.id = pi.solicitacao_compra_item_id WHERE si.solicitacao_compra_id = s.id) OR EXISTS (SELECT 1 FROM solicitacao_compra_items ia WHERE ia.solicitacao_compra_id = s.id AND ia.quantidade_atendida > 0) THEN 1 ELSE 0 END) as tem_pedido');
    }

    /** Existe pedido (ou item de pedido / quantidade atendida) ligado a solicitacao? Consulta o banco, nao o texto do status. */
    private function pedidoJaGerado($conexao, $id): bool
    {
        $db = DB::connection($conexao);
        if ($db->table('pedido')->where('solicitacao_compra_id', $id)->exists()) return true;
        if ($db->table('pedido_items as pi')->join('solicitacao_compra_items as si', 'si.id', '=', 'pi.solicitacao_compra_item_id')->where('si.solicitacao_compra_id', $id)->exists()) return true;
        return $db->table('solicitacao_compra_items')->where('solicitacao_compra_id', $id)->where('quantidade_atendida', '>', 0)->exists();
    }

    /** Mesma visibilidade das listagens: quem acessa a rota (Engenharia ou Compras) edita/exclui, desde que nao haja pedido. */
    private function buscarEditavel($conexao, $id, $travar = false)
    {
        $query = solicitacao_compra::on($conexao)->where('id', $id);
        if ($travar) $query->lockForUpdate();
        return $query->first();
    }

    private function respostaBloqueada()
    {
        return response()->json(['type'=>'error','title'=>'Atenção','html'=>self::MSG_BLOQUEADA,'message'=>self::MSG_BLOQUEADA,'acao'=>'','timer'=>0], 422);
    }

    public function edit($id)
    {
        $conexao = $this->conexao();
        $solicitacao = $this->buscarEditavel($conexao, $id);
        if (!$solicitacao) abort(404);
        if ($this->pedidoJaGerado($conexao, $id)) return $this->respostaBloqueada();
        $itens = solicitacao_compra_item::on($conexao)->where('solicitacao_compra_id', $id)->orderBy('id')->get(['id', 'produto_id', 'descricao', 'und', 'quantidade', 'data_necessidade', 'obs']);
        $centros_custo = ca::where('tipo_ca', 'D')->orderBy('Ca')->get();
        $contas = conta::orderBy('Conta')->get();
        $proximoNrSolicitacao = $solicitacao->nr_solicitacao;
        $imagens = $this->imagensPorItem($conexao, $itens->pluck('id')->all());
        return view('solicitacao_compra.create', array_merge(compact('centros_custo', 'contas', 'proximoNrSolicitacao', 'solicitacao', 'itens', 'imagens'), $this->dadosCadastroRapidoProduto()));
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), ['id_centro_custo'=>'required', 'data_solicitacao'=>'required|date', 'data_necessidade'=>'required|date', 'itens'=>'required|array|min:1', 'itens.*.descricao'=>'required', 'itens.*.und'=>'required', 'itens.*.quantidade'=>'required', 'itens.*.imagem'=>'nullable|file|mimes:jpg,jpeg,png,webp,pdf|mimetypes:image/jpeg,image/png,image/webp,application/pdf|max:'.self::IMAGEM_MAX_KB], self::MENSAGENS_IMAGEM);
        if ($validator->fails()) return response()->json(['type'=>'error','title'=>'Erro','html'=>$validator->errors()->first(),'acao'=>'','timer'=>3000], 200);
        $conexao = $this->conexao();
        $db = DB::connection($conexao);
        $db->beginTransaction();
        try {
            $solicitacao = $this->buscarEditavel($conexao, $id, true);
            if (!$solicitacao) { $db->rollBack(); return response()->json(['type'=>'error','title'=>'Erro','html'=>'Solicitação não encontrada.','acao'=>'','timer'=>3000], 404); }
            if ($this->pedidoJaGerado($conexao, $id)) { $db->rollBack(); return $this->respostaBloqueada(); }
            $numero = (string) $solicitacao->nr_solicitacao; // o numero e gerado so no primeiro salvamento
            $solicitacao->id_centro_custo = $request->id_centro_custo;
            $solicitacao->id_conta = $request->id_conta ?: null;
            $solicitacao->data_solicitacao = $request->data_solicitacao;
            $solicitacao->data_necessidade = $request->data_necessidade;
            $solicitacao->obs = $request->obs ?: null;
            $solicitacao->save();
            $existentes = solicitacao_compra_item::on($conexao)->where('solicitacao_compra_id', $id)->lockForUpdate()->get()->keyBy('id');
            $idsItens = [];
            foreach (array_values($request->itens) as $item) {
                $quantidade = $this->normalizarNumero($item['quantidade'] ?? 0);
                if ($quantidade <= 0) throw new \Exception('Quantidade inválida para o item ' . ($item['descricao'] ?? '') . '.');
                $itemId = !empty($item['id']) ? (int) $item['id'] : 0;
                if ($itemId) {
                    $registro = $existentes->get($itemId);
                    if (!$registro) throw new \Exception('Item não pertence a esta solicitação.');
                } else {
                    $registro = new solicitacao_compra_item();
                    $registro->setConnection($conexao);
                    $registro->solicitacao_compra_id = $solicitacao->id;
                    $registro->quantidade_atendida = 0;
                    $registro->status = 'PENDENTE';
                }
                $registro->produto_id = !empty($item['produto_id']) ? $item['produto_id'] : null;
                $registro->descricao = $item['descricao'];
                $registro->und = $item['und'];
                $registro->quantidade = $quantidade;
                $registro->quantidade_saldo = $quantidade;
                $registro->data_necessidade = !empty($item['data_necessidade']) ? $item['data_necessidade'] : $request->data_necessidade;
                $registro->obs = !empty($item['obs']) ? $item['obs'] : null;
                $registro->save();
                $this->gravarImagemItem($conexao, $registro->id, $item);
                $idsItens[] = $registro->id;
            }
            $this->apagarImagensItens($conexao, solicitacao_compra_item::on($conexao)->where('solicitacao_compra_id', $id)->whereNotIn('id', $idsItens)->pluck('id')->all());
            solicitacao_compra_item::on($conexao)->where('solicitacao_compra_id', $id)->whereNotIn('id', $idsItens)->delete();
            $db->commit();
            return response()->json(['type'=>'success','title'=>'Sucesso','html'=>'Solicitação ' . $numero . ' atualizada com sucesso.','acao'=>'','timer'=>1500,'itens'=>$idsItens,'imagens'=>array_map(function ($a) { return $a->id; }, $this->imagensPorItem($conexao, $idsItens))], 200);
        } catch (\Exception $e) {
            $db->rollBack();
            return response()->json(['type'=>'error','title'=>'Erro','html'=>$e->getMessage(),'acao'=>'','timer'=>3000], 200);
        }
    }

    public function destroy($id)
    {
        $conexao = $this->conexao();
        $db = DB::connection($conexao);
        $db->beginTransaction();
        try {
            $solicitacao = $this->buscarEditavel($conexao, $id, true);
            if (!$solicitacao) { $db->rollBack(); return response()->json(['type'=>'error','title'=>'Erro','html'=>'Solicitação não encontrada.','acao'=>'','timer'=>3000], 404); }
            if ($this->pedidoJaGerado($conexao, $id)) { $db->rollBack(); return $this->respostaBloqueada(); }
            $this->apagarImagensItens($conexao, solicitacao_compra_item::on($conexao)->where('solicitacao_compra_id', $id)->pluck('id')->all());
            solicitacao_compra_item::on($conexao)->where('solicitacao_compra_id', $id)->delete();
            $solicitacao->delete();
            $db->commit();
            return response()->json(['type'=>'success','title'=>'Sucesso','html'=>'Solicitação ' . $solicitacao->nr_solicitacao . ' excluída com sucesso.','acao'=>'','timer'=>1500], 200);
        } catch (\Exception $e) {
            $db->rollBack();
            return response()->json(['type'=>'error','title'=>'Erro','html'=>'Não foi possível excluir a solicitação.','acao'=>'','timer'=>3000], 200);
        }
    }

    public function analise($id)
    {
        $conexao = $this->conexao();
        $solicitacao = $this->buscarSolicitacao($conexao, $id);
        if (!$solicitacao) return redirect()->route('solicitacaoCompra.index')->with('error', 'Solicitacao nao encontrada.');
        $itens = DB::connection($conexao)->table('solicitacao_compra_items')->where('solicitacao_compra_id', $id)->orderBy('id')->get();
        $pedidosGerados = $this->buscarPedidosGerados($conexao, $id);
        $imagens = $this->imagensPorItem($conexao, $itens->pluck('id')->all());
        // Conta prevista de cada item (pelo subgrupo/grupo do produto), so para mostrar na tela.
        [$mapaGC, $prodGC] = $this->contasPorGrupo($conexao, $itens->pluck('produto_id')->all());
        $nomesConta = $mapaGC ? DB::connection($conexao)->table('conta')->whereIn('Cod', array_values(array_unique($mapaGC)))->pluck('Conta', 'Cod')->all() : [];
        $contaDoItem = [];
        foreach ($itens as $it) {
            $cod = $this->contaDoProduto($it->produto_id, $mapaGC, $prodGC);
            if ($cod !== '') $contaDoItem[$it->id] = ['cod' => $cod, 'nome' => $nomesConta[$cod] ?? ''];
        }
        // Conta padrao sugerida: a conta (do cadastro do produto) que aparece em mais itens.
        $contaSugerida = '';
        if ($contaDoItem) {
            $cont = array_count_values(array_column($contaDoItem, 'cod'));
            arsort($cont);
            $contaSugerida = (string) array_key_first($cont);
        }
        // Itens ja atendidos: mostra o que foi gravado no pedido (valor, desconto, entrega, total liquido).
        $itensPedido = DB::connection($conexao)->table('pedido_items as pi')
            ->join('pedido as p', 'p.id', '=', 'pi.pedido_id')
            ->where('p.solicitacao_compra_id', $id)
            ->orderBy('pi.id')
            ->get(['pi.id', 'pi.pedido_id', 'pi.quantidade_saldo', 'pi.solicitacao_compra_item_id', 'pi.quantidade', 'pi.valor_unitario', 'pi.desconto_tipo', 'pi.desconto_valor', 'pi.desconto_calculado', 'pi.valor_total', 'pi.data_entrega', 'pi.data_entrega_informada', 'p.data_entrega as pedido_entrega'])
            ->groupBy('solicitacao_compra_item_id');
        // Sem itens pendentes, o resumo do rodape mostra os totais dos pedidos gerados.
        $resumoGerado = ['bruto' => 0, 'desconto' => 0, 'frete' => 0, 'total' => 0];
        if ($itens->where('quantidade_saldo', '>', 0)->count() === 0) {
            foreach (DB::connection($conexao)->table('pedido')->where('solicitacao_compra_id', $id)->get(['subtotal_bruto', 'desconto_total', 'frete', 'total']) as $pg) {
                $bruto = (float) $pg->subtotal_bruto > 0 ? (float) $pg->subtotal_bruto : (float) $pg->total;
                $resumoGerado['bruto'] += $bruto;
                $resumoGerado['desconto'] += (float) $pg->desconto_total;
                $resumoGerado['frete'] += (float) $pg->frete;
                $resumoGerado['total'] += (float) $pg->total;
            }
        }
        // Pedidos ja gerados (ex.: pela cotacao): mostra o frete e o fornecedor deles nos campos gerais
        $geradosResumo = DB::connection($conexao)->table('pedido')->where('solicitacao_compra_id', $id)->get(['fornecedor_id', 'frete', 'id_conta', 'cond_pgto']);
        $freteGerado = (float) $geradosResumo->sum('frete');
        $fornecedoresGerados = $geradosResumo->pluck('fornecedor_id')->unique()->values();
        $fornecedorPadraoGerado = $fornecedoresGerados->count() === 1 ? $fornecedoresGerados->first() : null;
        $contaPadraoGerada = $geradosResumo->pluck('id_conta')->filter()->unique()->count() === 1 ? $geradosResumo->pluck('id_conta')->filter()->first() : null;
        $condPgtoGerada = $geradosResumo->pluck('cond_pgto')->filter()->unique()->count() === 1 ? $geradosResumo->pluck('cond_pgto')->filter()->first() : null;
        $fornecedores = clientes::where('Forn', -1)->orderBy('Razao')->get();
        $contas = conta::orderBy('Conta')->get();
        if ($solicitacao->status === 'SOLICITADO') {
            DB::connection($conexao)->table('solicitacao_compras')->where('id', $id)->update(['status'=>'EM ANALISE','updated_at'=>date('Y-m-d H:i:s')]);
            $solicitacao->status = 'EM ANALISE';
            app(Avisos::class)->statusSolicitacao($conexao, (int) $id, Auth::id());
        }
        $unidades = DB::connection($conexao)->table('und_medida')->orderBy('und')->get(['und', 'descricao'])->unique(function ($u) { return mb_strtoupper(trim((string) $u->und)); })->values();
        return view('solicitacao_compra.analise', compact('solicitacao', 'itens', 'contaDoItem', 'contaSugerida', 'fornecedores', 'freteGerado', 'fornecedorPadraoGerado', 'fornecedoresGerados', 'contaPadraoGerada', 'condPgtoGerada', 'pedidosGerados', 'contas', 'unidades', 'imagens', 'itensPedido', 'resumoGerado'));
    }

    public function salvarAnalise(Request $request, $id)
    {
        $conexao = $this->conexao();
        if (!DB::connection($conexao)->table('solicitacao_compras')->where('id', $id)->exists()) return response()->json(['type'=>'error','title'=>'Erro','html'=>'Solicitacao nao encontrada.','acao'=>'','timer'=>3000], 200);
        DB::connection($conexao)->table('solicitacao_compras')->where('id', $id)->update(['status'=>'EM ANALISE','updated_at'=>date('Y-m-d H:i:s')]);
        return response()->json(['type'=>'success','title'=>'Sucesso','html'=>'Analise salva.','acao'=>'','timer'=>1200], 200);
    }


    /**
     * Quem compra define o codigo do cadastro para um item pedido em texto livre
     * (bot ou tela). A descricao e a unidade passam a ser as do cadastro; como foi
     * pedido fica na observacao do item.
     */
    public function definirProduto(Request $request, $id, $itemId)
    {
        $conexao = $this->conexao();
        $db = DB::connection($conexao);
        $db->beginTransaction();
        try {
            $solicitacao = solicitacao_compra::on($conexao)->lockForUpdate()->find($id);
            if (!$solicitacao) throw new \Exception('Solicitacao nao encontrada.');
            if (in_array($solicitacao->status, ['PEDIDO GERADO', 'CANCELADO'])) throw new \Exception('Esta solicitacao nao permite alteracao.');
            $item = solicitacao_compra_item::on($conexao)->lockForUpdate()->where('solicitacao_compra_id', $id)->where('id', $itemId)->first();
            if (!$item) throw new \Exception('Item nao encontrado.');
            if ((float) $item->quantidade_atendida > 0) throw new \Exception('Este item ja tem pedido gerado; o codigo nao pode mais ser trocado.');
            $produto = $db->table('prod')->where('Id', (int) $request->produto_id)->first();
            if (!$produto) throw new \Exception('Produto nao encontrado no cadastro.');
            $und = trim((string) $request->und);
            if ($und === '') $und = trim((string) $produto->und);
            $unidade = $db->table('und_medida')->whereRaw('UPPER(TRIM(und)) = ?', [mb_strtoupper($und, 'UTF-8')])->first();
            if (!$unidade) throw new \Exception('Unidade "' . $und . '" nao cadastrada.');
            $und = trim((string) $unidade->und);
            $quantidade = $request->filled('quantidade') ? $this->normalizarNumero($request->quantidade) : (float) $item->quantidade;
            if ($quantidade <= 0) throw new \Exception('Quantidade invalida.');
            $descricao = trim((string) $produto->descricao);
            $mudou = $descricao !== trim((string) $item->descricao) || $und !== trim((string) $item->und) || abs($quantidade - (float) $item->quantidade) > 0.0005;
            // Guarda so a primeira versao: e o que a pessoa pediu de fato.
            if ($mudou && strpos((string) $item->obs, 'Pedido como:') === false) {
                $item->obs = trim($item->obs . "\nPedido como: " . trim((string) $item->descricao) . ' - ' . Formato::quantidade($item->quantidade) . ' ' . trim((string) $item->und));
            }
            $item->produto_id = (int) $produto->Id;
            $item->descricao = $descricao;
            $item->und = $und;
            $item->quantidade = $quantidade;
            $item->quantidade_saldo = $quantidade;
            $item->save();
            $db->commit();
            return response()->json(['type'=>'success', 'item'=>['id'=>$item->id, 'produto_id'=>$item->produto_id, 'descricao'=>$item->descricao, 'und'=>$item->und, 'quantidade'=>(float) $item->quantidade, 'obs'=>$item->obs]], 200);
        } catch (\Exception $e) {
            $db->rollBack();
            return response()->json(['type'=>'error', 'title'=>'Erro', 'html'=>$e->getMessage()], 200);
        }
    }

    public function opcoesProdutoAutomatico()
    {
        $db = DB::connection($this->conexao());
        return response()->json([
            'success'=>true,
            'grupos'=>$db->table('prod_grupo')->select('gru_cod','gru_des')->orderBy('gru_des')->get(),
            'unidades'=>$db->table('und_medida')->select('und','descricao')->orderBy('descricao')->get()
        ], 200);
    }

    public function subgruposProdutoAutomatico(Request $request)
    {
        $grupo = (int) $request->input('grupo');
        return response()->json(['success'=>true, 'subgrupos'=>DB::connection($this->conexao())->table('prod_sub_grupo')->select('gru_cod','sub_cod','sub_des')->where('gru_cod',$grupo)->orderBy('sub_des')->get()], 200);
    }

    private function prepararProdutoAutomatico($db, solicitacao_compra_item $item, array $configuracao, array &$criados, array &$vinculados)
    {
        if (!empty($item->produto_id)) return (int) $item->produto_id;
        $descricao = trim((string) $item->descricao);
        $grupo = (int) ($configuracao['grupo'] ?? 0);
        $subgrupo = (int) ($configuracao['subgrupo'] ?? 0);
        $und = trim((string) ($configuracao['unidade'] ?? ''));
        $undConversao = trim((string) ($configuracao['unidade_conversao'] ?? $und));
        $fator = (float) ($configuracao['fator'] ?? 1);
        $operador = ($configuracao['operador'] ?? '*') === '/' ? '/' : '*';
        if ($descricao === '') throw new \Exception('Descricao vazia no item ' . $item->id . '.');
        if ($grupo <= 0 || $subgrupo <= 0) throw new \Exception('Selecione grupo e subgrupo para "' . $descricao . '".');
        if ($und === '' || $undConversao === '') throw new \Exception('Selecione as unidades para "' . $descricao . '".');
        if ($fator <= 0) throw new \Exception('O fator de conversao de "' . $descricao . '" deve ser maior que zero.');
        if ($grupo === 999 && !$db->table('prod_grupo')->where('gru_cod',999)->exists()) $db->table('prod_grupo')->insert(['gru_cod'=>999,'gru_des'=>'Padrao']);
        if ($grupo === 999 && $subgrupo === 999 && !$db->table('prod_sub_grupo')->where('gru_cod',999)->where('sub_cod',999)->exists()) $db->table('prod_sub_grupo')->insert(['gru_cod'=>999,'sub_cod'=>999,'sub_des'=>'Padrao']);
        if (!$db->table('prod_grupo')->where('gru_cod',$grupo)->exists()) throw new \Exception('Grupo invalido para "' . $descricao . '".');
        if (!$db->table('prod_sub_grupo')->where('gru_cod',$grupo)->where('sub_cod',$subgrupo)->exists()) throw new \Exception('Subgrupo invalido para "' . $descricao . '".');
        $u1=$db->table('und_medida')->whereRaw('LOWER(TRIM(und)) = ?', [mb_strtolower($und,'UTF-8')])->first();
        $u2=$db->table('und_medida')->whereRaw('LOWER(TRIM(und)) = ?', [mb_strtolower($undConversao,'UTF-8')])->first();
        if (!$u1 || !$u2) throw new \Exception('Selecione unidades cadastradas para "' . $descricao . '".');
        $und=trim((string)$u1->und);$undConversao=trim((string)$u2->und);
        $produto=$db->table('prod')->whereRaw('LOWER(TRIM(descricao)) = ?', [mb_strtolower($descricao,'UTF-8')])->whereRaw('LOWER(TRIM(und)) = ?', [mb_strtolower($und,'UTF-8')])->lockForUpdate()->first();
        if (!$produto) {
            $produtoId=$db->table('prod')->insertGetId(['gru_cod'=>$grupo,'sub_cod'=>$subgrupo,'descricao'=>$descricao,'und'=>$und,'tipo'=>'Consumo','mov_estoque'=>'Sim'],'Id');
            $criados[]=['item_id'=>$item->id,'id'=>$produtoId,'descricao'=>$descricao,'grupo'=>$grupo,'subgrupo'=>$subgrupo,'und'=>$und];
        } else {
            $produtoId=(int)$produto->Id;
            $vinculados[]=['item_id'=>$item->id,'id'=>$produtoId,'descricao'=>$descricao,'und'=>$und];
        }
        // Conversao so existe quando a unidade informada difere da principal.
        if (mb_strtolower($undConversao,'UTF-8') !== mb_strtolower($und,'UTF-8') && !$db->table('prod_conversao')->where('id_prod',$produtoId)->whereRaw('LOWER(TRIM(und)) = ?', [mb_strtolower($undConversao,'UTF-8')])->exists()) $db->table('prod_conversao')->insert(['id_prod'=>$produtoId,'und'=>$undConversao,'fator'=>$fator,'operador'=>$operador]);
        $item->produto_id=$produtoId;$item->und=$und;$item->save();
        return $produtoId;
    }

    public function gerarPedidos(Request $request, $id)
    {
        $validator = Validator::make($request->all(), ['itens'=>'required|array|min:1']);
        if ($validator->fails()) return response()->json(['type'=>'error','title'=>'Erro','html'=>'Selecione ao menos um item.','acao'=>'','timer'=>3000], 200);
        $conexao = $this->conexao();
        DB::connection($conexao)->beginTransaction();
        try {
            $solicitacao = solicitacao_compra::on($conexao)->lockForUpdate()->find($id);
            if (!$solicitacao) throw new \Exception('Solicitacao nao encontrada.');
            if (in_array($solicitacao->status, ['PEDIDO GERADO', 'NOTA GERADA', 'CANCELADO'])) throw new \Exception('Esta solicitacao nao permite gerar novos pedidos.');
            $grupos = [];
            $pedidosGerados = [];
            $pedidoIdsGerados = [];
            $produtosCriados = [];
            $produtosVinculados = [];
            $gruposEntrada = [];
            $configuracoesProdutos = $request->input('configuracoes_produtos', []);
            // Conta: a do item, senao a padrao da analise, senao a da solicitacao.
            // Cada nota tem uma conta so, entao sai um pedido por fornecedor e por conta.
            $contaTela = trim((string) $request->conta_padrao_id);   // so vale para todos os itens se a pessoa escolheu na tela
            $contaSugerida = $contaTela;
            if ($request->input('conta_padrao_manual') !== '1') $contaTela = '';
            $contaPadrao = $contaTela !== '' ? $contaTela : $contaSugerida;
            if ($contaPadrao === '') $contaPadrao = trim((string) $solicitacao->id_conta);
            // Tela em branco: cada item usa a conta do seu subgrupo/grupo de produto; sem cadastro, cai na conta da solicitacao.
            [$mapaGrupoConta, $produtoGrupo] = $this->contasPorGrupo($conexao, DB::connection($conexao)->table('solicitacao_compra_items')->where('solicitacao_compra_id', $id)->pluck('produto_id')->all());
            $contasValidas = DB::connection($conexao)->table('conta')->pluck('Cod')->map(function ($cod) { return (string) $cod; })->all();
            foreach ($request->itens as $itemId=>$dados) {
                if (empty($dados['selecionado'])) continue;
                $item = solicitacao_compra_item::on($conexao)->lockForUpdate()->where('solicitacao_compra_id', $id)->where('id', $itemId)->first();
                if (!$item || (float) $item->quantidade_saldo <= 0) continue;
                $configuracaoItem = isset($configuracoesProdutos[$itemId]) && is_array($configuracoesProdutos[$itemId]) ? $configuracoesProdutos[$itemId] : [];
                if (!empty($configuracaoItem['grupo']) && !empty($configuracaoItem['subgrupo'])) {
                    // Classificacao opcional: cadastra/vincula somente quando informada.
                    $this->prepararProdutoAutomatico(DB::connection($conexao), $item, $configuracaoItem, $produtosCriados, $produtosVinculados);
                }
                // Sem classificacao: mantem descricao livre e produto_id nulo.
                $fornecedorId = trim((string) ($dados['fornecedor_id'] ?? ''));
                if ($fornecedorId === '') $fornecedorId = trim((string) $request->fornecedor_padrao_id);
                $quantidade = $this->normalizarNumero($dados['quantidade'] ?? 0);
                $valorUnitario = $this->normalizarNumero($dados['valor_unitario'] ?? 0);
                if ($fornecedorId === '') throw new \Exception('Informe o fornecedor padrao ou especifico do item "' . $item->descricao . '".');
                if ($quantidade <= 0 || $quantidade > (float) $item->quantidade_saldo) throw new \Exception('Quantidade invalida para o item "' . $item->descricao . '".');
                if ($valorUnitario <= 0) throw new \Exception('Informe o valor unitario do item "' . $item->descricao . '".');
                // Desconto do item: R$ (V) ou % (P). Total do item = quantidade x valor unitario - desconto.
                $descontoTipo = (($dados['desconto_tipo'] ?? 'V') === 'P') ? 'P' : 'V';
                $descontoValor = max(0, $this->normalizarNumero($dados['desconto_valor'] ?? 0));
                if ($descontoTipo === 'P' && $descontoValor > 100) throw new \Exception('O desconto percentual do item "' . $item->descricao . '" nao pode passar de 100%.');
                $bruto = round($quantidade * $valorUnitario, 2);
                $descontoCalculado = round($descontoTipo === 'P' ? $bruto * $descontoValor / 100 : $descontoValor, 2);
                if ($descontoCalculado > $bruto) throw new \Exception('O desconto do item "' . $item->descricao . '" e maior que o valor do item.');
                // Entrega do item; a data de necessidade original da solicitacao nao e alterada.
                $entregaItem = $this->dataValida($dados['data_entrega'] ?? null) ?: ($item->data_necessidade ?: $solicitacao->data_necessidade);
                // Regra temporaria: todos os itens usam a conta padrao do cabecalho (sem conta por item / rateio).
                $contaId = $contaTela !== '' ? $contaTela : ($this->contaDoProduto($item->produto_id, $mapaGrupoConta, $produtoGrupo) ?: $contaPadrao);
                // Conta opcional: sem conta, o pedido segue (0 = sem conta); informada, precisa existir.
                if ($contaId !== '' && !in_array($contaId, $contasValidas, true)) throw new \Exception('Conta informada nao encontrada.');
                $grupos[$fornecedorId . '|' . $contaId][] = ['model'=>$item,'quantidade'=>$quantidade,'valor_unitario'=>$valorUnitario,'fornecedor_id'=>$fornecedorId,'id_conta'=>(int) $contaId,'bruto'=>$bruto,'desconto_tipo'=>$descontoTipo,'desconto_valor'=>$descontoValor,'desconto_calculado'=>$descontoCalculado,'entrega'=>$entregaItem];
            }
            if (count($grupos) === 0) throw new \Exception('Selecione ao menos um item para gerar pedido.');
            if (empty($solicitacao->id_conta) && $contaPadrao !== '') $solicitacao->id_conta = (int) $contaPadrao;
            $pedidosGerados = [];
            // Frete total informado: rateado entre os pedidos pelo total liquido (o ultimo recebe o resto).
            $freteTotal = max(0, $this->normalizarNumero($request->input('frete_total', 0)));
            $freteRestante = round($freteTotal, 2);
            $entregaGeral = $this->dataValida($request->input('entrega_geral')) ?: $solicitacao->data_necessidade;
            $liquidoGeral = 0;
            foreach ($grupos as $itensGrupo) foreach ($itensGrupo as $dg) $liquidoGeral += $dg['bruto'] - $dg['desconto_calculado'];
            $quantidadeGrupos = count($grupos);
            $posicaoGrupo = 0;
            // Frete por fornecedor (vem da cotacao): cada fornecedor leva o seu; dentro dele, rateado entre os seus pedidos pelo total liquido.
            $freteFornecedor = [];
            foreach ((array) $request->input('frete_fornecedor', []) as $fidf => $vf) {
                $freteFornecedor[(string) $fidf] = max(0, $this->normalizarNumero($vf));
            }
            $liquidoPorForn = []; $gruposPorForn = [];
            if ($freteFornecedor) {
                foreach ($grupos as $itensGrupo) {
                    $fk = (string) $itensGrupo[0]['fornecedor_id'];
                    $gruposPorForn[$fk] = ($gruposPorForn[$fk] ?? 0) + 1;
                    foreach ($itensGrupo as $dg) $liquidoPorForn[$fk] = ($liquidoPorForn[$fk] ?? 0) + $dg['bruto'] - $dg['desconto_calculado'];
                }
                $freteTotal = round(array_sum($freteFornecedor), 2);
                $freteRestante = $freteTotal;
            }
            $restoForn = $freteFornecedor;
            foreach ($grupos as $chaveGrupo=>$itensFornecedor) {
                $posicaoGrupo++;
                $fornecedorId = $itensFornecedor[0]['fornecedor_id'];
                $pedido = new pedido();
                $pedido->setConnection($conexao);
                $pedido->solicitacao_compra_id = $solicitacao->id;
                $pedido->fornecedor_id = $fornecedorId;
                $pedido->id_centro_custo = $solicitacao->id_centro_custo;
                $pedido->id_conta = $itensFornecedor[0]['id_conta'];
                $pedido->nr_pedido = $this->gerarNumeroPedido($conexao, $solicitacao->nr_solicitacao, $fornecedorId);
                $pedido->data_pedido = date('Y-m-d');
                $pedido->data_entrega = $entregaGeral;
                $pedido->status = 'ABERTO';
                $pedido->cond_pgto = $request->cond_pgto ?: null;
                $pedido->total = 0;
                $pedido->obs = 'Gerado pela solicitacao ' . $solicitacao->nr_solicitacao;
                $pedido->save();
                $subtotalBruto = 0;
                $descontoPedido = 0;
                foreach ($itensFornecedor as $dadosItem) {
                    $item = $dadosItem['model'];
                    $qtd = $dadosItem['quantidade'];
                    $valor = $dadosItem['valor_unitario'];
                    $itemPedido = new pedido_item();
                    $itemPedido->setConnection($conexao);
                    $itemPedido->pedido_id = $pedido->id;
                    $itemPedido->solicitacao_compra_item_id = $item->id;
                    $itemPedido->produto_id = $item->produto_id;
                    $itemPedido->descricao = $item->descricao;
                    $itemPedido->und = $item->und;
                    $itemPedido->quantidade = $qtd;
                    $itemPedido->valor_unitario = $valor;
                    $itemPedido->desconto_tipo = $dadosItem['desconto_tipo'];
                    $itemPedido->desconto_valor = $dadosItem['desconto_valor'];
                    $itemPedido->desconto_calculado = $dadosItem['desconto_calculado'];
                    $itemPedido->valor_total = $dadosItem['bruto'] - $dadosItem['desconto_calculado'];
                    $itemPedido->quantidade_recebida = 0;
                    $itemPedido->quantidade_saldo = $qtd;
                    $itemPedido->data_entrega = $dadosItem['entrega'];
                    $itemPedido->data_entrega_informada = $dadosItem['entrega'];
                    $itemPedido->save();
                    $item->quantidade_atendida = (float) $item->quantidade_atendida + $qtd;
                    $item->quantidade_saldo = max(0, (float) $item->quantidade - (float) $item->quantidade_atendida);
                    $item->status = $item->quantidade_saldo <= 0 ? 'ATENDIDO' : 'PARCIAL';
                    $item->save();
                    $subtotalBruto += $dadosItem['bruto'];
                    $descontoPedido += $dadosItem['desconto_calculado'];
                }
                $liquidoPedido = $subtotalBruto - $descontoPedido;
                if ($freteFornecedor) {
                    $fk = (string) $fornecedorId;
                    $gruposPorForn[$fk]--;
                    $fretePedido = $gruposPorForn[$fk] === 0 ? round($restoForn[$fk] ?? 0, 2) : (($liquidoPorForn[$fk] ?? 0) > 0 ? round(($freteFornecedor[$fk] ?? 0) * $liquidoPedido / $liquidoPorForn[$fk], 2) : 0);
                    $restoForn[$fk] = round(($restoForn[$fk] ?? 0) - $fretePedido, 2);
                } else {
                    $fretePedido = $posicaoGrupo === $quantidadeGrupos ? $freteRestante : ($liquidoGeral > 0 ? round($freteTotal * $liquidoPedido / $liquidoGeral, 2) : 0);
                    $freteRestante = round($freteRestante - $fretePedido, 2);
                }
                $pedido->subtotal_bruto = $subtotalBruto;
                $pedido->desconto_total = $descontoPedido;
                $pedido->frete = $fretePedido;
                $pedido->total = $liquidoPedido + $fretePedido;
                $pedido->save();
                $pedidosGerados[] = $pedido->nr_pedido;
                $pedidoIdsGerados[] = $pedido->id;
                if (!isset($gruposEntrada[$chaveGrupo])) $gruposEntrada[$chaveGrupo] = ['fornecedor_id'=>$fornecedorId,'pedido_ids'=>[],'pedidos'=>[]];
                $gruposEntrada[$chaveGrupo]['pedido_ids'][]=$pedido->id;
                $gruposEntrada[$chaveGrupo]['pedidos'][]=$pedido->nr_pedido;
            }
            $pendentes = solicitacao_compra_item::on($conexao)->where('solicitacao_compra_id', $id)->where('quantidade_saldo', '>', 0)->count();
            $solicitacao->status = $pendentes > 0 ? 'PARCIAL' : 'PEDIDO GERADO';
            $solicitacao->atendida_em = $pendentes > 0 ? null : date('Y-m-d H:i:s');
            $solicitacao->save();
            DB::connection($conexao)->commit();
            app(Avisos::class)->statusSolicitacao($conexao, (int) $solicitacao->id, Auth::id());
            $html='';
            if (count($produtosCriados)) $html.='<b>Produtos cadastrados:</b><br>'.implode('<br>',array_map(function($p){return $p['id'].' - '.$p['descricao'];},$produtosCriados)).'<br><br>';
            if (count($produtosVinculados)) $html.='<b>Produtos vinculados:</b><br>'.implode('<br>',array_map(function($p){return $p['id'].' - '.$p['descricao'];},$produtosVinculados)).'<br><br>';
            $html.='<b>Pedidos gerados:</b><br>'.implode('<br>',$pedidosGerados);
            return response()->json(['type'=>'success','title'=>'Sucesso','html'=>$html,'acao'=>$request->input('fluxo')==='receber_nota'?'receber_nota':'recarregar','timer'=>2500,'pedido_ids'=>$pedidoIdsGerados,'pedidos'=>$pedidosGerados,'produtos_criados'=>$produtosCriados,'produtos_vinculados'=>$produtosVinculados,'grupos_entrada'=>array_values($gruposEntrada)],200);
        } catch (\Exception $e) {
            DB::connection($conexao)->rollBack();
            return response()->json(['type'=>'error','title'=>'Erro','html'=>$e->getMessage(),'acao'=>'','timer'=>3500], 200);
        }
    }

    /**
     * Gerar Pedido + Receber Nota: valida a nota, gera o pedido e grava a nota manual na mesma chamada.
     * Se a nota falhar depois do pedido, o pedido e eliminado (as tabelas de nota sao MyISAM, sem rollback).
     */
    public function gerarPedidoReceberNota(Request $request, $id)
    {
        $erro = function ($msg) { return response()->json(['type'=>'error','title'=>'Erro','html'=>$msg,'acao'=>'','timer'=>0], 200); };
        $v = Validator::make($request->all(), ['nr_nota'=>'required','nr_serie'=>'required','dt_emissao'=>'required|date','dt_chegada'=>'required|date','itens_nota'=>'required|array','itens'=>'required|array'],
            ['nr_nota.required'=>'Informe o número da nota.','nr_serie.required'=>'Informe a série da nota.','dt_emissao.required'=>'Informe a data de emissão.','dt_chegada.required'=>'Informe a data de entrada.','itens_nota.required'=>'Informe os itens da nota.','itens.required'=>'Selecione ao menos um item.']);
        if ($v->fails()) return $erro($v->errors()->first());
        $conexao = $this->conexao();
        $fornecedores = [];
        foreach ($request->itens as $dados) {
            if (empty($dados['selecionado'])) continue;
            $f = trim((string) ($dados['fornecedor_id'] ?? ''));
            $fornecedores[$f !== '' ? $f : trim((string) $request->fornecedor_padrao_id)] = true;
        }
        if (count($fornecedores) !== 1 || isset($fornecedores[''])) return $erro('Para gerar o pedido e a nota juntos, todos os itens devem ser do mesmo fornecedor.<br>Use <b>Gerar Pedidos</b> e depois <b>Receber Nota</b> em cada pedido.');
        $fornecedorId = array_keys($fornecedores)[0];
        if (DB::connection($conexao)->table('nfc')->where('id_fornecedor', $fornecedorId)->where('nr_nota', trim((string) $request->nr_nota))->where('nr_serie', trim((string) $request->nr_serie))->exists()) {
            return $erro('Já existe uma nota ' . e($request->nr_nota) . ' série ' . e($request->nr_serie) . ' deste fornecedor.');
        }
        foreach ($request->itens_nota as $itemId => $d) {
            $q = $this->normalizarNumero($d['qtd'] ?? 0);
            $comprada = $this->normalizarNumero($request->input('itens.' . $itemId . '.quantidade', 0));
            if ($q < 0) return $erro('Quantidade recebida não pode ser negativa.');
            if ($q > $comprada + 0.0005) return $erro('A <b>Qtd. desta nota</b> é maior que a quantidade do pedido. Corrija a coluna <b>Qtd. desta nota</b>.');
        }
        if (!collect($request->itens_nota)->contains(function ($d) { return $this->normalizarNumero($d['qtd'] ?? 0) > 0; })) return $erro('Informe a <b>Qtd. desta nota</b> maior que zero em pelo menos um item.');

        // ---- Validacao previa: tudo que a nota exige e conferido ANTES de criar o pedido, para nao gravar nada se houver erro. ----
        $solCab = DB::connection($conexao)->table('solicitacao_compras')->where('id', $id)->first();
        if (!$solCab) return $erro('Solicitação não encontrada.');
        if (empty($solCab->id_centro_custo)) return $erro('A solicitação está sem <b>Centro de custo</b>. Corrija no cadastro da solicitação antes de gerar a nota.');
        $selecionados = [];
        foreach ($request->itens as $itemId => $dados) if (!empty($dados['selecionado'])) $selecionados[(int) $itemId] = $dados;
        $subtotal = 0; $liquidoPed = 0; $zeraNota = true;
        foreach ($selecionados as $itemId => $dados) {
            $desc = trim((string) DB::connection($conexao)->table('solicitacao_compra_items')->where('id', $itemId)->value('descricao'));
            $qComprada = $this->normalizarNumero($dados['quantidade'] ?? 0);
            $vuPedido = $this->normalizarNumero($dados['valor_unitario'] ?? 0);
            $dn = $request->input('itens_nota.' . $itemId, []);
            $qNota = $this->normalizarNumero($dn['qtd'] ?? 0);
            $uNota = $this->normalizarNumero($dn['valor_unitario'] ?? 0);
            $bruto = round($qComprada * $vuPedido, 2);
            $dv = max(0, $this->normalizarNumero($dados['desconto_valor'] ?? 0));
            $liquidoPed += $bruto - round((($dados['desconto_tipo'] ?? 'V') === 'P') ? $bruto * $dv / 100 : $dv, 2);
            if ($qNota > 0 && $uNota <= 0) return $erro('Item <b>' . e($desc) . '</b>: informe o <b>Valor unit.</b> maior que zero na tela da nota.');
            if ($qNota < $qComprada - 0.0005) $zeraNota = false;
            $subtotal += round($qNota * $uNota, 2);
        }
        if ($request->boolean('gerar_parcelas')) {
            $freteForn = (array) $request->input('frete_fornecedor', []);
            $fretePed = $freteForn ? max(0, $this->normalizarNumero($freteForn[$fornecedorId] ?? 0)) : max(0, $this->normalizarNumero($request->input('frete_total', 0)));
            $freteNota = $zeraNota ? $fretePed : ($liquidoPed > 0 ? min(round($fretePed * $subtotal / $liquidoPed, 2), $fretePed) : 0);
            $totalNotaPrev = round($subtotal + $freteNota, 2);
            $parcelasReq = array_values((array) $request->input('parcelas', []));
            if ($parcelasReq) {
                $somaPrev = 0;
                foreach ($parcelasReq as $k => $pa) {
                    $vl = $this->normalizarNumero($pa['valor'] ?? 0);
                    if (empty($pa['data_vencimento']) || $vl <= 0) return $erro('Parcela ' . ($k + 1) . ' inválida. Corrija na tabela <b>Parcelas financeiras desta nota</b>: preencha o <b>Vencimento</b> e um <b>Valor</b> maior que zero.');
                    $somaPrev += $vl;
                }
                if (abs(round($somaPrev, 2) - $totalNotaPrev) >= 0.005) return $erro('A soma das parcelas (R$ ' . number_format($somaPrev, 2, ',', '.') . ') é diferente do total da nota (R$ ' . number_format($totalNotaPrev, 2, ',', '.') . ').<br>Corrija a coluna <b>Valor</b> em <b>Parcelas financeiras desta nota</b> ou clique em <b>Recalcular</b>.');
            }
        }

        // A nota e de um pedido so: forca uma conta unica para todos os itens (senao cada item iria para o pedido da conta do seu grupo).
        $contaUnica = trim((string) $request->conta_padrao_id) ?: trim((string) DB::connection($conexao)->table('solicitacao_compras')->where('id', $id)->value('id_conta'));
        if ($contaUnica !== '') $request->merge(['conta_padrao_id' => $contaUnica, 'conta_padrao_manual' => '1']);

        $resposta = $this->gerarPedidos($request, $id);
        $r = $resposta->getData(true);
        if (($r['type'] ?? '') !== 'success' || empty($r['pedido_ids'])) return $resposta;
        if (count($r['pedido_ids']) > 1) {
            // Sem conta para unificar, os itens se dividiram em varios pedidos: desfaz tudo em vez de gravar nota parcial.
            foreach ($r['pedido_ids'] as $pid) {
                try { app(\App\Services\Pedido\PedidoEliminacaoService::class)->eliminar($conexao, (int) $pid); } catch (\Throwable $e) { report($e); }
            }
            return $erro('Os itens pertencem a contas diferentes e geraram mais de um pedido. Escolha a <b>Conta</b> na tela e tente novamente.<br><small>Nenhum pedido foi gerado.</small>');
        }
        $pedidoId = (int) $r['pedido_ids'][0];
        $mapa = DB::connection($conexao)->table('pedido_items')->where('pedido_id', $pedidoId)->pluck('id', 'solicitacao_compra_item_id');
        $itensNota = [];
        foreach ($request->itens_nota as $itemId => $d) {
            if (isset($mapa[$itemId])) $itensNota[] = ['pedido_item_id'=>$mapa[$itemId], 'qtd'=>$d['qtd'] ?? 0, 'valor_unitario'=>$d['valor_unitario'] ?? '', 'desconto'=>$d['desconto'] ?? ''];
        }
        $reqNota = Request::create('/', 'POST', [
            'pedido_id'=>$pedidoId, 'nr_nota'=>$request->nr_nota, 'nr_serie'=>$request->nr_serie, 'dt_emissao'=>$request->dt_emissao, 'dt_chegada'=>$request->dt_chegada,
            'obs'=>$request->obs, 'id_conta'=>$request->conta_padrao_id ?: $request->id_conta, 'cond_pagamento'=>$request->cond_pgto, 'gerar_parcelas'=>$request->gerar_parcelas, 'parcelas'=>$request->input('parcelas', []), 'itens'=>$itensNota,
        ], [], [], ['HTTP_ACCEPT'=>'application/json', 'HTTP_X_REQUESTED_WITH'=>'XMLHttpRequest']);
        try {
            $nota = app(\App\Http\Controllers\pedido\PedidoEntradaNotaController::class)->salvarManual($reqNota);
            $falhou = $nota->getStatusCode() !== 200;
            $msg = $falhou ? ($nota->getData(true)['message'] ?? 'Não foi possível salvar a nota.') : '';
        } catch (\Throwable $e) {
            report($e);
            $falhou = true;
            $msg = $e->getMessage();
        }
        if ($falhou) {
            try { app(\App\Services\Pedido\PedidoEliminacaoService::class)->eliminar($conexao, $pedidoId); $msg .= '<br><small>Nada foi gravado. Corrija o ponto indicado e clique novamente em "Gerar pedido e salvar nota".</small>'; }
            catch (\Throwable $e) { report($e); $msg .= '<br><small><b>Atenção:</b> a nota não foi salva, mas o pedido ' . e(implode(', ', $r['pedidos'] ?? [])) . ' ficou gerado e não pôde ser desfeito automaticamente (' . e($e->getMessage()) . '). Elimine esse pedido na tela de pedidos antes de tentar de novo.</small>'; }
            return $erro($msg);
        }
        $n = $nota->getData(true);
        return response()->json(['type'=>'success','title'=>'Processo concluído','html'=>'Pedido <b>' . e(implode(', ', $r['pedidos'] ?? [])) . '</b> gerado. ' . e($n['message'] ?? ''),'acao'=>'recarregar','pedido_ids'=>$r['pedido_ids']], 200);
    }

    public function relatorio($id)
    {
        $conexao = $this->conexao();
        $empresa = DB::connection($conexao)->table('empresa')->orderBy('id')->first();
        $solicitacao = $this->buscarSolicitacao($conexao, $id);
        if (!$solicitacao) return redirect()->back()->with('error', 'Solicitacao nao encontrada.');
        $itens = DB::connection($conexao)->table('solicitacao_compra_items')->where('solicitacao_compra_id', $id)->orderBy('id')->get();
        $pedidosGerados = $this->buscarPedidosGerados($conexao, $id);
        $imagens = $this->imagensPorItem($conexao, $itens->pluck('id')->all(), true);
        $logoPath = public_path('img/logo.png');
        $logoPathPdf = file_exists($logoPath) ? 'file:///' . str_replace('\\', '/', $logoPath) : null;
        $html = view('solicitacao_compra.relatorio', compact('empresa', 'solicitacao', 'itens', 'pedidosGerados', 'logoPathPdf', 'imagens'))->render();
        $mpdf = new \Mpdf\Mpdf(['mode'=>'utf-8','format'=>'A4','orientation'=>'P','margin_left'=>8,'margin_right'=>8,'margin_top'=>8,'margin_bottom'=>15,'default_font'=>'dejavusans']);
        $mpdf->SetTitle('Solicitacao de Compra - ' . $solicitacao->nr_solicitacao);
        $mpdf->SetHTMLFooter('<table width="100%" style="border-top:1px solid #ccc;font-size:8px;color:#666;padding-top:4px"><tr><td width="50%">Gerado em: ' . date('d/m/Y H:i:s') . '</td><td width="50%" style="text-align:right">Pagina {PAGENO} de {nbpg}</td></tr></table>');
        $mpdf->WriteHTML($html);
        $nome = 'solicitacao-compra-' . str_replace('/', '-', $solicitacao->nr_solicitacao) . '.pdf';
        return response($mpdf->Output($nome, 'S'), 200)->header('Content-Type', 'application/pdf')->header('Content-Disposition', 'inline; filename="' . $nome . '"');
    }


    public function gerarNotaFinanceiro(Request $request, $id)
    {
        $v = Validator::make($request->all(), ['nr_nota'=>'required','dt_emissao'=>'required|date','dt_chegada'=>'required|date','fornecedor_id'=>'required','itens'=>'required|array','cond_pagamento'=>'required']);
        if ($v->fails()) return response()->json(['type'=>'warning','title'=>'Atencao','html'=>$v->errors()->first()], 422);
        $conexao=$this->conexao(); $db=DB::connection($conexao); $db->beginTransaction();
        try {
            $sol=$db->table('solicitacao_compras')->where('id',$id)->lockForUpdate()->first();
            if(!$sol) throw new \Exception('Solicitacao nao encontrada.');
            $fornecedor=$request->fornecedor_id; $itens=[]; $totalItens=0; $conta=null;
            foreach($request->itens as $r){
                if(empty($r['selecionado'])) continue;
                $item=$db->table('solicitacao_compra_items')->where('id',$r['id'])->where('solicitacao_compra_id',$id)->lockForUpdate()->first();
                if(!$item) throw new \Exception('Item da solicitacao nao encontrado.');
                $q=$this->normalizarNumero($r['quantidade']??0); $vu=$this->normalizarNumero($r['valor_unitario']??0);
                $fi=$r['fornecedor_id']??$fornecedor; if((string)$fi!==(string)$fornecedor) throw new \Exception('Para gerar a nota diretamente, selecione somente itens do mesmo fornecedor.');
                if($q<=0||$vu<=0) throw new \Exception('Quantidade e valor devem ser maiores que zero.');
                if($q>(float)$item->quantidade_saldo) throw new \Exception('Quantidade maior que o saldo do item '.$item->descricao.'.');
                $ct=trim((string)($request->conta_padrao_id?:$sol->id_conta));$conta=$ct!==''?$ct:null; // conta opcional
                $total=$q*$vu; $totalItens+=$total; $itens[]=compact('item','q','vu','total');
            }
            if(!$itens) throw new \Exception('Selecione pelo menos um item.');
            $desp=$this->normalizarNumero($request->vl_despesas??0); $desc=$this->normalizarNumero($request->vl_desconto??0); $totalNota=$totalItens+$desp-$desc;
            if($totalNota<=0) throw new \Exception('Total da nota invalido.');
            $dup=$db->table('nfc')->where('id_fornecedor',$fornecedor)->where('nr_nota',$request->nr_nota)->where('nr_serie',$request->nr_serie?:'1')->exists();
            if($dup) throw new \Exception('Ja existe uma nota com este numero, serie e fornecedor.');
            $nfcId=$db->table('nfc')->insertGetId(['id_fornecedor'=>$fornecedor,'dt_emissao'=>$request->dt_emissao,'dt_chegada'=>$request->dt_chegada,'nr_nota'=>$request->nr_nota,'nr_serie'=>$request->nr_serie?:'1','vl_despesas'=>$desp,'vl_desconto'=>$desc,'vl_total'=>$totalNota,'id_centro_custo'=>$sol->id_centro_custo,'id_conta'=>$conta,'cond_pagamento'=>$request->cond_pagamento,'nf_id_origem'=>0,'tipo_nota'=>'Compra','created_at'=>now(),'updated_at'=>now()]);
            $obs='Solicitacao '.$sol->nr_solicitacao.' - ';
            foreach($itens as $x){ $i=$x['item']; $db->table('nfc_itens')->insert(['id_nfc'=>$nfcId,'id_prod'=>$i->produto_id,'und'=>$i->und,'qtd'=>$x['q'],'vl_unt'=>$x['vu'],'vl_total'=>$x['total'],'vl_despesa_rateada'=>0,'vl_desconto_item'=>0,'vl_custo_operacao'=>$x['total'],'id_centro_custo'=>$sol->id_centro_custo,'nf_id_origem'=>0,'nf_itens_id_origem'=>0,'created_at'=>now(),'updated_at'=>now()]); $nova=(float)$i->quantidade_atendida+$x['q']; $saldo=max(0,(float)$i->quantidade-$nova); $db->table('solicitacao_compra_items')->where('id',$i->id)->update(['quantidade_atendida'=>$nova,'quantidade_saldo'=>$saldo,'status'=>$saldo>0?'PARCIAL':'ATENDIDO','updated_at'=>now()]); $obs.=$x['q'].' '.$i->und.' '.$i->descricao.'; '; }
            $parcelas=json_decode($request->parcelas_json,true); if(!is_array($parcelas)||!count($parcelas)) throw new \Exception('Nenhuma parcela valida foi informada.');
            $soma=0; foreach($parcelas as $p)$soma+=$this->normalizarNumero($p['valor']??0); if(round($soma,2)!=round($totalNota,2)) throw new \Exception('A soma das parcelas nao confere com o total da nota.');
            foreach($parcelas as $k=>$p){$valor=$this->normalizarNumero($p['valor']); if(empty($p['data_vencimento'])||$valor<=0)throw new \Exception('Parcela invalida.'); $db->table('fluxo')->insert(['id_nfc'=>$nfcId,'NF'=>$request->nr_nota,'Dpl'=>$request->nr_nota.'/'.($k+1),'Fornecedor'=>$fornecedor,'Desp'=>$conta,'Valor'=>$valor*-1,'DataCom'=>$request->dt_emissao,'DataVenc'=>$p['data_vencimento'],'CodCa'=>$sol->id_centro_custo,'Obs'=>substr($obs,0,199),'Lanc'=>'','Tipo'=>'DÉBITO','CodSerie'=>'1']);}
            $pend=$db->table('solicitacao_compra_items')->where('solicitacao_compra_id',$id)->where('quantidade_saldo','>',0)->count(); $db->table('solicitacao_compras')->where('id',$id)->update(['status'=>$pend?'PARCIAL':'NOTA GERADA','updated_at'=>now()]);
            $db->commit(); app(Avisos::class)->statusSolicitacao($conexao,(int)$id,Auth::id()); return response()->json(['type'=>'success','title'=>'Sucesso','html'=>'Nota e financeiro gerados com sucesso.','acao'=>'recarregar','nfc_id'=>$nfcId]);
        } catch(\Exception $e){$db->rollBack(); return response()->json(['type'=>'error','title'=>'Erro','html'=>$e->getMessage()],500);}
    }

    private function buscarSolicitacao($conexao, $id)
    {
        return DB::connection($conexao)->table('solicitacao_compras as s')->leftJoin('ca as c', 'c.Cod', '=', 's.id_centro_custo')->leftJoin('conta as ct', 'ct.Cod', '=', 's.id_conta')->select('s.id','s.nr_solicitacao','s.id_centro_custo','s.id_conta','s.data_solicitacao','s.data_necessidade','s.status','s.obs','c.Ca as centro_custo_nome','ct.Conta as conta_nome')->where('s.id', $id)->first();
    }

    private function buscarPedidosGerados($conexao, $id)
    {
        return DB::connection($conexao)->table('pedido as p')->leftJoin('Cli as c', 'c.Cod', '=', 'p.fornecedor_id')->leftJoin('conta as ct', 'ct.Cod', '=', 'p.id_conta')->select('p.id','p.nr_pedido','p.fornecedor_id','p.id_conta','p.status','p.total','c.Razao as fornecedor_nome','ct.Conta as conta_nome')->where('p.solicitacao_compra_id', $id)->orderBy('p.id')->get();
    }

    private function gerarNumeroPedido($conexao, $nrSolicitacao, $fornecedorId)
    {
        $base = $nrSolicitacao . '-' . preg_replace('/[^0-9A-Za-z]/', '', (string) $fornecedorId);
        $numero = $base;
        $sequencia = 1;
        while (pedido::on($conexao)->where('nr_pedido', $numero)->exists()) { $sequencia++; $numero = $base . '-' . $sequencia; }
        return $numero;
    }

    /** Data Y-m-d valida ou null. */
    private function dataValida($valor)
    {
        $valor = substr(trim((string) $valor), 0, 10);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) return null;
        return $valor;
    }

    private function normalizarNumero($valor)
    {
        if (is_numeric($valor)) return (float) $valor;
        return (float) str_replace(',', '.', str_replace('.', '', (string) $valor));
    }
}

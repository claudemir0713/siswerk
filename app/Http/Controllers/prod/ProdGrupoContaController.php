<?php

namespace App\Http\Controllers\prod;

use App\Http\Controllers\Controller;
use App\Support\BasesSincronizadas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cadastro de grupos e subgrupos de produto, com a conta (despesa) de cada um e a movimentacao de produtos entre eles.
 * Grupos/subgrupos sao gravados em todas as bases sincronizadas (BasesSincronizadas::BASES) com o mesmo codigo, como o cadastro de produto.
 * A conta fica so na base ativa (cada base tem o seu plano de contas) e vale na geracao de pedidos: subgrupo, senao grupo.
 */
class ProdGrupoContaController extends Controller
{
    private function conexao()
    {
        return session()->has('base') ? session('base') : config('database.default');
    }

    /** Bases onde grupos/subgrupos/produtos sao gravados: as sincronizadas, mais a ativa. */
    private function bases(): array
    {
        return array_values(array_unique(array_merge(BasesSincronizadas::BASES, [$this->conexao()])));
    }

    private function erro(string $msg, int $status = 422)
    {
        return response()->json(['type' => 'error', 'title' => 'Atenção', 'html' => $msg], $status);
    }

    public function index()
    {
        $c = $this->conexao();
        $pronto = Schema::connection($c)->hasTable('prod_grupo_conta');
        $grupos = DB::connection($c)->table('prod_grupo')->orderBy('gru_des')->get(['gru_cod', 'gru_des']);
        $subs = DB::connection($c)->table('prod_sub_grupo')->orderBy('sub_des')->get(['gru_cod', 'sub_cod', 'sub_des'])->groupBy('gru_cod');
        $contas = DB::connection($c)->table('conta')->orderBy('Conta')->get(['Cod', 'Conta']);
        $mapa = $pronto ? DB::connection($c)->table('prod_grupo_conta')->get()->mapWithKeys(function ($r) { return [$r->gru_cod . '|' . $r->sub_cod => (int) $r->id_conta]; })->all() : [];
        $qtdProd = DB::connection($c)->table('prod')->selectRaw('gru_cod, sub_cod, COUNT(*) as n')->groupBy('gru_cod', 'sub_cod')->get()->mapWithKeys(function ($r) { return [(int) $r->gru_cod . '|' . (int) $r->sub_cod => (int) $r->n]; })->all();
        return view('prod.grupo_conta', compact('pronto', 'grupos', 'subs', 'contas', 'mapa', 'qtdProd'));
    }

    // ---------------------------------------------------------------- conta do grupo / subgrupo
    public function salvar(Request $r)
    {
        $c = $this->conexao();
        if (!Schema::connection($c)->hasTable('prod_grupo_conta')) {
            return $this->erro('A tabela de contas por grupo ainda não existe nesta base.');
        }
        $gru = (int) $r->input('gru_cod');
        $sub = (int) $r->input('sub_cod');
        $conta = trim((string) $r->input('id_conta'));
        $db = DB::connection($c);
        if (!$db->table('prod_grupo')->where('gru_cod', $gru)->exists() || ($sub > 0 && !$db->table('prod_sub_grupo')->where('gru_cod', $gru)->where('sub_cod', $sub)->exists())) {
            return $this->erro('Grupo ou subgrupo não encontrado.');
        }
        if ($conta === '') {
            $db->table('prod_grupo_conta')->where('gru_cod', $gru)->where('sub_cod', $sub)->delete();
            return response()->json(['type' => 'success', 'conta' => null]);
        }
        if (!$db->table('conta')->where('Cod', (int) $conta)->exists()) {
            return $this->erro('Conta não encontrada.');
        }
        $agora = now();
        if ($db->table('prod_grupo_conta')->where('gru_cod', $gru)->where('sub_cod', $sub)->exists()) {
            $db->table('prod_grupo_conta')->where('gru_cod', $gru)->where('sub_cod', $sub)->update(['id_conta' => (int) $conta, 'usuario_id' => Auth::id(), 'updated_at' => $agora]);
        } else {
            $db->table('prod_grupo_conta')->insert(['gru_cod' => $gru, 'sub_cod' => $sub, 'id_conta' => (int) $conta, 'usuario_id' => Auth::id(), 'created_at' => $agora, 'updated_at' => $agora]);
        }
        return response()->json(['type' => 'success', 'conta' => (int) $conta]);
    }

    // ---------------------------------------------------------------- grupos
    private function nome(Request $r): string
    {
        return mb_substr(trim(preg_replace('/\s+/', ' ', (string) $r->input('nome'))), 0, 100);
    }

    public function grupoCriar(Request $r)
    {
        $nome = $this->nome($r);
        if ($nome === '') return $this->erro('Informe o nome do grupo.');
        try {
            $cod = BasesSincronizadas::comTrava('prod_grupo', function () use ($nome) {
                $c = $this->conexao();
                if (DB::connection($c)->table('prod_grupo')->whereRaw('LOWER(TRIM(gru_des)) = ?', [mb_strtolower($nome)])->exists()) {
                    throw new \RuntimeException('Já existe um grupo com esse nome.', 422);
                }
                $max = 0;
                foreach ($this->bases() as $b) $max = max($max, (int) DB::connection($b)->table('prod_grupo')->max('gru_cod'));
                $cod = $max + 1;
                foreach ($this->bases() as $b) DB::connection($b)->table('prod_grupo')->insert(['gru_cod' => $cod, 'gru_des' => $nome, 'classe' => null]);
                return $cod;
            }, 'Outro cadastro de grupo está em andamento. Tente de novo.');
        } catch (\RuntimeException $e) {
            return $this->erro($e->getMessage(), (is_int($e->getCode()) && $e->getCode() >= 400 ? $e->getCode() : 500));
        }
        return response()->json(['type' => 'success', 'gru_cod' => $cod]);
    }

    public function grupoRenomear(Request $r)
    {
        $gru = (int) $r->input('gru_cod');
        $nome = $this->nome($r);
        if ($nome === '') return $this->erro('Informe o nome do grupo.');
        $c = $this->conexao();
        if (DB::connection($c)->table('prod_grupo')->where('gru_cod', '!=', $gru)->whereRaw('LOWER(TRIM(gru_des)) = ?', [mb_strtolower($nome)])->exists()) {
            return $this->erro('Já existe um grupo com esse nome.');
        }
        foreach ($this->bases() as $b) DB::connection($b)->table('prod_grupo')->where('gru_cod', $gru)->update(['gru_des' => $nome]);
        return response()->json(['type' => 'success']);
    }

    public function grupoExcluir(Request $r)
    {
        $gru = (int) $r->input('gru_cod');
        foreach ($this->bases() as $b) {
            $n = DB::connection($b)->table('prod')->where('gru_cod', $gru)->count();
            if ($n > 0) return $this->erro('Este grupo tem ' . $n . ' produto(s). Mova os produtos para outro grupo antes de excluir.');
        }
        foreach ($this->bases() as $b) {
            DB::connection($b)->table('prod_sub_grupo')->where('gru_cod', $gru)->delete();
            DB::connection($b)->table('prod_grupo')->where('gru_cod', $gru)->delete();
            if (Schema::connection($b)->hasTable('prod_grupo_conta')) DB::connection($b)->table('prod_grupo_conta')->where('gru_cod', $gru)->delete();
        }
        return response()->json(['type' => 'success']);
    }

    // ---------------------------------------------------------------- subgrupos
    public function subCriar(Request $r)
    {
        $gru = (int) $r->input('gru_cod');
        $nome = $this->nome($r);
        if ($nome === '') return $this->erro('Informe o nome do subgrupo.');
        $c = $this->conexao();
        if (!DB::connection($c)->table('prod_grupo')->where('gru_cod', $gru)->exists()) return $this->erro('Grupo não encontrado.');
        try {
            $cod = BasesSincronizadas::comTrava('prod_grupo', function () use ($gru, $nome, $c) {
                if (DB::connection($c)->table('prod_sub_grupo')->where('gru_cod', $gru)->whereRaw('LOWER(TRIM(sub_des)) = ?', [mb_strtolower($nome)])->exists()) {
                    throw new \RuntimeException('Já existe um subgrupo com esse nome neste grupo.', 422);
                }
                $max = 0;
                foreach ($this->bases() as $b) $max = max($max, (int) DB::connection($b)->table('prod_sub_grupo')->where('gru_cod', $gru)->max('sub_cod'));
                $cod = $max + 1;
                foreach ($this->bases() as $b) {
                    if (!DB::connection($b)->table('prod_grupo')->where('gru_cod', $gru)->exists()) continue;
                    DB::connection($b)->table('prod_sub_grupo')->insert(['gru_cod' => $gru, 'sub_cod' => $cod, 'sub_des' => $nome]);
                }
                return $cod;
            }, 'Outro cadastro está em andamento. Tente de novo.');
        } catch (\RuntimeException $e) {
            return $this->erro($e->getMessage(), (is_int($e->getCode()) && $e->getCode() >= 400 ? $e->getCode() : 500));
        }
        return response()->json(['type' => 'success', 'sub_cod' => $cod]);
    }

    public function subRenomear(Request $r)
    {
        $gru = (int) $r->input('gru_cod');
        $sub = (int) $r->input('sub_cod');
        $nome = $this->nome($r);
        if ($nome === '') return $this->erro('Informe o nome do subgrupo.');
        $c = $this->conexao();
        if (DB::connection($c)->table('prod_sub_grupo')->where('gru_cod', $gru)->where('sub_cod', '!=', $sub)->whereRaw('LOWER(TRIM(sub_des)) = ?', [mb_strtolower($nome)])->exists()) {
            return $this->erro('Já existe um subgrupo com esse nome neste grupo.');
        }
        foreach ($this->bases() as $b) DB::connection($b)->table('prod_sub_grupo')->where('gru_cod', $gru)->where('sub_cod', $sub)->update(['sub_des' => $nome]);
        return response()->json(['type' => 'success']);
    }

    public function subExcluir(Request $r)
    {
        $gru = (int) $r->input('gru_cod');
        $sub = (int) $r->input('sub_cod');
        foreach ($this->bases() as $b) {
            $n = DB::connection($b)->table('prod')->where('gru_cod', $gru)->where('sub_cod', $sub)->count();
            if ($n > 0) return $this->erro('Este subgrupo tem ' . $n . ' produto(s). Mova os produtos para outro subgrupo antes de excluir.');
        }
        foreach ($this->bases() as $b) {
            DB::connection($b)->table('prod_sub_grupo')->where('gru_cod', $gru)->where('sub_cod', $sub)->delete();
            if (Schema::connection($b)->hasTable('prod_grupo_conta')) DB::connection($b)->table('prod_grupo_conta')->where('gru_cod', $gru)->where('sub_cod', $sub)->delete();
        }
        return response()->json(['type' => 'success']);
    }

    // ---------------------------------------------------------------- produtos do subgrupo
    public function produtos(Request $r)
    {
        $c = $this->conexao();
        $g = (int) $r->query('gru_cod');
        $sb = (int) $r->query('sub_cod');
        $q = DB::connection($c)->table('prod');
        // 0 = produto ainda sem grupo (ou sem subgrupo dentro do grupo)
        $g > 0 ? $q->where('gru_cod', $g) : $q->whereNull('gru_cod');
        $sb > 0 ? $q->where('sub_cod', $sb) : $q->whereNull('sub_cod');
        $t = trim((string) $r->query('q'));
        if ($t !== '') {
            $q->where(function ($w) use ($t) { $w->where('descricao', 'like', '%' . $t . '%')->orWhere('Id', ctype_digit($t) ? (int) $t : -1); });
        }
        $total = (clone $q)->count();
        $lista = $q->orderBy('descricao')->limit(300)->get(['Id', 'descricao', 'und']);
        return response()->json(['total' => $total, 'produtos' => $lista]);
    }

    public function mover(Request $r)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $r->input('ids')))));
        $gru = (int) $r->input('gru_cod');
        $sub = (int) $r->input('sub_cod');
        if (!$ids) return $this->erro('Marque ao menos um produto.');
        $c = $this->conexao();
        if (!DB::connection($c)->table('prod_sub_grupo')->where('gru_cod', $gru)->where('sub_cod', $sub)->exists()) return $this->erro('Escolha o grupo e o subgrupo de destino.');
        $n = 0;
        foreach ($this->bases() as $b) {
            if (!DB::connection($b)->table('prod_sub_grupo')->where('gru_cod', $gru)->where('sub_cod', $sub)->exists()) continue;
            $qtd = DB::connection($b)->table('prod')->whereIn('Id', $ids)->update(['gru_cod' => $gru, 'sub_cod' => $sub]);
            if ($b === $c) $n = $qtd;
        }
        return response()->json(['type' => 'success', 'movidos' => $n]);
    }

    // ---------------------------------------------------------------- tela pratica: classificar produtos em lote
    public function classificar()
    {
        $c = $this->conexao();
        $grupos = DB::connection($c)->table('prod_grupo')->orderBy('gru_des')->get(['gru_cod', 'gru_des']);
        $subs = DB::connection($c)->table('prod_sub_grupo')->orderBy('sub_des')->get(['gru_cod', 'sub_cod', 'sub_des']);
        $arvore = [];
        foreach ($grupos as $g) {
            $itens = [];
            foreach ($subs as $x) { if ((int) $x->gru_cod === (int) $g->gru_cod) $itens[] = ['c' => $x->sub_cod, 'n' => $x->sub_des]; }
            $arvore[] = ['g' => $g->gru_cod, 'n' => $g->gru_des, 's' => $itens];
        }
        $semGrupo = DB::connection($c)->table('prod')->whereNull('gru_cod')->count();
        return view('prod.classificar', compact('arvore', 'semGrupo'));
    }

    /** Monta a consulta de produtos conforme os filtros da tela. */
    private function consultaClassificar(Request $r)
    {
        $q = DB::connection($this->conexao())->table('prod');
        $sit = (string) $r->input('sit', 'sem');
        if ($sit === 'sem') $q->whereNull('gru_cod');
        elseif ($sit === 'semsub') $q->whereNotNull('gru_cod')->whereNull('sub_cod');
        elseif ($sit === 'pendente') $q->where(function ($w) { $w->whereNull('gru_cod')->orWhereNull('sub_cod'); });
        elseif ($sit === 'grupo') {
            $q->where('gru_cod', (int) $r->input('gru'));
            if ((string) $r->input('sub') === 'sem') $q->whereNull('sub_cod');
            elseif ((int) $r->input('sub') > 0) $q->where('sub_cod', (int) $r->input('sub'));
        }
        foreach (preg_split('/\s+/', trim((string) $r->input('q')), -1, PREG_SPLIT_NO_EMPTY) as $p) {
            $q->where('descricao', 'like', '%' . $p . '%');
        }
        return $q;
    }

    public function classificarLista(Request $r)
    {
        $q = $this->consultaClassificar($r);
        $total = (clone $q)->count();
        $pag = max(1, (int) $r->input('pag', 1));
        $por = 100;
        $lista = $q->orderBy('descricao')->limit(20000)->get(['Id', 'descricao', 'und', 'gru_cod', 'sub_cod']);
        $c = $this->conexao();
        $gn = DB::connection($c)->table('prod_grupo')->pluck('gru_des', 'gru_cod');
        $sn = DB::connection($c)->table('prod_sub_grupo')->get(['gru_cod', 'sub_cod', 'sub_des'])->mapWithKeys(function ($x) { return [$x->gru_cod . '|' . $x->sub_cod => $x->sub_des]; });
        foreach ($lista as $p) {
            $p->grupo = $p->gru_cod ? ($gn[$p->gru_cod] ?? null) : null;
            $p->sub = $p->sub_cod ? ($sn[$p->gru_cod . '|' . $p->sub_cod] ?? null) : null;
        }
        return response()->json(['total' => $total, 'pag' => $pag, 'por' => $por, 'produtos' => $lista]);
    }

    /** Aplica grupo/subgrupo aos marcados (ids) ou a todos os que a busca encontrou (modo=filtro). */
    public function classificarAplicar(Request $r)
    {
        $gru = (int) $r->input('gru_cod');
        $sub = (int) $r->input('sub_cod');
        $c = $this->conexao();
        if (!DB::connection($c)->table('prod_sub_grupo')->where('gru_cod', $gru)->where('sub_cod', $sub)->exists()) return $this->erro('Escolha o grupo e o subgrupo de destino.');
        if ($r->input('modo') === 'filtro') {
            $ids = $this->consultaClassificar($r)->limit(20000)->pluck('Id')->all();
        } else {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) $r->input('ids')))));
        }
        if (!$ids) return $this->erro('Nenhum produto para classificar.');
        $n = 0;
        foreach ($this->bases() as $b) {
            if (!DB::connection($b)->table('prod_sub_grupo')->where('gru_cod', $gru)->where('sub_cod', $sub)->exists()) continue;
            foreach (array_chunk($ids, 1000) as $parte) {
                $qtd = DB::connection($b)->table('prod')->whereIn('Id', $parte)->update(['gru_cod' => $gru, 'sub_cod' => $sub]);
                if ($b === $c) $n += $qtd;
            }
        }
        return response()->json(['type' => 'success', 'movidos' => $n]);
    }
}

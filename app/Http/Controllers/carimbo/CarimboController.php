<?php

namespace App\Http\Controllers\carimbo;

use App\Http\Controllers\Controller;
use App\Models\carimbo_lote;
use App\Models\carimbo_nota;
use App\Models\User;
use App\Services\CarimboNota;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

Paginator::useBootstrap();

/**
 * Carimbo de recebimento de notas fiscais: a usuaria sobe varias notas em PDF,
 * define obra, data e conformidade de cada uma e o sistema gera as notas
 * carimbadas (ver App\Services\CarimboNota).
 *
 * Arquivos ficam no disco 'public' (unico volume persistente no Coolify), em
 * carimbo/, que tem .htaccess negando acesso direto: so saem por este controller.
 */
class CarimboController extends Controller
{
    const MAX_NOTAS = 30;      // por lote
    const MAX_KB = 10240;      // por arquivo

    public function index(Request $request)
    {
        $filtros = [
            'obra' => $request->get('obra', ''),
            'de' => $request->get('de', ''),
            'ate' => $request->get('ate', ''),
            'arquivo' => trim((string) $request->get('arquivo', '')),
            'nc' => $request->boolean('nc'),
        ];
        $notas = carimbo_nota::query()
            ->when($filtros['obra'] !== '', function ($q) use ($filtros) { $q->where('ca_cod', $filtros['obra']); })
            ->when($filtros['de'] !== '', function ($q) use ($filtros) { $q->where('data_carimbo', '>=', $filtros['de']); })
            ->when($filtros['ate'] !== '', function ($q) use ($filtros) { $q->where('data_carimbo', '<=', $filtros['ate']); })
            ->when($filtros['arquivo'] !== '', function ($q) use ($filtros) { $q->where('nome_original', 'like', '%' . $filtros['arquivo'] . '%'); })
            ->when($filtros['nc'], function ($q) {
                $q->where(function ($q) { $q->where('quantidade', 'NC')->orWhere('nota', 'NC')->orWhere('qualidade', 'NC'); });
            })
            ->orderBy('data_carimbo', 'desc')->orderBy('id', 'desc')
            ->paginate(25)->withQueryString();
        $obras = $this->obras();
        return view('carimbo.index', compact('notas', 'obras', 'filtros'));
    }

    public function create()
    {
        $obras = $this->obras();
        $temAssinatura = Storage::disk('public')->exists($this->caminhoAssinatura());
        $maxNotas = self::MAX_NOTAS;
        $maxKb = self::MAX_KB;
        return view('carimbo.create', compact('obras', 'temAssinatura', 'maxNotas', 'maxKb'));
    }

    /** Abre um lote vazio; as notas chegam uma a uma em storeNota (evita um POST gigante). */
    public function storeLote()
    {
        $lote = carimbo_lote::create(['usuario_id' => Auth::id()]);
        return response()->json(['success' => true, 'id' => $lote->id]);
    }

    public function storeNota($loteId, Request $request)
    {
        $lote = carimbo_lote::findOrFail($loteId);
        if ($lote->notas()->count() >= self::MAX_NOTAS) {
            return $this->erro('Limite de ' . self::MAX_NOTAS . ' notas por lote.');
        }
        $v = Validator::make($request->all(), array_merge($this->regrasCarimbo(), [
            'arquivo' => 'required|file|mimes:pdf|max:' . self::MAX_KB,
        ]), [
            'arquivo.mimes' => 'O arquivo precisa ser PDF.',
            'arquivo.max' => 'O arquivo passa de ' . (self::MAX_KB / 1024) . ' MB.',
        ]);
        if ($v->fails()) {
            return $this->erro($v->errors()->first());
        }
        $obra = $this->obra($request->ca_cod);
        if (!$obra) {
            return $this->erro('Obra não encontrada.');
        }

        $disco = Storage::disk('public');
        $this->protegerPasta();
        $original = $request->file('arquivo')->storeAs($this->pasta(), Str::random(40) . '.pdf', 'public');

        $nota = new carimbo_nota(array_merge($this->dadosCarimbo($request), [
            'lote_id' => $lote->id,
            'obra' => $obra->Ca,
            'nome_original' => mb_substr($request->file('arquivo')->getClientOriginalName(), 0, 255),
            'arquivo_original' => $original,
            'usuario_id' => Auth::id(),
        ]));
        try {
            $nota->arquivo_carimbado = $this->gerarCarimbada($nota);
        } catch (\Throwable $e) {
            $disco->delete($original);
            Log::warning('Carimbo: falha ao carimbar nota', ['arquivo' => $nota->nome_original, 'erro' => $e->getMessage()]);
            return $this->erro($e instanceof \RuntimeException ? $e->getMessage() : 'Não foi possível carimbar este PDF.');
        }
        $nota->save();
        return response()->json(['success' => true, 'id' => $nota->id]);
    }

    public function show($loteId)
    {
        $lote = carimbo_lote::findOrFail($loteId);
        $notas = $lote->notas()->orderBy('id')->get();
        $usuario = $lote->usuario_id ? User::find($lote->usuario_id) : null;
        $obras = $this->obras();
        return view('carimbo.show', compact('lote', 'notas', 'usuario', 'obras'));
    }

    /** Refaz o carimbo de uma nota (correcao de obra, data, C/NC ou observacao). */
    public function update($id, Request $request)
    {
        $nota = carimbo_nota::findOrFail($id);
        $v = Validator::make($request->all(), $this->regrasCarimbo());
        if ($v->fails()) {
            return $this->erro($v->errors()->first());
        }
        $obra = $this->obra($request->ca_cod);
        if (!$obra) {
            return $this->erro('Obra não encontrada.');
        }
        $antigo = $nota->arquivo_carimbado;
        $nota->fill(array_merge($this->dadosCarimbo($request), ['obra' => $obra->Ca]));
        try {
            $nota->arquivo_carimbado = $this->gerarCarimbada($nota);
        } catch (\Throwable $e) {
            return $this->erro('Não foi possível carimbar este PDF.');
        }
        $nota->save();
        if ($antigo && $antigo !== $nota->arquivo_carimbado) {
            Storage::disk('public')->delete($antigo);
        }
        return response()->json(['success' => true]);
    }

    public function destroy($id)
    {
        $nota = carimbo_nota::findOrFail($id);
        Storage::disk('public')->delete(array_filter([$nota->arquivo_original, $nota->arquivo_carimbado]));
        $nota->delete();
        return response()->json(['success' => true]);
    }

    /** $tipo: 'carimbada' ou 'original'. Abre no navegador. */
    public function arquivo($id, $tipo)
    {
        $nota = carimbo_nota::findOrFail($id);
        $caminho = $tipo === 'original' ? $nota->arquivo_original : $nota->arquivo_carimbado;
        abort_unless($caminho && Storage::disk('public')->exists($caminho), 404);
        $nome = $tipo === 'original' ? $nota->nome_original : $this->nomeCarimbada($nota);
        return response()->file(Storage::disk('public')->path($caminho), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . addslashes($nome) . '"',
        ]);
    }

    /** Todas as notas carimbadas do lote em um PDF so, pronto para imprimir. */
    public function pdfUnico($loteId)
    {
        $lote = carimbo_lote::findOrFail($loteId);
        $arquivos = $this->arquivosCarimbados($lote);
        abort_if(!$arquivos, 404);
        $destino = tempnam(sys_get_temp_dir(), 'lote');
        (new CarimboNota(null, $this->tempDir()))->juntar(array_values($arquivos), $destino);
        return response()->file($destino, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="notas-carimbadas-lote-' . $lote->id . '.pdf"',
        ])->deleteFileAfterSend(true);
    }

    public function zip($loteId)
    {
        $lote = carimbo_lote::findOrFail($loteId);
        $arquivos = $this->arquivosCarimbados($lote);
        abort_if(!$arquivos, 404);
        $destino = tempnam(sys_get_temp_dir(), 'lote');
        $zip = new \ZipArchive();
        $zip->open($destino, \ZipArchive::OVERWRITE);
        foreach ($arquivos as $nome => $caminho) {
            $zip->addFile($caminho, $nome);
        }
        $zip->close();
        return response()->download($destino, 'notas-carimbadas-lote-' . $lote->id . '.zip')->deleteFileAfterSend(true);
    }

    /** Assinatura do usuario logado (vai no campo RESP do carimbo). */
    public function salvarAssinatura(Request $request)
    {
        $v = Validator::make($request->all(), ['assinatura' => 'required|image|mimes:png,jpg,jpeg|max:8192'], [
            'assinatura.image' => 'Envie uma imagem PNG ou JPG.',
            'assinatura.mimes' => 'Envie uma imagem PNG ou JPG.',
        ]);
        if ($v->fails()) {
            return $this->erro($v->errors()->first());
        }
        $this->protegerPasta();
        $disco = Storage::disk('public');
        $disco->makeDirectory(dirname($this->caminhoAssinatura()));
        try {
            CarimboNota::prepararAssinatura($request->file('assinatura')->getRealPath(), $disco->path($this->caminhoAssinatura()));
        } catch (\RuntimeException $e) {
            return $this->erro($e->getMessage());
        }
        return response()->json(['success' => true]);
    }

    public function assinatura()
    {
        $caminho = $this->caminhoAssinatura();
        abort_unless(Storage::disk('public')->exists($caminho), 404);
        return response()->file(Storage::disk('public')->path($caminho), ['Cache-Control' => 'no-store']);
    }

    // ------------------------------------------------------------------

    /** Obras = centros de atividade do tipo D, como na solicitacao de compra. */
    private function obras()
    {
        return DB::connection($this->conexao())->table('ca')->where('tipo_ca', 'D')->orderBy('Ca')->get(['Cod', 'Ca']);
    }

    private function obra($cod)
    {
        return DB::connection($this->conexao())->table('ca')->where('tipo_ca', 'D')->where('Cod', $cod)->first(['Cod', 'Ca']);
    }

    private function regrasCarimbo()
    {
        $regras = ['ca_cod' => 'required', 'data_carimbo' => 'required|date'];
        foreach (array_keys(carimbo_nota::ITENS) as $item) {
            $regras[$item] = 'required|in:C,NC';
            $regras[$item . '_obs'] = 'nullable|string|max:120';
        }
        return $regras;
    }

    private function dadosCarimbo(Request $request)
    {
        $dados = ['ca_cod' => $request->ca_cod, 'data_carimbo' => $request->data_carimbo];
        foreach (array_keys(carimbo_nota::ITENS) as $item) {
            $dados[$item] = $request->input($item);
            $dados[$item . '_obs'] = trim((string) $request->input($item . '_obs')) ?: null;
        }
        return $dados;
    }

    /** Gera o PDF carimbado a partir do original e devolve o caminho no disco. */
    private function gerarCarimbada(carimbo_nota $nota)
    {
        $disco = Storage::disk('public');
        $assinatura = $disco->exists($this->caminhoAssinatura($nota->usuario_id)) ? $disco->path($this->caminhoAssinatura($nota->usuario_id)) : null;
        $destino = $this->pasta() . '/' . Str::random(40) . '.pdf';
        $dados = ['obra' => $nota->obra, 'data' => $nota->data_carimbo->format('d/m/Y')];
        foreach (array_keys(carimbo_nota::ITENS) as $item) {
            $dados[$item] = ['situacao' => $nota->$item, 'obs' => $nota->{$item . '_obs'}];
        }
        (new CarimboNota($assinatura, $this->tempDir()))->carimbar($disco->path($nota->arquivo_original), $disco->path($destino), $dados);
        return $destino;
    }

    /** [nome do arquivo => caminho absoluto] das notas carimbadas do lote. */
    private function arquivosCarimbados(carimbo_lote $lote)
    {
        $disco = Storage::disk('public');
        $arquivos = [];
        foreach ($lote->notas()->orderBy('id')->get() as $nota) {
            if (!$nota->arquivo_carimbado || !$disco->exists($nota->arquivo_carimbado)) {
                continue;
            }
            // nomes repetidos ganham sufixo para nao se sobrescreverem no zip
            $nome = $this->nomeCarimbada($nota);
            for ($i = 2, $final = $nome; isset($arquivos[$final]); $i++) {
                $final = preg_replace('/\.pdf$/i', '', $nome) . " ($i).pdf";
            }
            $arquivos[$final] = $disco->path($nota->arquivo_carimbado);
        }
        return $arquivos;
    }

    private function nomeCarimbada(carimbo_nota $nota)
    {
        return preg_replace('/\.pdf$/i', '', $nota->nome_original) . ' - carimbada.pdf';
    }

    private function pasta()
    {
        $pasta = 'carimbo/' . $this->conexao() . '/' . date('Y-m');
        Storage::disk('public')->makeDirectory($pasta);
        return $pasta;
    }

    private function caminhoAssinatura($usuarioId = null)
    {
        return 'carimbo/assinaturas/' . ($usuarioId ?: Auth::id()) . '.png';
    }

    /** storage/app/public e servido em /storage: bloqueia acesso direto as notas. */
    private function protegerPasta()
    {
        $disco = Storage::disk('public');
        if (!$disco->exists('carimbo/.htaccess')) {
            $disco->put('carimbo/.htaccess', "Require all denied\n");
        }
    }

    private function tempDir()
    {
        $dir = storage_path('app/mpdf-carimbo');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    private function conexao()
    {
        return session()->has('base') ? session('base') : config('database.default');
    }

    private function erro($mensagem)
    {
        return response()->json(['success' => false, 'message' => $mensagem], 422);
    }
}

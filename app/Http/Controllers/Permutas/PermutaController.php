<?php

namespace App\Http\Controllers\Permutas;

use App\Http\Controllers\Controller;
use App\Services\Permuta\PermutaException;
use App\Services\Permuta\PermutaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Gestao de Permutas. Todas as gravacoes sao AJAX (JSON); as regras ficam em PermutaService.
 */
class PermutaController extends Controller
{
    private function db()
    {
        return DB::connection(session('base'));
    }

    private function executar(callable $acao)
    {
        try {
            return response()->json(['ok' => true] + (array) $acao());
        } catch (PermutaException $e) {
            return response()->json(['ok' => false, 'erros' => $e->erros()], $e->getCode() ?: 422);
        }
    }

    public function index(Request $request, PermutaService $service)
    {
        $db = $this->db();
        $service->sincronizarEncerramento();

        $q = $db->table('permutas as p')
            ->leftJoin('cli as c', 'c.Cod', '=', 'p.cod_cliente')
            ->leftJoin('ca', 'ca.Cod', '=', 'p.centro_custo')
            ->leftJoin('permuta_dados as d', 'd.permuta_id', '=', 'p.id')
            ->leftJoin('permuta_vendas as v', function ($j) {
                $j->on('v.permuta_id', '=', 'p.id')->where('v.status', '<>', 'CANCELADA');
            })
            ->select('p.*', 'c.Razao as cliente', 'ca.Ca as empreendimento', 'd.situacao_titulacao', 'v.id as venda_id');

        if ($request->filled('busca')) {
            $b = '%' . $request->busca . '%';
            $q->where(function ($x) use ($b) {
                $x->where('p.codigo', 'like', $b)->orWhere('p.descricao', 'like', $b)->orWhere('p.identificacao', 'like', $b)
                    ->orWhere('c.Razao', 'like', $b)->orWhere('ca.Ca', 'like', $b);
            });
        }
        if ($request->filled('situacao')) {
            $q->where('p.situacao', $request->situacao);
        }
        if ($request->filled('tipo_bem')) {
            $q->where('p.tipo_bem', $request->tipo_bem);
        }

        return view('permutas.index', [
            'permutas'     => $q->orderByDesc('p.id')->paginate(30)->appends($request->query()),
            'ind'          => $service->indicadores(),
            'situacoes'    => PermutaService::SITUACOES,
            'tiposBem'     => $db->table('permutas')->whereNotNull('tipo_bem')->where('tipo_bem', '<>', '')->distinct()->orderBy('tipo_bem')->pluck('tipo_bem')
                ->merge(PermutaService::TIPOS_BEM)->unique()->values(),
            'liberadas'    => PermutaService::LIBERADAS,
            'formOpcoes'   => $this->opcoesFormulario(),
        ]);
    }

    /** Listas dos selects do painel (comprador, conta de receita, centro de custo, serie, cliente original). */
    private function opcoesFormulario(): array
    {
        $db = $this->db();
        return [
            'clientes' => $db->table('cli')->orderBy('Razao')->get(['Cod', 'Razao'])->map(function ($c) { return ['id' => $c->Cod, 'nome' => $c->Razao]; })->all(),
            'contas'   => $db->table('conta')->where('Credito', '<>', 0)->orderBy('Conta')->get(['Cod', 'Conta'])->map(function ($c) { return ['id' => $c->Cod, 'nome' => $c->Conta]; })->all(),
            'centros'  => $db->table('ca')->where('tipo_ca', 'D')->orderBy('Ca')->get(['Cod', 'Ca'])->map(function ($c) { return ['id' => $c->Cod, 'nome' => $c->Ca]; })->all(),
            'series'   => $db->table('serie')->orderBy('Serie')->get(['Cod', 'Serie'])->map(function ($c) { return ['id' => $c->Cod, 'nome' => $c->Serie]; })->all(),
        ];
    }

    public function dados(PermutaService $service, $id)
    {
        return $this->executar(function () use ($service, $id) {
            return $service->detalhe((int) $id);
        });
    }

    public function store(Request $request, PermutaService $service)
    {
        return $this->executar(function () use ($request, $service) {
            $r = $service->criar($request->only(['tipo_bem', 'situacao', 'descricao', 'identificacao', 'data_entrega', 'valor', 'valor_atual', 'cod_cliente', 'observacoes']));
            return $r + ['message' => 'Permuta ' . $r['codigo'] . ' cadastrada com sucesso.'];
        });
    }

    public function update(Request $request, PermutaService $service, $id)
    {
        return $this->executar(function () use ($request, $service, $id) {
            $service->atualizar((int) $id, $request->only(['tipo_bem', 'situacao', 'descricao', 'identificacao', 'data_entrega', 'valor_atual', 'observacoes']));
            return ['message' => 'Dados gerais salvos com sucesso.'];
        });
    }

    public function titulacao(Request $request, PermutaService $service, $id)
    {
        return $this->executar(function () use ($request, $service, $id) {
            $service->salvarTitulacao((int) $id, $request->all());
            return ['message' => 'Titulação salva com sucesso.'];
        });
    }

    public function anexar(Request $request, PermutaService $service, $id)
    {
        return $this->executar(function () use ($request, $service, $id) {
            if (!$request->hasFile('arquivo')) {
                throw new PermutaException('Selecione o arquivo a anexar.');
            }
            $service->anexarDocumento((int) $id, $request->file('arquivo'), (string) $request->input('tipo'), $request->input('observacao'));
            return ['message' => 'Documento anexado com sucesso.'];
        });
    }

    public function documento(PermutaService $service, $id, $doc)
    {
        try {
            $d = $service->documento((int) $id, (int) $doc);
        } catch (PermutaException $e) {
            abort(404);
        }
        // PDF e imagens abrem na propria aba; Word/Excel nao tem visualizador no navegador e seguem para download
        $mimes = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
        $mime = $mimes[strtolower(pathinfo($d->caminho, PATHINFO_EXTENSION))] ?? null;
        if (!$mime) {
            return Storage::disk('local')->download($d->caminho, $d->nome);
        }
        return response()->file(Storage::disk('local')->path($d->caminho), [
            'Content-Type'           => $mime,
            'Content-Disposition'    => 'inline; filename="' . str_replace(['"', "\r", "\n"], '', $d->nome) . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function removerDocumento(PermutaService $service, $id, $doc)
    {
        return $this->executar(function () use ($service, $id, $doc) {
            $service->removerDocumento((int) $id, (int) $doc);
            return ['message' => 'Documento removido.'];
        });
    }

    public function conferirVenda(Request $request, PermutaService $service, $id)
    {
        return $this->executar(function () use ($request, $service, $id) {
            $c = $service->conferirVenda((int) $id, $request->all());
            if ($c['erros']) {
                throw new PermutaException($c['erros']);
            }
            return ['resumo' => $c['resumo']];
        });
    }

    public function gerarVenda(Request $request, PermutaService $service, $id)
    {
        return $this->executar(function () use ($request, $service, $id) {
            $r = $service->gerarVenda((int) $id, $request->all());
            return $r + ['message' => 'Venda concluída e ' . count($r['lancamentos']) . ' parcela(s) gerada(s) no financeiro.'];
        });
    }

    public function cancelarVenda(Request $request, PermutaService $service, $id)
    {
        return $this->executar(function () use ($request, $service, $id) {
            $service->cancelarVenda((int) $id, (string) $request->input('justificativa'));
            return ['message' => 'Venda cancelada e lançamentos removidos do financeiro.'];
        });
    }
}

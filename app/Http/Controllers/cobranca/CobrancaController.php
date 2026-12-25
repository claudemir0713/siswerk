<?php

namespace App\Http\Controllers\cobranca;

use App\Http\Controllers\Controller;
use App\Models\Cobranca\ConfiguracaoCobranca;
use App\Models\Cobranca\PendenciaCobranca;
use App\Models\Cobranca\TituloCobranca;
use App\Services\Cobranca\CobrancaException;
use App\Services\Cobranca\CobrancaService;
use App\Services\Cobranca\ConfiguracaoService;
use App\Services\Cobranca\FabricaProvedores;
use App\Services\Cobranca\LiquidacaoService;
use App\Services\Cobranca\OrigemFinanceira;
use App\Services\Cobranca\PainelService;
use App\Services\Financeiro\FinanceiroEscopo;
use App\Support\BaseEmpresa;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cobrança bancária por API (Inter, Itaú, Bradesco, Caixa). Uma tela (abas) alimentada por JSON; controller leve: confere a
 * permissão de menu (cobranca.index, um unico item de menu; a configuracao de contas e uma aba da mesma tela), valida a entrada e traduz erro em
 * JSON. Toda a regra está em App\Services\Cobranca\*.
 */
class CobrancaController extends Controller
{
    public function __construct(private CobrancaService $cobranca, private ConfiguracaoService $cfg, private FabricaProvedores $fabrica, private OrigemFinanceira $origem,
        private LiquidacaoService $liquidacao, private PainelService $painel)
    {
    }

    private function permitir(string $rota = 'cobranca.index'): void
    {
        FinanceiroEscopo::autorizar($rota);
        abort_unless(session('base'), 403, 'Nenhuma empresa selecionada.');
    }

    private function instalado(): bool
    {
        return Schema::connection(BaseEmpresa::nome())->hasTable('cobranca_titulos');
    }

    private function pode(string $rota): bool
    {
        try {
            FinanceiroEscopo::autorizar($rota);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function executar(Closure $acao): JsonResponse
    {
        try {
            return response()->json($acao());
        } catch (CobrancaException $e) {
            return response()->json(['ok' => false, 'mensagem' => $e->getMessage()], 422);
        }
    }

    /** Resultado de um servico (ok/aviso/mensagem) no formato que o JS mostra. */
    private function res(array $r): array
    {
        return ['ok' => (bool) ($r['ok'] ?? true), 'aviso' => ! empty($r['aviso']), 'mensagem' => $r['mensagem'] ?? 'Feito.'] + $r;
    }

    /* ------------------------------ tela e abas ------------------------------ */

    public function index(string $abaInicial = 'resumo')
    {
        $this->permitir();
        $instalado = $this->instalado();
        $conf = $this->pode('cobranca.index');
        $contas = $instalado ? $this->cfg->lista() : [];

        return view('cobranca.painel', [
            'abaInicial' => $abaInicial,
            'instalado' => $instalado,
            'pode' => ['configurar' => $conf, 'gerar' => true, 'consultar' => true, 'alterar' => false, 'cancelar' => true, 'imprimir' => true, 'pendencias' => true, 'liquidar' => true, 'auditoria' => true],
            'contas' => $contas,
            'contasAtivas' => collect($contas)->where('ativo', true)->map(fn ($c) => ['id' => $c['id'], 'provedor' => $c['provedor'], 'rotulo' => $c['rotulo'].($c['apelido'] ? ' — '.$c['apelido'] : ''),
                'ambiente' => $c['ambiente'], 'etapa' => $c['opcoes']['etapa'] ?? null])->values()->all(),
            'provedores' => collect($this->fabrica->todos())->map(fn ($p) => $p->rotulo())->all(),
            'tipos' => PainelService::TIPOS,
            'bancos' => $instalado && $conf ? DB::connection(BaseEmpresa::nome())->table('bancos')->orderBy('Banco')->get(['Cod', 'Banco'])->map(fn ($b) => ['cod' => (int) $b->Cod, 'nome' => trim($b->Banco)])->all() : [],
        ]);
    }

    public function dados(Request $r, string $aba): JsonResponse
    {
        $this->permitir();
        $f = $r->validate(['q' => ['nullable', 'string', 'max:80'], 'status' => ['nullable', 'string', 'max:20'], 'tipo' => ['nullable', 'string', 'max:24'], 'de' => ['nullable', 'date'], 'ate' => ['nullable', 'date'],
            'operacao' => ['nullable', 'string', 'max:24'], 'resultado' => ['nullable', 'in:sucesso,erro,pendente'], 'origem' => ['nullable', 'in:usuario,webhook,job'], 'data' => ['nullable', 'date'],
            'provedor' => ['nullable', 'in:'.implode(',', array_keys(FabricaProvedores::PROVEDORES))]]);
        abort_unless(in_array($aba, ['resumo', 'boletos', 'pendencias', 'liquidacoes', 'auditoria'], true), 404);

        return $this->executar(fn () => ['ok' => true] + $this->painel->{$aba}(...($aba === 'resumo' ? [] : [$f])));
    }

    public function detalhe(int $id): JsonResponse
    {
        $this->permitir();

        return $this->executar(fn () => ['ok' => true, 'boleto' => $this->painel->boleto($id)]);
    }

    public function evento(int $id): JsonResponse
    {
        $this->permitir();

        return $this->executar(fn () => ['ok' => true, 'evento' => $this->painel->evento($id)]);
    }

    /* ------------------------------ geração ------------------------------ */

    public function elegiveis(Request $r): JsonResponse
    {
        $this->permitir();
        $v = $r->validate(['q' => ['nullable', 'string', 'max:60'], 'de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d']]);

        return $this->executar(fn () => ['ok' => true, 'itens' => $this->origem->elegiveis((string) ($v['q'] ?? ''), 200, $v['de'] ?? null, $v['ate'] ?? null)]);
    }

    private function entrada(Request $r): array
    {
        $v = $r->validate([
            'n' => ['required', 'integer', 'min:1'], 'config_id' => ['nullable', 'integer', 'min:1'], 'vencimento' => ['nullable', 'date_format:Y-m-d'], 'seu_numero' => ['nullable', 'string', 'max:25'],
            'multa_percentual' => ['nullable', 'numeric', 'between:0,99.99'], 'juros_percentual' => ['nullable', 'numeric', 'between:0,99.99'],
            'desconto.valor' => ['nullable', 'numeric', 'min:0'], 'abatimento' => ['nullable', 'numeric', 'min:0'], 'mensagem' => ['nullable', 'string', 'max:80'],
            'pagador' => ['nullable', 'array'], 'pagador.logradouro' => ['nullable', 'string', 'max:100'], 'pagador.numero' => ['nullable', 'string', 'max:10'], 'pagador.complemento' => ['nullable', 'string', 'max:30'],
            'pagador.cep' => ['nullable', 'string', 'max:10'], 'pagador.bairro' => ['nullable', 'string', 'max:50'], 'pagador.municipio' => ['nullable', 'string', 'max:50'], 'pagador.uf' => ['nullable', 'string', 'size:2'],
        ]);
        if (! empty($v['desconto']['valor'])) {
            $v['desconto_valor'] = $v['desconto']['valor'];
        }

        return $v;
    }

    private function conta(?int $id): ConfiguracaoCobranca
    {
        $c = $id ? ConfiguracaoCobranca::find($id) : null;
        if (! $c || ! $c->ativo) {
            throw new CobrancaException('Escolha uma conta bancária ativa da empresa.');
        }

        return $c;
    }

    public function previa(Request $r): JsonResponse
    {
        $this->permitir();
        $v = $this->entrada($r);

        return $this->executar(function () use ($v) {
            $c = $this->conta($v['config_id'] ?? null);
            $p = $this->cobranca->preparar($c, (int) $v['n'], $v);

            return ['ok' => true, 'provedor' => $c->provedor, 'etapa' => $c->opcao('etapa')] + $p;
        });
    }

    public function registrar(Request $r): JsonResponse
    {
        $this->permitir();
        $v = $this->entrada($r);

        return $this->executar(function () use ($v) {
            $t = $this->cobranca->emitir($this->conta($v['config_id'] ?? null), (int) $v['n'], $v)->fresh();
            $ok = ! in_array($t->status, ['erro'], true);
            $msg = $t->mensagem ?: 'Boleto enviado ao banco.';

            return ['ok' => $ok, 'aviso' => $ok && ! in_array($t->status, ['registrado', 'simulado'], true), 'id' => $t->id, 'status' => $t->status,
                'mensagem' => 'Boleto #'.$t->id.' do título '.$t->fluxo_n.': '.$msg.($t->status === 'processando' ? ' O banco conclui o registro em instantes (use Consultar).' : '')];
        });
    }

    /* ------------------------------ operações sobre o boleto ------------------------------ */

    public function consultar(int $id): JsonResponse
    {
        $this->permitir();

        return $this->executar(fn () => $this->res($this->cobranca->consultar(TituloCobranca::findOrFail($id), 'usuario')));
    }

    public function reenviar(int $id): JsonResponse
    {
        $this->permitir();

        return $this->executar(fn () => $this->res($this->cobranca->reenviar($id)));
    }

    public function cancelar(int $id): JsonResponse
    {
        $this->permitir();

        return $this->executar(fn () => $this->res($this->cobranca->cancelar($id)));
    }

    public function excluir(int $id): JsonResponse
    {
        $this->permitir();

        return $this->executar(fn () => $this->res($this->cobranca->excluir($id)));
    }

    /** Exclui varios de uma vez: cada um segue a mesma regra do individual (so o que o banco nunca recebeu). */
    public function excluirLote(Request $r): JsonResponse
    {
        $this->permitir();
        $v = $r->validate(['ids' => ['required', 'array', 'min:1', 'max:50'], 'ids.*' => ['integer', 'min:1']]);

        return $this->executar(function () use ($v) {
            $ok = 0;
            $recusados = [];
            foreach (array_unique($v['ids']) as $id) {
                try {
                    $this->cobranca->excluir((int) $id);
                    $ok++;
                } catch (CobrancaException|\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                    $recusados[] = '#'.$id.': '.($e instanceof CobrancaException ? $e->getMessage() : 'boleto não encontrado.');
                }
            }

            return ['ok' => $ok > 0, 'aviso' => $ok > 0 && $recusados, 'excluidos' => $ok,
                'mensagem' => $ok.' boleto(s) excluído(s). Os títulos continuam em aberto.'.($recusados ? ' Não excluídos: '.implode(' ', $recusados) : '')];
        });
    }

    /** 2a via: PDF do banco quando existir (Inter); nos demais, a pagina do sistema com linha digitavel, codigo de barras e Pix. */
    public function imprimir(int $id)
    {
        $this->permitir();
        $t = TituloCobranca::findOrFail($id);
        abort_unless($t->linha_digitavel || $t->pix_copia_cola, 422, 'Este boleto ainda não tem linha digitável. Use Consultar e tente de novo.');
        try {
            $b64 = $t->provedor === 'inter' ? $this->fabrica->doTitulo($t)->pdf(ConfiguracaoCobranca::findOrFail($t->config_id), $t) : null;
        } catch (\Throwable $e) {
            $b64 = null;
        }
        if ($b64) {
            return response(base64_decode($b64), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="boleto-'.$t->id.'.pdf"']);
        }

        return \App\Support\PdfSaida::html(view('cobranca.imprimir', ['t' => $t, 'rotulo' => $this->fabrica->doTitulo($t)->rotulo()])->render(), 'boleto-' . $t->id . '.pdf', '2ª via — boleto #' . $t->id);
    }

    /* ------------------------------ pendências e consulta ------------------------------ */

    public function tratar(Request $r, int $id): JsonResponse
    {
        $this->permitir();
        $v = $r->validate(['acao' => ['required', 'in:baixar,descartar,reprocessar'], 'texto' => ['nullable', 'string', 'max:200']]);

        return $this->executar(function () use ($id, $v) {
            $p = PendenciaCobranca::findOrFail($id);
            if ($p->status !== 'aberta') {
                throw new CobrancaException('Esta pendência já foi tratada.');
            }
            if ($v['acao'] === 'descartar') {
                $this->liquidacao->descartar($id);

                return ['ok' => true, 'mensagem' => 'Pendência descartada.'];
            }
            $t = TituloCobranca::findOrFail($p->titulo_id);
            if ($v['acao'] === 'reprocessar') {
                return $this->res($this->cobranca->consultar($t, 'usuario'));
            }
            $r = $this->liquidacao->baixarPendencia($id, $p->data_pagamento?->toDateString() ?: now()->toDateString(), (float) ($p->valor_financeiro ?? $t->valor));

            return ['ok' => $r['estado'] === 'baixado', 'mensagem' => $r['mensagem']];
        });
    }

    public function sincronizar(): JsonResponse
    {
        $this->permitir();

        return $this->executar(function () {
            $r = $this->cobranca->consultarAbertos(null, 'usuario');

            return ['ok' => true, 'mensagem' => "Consulta feita: {$r['consultados']} boleto(s), {$r['baixados']} baixado(s), {$r['pendencias']} pendência(s) aberta(s)."];
        });
    }

    public function ajuda()
    {
        $this->permitir();

        return view('cobranca.ajuda');
    }

    /* ------------------------------ configuração ------------------------------ */

    /** Pelo menu (navegador) abre o painel direto na aba de configuracao; o JS da tela pede o JSON (ajax). */
    public function configuracao(Request $request)
    {
        $this->permitir();
        if (! $request->ajax() && ! $request->expectsJson()) {
            return $this->index('config');
        }

        return response()->json(['ok' => true, 'contas' => $this->cfg->lista(), 'campos' => collect($this->fabrica->todos())->map(fn ($p) => $p->campos())->all()]);
    }

    public function salvarConfiguracao(Request $request): JsonResponse
    {
        $this->permitir();
        $request->validate(['provedor' => 'required|in:'.implode(',', array_keys(FabricaProvedores::PROVEDORES))]);
        $dados = $request->except(['_token']);
        foreach ($request->allFiles() as $nome => $arq) {   // certificados/chaves enviados como arquivo
            if ($arq->isValid() && $arq->getSize() < 65536) {
                $dados[$nome] = file_get_contents($arq->getRealPath());
            }
        }

        return $this->executar(function () use ($request, $dados) {
            $c = $this->cfg->salvar($request->provedor, $dados, $request->filled('id') ? (int) $request->id : null);

            return ['ok' => true, 'mensagem' => 'Conta salva.', 'id' => $c->id, 'contasAtivas' => collect($this->cfg->lista())->where('ativo', true)->map(fn ($x) => ['id' => $x['id'], 'provedor' => $x['provedor'],
                'rotulo' => $x['rotulo'].($x['apelido'] ? ' — '.$x['apelido'] : ''), 'ambiente' => $x['ambiente'], 'etapa' => $x['opcoes']['etapa'] ?? null])->values()->all()];
        });
    }

    public function testarConfiguracao(int $id): JsonResponse
    {
        $this->permitir();
        $c = ConfiguracaoCobranca::findOrFail($id);

        return $this->executar(fn () => $this->fabrica->daConfig($c)->testar($c));
    }

    public function gerarWebhook(int $id): JsonResponse
    {
        $this->permitir();
        $c = ConfiguracaoCobranca::findOrFail($id);
        abort_unless(in_array($c->provedor, ['inter', 'bradesco'], true), 422, 'Este banco não tem webhook de pagamento.');

        return $this->executar(fn () => ['ok' => true, 'mensagem' => 'Endereço gerado.', 'url' => route('cobranca.webhook', ['provedor' => $c->provedor, 'token' => $this->cfg->gerarWebhook($c)])]);
    }
}

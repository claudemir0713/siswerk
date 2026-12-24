<?php

namespace App\Http\Controllers\nfse;

use App\Http\Controllers\Controller;
use App\Services\Financeiro\FinanceiroEscopo;
use App\Services\Nfse\MunicipiosIbge;
use App\Services\Nfse\NfseCadastroService;
use App\Services\Nfse\NfseException;
use App\Services\Nfse\NfsePainelService;
use App\Services\Nfse\NfseService;
use App\Support\BaseEmpresa;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Tela de NFS-e (padrao nacional): notas, servicos e configuracao do prestador. Controller leve: confere a permissao de menu (nfse.index),
 * valida a entrada e traduz NfseException em JSON. Toda a regra esta em App\Services\Nfse\*.
 */
class NfseController extends Controller
{
    public function __construct(private NfsePainelService $painel, private NfseService $nfse, private NfseCadastroService $cadastro, private MunicipiosIbge $municipios)
    {
    }

    private function permitir(): void
    {
        FinanceiroEscopo::autorizar('nfse.index');
        abort_unless(session('base'), 403, 'Nenhuma empresa selecionada.');
    }

    private function executar(Closure $acao): JsonResponse
    {
        try {
            return response()->json($acao());
        } catch (NfseException $e) {
            return response()->json(['ok' => false, 'mensagem' => $e->getMessage(), 'erros' => $e->erros], 422);
        }
    }

    public function index()
    {
        $this->permitir();
        $instalado = $this->painel->instalado();

        return view('nfse.painel', [
            'instalado' => $instalado,
            'status' => \App\Services\Nfse\NfsePainelService::STATUS,
            'ambientes' => collect(config('nfse.ambientes'))->map(fn ($a) => $a['nome'])->all(),
            'padroes' => config('nfse.padroes'),
            'empresa' => $instalado ? $this->painel->empresa() : [],
        ]);
    }

    public function dados(string $aba): JsonResponse
    {
        $this->permitir();
        abort_unless($this->painel->instalado(), 404);

        return $this->executar(fn () => match ($aba) {
            'resumo' => $this->painel->resumo(),
            'notas' => ['notas' => $this->painel->notas(request()->only(['status', 'busca']))],
            'servicos' => ['servicos' => $this->painel->servicos(), 'configuracoes' => $this->painel->configuracoes()],
            'config' => ['configuracoes' => $this->painel->configuracoes(), 'empresa' => $this->painel->empresa()],
            default => abort(404),
        });
    }

    public function nota(int $id): JsonResponse
    {
        $this->permitir();
        $n = $this->painel->nota($id);
        abort_unless($n, 404);

        return response()->json($n);
    }

    /** Busca de clientes para o tomador: ja devolve endereco separado, IBGE do municipio e pendencias do cadastro. */
    public function clientes(Request $r): JsonResponse
    {
        $this->permitir();

        return response()->json($this->cadastro->buscar((string) $r->query('q', '')));
    }

    /* ------------------------------------------------------------------ auditoria do cadastro de clientes */

    /** A auditoria e a correcao dependem da tabela de municipios (migration 2026_11_26_110000). */
    private function exigirMunicipios(): ?JsonResponse
    {
        return $this->municipios->instalado() ? null : response()->json(['ok' => false, 'mensagem' => 'Falta instalar a tabela de municípios do IBGE. Rode: php artisan migrate'], 422);
    }

    public function auditoria(Request $r): JsonResponse
    {
        $this->permitir();
        abort_unless($this->painel->instalado(), 404);
        if ($erro = $this->exigirMunicipios()) {
            return $erro;
        }
        $f = $r->validate(['q' => 'nullable|string|max:80', 'pendencia' => 'nullable|string|max:40', 'situacao' => 'nullable|in:erro,aviso,ok,pendente', 'escopo' => 'nullable|in:clientes,todos', 'pagina' => 'nullable|integer|min:1']);

        return $this->executar(fn () => $this->cadastro->auditar($f));
    }

    public function clienteAuditoria(int $cod): JsonResponse
    {
        $this->permitir();
        $c = $this->cadastro->cliente($cod);
        abort_unless($c, 404);

        return response()->json($c);
    }

    public function municipios(Request $r): JsonResponse
    {
        $this->permitir();
        if ($erro = $this->exigirMunicipios()) {
            return $erro;
        }

        return response()->json($this->municipios->buscar((string) $r->query('q', '')));
    }

    /** Corrige o cadastro do cliente (dado mestre): exige tambem a permissao da tela de Clientes. */
    public function corrigirCliente(Request $r, int $cod): JsonResponse
    {
        $this->permitir();
        FinanceiroEscopo::autorizar('clientes.listAll');
        if ($erro = $this->exigirMunicipios()) {
            return $erro;
        }
        $d = $r->validate([
            'documento' => 'nullable|string|max:20', 'email' => 'nullable|string|max:80', 'fone' => 'nullable|string|max:20', 'logradouro' => 'nullable|string|max:150',
            'numero' => 'nullable|string|max:20', 'complemento' => 'nullable|string|max:100', 'bairro' => 'nullable|string|max:60', 'cep' => 'nullable|string|max:9',
            'cod_municipio' => 'nullable|digits:7',
        ]);

        return $this->executar(fn () => $this->cadastro->corrigir($cod, $d, auth()->id()));
    }

    /* ------------------------------------------------------------------ cadastros */

    public function salvarConfiguracao(Request $r): JsonResponse
    {
        $this->permitir();
        $d = $r->validate([
            'id' => 'nullable|integer', 'cnpj' => ['required', 'regex:/^\D*(\d\D*){14}$/'], 'im' => 'nullable|string|max:30', 'razao' => 'nullable|string|max:150',
            'cod_municipio' => ['required', 'regex:/^\d{7}$/'], 'ambiente' => 'required|in:1,2', 'serie' => 'required|digits_between:1,5', 'op_simp_nac' => 'required|in:1,2,3',
            'reg_esp_trib' => 'required|in:0,1,2,3,4,5,6,9', 'info_complementar' => 'nullable|string|max:2000', 'ibscbs_padrao' => 'nullable|string|max:20000',
            'ativo' => 'nullable|boolean', 'proximo_numero' => 'nullable|integer|min:1', 'producao_liberada' => 'nullable|boolean',
        ]);

        return $this->executar(function () use ($d) {
            $id = $this->painel->salvarConfiguracao($d);
            if (! empty($d['id']) && ! empty($d['proximo_numero'])) {
                $atual = (int) DB::connection(BaseEmpresa::nome())->table('nfse_configuracoes')->where('id', $id)->value('proximo_numero');
                if ((int) $d['proximo_numero'] !== $atual) {
                    $this->painel->ajustarProximoNumero($id, (int) $d['proximo_numero']);
                }
            }

            return ['ok' => true, 'mensagem' => 'Configuração salva.', 'id' => $id];
        });
    }

    /** Teste so de leitura: certificado + consulta do convenio do municipio na Sefin. Sempre 200; "ok" diz se passou. */
    public function testarConexao(int $id): JsonResponse
    {
        $this->permitir();

        return $this->executar(fn () => $this->nfse->testarConexao($id));
    }

    public function salvarServico(Request $r): JsonResponse
    {
        $this->permitir();
        $d = $r->validate([
            'id' => 'nullable|integer', 'config_id' => 'required|integer', 'codigo' => 'required|string|max:30', 'descricao' => 'required|string|max:150',
            'c_trib_nac' => ['required', 'regex:/^\d{6}$/'], 'c_trib_mun' => 'nullable|digits:3', 'c_nbs' => 'nullable|digits:9', 'x_desc_serv' => 'required|string|max:2000',
            'trib_issqn' => 'required|in:1,2,3,4', 'tp_ret_issqn' => 'required|in:1,2,3', 'aliquota_iss' => 'nullable|numeric|min:0|max:9.99',
            'pis_cofins_cst' => 'nullable|string|max:2', 'pis_aliq' => 'nullable|numeric|min:0|max:100', 'cofins_aliq' => 'nullable|numeric|min:0|max:100', 'pis_cofins_ret' => 'nullable|in:1,2',
            'ret_irrf_pct' => 'nullable|numeric|min:0|max:100', 'ret_csll_pct' => 'nullable|numeric|min:0|max:100', 'ret_cp_pct' => 'nullable|numeric|min:0|max:100',
            'ibscbs' => 'nullable|string|max:20000', 'ativo' => 'nullable|boolean',
        ]);

        return $this->executar(fn () => ['ok' => true, 'mensagem' => 'Serviço salvo.', 'id' => $this->painel->salvarServico($d)]);
    }

    public function inativarServico(int $id): JsonResponse
    {
        $this->permitir();

        return $this->executar(function () use ($id) {
            $this->painel->inativarServico($id);

            return ['ok' => true, 'mensagem' => 'Serviço inativado.'];
        });
    }

    /* ------------------------------------------------------------------ notas */

    public function criarNota(Request $r): JsonResponse
    {
        $this->permitir();
        $d = $r->validate([
            'config_id' => 'required|integer', 'servico_id' => 'required|integer', 'valor' => 'required|numeric|gt:0|max:999999999999', 'competencia' => 'required|date',
            'cliente_id' => 'nullable|integer', 'tomador.documento' => ['required', 'regex:/^\D*(\d\D*){11}(\D*(\d\D*){3})?$/'], 'tomador.nome' => 'required|string|max:150',
            'tomador.email' => 'nullable|email|max:80', 'tomador.fone' => 'nullable|string|max:20', 'tomador.logradouro' => 'nullable|string|max:150', 'tomador.numero' => 'nullable|string|max:60',
            'tomador.complemento' => 'nullable|string|max:156', 'tomador.bairro' => 'nullable|string|max:60', 'tomador.cod_municipio' => 'nullable|digits:7', 'tomador.cep' => 'nullable|string|max:9',
        ]);
        $t = $d['tomador'];
        $doc = preg_replace('/\D/', '', $t['documento']);
        // a Sefin valida os digitos; melhor recusar aqui, com a mensagem clara, do que criar um rascunho que vai ser rejeitado
        if (! (NfseCadastroService::cnpjValido($doc) || NfseCadastroService::cpfValido($doc))) {
            return response()->json(['ok' => false, 'mensagem' => 'CPF/CNPJ do tomador inválido (confira os dígitos). Se o cliente vem do cadastro, use "Corrigir cadastro".'], 422);
        }
        $tomador = [(strlen($doc) === 14 ? 'cnpj' : 'cpf') => $doc, 'nome' => $t['nome'], 'email' => $t['email'] ?? null, 'fone' => $t['fone'] ?? null];
        // endereco so sai na DPS quando completo (o IBGE do municipio e obrigatorio no leiaute)
        if (! empty($t['logradouro']) && ! empty($t['bairro']) && ! empty($t['cod_municipio']) && strlen(preg_replace('/\D/', '', (string) ($t['cep'] ?? ''))) === 8) {
            $tomador['endereco'] = ['logradouro' => $t['logradouro'], 'numero' => $t['numero'] ?? 'S/N', 'complemento' => $t['complemento'] ?? null, 'bairro' => $t['bairro'],
                'cod_municipio' => $t['cod_municipio'], 'cep' => preg_replace('/\D/', '', $t['cep'])];
        }

        return $this->executar(function () use ($d, $tomador) {
            $id = $this->nfse->criarNota((int) $d['config_id'], (int) $d['servico_id'], array_filter($tomador, fn ($v) => $v !== null && $v !== ''), (float) $d['valor'], $d['competencia'],
                ['cliente_id' => $d['cliente_id'] ?? null, 'usuario_id' => auth()->id()]);

            return ['ok' => true, 'mensagem' => 'Nota criada em rascunho.', 'id' => $id];
        });
    }

    public function excluirNota(int $id): JsonResponse
    {
        $this->permitir();

        return $this->executar(function () use ($id) {
            $this->painel->excluirRascunho($id);

            return ['ok' => true, 'mensagem' => 'Rascunho excluído.'];
        });
    }

    public function previa(int $id): JsonResponse
    {
        $this->permitir();

        return $this->executar(function () use ($id) {
            [$xml, $erros] = $this->nfse->previa($id);

            return ['ok' => ! $erros, 'xml' => $xml, 'erros' => $erros, 'mensagem' => $erros ? 'A DPS não passa na validação do leiaute.' : 'DPS válida no XSD (prévia, sem assinatura).'];
        });
    }

    public function emitir(int $id): JsonResponse
    {
        $this->permitir();

        return $this->executar(function () use ($id) {
            $r = $this->nfse->emitir($id);

            return ['ok' => true, 'mensagem' => 'NFS-e emitida.', 'chave' => $r['chave']];
        });
    }

    public function reconciliar(int $id): JsonResponse
    {
        $this->permitir();

        return $this->executar(function () use ($id) {
            $r = $this->nfse->reconciliar($id);
            $ok = ($r['status'] ?? '') === 'emitida';

            return ['ok' => $ok, 'aviso' => ! $ok, 'mensagem' => $ok ? 'NFS-e localizada e registrada.' : (! empty($r['encontrada']) ? 'A nota existe na Sefin, mas o XML ainda não foi devolvido.' : 'A Sefin não tem essa DPS. É seguro tentar emitir novamente.')] + $r;
        });
    }

    public function cancelar(Request $r, int $id): JsonResponse
    {
        $this->permitir();
        $d = $r->validate(['motivo_codigo' => 'required|in:1,2,9', 'motivo' => 'required|string|min:15|max:255']);

        return $this->executar(function () use ($id, $d) {
            $this->nfse->cancelar($id, (int) $d['motivo_codigo'], $d['motivo'], auth()->id());

            return ['ok' => true, 'mensagem' => 'NFS-e cancelada.'];
        });
    }

    public function xml(int $id, string $tipo)
    {
        $this->permitir();
        abort_unless(in_array($tipo, ['dps', 'nfse'], true), 404);
        $xml = $this->painel->xml($id, $tipo);
        abort_unless($xml, 404, 'XML não disponível para esta nota.');

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="nfse-'.$id.'-'.$tipo.'.xml"']);
    }
}

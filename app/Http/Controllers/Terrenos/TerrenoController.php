<?php

namespace App\Http\Controllers\Terrenos;

use App\Http\Controllers\Controller;
use App\Services\Terreno\TerrenoDecisaoService;
use App\Services\Terreno\TerrenoException;
use App\Services\Terreno\TerrenoFechamentoService;
use App\Services\Terreno\TerrenoParecerAreaService;
use App\Services\Terreno\TerrenoParecerItemService;
use App\Services\Terreno\TerrenoPermissao;
use App\Services\Terreno\TerrenoRegularizacaoService;
use App\Services\Terreno\TerrenoService;
use App\Support\BaseEmpresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Aquisicao de Terreno. Toda gravacao e AJAX (JSON); regras em app/Services/Terreno.
 * Acesso: item de menu liberado (menu_usuario) + empresa do usuario + permissao por acao (terreno_permissoes).
 */
class TerrenoController extends Controller
{
    private function executar(callable $acao)
    {
        try {
            if (!TerrenoPermissao::empresaValida()) {
                throw new TerrenoException('Empresa não autorizada para este usuário.', 403);
            }
            return response()->json(['ok' => true] + (array) $acao());
        } catch (TerrenoException $e) {
            return response()->json(['ok' => false, 'erros' => $e->erros()], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422);
        }
    }

    private function exigirTela(string $rota): void
    {
        abort_unless(BaseEmpresa::valida((string) session('base')) && TerrenoPermissao::empresaValida() && TerrenoPermissao::menuLiberado($rota), 403, 'Você não tem permissão para acessar esta tela nesta empresa.');
    }

    public function index(Request $request, TerrenoService $svc)
    {
        $this->exigirTela(config('terreno.rota_menu'));
        abort_unless(TerrenoPermissao::pode('visualizar'), 403, 'Você não tem permissão para visualizar oportunidades de terreno.');
        return view('terrenos.index', [
            'lista'      => $svc->listar($request->only(['busca', 'etapa', 'status', 'todas']))->appends($request->query()),
            'ind'        => $svc->indicadores(),
            'etapas'     => config('terreno.etapas'),
            'opcoes'     => $svc->opcoes(),
            'permissoes' => TerrenoPermissao::todas(),
            'admin'      => TerrenoPermissao::podeAdministrar(),
            'abrirPermissoes' => false,
        ]);
    }

    public function permissoes(Request $request, TerrenoService $svc)
    {
        $this->exigirTela(config('terreno.rota_permissoes'));
        return view('terrenos.index', [
            'lista'      => $svc->listar([])->appends([]),
            'ind'        => ['ativas' => 0, 'em_analise' => 0, 'valor' => 0, 'area' => 0, 'aguardando' => 0, 'valor_aguardando' => 0, 'docs_pendentes' => 0, 'docs_criticos' => 0],
            'etapas'     => config('terreno.etapas'),
            'opcoes'     => ['contas' => [], 'centros' => [], 'series' => []],
            'permissoes' => TerrenoPermissao::todas(),
            'admin'      => true,
            'abrirPermissoes' => true,
        ]);
    }

    /* ----------------------------------------------------------------- leitura */

    public function dados(TerrenoService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            TerrenoPermissao::exigir('visualizar');
            return $svc->detalhe((int) $id);
        });
    }

    public function cadastros(Request $request, TerrenoService $svc)
    {
        return $this->executar(function () use ($request, $svc) {
            TerrenoPermissao::exigir('criar');
            return ['itens' => $svc->buscarCadastro((string) $request->query('q'))];
        });
    }

    public function documento(TerrenoService $svc, $id, $doc)
    {
        try {
            abort_unless(TerrenoPermissao::empresaValida(), 403);
            $d = $svc->documentoArquivo((int) $id, (int) $doc);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        $mimes = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
        $mime = $mimes[strtolower(pathinfo($d->caminho, PATHINFO_EXTENSION))] ?? null;
        if (!$mime) {
            return Storage::disk('local')->download($d->caminho, $d->nome_arquivo);
        }
        return response()->file(Storage::disk('local')->path($d->caminho), [
            'Content-Type'           => $mime,
            'Content-Disposition'    => 'inline; filename="' . str_replace(['"', "\r", "\n"], '', $d->nome_arquivo) . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /* ----------------------------------------------------------------- oportunidade */

    public function store(Request $r, TerrenoService $svc)
    {
        return $this->executar(function () use ($r, $svc) {
            $res = $svc->criar($r->all());
            return $res + ['message' => 'Oportunidade ' . $res['codigo'] . ' cadastrada com sucesso.'];
        });
    }

    public function update(Request $r, TerrenoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->atualizar((int) $id, $r->all());
            return ['message' => 'Dados salvos com sucesso.'];
        });
    }

    public function destroy(Request $r, TerrenoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->excluir((int) $id, (string) $r->input('justificativa'));
            return ['message' => 'Oportunidade excluída. O histórico da exclusão foi mantido.'];
        });
    }

    public function proprietario(Request $r, TerrenoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->salvarProprietario((int) $id, $r->all());
            return ['message' => 'Proprietário salvo com sucesso.'];
        });
    }

    public function cadastrarProprietario(TerrenoService $svc, $id, $pid)
    {
        return $this->executar(function () use ($svc, $id, $pid) {
            $r = $svc->cadastrarProprietarioNoCadastro((int) $id, (int) $pid);
            return ['message' => ($r['criado'] ? 'Proprietário cadastrado em clientes/fornecedores' : 'Proprietário vinculado ao cadastro existente') . ' (cód. ' . $r['cod'] . ').'] + $r;
        });
    }

    public function removerProprietario(TerrenoService $svc, $id, $pid)
    {
        return $this->executar(function () use ($svc, $id, $pid) {
            $svc->removerProprietario((int) $id, (int) $pid);
            return ['message' => 'Proprietário removido.'];
        });
    }

    /* ----------------------------------------------------------------- etapas */

    public function avancar(TerrenoService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            $r = $svc->avancar((int) $id);
            return $r + ['message' => 'Oportunidade avançada para ' . config('terreno.etapas')[$r['etapa']] . '.'];
        });
    }

    public function retornar(Request $r, TerrenoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $res = $svc->retornar((int) $id, (string) $r->input('etapa'), (string) $r->input('justificativa'));
            return $res + ['message' => 'Oportunidade retornada para ' . config('terreno.etapas')[$res['etapa']] . '.'];
        });
    }

    public function encerrar(Request $r, TerrenoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->encerrar((int) $id, (string) $r->input('status'), (string) $r->input('justificativa'));
            return ['message' => 'Oportunidade encerrada.'];
        });
    }

    /* ----------------------------------------------------------------- analises e documentos */

    public function analiseNova(Request $r, TerrenoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->adicionarAnalise((int) $id, $r->all());
            return ['message' => 'Item de análise incluído.'];
        });
    }

    public function analiseSalvar(Request $r, TerrenoService $svc, $id, $aid)
    {
        return $this->executar(function () use ($r, $svc, $id, $aid) {
            $svc->salvarAnalise((int) $id, (int) $aid, $r->all());
            return ['message' => 'Análise atualizada.'];
        });
    }

    public function documentoNovo(Request $r, TerrenoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->adicionarDocumento((int) $id, $r->all());
            return ['message' => 'Documento incluído no dossiê.'];
        });
    }

    public function documentoSalvar(Request $r, TerrenoService $svc, $id, $doc)
    {
        return $this->executar(function () use ($r, $svc, $id, $doc) {
            $svc->atualizarDocumento((int) $id, (int) $doc, $r->all());
            return ['message' => 'Documento atualizado.'];
        });
    }

    public function documentoAnexar(Request $r, TerrenoService $svc, $id, $doc)
    {
        return $this->executar(function () use ($r, $svc, $id, $doc) {
            if (!$r->hasFile('arquivo')) {
                throw new TerrenoException('Selecione o arquivo a anexar.');
            }
            $svc->anexarDocumento((int) $id, (int) $doc, $r->file('arquivo'));
            return ['message' => 'Arquivo anexado com sucesso.'];
        });
    }

    public function documentoRemover(TerrenoService $svc, $id, $doc)
    {
        return $this->executar(function () use ($svc, $id, $doc) {
            $svc->removerDocumento((int) $id, (int) $doc);
            return ['message' => 'Documento removido.'];
        });
    }

    /* ----------------------------------------------------------------- viabilidade, pareceres, aprovacao, propostas */

    public function viabilidade(Request $r, TerrenoDecisaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $res = $svc->salvarViabilidade((int) $id, $r->all());
            return $res + ['message' => 'Viabilidade salva. Margem ' . number_format($res['margem'], 2, ',', '.') . '%' . ($res['tir_anual'] !== null ? ' · TIR ' . number_format($res['tir_anual'], 2, ',', '.') . '% a.a.' : '') . '.'];
        });
    }

    public function viabilidadeCongelar(TerrenoDecisaoService $svc, $id, $vid)
    {
        return $this->executar(function () use ($svc, $id, $vid) {
            $svc->congelarViabilidade((int) $id, (int) $vid);
            return ['message' => 'Versão da viabilidade congelada.'];
        });
    }

    public function parecer(Request $r, TerrenoDecisaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->registrarParecer((int) $id, (string) $r->input('area'), (string) $r->input('parecer'), (string) $r->input('texto'));
            return ['message' => 'Parecer registrado.'];
        });
    }

    public function parecerAreaSalvar(Request $r, TerrenoParecerAreaService $svc, $aid = null)
    {
        return $this->executar(function () use ($r, $svc, $aid) {
            $svc->salvar($aid ? (int) $aid : null, $r->all());
            return ['message' => $aid ? 'Área atualizada.' : 'Área criada.'];
        });
    }

    public function parecerItemNovo(Request $r, TerrenoParecerItemService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->adicionar((int) $id, $r->all());
            return ['message' => 'Documento incluído na conferência.'];
        });
    }

    public function parecerItemSalvar(Request $r, TerrenoParecerItemService $svc, $id, $iid)
    {
        return $this->executar(function () use ($r, $svc, $id, $iid) {
            $svc->salvar((int) $id, (int) $iid, $r->all());
            return ['message' => 'Documento atualizado.'];
        });
    }

    public function parecerItemAnexar(Request $r, TerrenoParecerItemService $svc, $id, $iid)
    {
        return $this->executar(function () use ($r, $svc, $id, $iid) {
            if (!$r->hasFile('arquivo')) {
                throw new TerrenoException('Selecione o arquivo a anexar.');
            }
            $svc->anexar((int) $id, (int) $iid, $r->file('arquivo'));
            return ['message' => 'Arquivo anexado com sucesso.'];
        });
    }

    public function parecerItemRemover(TerrenoParecerItemService $svc, $id, $iid)
    {
        return $this->executar(function () use ($svc, $id, $iid) {
            $svc->remover((int) $id, (int) $iid);
            return ['message' => 'Documento removido.'];
        });
    }

    public function parecerItemArquivo(TerrenoParecerItemService $svc, $id, $iid)
    {
        try {
            abort_unless(TerrenoPermissao::empresaValida(), 403);
            $d = $svc->arquivo((int) $id, (int) $iid);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        $mimes = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
        $mime = $mimes[strtolower(pathinfo($d->caminho, PATHINFO_EXTENSION))] ?? null;
        if (!$mime) {
            return Storage::disk('local')->download($d->caminho, $d->nome_arquivo);
        }
        return response()->file(Storage::disk('local')->path($d->caminho), [
            'Content-Type'           => $mime,
            'Content-Disposition'    => 'inline; filename="' . str_replace(['"', "\r", "\n"], '', $d->nome_arquivo) . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function prepararAprovacao(Request $r, TerrenoDecisaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->prepararAprovacao((int) $id, $r->all());
            return ['message' => 'Enviada para aprovação da alçada.'];
        });
    }

    public function decidir(Request $r, TerrenoDecisaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $res = $svc->decidir((int) $id, $r->all());
            return $res + ['message' => ['APROVADA' => 'Aquisição aprovada para negociação.', 'RETORNADA' => 'Aprovação retornada para ajustes.', 'RECUSADA' => 'Oportunidade recusada.'][$r->input('decisao')] ?? 'Decisão registrada.'];
        });
    }

    public function condicao(Request $r, TerrenoDecisaoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            $svc->atenderCondicao((int) $id, (int) $cid, (string) $r->input('evidencia'));
            return ['message' => 'Condição marcada como atendida.'];
        });
    }

    public function proposta(Request $r, TerrenoDecisaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->registrarProposta((int) $id, $r->all());
            return ['message' => 'Rodada registrada.'];
        });
    }

    public function propostaDecidir(Request $r, TerrenoDecisaoService $svc, $id, $pid)
    {
        return $this->executar(function () use ($r, $svc, $id, $pid) {
            $svc->decidirProposta((int) $id, (int) $pid, (string) $r->input('acao'), (string) $r->input('justificativa'));
            return ['message' => $r->input('acao') === 'ACEITAR' ? 'Proposta aceita.' : 'Proposta recusada.'];
        });
    }

    /* ----------------------------------------------------------------- contrato, pagamentos, fechamento */

    public function contrato(Request $r, TerrenoFechamentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->salvarContrato((int) $id, $r->all());
            return ['message' => 'Contrato salvo.'];
        });
    }

    public function contratoEnviar(TerrenoFechamentoService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            $svc->enviarAssinatura((int) $id);
            return ['message' => 'Contrato enviado para assinatura.'];
        });
    }

    public function contratoAssinar(Request $r, TerrenoFechamentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->registrarAssinatura((int) $id, (string) $r->input('data_assinatura'), (bool) $r->input('desfazer'));
            return ['message' => 'Assinatura registrada.'];
        });
    }

    public function pagamento(Request $r, TerrenoFechamentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->salvarPagamento((int) $id, $r->all());
            return ['message' => 'Pagamento salvo.'];
        });
    }

    public function pagamentoRemover(TerrenoFechamentoService $svc, $id, $pid)
    {
        return $this->executar(function () use ($svc, $id, $pid) {
            $svc->removerPagamento((int) $id, (int) $pid);
            return ['message' => 'Pagamento removido.'];
        });
    }

    public function cronograma(Request $r, TerrenoFechamentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->gerarCronograma((int) $id, (string) $r->input('primeiro_vencimento'));
            return ['message' => 'Cronograma gerado a partir do contrato.'];
        });
    }

    public function fechamento(Request $r, TerrenoFechamentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->salvarFechamento((int) $id, $r->all());
            return ['message' => 'Dados do fechamento salvos.'];
        });
    }

    public function concluir(Request $r, TerrenoFechamentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $res = $svc->concluir((int) $id, $r->all());
            return $res + ['message' => 'Aquisição concluída: ativo criado e ' . $res['lancamentos'] . ' lançamento(s) gerado(s) no financeiro.'];
        });
    }

    /* ---- Terreno já adquirido (regularização): só terreno_*; o fluxo é lido, nunca gravado ---- */

    public function regCentros(TerrenoRegularizacaoService $svc)
    {
        return $this->executar(function () use ($svc) {
            return ['itens' => $svc->centros()];
        });
    }

    public function regLegado(TerrenoRegularizacaoService $svc, $ca)
    {
        return $this->executar(function () use ($svc, $ca) {
            return $svc->legado((int) $ca);
        });
    }

    public function regVincular(Request $r, TerrenoRegularizacaoService $svc)
    {
        return $this->executar(function () use ($r, $svc) {
            $res = $svc->vincular($r->all());
            return $res + ['message' => 'Terreno ' . $res['codigo'] . ' vinculado ao centro de custo. Nenhum lançamento foi gerado no financeiro.'];
        });
    }

    public function regSalvar(Request $r, TerrenoRegularizacaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->salvar((int) $id, $r->all());
            return ['message' => 'Dados da regularização salvos.'];
        });
    }

    public function regConcluir(TerrenoRegularizacaoService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            $res = $svc->concluir((int) $id);
            return $res + ['message' => 'Regularização concluída. O terreno já pode ser constituído como empreendimento; nenhum lançamento foi gerado no financeiro.'];
        });
    }
    public function converter(Request $r, TerrenoFechamentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $res = $svc->converter((int) $id, $r->input('nome_empreendimento'));
            return $res + ['message' => 'Empreendimento criado (código ' . $res['ca_cod'] . ') e vinculado ao histórico da aquisição.'];
        });
    }

    /* ----------------------------------------------------------------- permissoes por acao (administracao) */

    public function permissoesDados(Request $r)
    {
        return $this->executar(function () use ($r) {
            abort_unless(TerrenoPermissao::podeAdministrar(), 403);
            $base = (string) session('base');
            $usuarios = DB::connection(config('database.default'))->table('users')
                ->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('bases.base', $base)->orderBy('users.name')->get(['users.id', 'users.name'])->all();
            $uid = (int) $r->query('usuario_id');
            $atuais = $uid ? DB::connection($base)->table('terreno_permissoes')->where('usuario_id', $uid)->get(['acao', 'valor_limite'])->all() : [];
            $resumo = [];
            foreach (DB::connection($base)->table('terreno_permissoes')->selectRaw('usuario_id, COUNT(*) as n, MAX(valor_limite) as lim')->groupBy('usuario_id')->get() as $l) {
                $resumo[$l->usuario_id] = ['n' => (int) $l->n, 'lim' => $l->lim];
            }
            return ['usuarios' => $usuarios, 'acoes' => config('terreno.acoes'), 'atuais' => $atuais, 'resumo' => $resumo];
        });
    }

    public function permissoesSalvar(Request $r)
    {
        return $this->executar(function () use ($r) {
            abort_unless(TerrenoPermissao::podeAdministrar(), 403);
            $base = (string) session('base');
            $uid = (int) $r->input('usuario_id');
            $pertence = DB::connection(config('database.default'))->table('usuario_base')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('bases.base', $base)->where('usuario_base.usuario_id', $uid)->exists();
            if (!$pertence) {
                throw new TerrenoException('O usuário não pertence a esta empresa.');
            }
            $acoes = array_keys(config('terreno.acoes'));
            $marcadas = array_values(array_intersect($acoes, (array) $r->input('acoes', [])));
            $limite = $r->input('valor_limite');
            $limite = ($limite === null || $limite === '') ? null : round((float) str_replace(',', '.', str_replace('.', '', (string) $limite)), 2);
            if ($limite !== null && $limite <= 0) {
                throw new TerrenoException('A alçada deve ser maior que zero (ou deixe em branco para sem limite).');
            }
            $db = DB::connection($base);
            $db->transaction(function () use ($db, $uid, $marcadas, $limite) {
                $antes = $db->table('terreno_permissoes')->where('usuario_id', $uid)->get(['acao', 'valor_limite'])->all();
                $db->table('terreno_permissoes')->where('usuario_id', $uid)->delete();
                foreach ($marcadas as $a) {
                    $db->table('terreno_permissoes')->insert(['usuario_id' => $uid, 'acao' => $a, 'valor_limite' => $a === 'aprovar' ? $limite : null, 'created_at' => now(), 'updated_at' => now()]);
                }
                // auditoria das permissoes: historico com oportunidade_id 0 (nao pertence a uma oportunidade)
                $db->table('terreno_historicos')->insert([
                    'oportunidade_id' => 0, 'acao' => 'PERMISSÕES ALTERADAS', 'dados_anteriores' => json_encode(['usuario_id' => $uid, 'permissoes' => $antes], JSON_UNESCAPED_UNICODE),
                    'dados_novos' => json_encode(['usuario_id' => $uid, 'permissoes' => $marcadas, 'alcada' => $limite], JSON_UNESCAPED_UNICODE),
                    'usuario_id' => auth()->id(), 'usuario' => auth()->user()->usuario ?? auth()->user()->name, 'ip' => request()->ip(),
                ]);
            });
            // libera o menu junto: quem recebe ao menos uma acao precisa abrir a tela
            if ($marcadas) {
                \App\Support\MenuAcesso::liberar($uid, config('terreno.rota_menu')); // libera o item e o grupo (titulo) do menu
            }
            TerrenoPermissao::limpar();
            return ['message' => 'Permissões salvas e menu liberado.'];
        });
    }
}

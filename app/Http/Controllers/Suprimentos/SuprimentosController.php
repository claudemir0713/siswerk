<?php

namespace App\Http\Controllers\Suprimentos;

use App\Http\Controllers\Controller;
use App\Services\Suprimentos\SupAlcadaService;
use App\Services\Suprimentos\SupAuditoriaService;
use App\Services\Suprimentos\SupRelatorioService;
use App\Services\Suprimentos\SupConsultaService;
use App\Services\Suprimentos\SupContratoModelo;
use App\Services\Suprimentos\SupContratoService;
use App\Services\Suprimentos\SupFinanceiroService;
use App\Services\Suprimentos\SupForaDoPlano;
use App\Services\Suprimentos\SupFornecedorService;
use App\Services\Suprimentos\SupCotacaoService;
use App\Services\Suprimentos\SupNotaService;
use App\Services\Suprimentos\SupPedidoService;
use App\Services\Suprimentos\SupRecebimentoService;
use App\Services\Suprimentos\SupPermissao;
use App\Services\Suprimentos\SupPlanoService;
use App\Services\Suprimentos\SupSolicitacaoService;
use App\Services\Terreno\TerrenoException;
use App\Support\BaseEmpresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Suprimentos e Contratos. Toda gravacao e AJAX (JSON); regras em app/Services/Suprimentos.
 * Acesso: item de menu liberado (menu_usuario) + empresa do usuario + permissao por acao (sup_permissoes) + empreendimento (sup_acessos).
 */
class SuprimentosController extends Controller
{
    private function executar(callable $acao)
    {
        try {
            if (!SupPermissao::empresaValida()) {
                throw new TerrenoException('Empresa não autorizada para este usuário.', 403);
            }
            return response()->json(['ok' => true] + (array) $acao());
        } catch (TerrenoException $e) {
            return response()->json(['ok' => false, 'erros' => $e->erros()], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422);
        }
    }

    private function exigirTela(string $rota): void
    {
        abort_unless(BaseEmpresa::valida((string) session('base')) && SupPermissao::empresaValida() && SupPermissao::menuLiberado($rota), 403, 'Você não tem permissão para acessar esta tela nesta empresa.');
    }

    private function tela(bool $permissoes)
    {
        $c = 'suprimentos';
        $svc = app(SupConsultaService::class);
        $lista = (!SupPermissao::pode('visualizar') || $permissoes) ? [] : $svc->painel();
        return view('suprimentos.index', [
            'lista' => $lista, 'ind' => $svc->indicadores($lista),
            'cfg' => ['situacoesPlano' => config($c . '.situacoes_plano'), 'tiposItem' => config($c . '.tipos_item'), 'situacoesSolicitacao' => config($c . '.situacoes_solicitacao'), 'acoes' => config($c . '.acoes'), 'situacoesCotacao' => config($c . '.situacoes_cotacao'), 'situacoesFornecedorCotacao' => config($c . '.situacoes_fornecedor_cotacao'), 'tiposAlcada' => config($c . '.tipos_alcada'), 'minPropostas' => config($c . '.min_propostas'), 'situacoesPedido' => config($c . '.situacoes_pedido'), 'tiposContrato' => config($c . '.tipos_contrato'), 'situacoesContrato' => config($c . '.situacoes_contrato'), 'tiposAditivo' => config($c . '.tipos_aditivo'), 'situacoesAditivo' => config($c . '.situacoes_aditivo'), 'situacoesFornecedor' => config($c . '.situacoes_fornecedor'), 'documentosFornecedor' => config($c . '.documentos_fornecedor'), 'criteriosAvaliacao' => config($c . '.criterios_avaliacao'), 'relatorios' => config($c . '.relatorios')],
            'permissoes' => SupPermissao::todas(), 'admin' => SupPermissao::podeAdministrar(), 'abrirPermissoes' => $permissoes,
        ]);
    }

    public function index()
    {
        $this->exigirTela(config('suprimentos.rota_menu'));
        abort_unless(SupPermissao::pode('visualizar'), 403, 'Você não tem permissão para visualizar suprimentos.');
        return $this->tela(false);
    }

    public function permissoes()
    {
        $this->exigirTela(config('suprimentos.rota_permissoes'));
        return $this->tela(true);
    }

    public function dados(SupConsultaService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            return $svc->detalhe((int) $id);
        });
    }

    public function planoGerar(Request $r, SupPlanoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Plano de compras gerado a partir do orçamento aprovado.', 'id' => $svc->gerar((int) $id, (string) $r->input('motivo', ''))];
        });
    }

    public function planoSemOrcamento(Request $r, SupPlanoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Plano criado sem orçamento. Agora inclua os itens.', 'id' => $svc->gerarSemOrcamento((int) $id, (string) $r->input('motivo', ''))];
        });
    }

    public function planoItemIncluir(Request $r, SupPlanoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Item incluído no plano.', 'id' => $svc->itemIncluir((int) $id, $r->all())];
        });
    }

    public function planoItemExcluir(SupPlanoService $svc, $id, $iid)
    {
        return $this->executar(function () use ($svc, $id, $iid) {
            $svc->itemExcluir((int) $id, (int) $iid);
            return ['message' => 'Item excluído do plano.'];
        });
    }

    public function produtos(Request $r, SupPlanoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc) {
            return ['itens' => $svc->buscarProdutos((string) $r->query('q'))];
        });
    }

    public function solicitacaoCriar(Request $r, SupSolicitacaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Solicitação de compra criada e enviada ao cadastro de compras.', 'id' => $svc->criar((int) $id, $r->all())];
        });
    }

    public function solicitacaoCancelar(Request $r, SupSolicitacaoService $svc, $id, $sid)
    {
        return $this->executar(function () use ($r, $svc, $id, $sid) {
            $svc->cancelar((int) $id, (int) $sid, (string) $r->input('motivo'));
            return ['message' => 'Solicitação cancelada: o saldo voltou ao plano.'];
        });
    }

    /* ----------------------------------------------------------------- cotacoes */

    public function cotacaoCriar(Request $r, SupCotacaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Cotação criada em rascunho.', 'id' => $svc->criar((int) $id, $r->all())];
        });
    }

    public function cotacaoAcao(Request $r, SupCotacaoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            return $svc->acao((int) $id, (int) $cid, (string) $r->input('acao'), $r->all());
        });
    }

    public function cotacaoConvidar(Request $r, SupCotacaoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            $svc->convidar((int) $id, (int) $cid, (int) $r->input('fornecedor_cli'), $r->input('justificativa_irregular'));
            return ['message' => 'Fornecedor convidado.'];
        });
    }

    public function cotacaoRemoverFornecedor(SupCotacaoService $svc, $id, $cid, $fid)
    {
        return $this->executar(function () use ($svc, $id, $cid, $fid) {
            $svc->removerFornecedor((int) $id, (int) $cid, (int) $fid);
            return ['message' => 'Fornecedor removido.'];
        });
    }

    public function cotacaoProposta(Request $r, SupCotacaoService $svc, $id, $cid, $fid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid, $fid) {
            $svc->registrarProposta((int) $id, (int) $cid, (int) $fid, $r->all());
            return ['message' => $r->boolean('declinar') ? 'Declínio registrado.' : 'Proposta registrada.'];
        });
    }

    public function cotacaoDocumento(Request $r, SupCotacaoService $svc, $id, $cid, $fid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid, $fid) {
            if (!$r->hasFile('arquivo')) { return ['message' => 'Nenhum arquivo anexado.']; }   // o documento da proposta é opcional
            $svc->anexarProposta((int) $id, (int) $cid, (int) $fid, $r->file('arquivo'));
            return ['message' => 'Documento anexado.'];
        });
    }

    public function cotacaoArquivo(SupCotacaoService $svc, $id, $did)
    {
        try {
            abort_unless(SupPermissao::empresaValida(), 403);
            $d = $svc->documento((int) $id, (int) $did);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        return \Illuminate\Support\Facades\Storage::disk('local')->download($d->caminho, $d->nome_arquivo);
    }

    public function fornecedores(Request $r, SupCotacaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc) {
            if (!SupPermissao::pode('contratar')) { SupPermissao::exigir('cotar'); }
            return ['itens' => $svc->buscarFornecedores((string) $r->query('q'))];
        });
    }

    /* ----------------------------------------------------------------- alcadas */

    public function alcadaSalvar(Request $r, SupAlcadaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Alçada salva.', 'id' => $svc->salvar((int) $id, $r->all())];
        });
    }

    public function alcadaExcluir(SupAlcadaService $svc, $id, $aid)
    {
        return $this->executar(function () use ($svc, $id, $aid) {
            $svc->excluir((int) $id, (int) $aid);
            return ['message' => 'Alçada excluída.'];
        });
    }

    /* ----------------------------------------------------------------- pedidos */

    public function pedidoGerar(Request $r, SupPedidoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            $x = $svc->gerar((int) $id, (int) $cid, $r->all());
            return ['message' => count($x['ids']) . ' pedido(s) gerado(s)' . ($x['estouro'] ? '; aguardam aprovação de estouro: ' . implode(', ', $x['estouro']) : '') . '.', 'ids' => $x['ids']];
        });
    }

    public function pedidoAcao(Request $r, SupPedidoService $svc, $id, $pid)
    {
        return $this->executar(function () use ($r, $svc, $id, $pid) {
            return $svc->acao((int) $id, (int) $pid, (string) $r->input('acao'), $r->all());
        });
    }

    /* ----------------------------------------------------------------- contratos */

    public function contratoCriar(Request $r, SupContratoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Contrato criado em rascunho.', 'id' => $svc->criar((int) $id, $r->all())];
        });
    }

    public function contratoSalvar(Request $r, SupContratoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            $svc->salvar((int) $id, (int) $cid, $r->all());
            return ['message' => 'Contrato atualizado.'];
        });
    }

    public function contratoAcao(Request $r, SupContratoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            return $svc->acao((int) $id, (int) $cid, (string) $r->input('acao'), $r->all());
        });
    }

    public function modeloContrato(Request $r, SupContratoModelo $svc, $id)
    {
        return $this->executar(function () use ($r, $svc) { return $svc->carregar((string) $r->query('tipo', 'TODOS')); });
    }

    public function modeloContratoSalvar(Request $r, SupContratoModelo $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) { $x = $svc->salvar((int) $id, (string) $r->input('tipo', 'TODOS'), (string) $r->input('conteudo', '')); return $x + ['message' => 'Modelo salvo (versão ' . $x['versao'] . '). Vale para as próximas minutas.']; });
    }

    public function modeloContratoRestaurar(Request $r, SupContratoModelo $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) { $svc->restaurar((int) $id, (string) $r->input('tipo', 'TODOS')); return ['message' => 'Modelo próprio removido: volta a valer o modelo anterior da escolha.']; });
    }

    public function modeloContratoPrevia(Request $r, SupContratoModelo $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) { return $svc->previa((int) $id, (string) $r->input('conteudo', ''), $r->input('contrato_id') ? (int) $r->input('contrato_id') : null, (string) $r->input('tipo', 'TODOS')); });
    }

    /** Nome e documento de quem assina, para as linhas de assinatura do PDF. */
    private function partesContrato(int $id, int $cid): array
    {
        try { return app(SupContratoModelo::class)->partes($id, $cid); } catch (\Throwable $e) { return []; }
    }

    public function contratoPrevia(Request $r, SupContratoService $svc, $id, $cid)
    {
        try {
            abort_unless(SupPermissao::empresaValida(), 403);
            $t = $svc->previa((int) $id, (int) $cid);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        if ($r->query('formato') === 'txt') { return response((string) $t, 200, ['Content-Type' => 'text/plain; charset=UTF-8']); }   // para mostrar na tela
        return \App\Support\PdfSaida::contrato((string) $t, 'Prévia da minuta — contrato ' . (int) $cid, 'previa-contrato-' . (int) $cid . '.pdf', true, $this->partesContrato((int) $id, (int) $cid));
    }

    public function contratoMinuta(Request $r, SupContratoService $svc, $id, $cid, $v)
    {
        try {
            abort_unless(SupPermissao::empresaValida(), 403);
            $t = $svc->minuta((int) $id, (int) $cid, (int) $v, $r->query('tipo') === 'ADITIVO' ? 'ADITIVO' : 'MINUTA');
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        if ($r->query('formato') === 'txt') { return response((string) $t, 200, ['Content-Type' => 'text/plain; charset=UTF-8']); }   // para mostrar na tela
        return \App\Support\PdfSaida::contrato((string) $t, ($r->query('tipo') === 'ADITIVO' ? 'Termo de aditivo' : 'Minuta') . ' V' . (int) $v . ' — contrato ' . (int) $cid, 'minuta-contrato-' . (int) $cid . '-v' . (int) $v . '.pdf', false, $this->partesContrato((int) $id, (int) $cid));
    }

    public function contratoAssinatura(Request $r, SupContratoService $svc, $id, $aid)
    {
        return $this->executar(function () use ($r, $svc, $id, $aid) {
            $svc->registrarAssinatura((int) $id, (int) $aid, $r->file('arquivo'), (string) $r->input('assinado_em'));
            return ['message' => 'Assinatura registrada.'];
        });
    }

    public function contratoArquivo(Request $r, SupContratoService $svc, $id, $aid)
    {
        try {
            abort_unless(SupPermissao::empresaValida(), 403);
            $d = $svc->documento((int) $id, (int) $aid);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        if ($r->query('ver')) { return \Illuminate\Support\Facades\Storage::disk('local')->response($d->caminho, $d->nome_arquivo); }   // ver no navegador (PDF/imagem)
        return \Illuminate\Support\Facades\Storage::disk('local')->download($d->caminho, $d->nome_arquivo);
    }

    public function contratoAnexar(Request $r, SupContratoService $svc, $id, $aid)
    {
        return $this->executar(function () use ($r, $svc, $id, $aid) {
            $svc->anexarDocumentoAssinado((int) $id, (int) $aid, $r->file('arquivo'), (string) $r->input('motivo'));
            return ['message' => $r->filled('motivo') ? 'Documento assinado substituído.' : 'Documento assinado anexado.'];
        });
    }

    public function aditivoCriar(Request $r, SupContratoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            return ['message' => 'Aditivo criado em rascunho.', 'id' => $svc->criarAditivo((int) $id, (int) $cid, $r->all())];
        });
    }

    public function aditivoAcao(Request $r, SupContratoService $svc, $id, $aid)
    {
        return $this->executar(function () use ($r, $svc, $id, $aid) {
            return $svc->acaoAditivo((int) $id, (int) $aid, (string) $r->input('acao'), $r->all());
        });
    }

    /* ----------------------------------------------------------------- financeiro dos contratos */

    public function medicaoEliminar(Request $r, SupFinanceiroService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            return $svc->eliminarMedicao((int) $id, (int) $cid, $r->filled('ordem') ? (int) $r->input('ordem') : null, $r->all());
        });
    }

    public function medicaoRegistrar(Request $r, SupFinanceiroService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            return $svc->registrarMedicao((int) $id, (int) $cid, $r->all());
        });
    }

    public function parcelaLiberar(Request $r, SupFinanceiroService $svc, $id, $cid, $ordem)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid, $ordem) {
            return $svc->liberarParcela((int) $id, (int) $cid, (int) $ordem, $r->all());
        });
    }

    public function retencaoLiberar(Request $r, SupFinanceiroService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            return $svc->liberarRetencao((int) $id, (int) $cid, $r->all());
        });
    }

    public function financeiroSincronizar(SupFinanceiroService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            return $svc->sincronizar((int) $id);
        });
    }

    /* ----------------------------------------------------------------- fornecedores (qualificacao) */

    public function fornSalvar(Request $r, SupFornecedorService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Qualificação do fornecedor salva.', 'id' => $svc->salvar((int) $id, (int) $r->input('fornecedor_cli'), $r->all())];
        });
    }

    public function fornDocumento(Request $r, SupFornecedorService $svc, $id, $cli)
    {
        return $this->executar(function () use ($r, $svc, $id, $cli) {
            $svc->anexarDocumento((int) $id, (int) $cli, (string) $r->input('tipo'), $r->all(), $r->file('arquivo'));
            return ['message' => 'Documento anexado.'];
        });
    }

    public function fornArquivo(SupFornecedorService $svc, $id, $did)
    {
        try {
            abort_unless(SupPermissao::empresaValida(), 403);
            $d = $svc->arquivo((int) $id, (int) $did);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        return \Illuminate\Support\Facades\Storage::disk('local')->download($d->caminho, $d->nome_arquivo);
    }

    public function fornAcao(Request $r, SupFornecedorService $svc, $id, $cli)
    {
        return $this->executar(function () use ($r, $svc, $id, $cli) {
            return $svc->acao((int) $id, (int) $cli, (string) $r->input('acao'), $r->all());
        });
    }

    public function fornAvaliar(Request $r, SupFornecedorService $svc, $id, $cli)
    {
        return $this->executar(function () use ($r, $svc, $id, $cli) {
            return $svc->avaliar((int) $id, (int) $cli, $r->all());
        });
    }

    /* ----------------------------------------------------------------- relatorios e auditoria */

    public function relatorio(Request $r, SupRelatorioService $svc, $id, $tipo)
    {
        return $this->executar(function () use ($r, $svc, $id, $tipo) {
            return ['relatorio' => $svc->gerar((int) $id, (string) $tipo, $r->only(['de', 'ate', 'usuario', 'entidade', 'acao']), 'TELA')];
        });
    }

    public function relatorioCsv(Request $r, SupRelatorioService $svc, $id, $tipo)
    {
        try {
            abort_unless(SupPermissao::empresaValida(), 403);
            $rel = $svc->gerar((int) $id, (string) $tipo, $r->only(['de', 'ate', 'usuario', 'entidade', 'acao']), 'CSV');
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422, $e->getMessage());
        }
        return response($svc->csv($rel), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="suprimentos_' . strtolower((string) $tipo) . '_' . date('Ymd_His') . '.csv"']);
    }

    public function auditoriaConsultar(Request $r, SupAuditoriaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return $svc->consultar((int) $id, $r->only(['de', 'ate', 'usuario', 'entidade', 'acao']));
        });
    }

    public function auditoriaConferir(SupAuditoriaService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            return ['conferencia' => $svc->conferir((int) $id)];
        });
    }

    /* ----------------------------------------------------------------- recebimento e notas fiscais */

    public function recebimentoSalvar(Request $r, SupRecebimentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Recebimento registrado.', 'id' => $svc->receber((int) $id, $r->all())];
        });
    }

    public function recebimentoCancelar(Request $r, SupRecebimentoService $svc, $id, $rid)
    {
        return $this->executar(function () use ($r, $svc, $id, $rid) {
            $svc->cancelar((int) $id, (int) $rid, (string) $r->input('motivo'));
            return ['message' => 'Recebimento cancelado.'];
        });
    }

    public function pedidoEncerrar(Request $r, SupRecebimentoService $svc, $id, $pid)
    {
        return $this->executar(function () use ($r, $svc, $id, $pid) {
            $svc->encerrarPedido((int) $id, (int) $pid, (string) $r->input('motivo'));
            return ['message' => 'Pedido encerrado.'];
        });
    }

    public function recebimentoSincronizar(SupRecebimentoService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            $x = $svc->sincronizarLegado((int) $id);
            return ['message' => $x['pedidos'] ? $x['itens'] . ' item(ns) de ' . $x['pedidos'] . ' pedido(s) adotado(s) do cadastro antigo.' : 'Nada novo no cadastro antigo.'] + $x;
        });
    }

    public function notaXml(Request $r, SupNotaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            if (!$r->hasFile('arquivo')) { throw new TerrenoException('Envie o arquivo XML da NF-e.'); }
            return ['previa' => $svc->prepararXml((int) $id, $r->file('arquivo'))];
        });
    }

    public function notaProdutosSimilares(Request $r, SupNotaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['similares' => $svc->produtosSimilares((int) $id, (array) $r->input('itens', []))];
        });
    }

    public function notaProdutosBuscar(Request $r, SupNotaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['produtos' => $svc->produtosBuscar((int) $id, (string) $r->input('termo'))];
        });
    }

    /** Página de conferência (DANFE simplificado) a partir do XML já lido na prévia. */
    public function notaDanfe(Request $r, SupNotaService $svc, $id, string $token)
    {
        try {
            $x = $svc->danfeXml((int) $id, $token);
        } catch (\Throwable $e) {
            return response('<!DOCTYPE html><meta charset="utf-8"><body style="font-family:Arial;padding:30px"><h3>Não foi possível abrir o DANFE</h3><p>' . e($e->getMessage()) . '</p><p>Feche esta aba e leia o XML novamente.</p></body>', 422);
        }
        return \App\Support\PdfSaida::danfeXml($x);
    }

    private function notaEhManual(int $id, int $nid): bool
    {
        return (bool) app(SupNotaService::class)->ehManual($id, $nid);
    }

    /** Modelo de DANFE (mPDF) para nota lançada manualmente, com a marca de lançamento manual. */
    private function danfeManualPdf(SupNotaService $svc, int $id, int $nid, ?array $d = null)
    {
        $d = $d ?? $svc->danfeManualDados($id, $nid);
        $html = view('suprimentos.danfe_manual', $d)->render();
        $dir = storage_path('app/mpdf'); if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $mpdf = new \Mpdf\Mpdf(['format' => 'A4', 'margin_left' => 8, 'margin_right' => 8, 'margin_top' => 8, 'margin_bottom' => 12, 'tempDir' => $dir]);
        $mpdf->SetTitle('DANFE manual – NF ' . $d['nota']->numero);
        $mpdf->SetWatermarkText(!empty($d['legado']) ? 'CADASTRO ANTIGO' : 'LANÇAMENTO MANUAL', 0.07);
        $mpdf->showWatermarkText = true;
        $mpdf->SetFooter('NF ' . $d['nota']->numero . ' · ' . (!empty($d['legado']) ? 'cadastro antigo' : 'lançamento manual') . '||Página {PAGENO}/{nbpg}');
        $mpdf->WriteHTML($html);
        return response($mpdf->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="danfe-manual-' . preg_replace('/\W+/', '', $d['nota']->numero) . '.pdf"']);
    }

    /** DANFE de conferência de uma nota do cadastro antigo (nfc), montado dos dados gravados. */
    public function notaDanfeLegado(Request $r, SupForaDoPlano $fora, $id, $nfc)
    {
        try {
            $d = $fora->danfeLegadoDados((int) $id, (int) $nfc);
            return $this->danfeManualPdf(app(SupNotaService::class), (int) $id, 0, $d);
        } catch (\Throwable $e) {
            return response('<!DOCTYPE html><meta charset="utf-8"><body style="font-family:Arial;padding:30px"><h3>Não foi possível abrir o DANFE</h3><p>' . e($e->getMessage()) . '</p></body>', 422);
        }
    }

    /** DANFE de conferência de uma nota já lançada, a partir do XML guardado. */
    public function notaDanfeLancada(Request $r, SupNotaService $svc, $id, $nid)
    {
        if (\App\Services\Suprimentos\SupAutorizacao::ehLegado((int) $nid)) {   // nota do cadastro antigo (id sintético da autorização)
            return $this->notaDanfeLegado($r, app(SupForaDoPlano::class), $id, (int) $nid - \App\Services\Suprimentos\SupAutorizacao::LEGADO);
        }
        try {
            $manual = $this->notaEhManual((int) $id, (int) $nid);
            if ($manual) { return $this->danfeManualPdf($svc, (int) $id, (int) $nid); }
            $x = $svc->danfeXmlNota((int) $id, (int) $nid);
        } catch (\Throwable $e) {
            return response('<!DOCTYPE html><meta charset="utf-8"><body style="font-family:Arial;padding:30px"><h3>Não foi possível abrir o DANFE</h3><p>' . e($e->getMessage()) . '</p><p>Não foi possível montar o DANFE desta nota.</p></body>', 422);
        }
        return \App\Support\PdfSaida::danfeXml($x);
    }

    public function notaProdutoSugestao(Request $r, SupNotaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['sugestao' => $svc->produtoSugestao((int) $id, (int) $r->input('prod_id'), (string) $r->input('und_xml'), $r->input('fornecedor_cli') ? (int) $r->input('fornecedor_cli') : null)];
        });
    }

    public function notaProdutosOpcoes(Request $r, SupNotaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return $svc->produtosOpcoes((int) $id);
        });
    }

    public function notaSefaz(Request $r, SupNotaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['previa' => $svc->prepararSefaz((int) $id, (string) $r->input('chave'))];
        });
    }

    public function notaLancar(Request $r, SupNotaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Nota fiscal lançada e títulos gerados no financeiro.', 'id' => $svc->lancar((int) $id, $r->all())];
        });
    }

    public function notaCancelar(Request $r, SupNotaService $svc, $id, $nid)
    {
        return $this->executar(function () use ($r, $svc, $id, $nid) {
            $svc->cancelar((int) $id, (int) $nid, (string) $r->input('motivo'));
            return ['message' => 'Nota fiscal cancelada e títulos excluídos do financeiro.'];
        });
    }

    public function notaSincronizar(SupNotaService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            $x = $svc->sincronizar((int) $id);
            return ['message' => $x['baixados'] ? $x['baixados'] . ' parcela(s) de nota paga(s) conforme o financeiro.' : 'Nenhum pagamento novo de notas no financeiro.'] + $x;
        });
    }

    public function notaXmlArquivo(SupNotaService $svc, $id, $nid)
    {
        try {
            abort_unless(SupPermissao::empresaValida(), 403);
            $d = $svc->xml((int) $id, (int) $nid);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 404, $e->getMessage());
        }
        return response($d['conteudo'], 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="' . $d['nome'] . '"']);
    }

    /* ----------------------------------------------------------------- permissoes */

    public function permissoesDados(Request $r)
    {
        return $this->executar(function () use ($r) {
            abort_unless(SupPermissao::podeAdministrar(), 403);
            $base = (string) session('base');
            $usuarios = DB::connection(config('database.default'))->table('users')
                ->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('bases.base', $base)->orderBy('users.name')->get(['users.id', 'users.name'])->all();
            $uid = (int) $r->query('usuario_id');
            $db = DB::connection($base);
            $atuais = $uid ? $db->table('sup_permissoes')->where('usuario_id', $uid)->get(['acao', 'valor_limite'])->all() : [];
            $resumo = [];
            foreach ($db->table('sup_permissoes')->selectRaw('usuario_id, COUNT(*) as n, MAX(valor_limite) as lim')->groupBy('usuario_id')->get() as $l) {
                $resumo[$l->usuario_id] = ['n' => (int) $l->n, 'lim' => $l->lim];
            }
            return ['usuarios' => $usuarios, 'acoes' => config('suprimentos.acoes'), 'atuais' => $atuais, 'resumo' => $resumo,
                'empreendimentos' => $db->table('emp_empreendimentos')->orderBy('codigo')->get(['id', 'codigo', 'nome'])->all(),
                'acessos' => $uid ? $db->table('sup_acessos')->where('usuario_id', $uid)->pluck('emp_id')->all() : []];
        });
    }

    public function permissoesSalvar(Request $r)
    {
        return $this->executar(function () use ($r) {
            abort_unless(SupPermissao::podeAdministrar(), 403);
            $base = (string) session('base');
            $uid = (int) $r->input('usuario_id');
            $pertence = DB::connection(config('database.default'))->table('usuario_base')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('bases.base', $base)->where('usuario_base.usuario_id', $uid)->exists();
            if (!$pertence) {
                throw new TerrenoException('O usuário não pertence a esta empresa.');
            }
            $marcadas = array_values(array_intersect(array_keys(config('suprimentos.acoes')), (array) $r->input('acoes', [])));
            $limite = $r->input('valor_limite');
            $limite = ($limite === null || $limite === '') ? null : round((float) str_replace(',', '.', str_replace('.', '', (string) $limite)), 2);
            if ($limite !== null && $limite <= 0) {
                throw new TerrenoException('O limite deve ser maior que zero (ou deixe em branco para sem limite).');
            }
            $db = DB::connection($base);
            $emps = array_values(array_intersect($db->table('emp_empreendimentos')->pluck('id')->map(function ($x) { return (int) $x; })->all(), array_map('intval', (array) $r->input('empreendimentos', []))));
            $db->transaction(function () use ($db, $uid, $marcadas, $limite, $emps) {
                $antes = ['permissoes' => $db->table('sup_permissoes')->where('usuario_id', $uid)->get(['acao', 'valor_limite'])->all(), 'empreendimentos' => $db->table('sup_acessos')->where('usuario_id', $uid)->pluck('emp_id')->all()];
                $db->table('sup_permissoes')->where('usuario_id', $uid)->delete();
                foreach ($marcadas as $a) {
                    $db->table('sup_permissoes')->insert(['usuario_id' => $uid, 'acao' => $a, 'valor_limite' => in_array($a, ['autorizar_excedente', 'autorizar_excesso_recebimento'], true) ? $limite : null, 'created_at' => now(), 'updated_at' => now()]);
                }
                $db->table('sup_acessos')->where('usuario_id', $uid)->delete();
                foreach ($emps as $e) {
                    $db->table('sup_acessos')->insert(['usuario_id' => $uid, 'emp_id' => $e, 'created_at' => now(), 'updated_at' => now()]);
                }
                $db->table('sup_historicos')->insert([
                    'emp_id' => 0, 'acao' => 'PERMISSÕES ALTERADAS', 'dados_anteriores' => json_encode(['usuario_id' => $uid] + $antes, JSON_UNESCAPED_UNICODE),
                    'dados_novos' => json_encode(['usuario_id' => $uid, 'permissoes' => $marcadas, 'limite_excedente_pct' => $limite, 'empreendimentos' => $emps], JSON_UNESCAPED_UNICODE),
                    'usuario_id' => auth()->id(), 'usuario' => auth()->user()->usuario ?? auth()->user()->name, 'ip' => request()->ip(),
                ]);
            });
            if ($marcadas) {
                \App\Support\MenuAcesso::liberar($uid, config('suprimentos.rota_menu'));
            }
            SupPermissao::limpar();
            return ['message' => 'Permissões salvas.'];
        });
    }
}

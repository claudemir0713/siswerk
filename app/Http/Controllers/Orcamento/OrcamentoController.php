<?php

namespace App\Http\Controllers\Orcamento;

use App\Http\Controllers\Controller;
use App\Services\Orcamento\OrcBloqueioService;
use App\Services\Orcamento\OrcComposicaoService;
use App\Services\Orcamento\OrcConsultaService;
use App\Services\Orcamento\OrcEapModeloService;
use App\Services\Orcamento\OrcEapService;
use App\Services\Orcamento\OrcExportService;
use App\Services\Orcamento\OrcLocalService;
use App\Services\Orcamento\OrcQuantService;
use App\Services\Orcamento\OrcSinapiMapaService;
use App\Services\Orcamento\OrcPermissao;
use App\Services\Orcamento\OrcPlanoService;
use App\Services\Orcamento\OrcService;
use App\Services\Orcamento\OrcSinapiService;
use App\Services\Terreno\TerrenoException;
use App\Support\BaseEmpresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Orcamento Executivo e Planejamento. Toda gravacao e AJAX (JSON); regras em app/Services/Orcamento.
 * Acesso: item de menu liberado (menu_usuario) + empresa do usuario + permissao por acao (orc_permissoes) + empreendimento (orc_acessos).
 */
class OrcamentoController extends Controller
{
    private function executar(callable $acao)
    {
        try {
            if (!OrcPermissao::empresaValida()) {
                throw new TerrenoException('Empresa não autorizada para este usuário.', 403);
            }
            return response()->json(['ok' => true] + (array) $acao());
        } catch (TerrenoException $e) {
            return response()->json(['ok' => false, 'erros' => $e->erros()], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422);
        }
    }

    private function exigirTela(string $rota): void
    {
        abort_unless(BaseEmpresa::valida((string) session('base')) && OrcPermissao::empresaValida() && OrcPermissao::menuLiberado($rota), 403, 'Você não tem permissão para acessar esta tela nesta empresa.');
    }

    private function tela(bool $permissoes)
    {
        $c = 'orcamento';
        $vazio = !OrcPermissao::pode('visualizar');
        $svc = app(OrcConsultaService::class);
        $lista = $vazio || $permissoes ? [] : $svc->painel();
        return view('orcamento.index', [
            'lista' => $lista, 'ind' => $svc->indicadores($lista),
            'cfg' => [
                'situacoes' => config($c . '.situacoes'), 'eapTipos' => config($c . '.eap_tipos'), 'eapFilhos' => config($c . '.eap_filhos'), 'origens' => config($c . '.origens_quantitativo'), 'categorias' => config($c . '.categorias_insumo'),
                'fontesInsumo' => config($c . '.fontes_preco_insumo'), 'fontesItem' => config($c . '.fontes_preco_item'), 'regimes' => config($c . '.sinapi.regimes'), 'ufs' => config($c . '.sinapi.ufs_aceitas'),
                'tiposArquivo' => config($c . '.sinapi.tipos_arquivo'), 'bloqueadores' => config($c . '.bloqueadores'), 'acoes' => config($c . '.acoes'),
                'naturezas' => config($c . '.naturezas'), 'naturezaTipo' => config($c . '.natureza_tipo'), 'totalizacoes' => config($c . '.totalizacoes'), 'totalizacaoPadrao' => config($c . '.totalizacao_padrao'), 'nivelMax' => config($c . '.eap_nivel_max'),
                'locais' => config($c . '.locais'), 'coberturas' => config($c . '.coberturas'), 'situacoesQuant' => config($c . '.situacoes_quantitativo'), 'regras' => config($c . '.regras_parametricas'), 'regrasUnd' => config($c . '.regras_und'), 'unidadesAlias' => config($c . '.unidades_alias'),'origensArquivo' => config($c . '.origens_arquivo'),
            ],
            'permissoes' => OrcPermissao::todas(), 'admin' => OrcPermissao::podeAdministrar(), 'abrirPermissoes' => $permissoes,
        ]);
    }

    public function index()
    {
        $this->exigirTela(config('orcamento.rota_menu'));
        abort_unless(OrcPermissao::pode('visualizar'), 403, 'Você não tem permissão para visualizar orçamentos.');
        return $this->tela(false);
    }

    public function permissoes()
    {
        $this->exigirTela(config('orcamento.rota_permissoes'));
        return $this->tela(true);
    }

    public function dados(Request $r, OrcConsultaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return $svc->detalhe((int) $id, $r->filled('orc') ? (int) $r->query('orc') : null);
        });
    }

    /* ----------------------------------------------------------------- versoes e parametros */

    public function criar(Request $r, OrcService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Orçamento criado e vinculado ao Pacote Executivo.', 'orc' => $svc->criar((int) $id, $r->all())];
        });
    }

    public function revisar(Request $r, OrcService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            return ['message' => 'Nova revisão criada.', 'orc' => $svc->revisar((int) $id, (int) $oid, $r->all())];
        });
    }

    public function parametros(Request $r, OrcService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            $svc->salvarParametros((int) $id, (int) $oid, $r->all());
            return ['message' => 'Parâmetros salvos e preços recalculados.'];
        });
    }

    public function comparar(Request $r, OrcService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return $svc->comparar((int) $id, (int) $r->query('a'), (int) $r->query('b'));
        });
    }

    public function submeter(OrcBloqueioService $svc, $id, $oid)
    {
        return $this->executar(function () use ($svc, $id, $oid) {
            $svc->submeter((int) $id, (int) $oid);
            return ['message' => 'Orçamento submetido à aprovação. Conteúdo bloqueado para edição.'];
        });
    }

    public function decidir(Request $r, OrcBloqueioService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            $svc->decidir((int) $id, (int) $oid, (string) $r->input('decisao'), $r->input('justificativa'));
            return ['message' => $r->input('decisao') === 'aprovar' ? 'Orçamento aprovado. Linha de base congelada.' : 'Orçamento reprovado.'];
        });
    }

    /* ----------------------------------------------------------------- EAP e quantitativos */

    public function noSalvar(Request $r, OrcEapService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            return ['message' => 'Item da EAP salvo.', 'id' => $svc->salvar((int) $id, (int) $oid, $r->all())];
        });
    }

    public function noExcluir(Request $r, OrcEapService $svc, $id, $oid, $nid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid, $nid) {
            $n = $svc->excluir((int) $id, (int) $oid, (int) $nid, $r->input('justificativa'), $r->boolean('cascata'));
            return ['message' => $n > 1 ? 'Item e ' . ($n - 1) . ' subitem(ns) excluído(s).' : 'Item da EAP excluído.'];
        });
    }

    public function noLimpar(Request $r, OrcEapService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            $n = $svc->limpar((int) $id, (int) $oid, $r->input('justificativa'));
            return ['message' => 'EAP limpa: ' . $n . ' item(ns) excluído(s).'];
        });
    }

    public function noMover(Request $r, OrcEapService $svc, $id, $oid, $nid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid, $nid) {
            return $svc->mover((int) $id, (int) $oid, (int) $nid, (int) $r->input('pai_id'), $r->input('justificativa'));
        });
    }

    public function noOrdenar(Request $r, OrcEapService $svc, $id, $oid, $nid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid, $nid) {
            $svc->ordenar((int) $id, (int) $oid, (int) $nid, $r->input('sentido') === 'up' ? 'up' : 'down');
            return ['message' => 'Ordem atualizada.'];
        });
    }

    public function noInativar(Request $r, OrcEapService $svc, $id, $oid, $nid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid, $nid) {
            $inativar = $r->boolean('inativar', true);
            $n = $svc->inativar((int) $id, (int) $oid, (int) $nid, $inativar, $r->input('justificativa'));
            return ['message' => $n . ' item(ns) ' . ($inativar ? 'inativado(s)' : 'reativado(s)') . '.'];
        });
    }

    public function estruturaGerar(OrcService $svc, $id, $oid)
    {
        return $this->executar(function () use ($svc, $id, $oid) {
            return $svc->gerarEstrutura((int) $id, (int) $oid);
        });
    }

    /* ----------------------------------------------------------------- modelos de EAP */

    public function modeloPrevia(Request $r, OrcEapModeloService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            return $svc->previa((int) $id, (int) $oid, (int) $r->input('modelo_id'), (int) $r->input('pai_id'), (array) $r->input('opcionais', []));
        });
    }

    public function modeloAplicar(Request $r, OrcEapModeloService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            return $svc->aplicar((int) $id, (int) $oid, (int) $r->input('modelo_id'), (int) $r->input('pai_id'), (array) $r->input('opcionais', []));
        });
    }

    public function modeloDesfazer(Request $r, OrcEapModeloService $svc, $id, $oid, $lid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid, $lid) {
            $n = $svc->desfazer((int) $id, (int) $oid, (int) $lid, $r->input('justificativa'));
            return ['message' => 'Aplicação desfeita: ' . $n . ' item(ns) removido(s).'];
        });
    }

    /* ----------------------------------------------------------------- quantitativos */

    public function quantSalvar(Request $r, OrcQuantService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            return ['message' => 'Quantitativo salvo.', 'id' => $svc->salvar((int) $id, (int) $oid, $r->all())];
        });
    }

    public function quantExcluir(OrcQuantService $svc, $id, $oid, $qid)
    {
        return $this->executar(function () use ($svc, $id, $oid, $qid) {
            $svc->excluir((int) $id, (int) $oid, (int) $qid);
            return ['message' => 'Quantitativo excluído.'];
        });
    }

    public function quantLote(Request $r, OrcQuantService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            return $svc->lote((int) $id, (int) $oid, (string) $r->input('acao'), (array) $r->input('ids', []));
        });
    }

    public function regraPrevia(Request $r, OrcQuantService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return $svc->regraPrevia((int) $id, $r->all());
        });
    }

    public function regraAplicar(Request $r, OrcQuantService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            if ($r->input('eap_id') === 'TODOS') {
                $t = $svc->aplicarRegraTodos((int) $id, (int) $oid, $r->all());
                if (!$t['ok']) { throw new \App\Services\Terreno\TerrenoException(['Nenhum serviço da EAP tem unidade compatível com essa regra.'] + $t['falhas']); }
                return ['message' => $t['ok'] . ' quantitativo(s) gerado(s) pela regra (estimado). ' . $t['pulados'] . ' serviço(s) de outra unidade foram ignorados.' . ($t['falhas'] ? ' ' . count($t['falhas']) . ' falha(s): ' . implode(' | ', array_slice($t['falhas'], 0, 3)) : '')];
            }
            return ['message' => 'Quantitativo gerado pela regra (estimado). Valide-o com o projeto.', 'id' => $svc->aplicarRegra((int) $id, (int) $oid, $r->all())];
        });
    }

    public function importarPrevia(Request $r, OrcQuantService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            return $svc->importarPrevia((int) $id, (int) $oid, $r->file('arquivo'), (string) $r->input('origem'), $r->input('revisao'));
        });
    }

    public function importarAplicar(Request $r, OrcQuantService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            return $svc->importarAplicar((int) $id, (int) $oid, (string) $r->input('token'), (array) $r->input('mapa', []));
        });
    }

    /* ----------------------------------------------------------------- matriz EAP x Local e mapa SINAPI */

    public function localSalvar(Request $r, OrcLocalService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            return ['message' => 'Vínculo salvo.', 'id' => $svc->salvar((int) $id, (int) $oid, $r->all())];
        });
    }

    public function localExcluir(OrcLocalService $svc, $id, $oid, $lid)
    {
        return $this->executar(function () use ($svc, $id, $oid, $lid) {
            $svc->excluir((int) $id, (int) $oid, (int) $lid);
            return ['message' => 'Vínculo excluído.'];
        });
    }

    public function sinapiSugerir(Request $r, OrcSinapiMapaService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            return $svc->sugerir((int) $id, (int) $oid, (int) $r->input('eap_id'));
        });
    }

    public function familiaSalvar(Request $r, OrcSinapiMapaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc) {
            return ['message' => 'Família salva.', 'id' => $svc->salvarFamilia($r->all())];
        });
    }

    public function familiaExcluir(OrcSinapiMapaService $svc, $id, $fid)
    {
        return $this->executar(function () use ($svc, $fid) {
            $svc->excluirFamilia((int) $fid);
            return ['message' => 'Família excluída.'];
        });
    }

    /* ----------------------------------------------------------------- exportacoes */

    private function exportar(callable $f)
    {
        try {
            if (!OrcPermissao::empresaValida()) { throw new TerrenoException('Empresa não autorizada para este usuário.', 403); }
            return $f();
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422, implode(' ', $e->erros()));
        }
    }

    public function exportarExcel(OrcExportService $svc, $id, $oid)
    {
        return $this->exportar(function () use ($svc, $id, $oid) {
            $d = $svc->dados((int) $id, (int) $oid);
            $arq = $svc->excel($d);
            return response()->download($arq, 'orcamento-' . $d['e']->codigo . '-V' . $d['o']->versao . '.xlsx')->deleteFileAfterSend(true);
        });
    }

    public function exportarPdf(OrcExportService $svc, $id, $oid)
    {
        return $this->exportar(function () use ($svc, $id, $oid) {
            $d = $svc->dados((int) $id, (int) $oid);
            return response($svc->pdf($d), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="orcamento-' . $d['e']->codigo . '-V' . $d['o']->versao . '.pdf"']);
        });
    }

    /* ----------------------------------------------------------------- precos */

    public function itemSalvar(Request $r, OrcService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            $svc->salvarItem((int) $id, (int) $oid, $r->all());
            return ['message' => 'Preço do serviço definido.'];
        });
    }

    public function recalcular(OrcService $svc, $id, $oid)
    {
        return $this->executar(function () use ($svc, $id, $oid) {
            $svc->recalcular((int) $id, (int) $oid);
            return ['message' => 'Preços recalculados.'];
        });
    }

    public function analitico(OrcService $svc, $id, $oid, $eid)
    {
        return $this->executar(function () use ($svc, $id, $oid, $eid) {
            return $svc->analitico((int) $id, (int) $oid, (int) $eid);
        });
    }

    /* ----------------------------------------------------------------- SINAPI e vinculos */

    public function sinapiImportar(Request $r, OrcSinapiService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            if (!$r->hasFile('arquivo')) {
                throw new TerrenoException('Selecione o arquivo CSV do SINAPI.');
            }
            return $svc->importar((int) $id, $r->all(), $r->file('arquivo'));
        });
    }

    public function sinapiBuscar(Request $r, OrcSinapiService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc) {
            return ['itens' => $svc->buscar((string) $r->query('q'), $r->query('tipo') === 'COMPOSICAO' ? 'COMPOSICAO' : 'INSUMO', $r->query('competencia'), $r->query('uf'), $r->query('regime'), $r->filled('revisao') ? (int) $r->query('revisao') : null)];
        });
    }

    public function produtosBuscar(Request $r, OrcSinapiService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc) {
            return ['itens' => $svc->buscarProdutos((string) $r->query('q'))];
        });
    }

    public function vinculoSalvar(Request $r, OrcSinapiService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Vínculo salvo.', 'id' => $svc->salvarVinculo((int) $id, $r->all())];
        });
    }

    public function vinculoExcluir(OrcSinapiService $svc, $id, $vid)
    {
        return $this->executar(function () use ($svc, $id, $vid) {
            $svc->excluirVinculo((int) $id, (int) $vid);
            return ['message' => 'Vínculo excluído.'];
        });
    }

    /* ----------------------------------------------------------------- composicoes */

    public function compSalvar(Request $r, OrcComposicaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Composição salva.', 'id' => $svc->salvar((int) $id, $r->all())];
        });
    }

    public function compItemSalvar(Request $r, OrcComposicaoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            return ['message' => 'Insumo salvo.', 'id' => $svc->salvarItem((int) $id, (int) $cid, $r->all())];
        });
    }

    public function compItemExcluir(OrcComposicaoService $svc, $id, $cid, $iid)
    {
        return $this->executar(function () use ($svc, $id, $cid, $iid) {
            $svc->excluirItem((int) $id, (int) $cid, (int) $iid);
            return ['message' => 'Insumo excluído.'];
        });
    }

    public function compPublicar(OrcComposicaoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($svc, $id, $cid) {
            $svc->publicar((int) $id, (int) $cid);
            return ['message' => 'Composição publicada (vigente).'];
        });
    }

    public function compVersao(Request $r, OrcComposicaoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            return ['message' => 'Nova versão criada em rascunho.', 'id' => $svc->novaVersao((int) $id, (int) $cid, $r->input('justificativa'))];
        });
    }

    public function compExcluir(OrcComposicaoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($svc, $id, $cid) {
            $svc->excluir((int) $id, (int) $cid);
            return ['message' => 'Composição excluída.'];
        });
    }

    public function compCopiar(Request $r, OrcComposicaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Composição SINAPI copiada como composição própria (rascunho).', 'id' => $svc->copiarSinapi((int) $id, $r->all())];
        });
    }

    /* ----------------------------------------------------------------- cronogramas e compras */

    public function fisicoSalvar(Request $r, OrcPlanoService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            return ['message' => 'Programação salva.', 'id' => $svc->salvarFisico((int) $id, (int) $oid, $r->all())];
        });
    }

    public function fisicoExcluir(OrcPlanoService $svc, $id, $oid, $fid)
    {
        return $this->executar(function () use ($svc, $id, $oid, $fid) {
            $svc->excluirFisico((int) $id, (int) $oid, (int) $fid);
            return ['message' => 'Programação excluída.'];
        });
    }

    public function cronAcao(Request $r, OrcPlanoService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            $acao = (string) $r->input('acao');
            $just = $r->input('justificativa');
            switch ($acao) {
                case 'fechar_fisico': $svc->fecharFisico((int) $id, (int) $oid); return ['message' => 'Cronograma físico fechado.'];
                case 'reabrir_fisico': $svc->reabrirFisico((int) $id, (int) $oid, $just); return ['message' => 'Cronograma físico reaberto.'];
                case 'gerar_financeiro': return $svc->gerarFinanceiro((int) $id, (int) $oid);
                case 'fechar_financeiro': $svc->fecharFinanceiro((int) $id, (int) $oid); return ['message' => 'Cronograma financeiro fechado.'];
                case 'reabrir_financeiro': $svc->reabrirFinanceiro((int) $id, (int) $oid, $just); return ['message' => 'Cronograma financeiro reaberto.'];
                case 'gerar_compras': return $svc->gerarCompras((int) $id, (int) $oid);
            }
            throw new TerrenoException('Ação inválida.');
        });
    }

    public function compraAjustar(Request $r, OrcPlanoService $svc, $id, $oid, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid, $cid) {
            $svc->ajustarCompra((int) $id, (int) $oid, (int) $cid, $r->input('qtd_ajuste'));
            return ['message' => 'Estoque/reserva informado e plano recalculado.'];
        });
    }

    /* ----------------------------------------------------------------- permissoes */

    public function permissoesDados(Request $r)
    {
        return $this->executar(function () use ($r) {
            abort_unless(OrcPermissao::podeAdministrar(), 403);
            $base = (string) session('base');
            $usuarios = DB::connection(config('database.default'))->table('users')
                ->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('bases.base', $base)->orderBy('users.name')->get(['users.id', 'users.name'])->all();
            $uid = (int) $r->query('usuario_id');
            $db = DB::connection($base);
            $atuais = $uid ? $db->table('orc_permissoes')->where('usuario_id', $uid)->get(['acao', 'valor_limite'])->all() : [];
            $resumo = [];
            foreach ($db->table('orc_permissoes')->selectRaw('usuario_id, COUNT(*) as n, MAX(valor_limite) as lim')->groupBy('usuario_id')->get() as $l) {
                $resumo[$l->usuario_id] = ['n' => (int) $l->n, 'lim' => $l->lim];
            }
            return ['usuarios' => $usuarios, 'acoes' => config('orcamento.acoes'), 'atuais' => $atuais, 'resumo' => $resumo,
                'empreendimentos' => $db->table('emp_empreendimentos')->orderBy('codigo')->get(['id', 'codigo', 'nome'])->all(),
                'acessos' => $uid ? $db->table('orc_acessos')->where('usuario_id', $uid)->pluck('emp_id')->all() : []];
        });
    }

    public function permissoesSalvar(Request $r)
    {
        return $this->executar(function () use ($r) {
            abort_unless(OrcPermissao::podeAdministrar(), 403);
            $base = (string) session('base');
            $uid = (int) $r->input('usuario_id');
            $pertence = DB::connection(config('database.default'))->table('usuario_base')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('bases.base', $base)->where('usuario_base.usuario_id', $uid)->exists();
            if (!$pertence) {
                throw new TerrenoException('O usuário não pertence a esta empresa.');
            }
            $marcadas = array_values(array_intersect(array_keys(config('orcamento.acoes')), (array) $r->input('acoes', [])));
            $limite = $r->input('valor_limite');
            $limite = ($limite === null || $limite === '') ? null : round((float) str_replace(',', '.', str_replace('.', '', (string) $limite)), 2);
            if ($limite !== null && $limite <= 0) {
                throw new TerrenoException('A alçada deve ser maior que zero (ou deixe em branco para sem limite).');
            }
            $db = DB::connection($base);
            $emps = array_values(array_intersect($db->table('emp_empreendimentos')->pluck('id')->map(function ($x) { return (int) $x; })->all(), array_map('intval', (array) $r->input('empreendimentos', []))));
            $db->transaction(function () use ($db, $uid, $marcadas, $limite, $emps) {
                $antes = ['permissoes' => $db->table('orc_permissoes')->where('usuario_id', $uid)->get(['acao', 'valor_limite'])->all(), 'empreendimentos' => $db->table('orc_acessos')->where('usuario_id', $uid)->pluck('emp_id')->all()];
                $db->table('orc_permissoes')->where('usuario_id', $uid)->delete();
                foreach ($marcadas as $a) {
                    $db->table('orc_permissoes')->insert(['usuario_id' => $uid, 'acao' => $a, 'valor_limite' => $a === 'aprovar' ? $limite : null, 'created_at' => now(), 'updated_at' => now()]);
                }
                $db->table('orc_acessos')->where('usuario_id', $uid)->delete();
                foreach ($emps as $e) {
                    $db->table('orc_acessos')->insert(['usuario_id' => $uid, 'emp_id' => $e, 'created_at' => now(), 'updated_at' => now()]);
                }
                $db->table('orc_historicos')->insert([
                    'emp_id' => 0, 'acao' => 'PERMISSÕES ALTERADAS', 'dados_anteriores' => json_encode(['usuario_id' => $uid] + $antes, JSON_UNESCAPED_UNICODE),
                    'dados_novos' => json_encode(['usuario_id' => $uid, 'permissoes' => $marcadas, 'alcada' => $limite, 'empreendimentos' => $emps], JSON_UNESCAPED_UNICODE),
                    'usuario_id' => auth()->id(), 'usuario' => auth()->user()->usuario ?? auth()->user()->name, 'ip' => request()->ip(),
                ]);
            });
            if ($marcadas) {
                \App\Support\MenuAcesso::liberar($uid, config('orcamento.rota_menu')); // libera o item e o grupo (titulo) do menu
            }
            OrcPermissao::limpar();
            return ['message' => 'Permissões salvas.'];
        });
    }
}

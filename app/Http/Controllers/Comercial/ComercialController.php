<?php

namespace App\Http\Controllers\Comercial;

use App\Http\Controllers\Controller;
use App\Services\Comercial\ComAlcadaService;
use App\Services\Comercial\ComConsultaService;
use App\Services\Comercial\ComContratoService;
use App\Services\Comercial\ComCrmService;
use App\Services\Comercial\ComPropostaService;
use App\Services\Comercial\ComReservaService;
use App\Services\Comercial\ComIndiceService;
use App\Services\Comercial\ComLegadoContratoService;
use App\Services\Comercial\ComLegadoService;
use App\Services\Comercial\ComPermissao;
use App\Services\Comercial\ComPermutaService;
use App\Services\Comercial\ComReajusteService;
use App\Services\Comercial\ComRenegociacaoService;
use App\Services\Comercial\ComComissaoService;
use App\Services\Comercial\ComCarteiraService;
use App\Services\Comercial\ComRelatorioService;
use App\Services\Comercial\ComAuditoriaService;
use App\Services\Comercial\ComTabelaService;
use App\Services\Comercial\ComUnidadeService;
use App\Services\Terreno\TerrenoException;
use App\Support\BaseEmpresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Comercial e Vendas. Toda gravacao e AJAX (JSON); regras em app/Services/Comercial.
 * Acesso: item de menu liberado (menu_usuario) + empresa do usuario + permissao por acao (com_permissoes) + empreendimento (com_acessos).
 */
class ComercialController extends Controller
{
    private function executar(callable $acao)
    {
        try {
            if (!ComPermissao::empresaValida()) {
                throw new TerrenoException('Empresa não autorizada para este usuário.', 403);
            }
            return response()->json(['ok' => true] + (array) $acao());
        } catch (TerrenoException $e) {
            return response()->json(['ok' => false, 'erros' => $e->erros()], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422);
        }
    }

    private function exigirTela(string $rota): void
    {
        abort_unless(BaseEmpresa::valida((string) session('base')) && ComPermissao::empresaValida() && ComPermissao::menuLiberado($rota), 403, 'Você não tem permissão para acessar esta tela nesta empresa.');
    }

    /** Complemento da mensagem quando a minuta foi atualizada sozinha. */
    private function msgMinuta($svc): string
    {
        $m = $svc->ultimaMinuta ?? ['versao' => null];
        if (empty($m['versao'])) { return ''; }
        return ' Minuta atualizada automaticamente (versão ' . $m['versao'] . ').' . (!empty($m['ajuste_perdido']) ? ' Atenção: a versão anterior tinha ajuste manual no texto; refaça o ajuste se ainda for necessário.' : '');
    }

    /** Contas de saída da permuta (mesma lista da tela financeira da unidade). */
    private function contasSaida(): array
    {
        try { return array_map(function ($x) { return ['id' => (int) $x->Cod, 'nome' => $x->Cod . ' - ' . $x->Conta]; }, \Illuminate\Support\Facades\DB::connection(session('base'))->select("SELECT Cod, UPPER(TRIM(Conta)) Conta FROM conta WHERE Debito = -1 OR Cod = 104 ORDER BY Conta")); }
        catch (\Throwable $e) { return []; }
    }

    private function tela(bool $permissoes)
    {
        $c = 'comercial';
        $svc = app(ComConsultaService::class);
        $lista = (!ComPermissao::pode('visualizar') || $permissoes) ? [] : $svc->painel();
        return view('comercial.index', [
            'lista' => $lista, 'ind' => $svc->indicadores($lista),
            'cfg' => [
                'funil' => config($c . '.funil'), 'temperaturas' => config($c . '.temperaturas'), 'tiposContato' => config($c . '.tipos_contato'), 'motivosPerda' => config($c . '.motivos_perda'), 'origensLead' => config($c . '.origens_lead'), 'canais' => config($c . '.canais'),
                'situacoesProposta' => config($c . '.situacoes_proposta'), 'indices' => config($c . '.indices_aceitos'), 'tiposParcela' => config($c . '.tipos_parcela'), 'papeis' => config($c . '.papeis_participante'), 'tiposAlcada' => config($c . '.tipos_alcada'), 'situacoesComissao' => config($c . '.situacoes_comissao'), 'tiposBeneficiario' => config($c . '.tipos_beneficiario'), 'situacoesPagamentoComissao' => config($c . '.situacoes_pagamento_comissao'), 'formasPagamentoComissao' => config($c . '.formas_pagamento_comissao'), 'agingFaixas' => config($c . '.aging_faixas'), 'relatorios' => config($c . '.relatorios'), 'tiposAlcadaE2' => config($c . '.tipos_alcada_etapa2'),
                'situacoesReserva' => config($c . '.situacoes_reserva'), 'docsReserva' => config($c . '.documentos_reserva'), 'destinosSinal' => config($c . '.destinos_sinal'), 'formasSinal' => config($c . '.formas_sinal'),
                'situacoesContrato' => config($c . '.situacoes_contrato'), 'eventosTransicao' => config($c . '.eventos_transicao'), 'situacoesRecebivel' => config($c . '.situacoes_recebivel'),
                'formatosIndice' => config($c . '.formatos_indice'), 'periodicidadesReajuste' => config($c . '.periodicidades_reajuste'), 'proporcionalidades' => config($c . '.proporcionalidades'), 'arredondamentos' => config($c . '.arredondamentos'), 'tratamentosPendente' => config($c . '.tratamentos_pendente'),
                'modalidadesJuros' => config($c . '.modalidades_juros'), 'basesJuros' => config($c . '.bases_juros'), 'saldosSujeitos' => config($c . '.saldos_sujeitos'),
                'tiposRenegociacao' => config($c . '.tipos_renegociacao'), 'situacoesRenegociacao' => config($c . '.situacoes_renegociacao'), 'tiposParcelaReneg' => config($c . '.tipos_parcela_reneg'), 'tiposDocReneg' => config($c . '.tipos_doc_reneg'),
                'tiposBemPermuta' => config($c . '.tipos_bem_permuta'), 'situacoesPermuta' => config($c . '.situacoes_permuta'), 'tiposDocPermuta' => config($c . '.tipos_doc_permuta'), 'docsObrigatoriosPermuta' => config($c . '.docs_obrigatorios_permuta'), 'condicoesTransferencia' => config($c . '.condicoes_transferencia'),
                'situacoesUnidade' => config($c . '.situacoes_unidade'), 'situacoesTabela' => config($c . '.situacoes_tabela'), 'finalidades' => config($c . '.finalidades'), 'tiposRegra' => config($c . '.tipos_regra'),
                'modosRegra' => config($c . '.modos_regra'), 'tiposComplemento' => config($c . '.tipos_complemento'), 'situacoesComplemento' => config($c . '.situacoes_complemento'),
                'contasSaida' => $this->contasSaida(),
                'transicoes' => config($c . '.transicoes_manuais'), 'bloqueadores' => config($c . '.bloqueadores_tabela'), 'acoes' => config($c . '.acoes'),
            ],
            'permissoes' => ComPermissao::todas(), 'admin' => ComPermissao::podeAdministrar(), 'abrirPermissoes' => $permissoes, 'podeLegado' => ComPermissao::pode('consultar_legado'),
            // emissão da NF-e ABI direto do contrato (quem tem a tela de NF-e ABI liberada no menu)
            'nfeabi' => \App\Services\Financeiro\FinanceiroEscopo::pode('nfeabi.index') ? url('nfeabi/contrato') : null,
        ]);
    }

    public function index()
    {
        $this->exigirTela(config('comercial.rota_menu'));
        abort_unless(ComPermissao::pode('visualizar'), 403, 'Você não tem permissão para visualizar o comercial.');
        return $this->tela(false);
    }

    public function permissoes()
    {
        $this->exigirTela(config('comercial.rota_permissoes'));
        return $this->tela(true);
    }

    public function dados(Request $r, ComConsultaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return $svc->detalhe((int) $id, $r->filled('tabela') ? (int) $r->query('tabela') : null);
        });
    }

    public function unidade(ComConsultaService $svc, $id, $uid)
    {
        return $this->executar(function () use ($svc, $id, $uid) {
            return $svc->unidade((int) $id, (int) $uid);
        });
    }

    /* ----------------------------------------------------------------- unidades e complementos */

    public function unidadeSituacao(Request $r, ComUnidadeService $svc, $id, $uid)
    {
        return $this->executar(function () use ($r, $svc, $id, $uid) {
            $svc->transicao((int) $id, (int) $uid, (string) $r->input('situacao'), $r->input('motivo'), 'MANUAL', null, $r->filled('versao') ? (int) $r->input('versao') : null);
            return ['message' => 'Situação da unidade atualizada.'];
        });
    }

    public function unidadeDados(Request $r, ComUnidadeService $svc, $id, $uid)
    {
        return $this->executar(function () use ($r, $svc, $id, $uid) {
            $svc->salvarDados((int) $id, (int) $uid, $r->all());
            return ['message' => 'Dados comerciais da unidade salvos.'];
        });
    }

    public function complementoSalvar(Request $r, ComUnidadeService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Registro salvo.', 'id' => $svc->salvarComplemento((int) $id, $r->all())];
        });
    }

    public function complementoExcluir(ComUnidadeService $svc, $id, $cid)
    {
        return $this->executar(function () use ($svc, $id, $cid) {
            $svc->excluirComplemento((int) $id, (int) $cid);
            return ['message' => 'Registro excluído.'];
        });
    }

    /* ----------------------------------------------------------------- tabelas de venda */

    public function tabelaCriar(Request $r, ComTabelaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Tabela de vendas criada em rascunho.', 'tabela' => $svc->criar((int) $id, $r->all())];
        });
    }

    public function tabelaVersao(Request $r, ComTabelaService $svc, $id, $tid)
    {
        return $this->executar(function () use ($r, $svc, $id, $tid) {
            return ['message' => 'Nova versão criada em rascunho.', 'tabela' => $svc->novaVersao((int) $id, (int) $tid, $r->all())];
        });
    }

    public function tabelaParametros(Request $r, ComTabelaService $svc, $id, $tid)
    {
        return $this->executar(function () use ($r, $svc, $id, $tid) {
            $svc->salvarParametros((int) $id, (int) $tid, $r->all());
            return ['message' => 'Parâmetros salvos e preços recalculados.'];
        });
    }

    public function tabelaRecalcular(ComTabelaService $svc, $id, $tid)
    {
        return $this->executar(function () use ($svc, $id, $tid) {
            $svc->recalcular((int) $id, (int) $tid);
            return ['message' => 'Preços recalculados.'];
        });
    }

    public function regraSalvar(Request $r, ComTabelaService $svc, $id, $tid)
    {
        return $this->executar(function () use ($r, $svc, $id, $tid) {
            return ['message' => 'Regra salva e preços recalculados.', 'id' => $svc->salvarRegra((int) $id, (int) $tid, $r->all())];
        });
    }

    public function regraExcluir(ComTabelaService $svc, $id, $tid, $rid)
    {
        return $this->executar(function () use ($svc, $id, $tid, $rid) {
            $svc->excluirRegra((int) $id, (int) $tid, (int) $rid);
            return ['message' => 'Regra excluída e preços recalculados.'];
        });
    }

    public function precoManual(Request $r, ComTabelaService $svc, $id, $tid, $uid)
    {
        return $this->executar(function () use ($r, $svc, $id, $tid, $uid) {
            $svc->definirPrecoManual((int) $id, (int) $tid, (int) $uid, $r->all());
            return ['message' => 'Preço da unidade atualizado.'];
        });
    }

    public function tabelaAcao(Request $r, ComTabelaService $svc, $id, $tid)
    {
        return $this->executar(function () use ($r, $svc, $id, $tid) {
            $id = (int) $id; $tid = (int) $tid;
            switch ((string) $r->input('acao')) {
                case 'submeter': $svc->submeter($id, $tid); return ['message' => 'Tabela enviada à análise. Conteúdo bloqueado para edição.'];
                case 'aprovar': $svc->decidir($id, $tid, 'aprovar', $r->input('justificativa')); return ['message' => 'Tabela aprovada.'];
                case 'recusar': $svc->decidir($id, $tid, 'recusar', $r->input('justificativa')); return ['message' => 'Tabela devolvida ao rascunho.'];
                case 'publicar': $svc->publicar($id, $tid); return ['message' => 'Tabela publicada. A versão anterior foi substituída.'];
                case 'encerrar': $svc->encerrar($id, $tid, $r->input('justificativa')); return ['message' => 'Tabela encerrada.'];
                case 'excluir': $svc->excluir($id, $tid); return ['message' => 'Tabela excluída.'];
            }
            throw new TerrenoException('Ação inválida.');
        });
    }

    /* ----------------------------------------------------------------- CRM */

    public function leadDuplicidade(Request $r, ComCrmService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc) {
            abort_unless(ComPermissao::pode('crm') || ComPermissao::pode('propor'), 403);
            return ['itens' => $svc->duplicidade($r->query(), $r->filled('ignorar') ? (int) $r->query('ignorar') : null)];
        });
    }

    public function leadSalvar(Request $r, ComCrmService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $x = $svc->salvarLead((int) $id, $r->all());
            return ['message' => 'Lead salvo.'] + $x;
        });
    }

    public function oportunidadeCriar(Request $r, ComCrmService $svc, $id, $lid)
    {
        return $this->executar(function () use ($r, $svc, $id, $lid) {
            return ['message' => 'Oportunidade criada.', 'oportunidade' => $svc->criarOportunidade((int) $id, (int) $lid, $r->all())];
        });
    }

    public function oportunidadeSalvar(Request $r, ComCrmService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            $svc->salvarOportunidade((int) $id, (int) $oid, $r->all());
            return ['message' => 'Oportunidade atualizada.'];
        });
    }

    public function oportunidadeEtapa(Request $r, ComCrmService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            $svc->moverEtapa((int) $id, (int) $oid, (string) $r->input('etapa'), $r->all());
            return ['message' => 'Etapa atualizada.'];
        });
    }

    public function contatoSalvar(Request $r, ComCrmService $svc, $id, $oid)
    {
        return $this->executar(function () use ($r, $svc, $id, $oid) {
            return ['message' => 'Registro salvo.', 'id' => $svc->registrarContato((int) $id, (int) $oid, $r->all())];
        });
    }

    public function tarefaConcluir(ComCrmService $svc, $id, $cid)
    {
        return $this->executar(function () use ($svc, $id, $cid) {
            $svc->concluirTarefa((int) $id, (int) $cid);
            return ['message' => 'Tarefa concluída.'];
        });
    }

    /* ----------------------------------------------------------------- simulacao, propostas e alcadas */

    public function simular(Request $r, ComPropostaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['simulacao' => $svc->simular((int) $id, $r->all())];
        });
    }

    public function propostaSalvar(Request $r, ComPropostaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Proposta calculada e salva.', 'id' => $svc->salvar((int) $id, $r->all())];
        });
    }

    /** Documento da proposta em PDF (papel timbrado), a partir do modelo vigente. */
    public function propostaDocumento(\App\Services\Comercial\ComPropostaDocumento $svc, $id, $pid)
    {
        try {
            abort_unless(ComPermissao::empresaValida(), 403);
            return $svc->pdf((int) $id, (int) $pid);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
    }

    public function propostaModelo(\App\Services\Comercial\ComPropostaDocumento $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) { return ['modelo' => $svc->carregar((int) $id)]; });
    }

    public function propostaModeloSalvar(Request $r, \App\Services\Comercial\ComPropostaDocumento $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) { return ['message' => 'Modelo salvo.'] + $svc->salvar((int) $id, (string) $r->input('conteudo')); });
    }

    public function propostaModeloRestaurar(\App\Services\Comercial\ComPropostaDocumento $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) { $svc->restaurar((int) $id); return ['message' => 'Modelo padrão restaurado.']; });
    }

    public function propostaModeloPrevia(Request $r, \App\Services\Comercial\ComPropostaDocumento $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) { return $svc->previa((int) $id, (int) $r->input('proposta'), (string) $r->input('conteudo')); });
    }

    public function propostaAcao(Request $r, ComPropostaService $svc, $id, $pid)
    {
        return $this->executar(function () use ($r, $svc, $id, $pid) {
            $id = (int) $id; $pid = (int) $pid;
            switch ((string) $r->input('acao')) {
                case 'enviar': $avisos = $svc->enviar($id, $pid); return ['message' => 'Proposta enviada. Agora ela aguarda a aprovação.', 'avisos' => $avisos];
                case 'aprovar': $svc->decidirFinal($id, $pid, 'aprovar', $r->input('justificativa')); return $this->msgAprovada($svc->reservarAposAprovacao($id, $pid));
                case 'recusar': $svc->decidirFinal($id, $pid, 'recusar', $r->input('motivo')); return ['message' => 'Proposta recusada; a unidade foi liberada.'];
                case 'excluir': $svc->excluir($id, $pid); return ['message' => 'Proposta excluída.'];
                case 'cancelar': $svc->cancelar($id, $pid, $r->input('motivo')); return ['message' => 'Proposta cancelada.'];
                case 'duplicar': return ['message' => 'Nova proposta criada em rascunho.', 'id' => $svc->duplicar($id, $pid)];
            }
            throw new TerrenoException('Ação inválida.');
        });
    }

    /** Mensagem da aprovação da proposta (com a reserva automática, quando feita). */
    private function msgAprovada(array $res): array
    {
        if ($res['reserva'] !== null) { return ['message' => 'Proposta aprovada e unidade reservada (' . $res['reserva'] . '). Falta registrar o sinal e os documentos para a análise cadastral e o contrato.', 'reserva_id' => $res['reserva_id']]; }
        return ['message' => 'Proposta aprovada.', 'avisos' => $res['avisos']];
    }

    public function propostaDecidir(Request $r, ComPropostaService $svc, $id, $aid)
    {
        return $this->executar(function () use ($r, $svc, $id, $aid) {
            $svc->decidir((int) $id, (int) $aid, (string) $r->input('decisao'), $r->input('justificativa'));
            if ($r->input('decisao') !== 'aprovar') { return ['message' => 'Alçada recusada; proposta devolvida.']; }
            $res = $svc->reservarAposAprovacao((int) $id, $svc->propostaDaAprovacao((int) $id, (int) $aid));
            return $res['reserva'] !== null || $res['avisos'] ? $this->msgAprovada($res) : ['message' => 'Alçada aprovada.'];
        });
    }

    public function alcadaSalvar(Request $r, ComAlcadaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Alçada salva.', 'id' => $svc->salvar((int) $id, $r->all())];
        });
    }

    public function alcadaExcluir(ComAlcadaService $svc, $id, $aid)
    {
        return $this->executar(function () use ($svc, $id, $aid) {
            $svc->excluir((int) $id, (int) $aid);
            return ['message' => 'Alçada excluída.'];
        });
    }
    /* ----------------------------------------------------------------- reservas */

    public function reservaCriar(Request $r, ComReservaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Reserva criada e unidade bloqueada.', 'id' => $svc->criar((int) $id, $r->all())];
        });
    }

    public function reservaAcao(Request $r, ComReservaService $svc, ComContratoService $contratos, $id, $rid)
    {
        return $this->executar(function () use ($r, $svc, $contratos, $id, $rid) {
            $id = (int) $id; $rid = (int) $rid;
            switch ((string) $r->input('acao')) {
                case 'sinal': $svc->registrarSinal($id, $rid, $r->all()); return ['message' => 'Sinal registrado e vinculado à reserva.'];
                case 'prorrogar': $svc->prorrogar($id, $rid, $r->input('vencimento'), $r->input('justificativa')); return ['message' => 'Reserva prorrogada.'];
                case 'iniciar_analise': $svc->iniciarAnalise($id, $rid); return ['message' => 'Reserva enviada à análise cadastral.'];
                case 'aprovar_analise':
                    $svc->decidirAnalise($id, $rid, 'aprovar', $r->input('observacao'));
                    $c = $contratos->criarAposAnalise($id, $rid);
                    if ($c['contrato'] !== null) { return ['message' => 'Análise cadastral aprovada e contrato criado (' . $c['contrato'] . ').', 'contrato_id' => $c['contrato_id']]; }
                    return ['message' => 'Análise cadastral aprovada.', 'avisos' => $c['avisos']];
                case 'reprovar_analise': $svc->decidirAnalise($id, $rid, 'reprovar', $r->input('observacao')); return ['message' => 'Análise reprovada; a reserva voltou a ativa.'];
                case 'bloquear_liberacao': $svc->bloquearLiberacao($id, $rid, true, $r->input('motivo')); return ['message' => 'Liberação automática bloqueada para esta reserva.'];
                case 'liberar_liberacao': $svc->bloquearLiberacao($id, $rid, false, null); return ['message' => 'Liberação automática restabelecida.'];
                case 'cancelar': $svc->cancelar($id, $rid, $r->input('motivo'), $r->input('sinal_destino')); return ['message' => 'Reserva cancelada e unidade liberada.'];
            }
            throw new TerrenoException('Ação inválida.');
        });
    }

    public function reservaDocumento(Request $r, ComReservaService $svc, $id, $rid)
    {
        return $this->executar(function () use ($r, $svc, $id, $rid) {
            if (!$r->hasFile('arquivo')) { throw new TerrenoException('Selecione o arquivo.'); }
            $svc->anexarDocumento((int) $id, (int) $rid, (string) $r->input('tipo'), $r->file('arquivo'));
            return ['message' => 'Documento anexado.'];
        });
    }

    public function reservaArquivo(ComReservaService $svc, $id, $did)
    {
        try {
            abort_unless(ComPermissao::empresaValida(), 403);
            $d = $svc->documento((int) $id, (int) $did);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        return \Illuminate\Support\Facades\Storage::disk('local')->download($d->caminho, $d->nome_arquivo);
    }
    /* ----------------------------------------------------------------- contratos e recebiveis */

    public function contratoCriar(Request $r, ComContratoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Contrato criado em rascunho.', 'id' => $svc->criar((int) $id, (int) $r->input('reserva_id'), $r->all())];
        });
    }

    public function contratoAcao(Request $r, ComContratoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            $id = (int) $id; $cid = (int) $cid;
            switch ((string) $r->input('acao')) {
                case 'atualizar': $in = $r->all(); if ($r->boolean('partes_alterar')) { $in['partes'] = (array) $r->input('partes', []); } $svc->atualizar($id, $cid, $in); return ['message' => 'Contrato atualizado.' . $this->msgMinuta($svc), 'minuta_versao' => $svc->ultimaMinuta['versao']];
                case 'minuta': $ver = $svc->gerarMinuta($id, $cid); return ['message' => 'Minuta gerada (versão ' . $ver . ').', 'versao' => $ver];
                case 'minuta_salvar': $ver = $svc->salvarMinuta($id, $cid, (string) $r->input('texto'), $r->input('motivo')); return ['message' => 'Minuta ajustada (versão ' . $ver . ').', 'versao' => $ver];
                case 'parcelas_editar': $n = $svc->editarParcelas($id, $cid, (array) $r->input('parcelas', []), $r->input('motivo'), $r->only(['competencia_base', 'indice_ate', 'indice_apos', 'data_chaves_prevista']) + ($r->has('permutas_enviadas') ? ['permutas' => (array) $r->input('permutas', [])] : [])); return ['message' => 'Formas de pagamento atualizadas (' . $n . ' parcelas).' . $this->msgMinuta($svc), 'minuta_versao' => $svc->ultimaMinuta['versao']];
                case 'enviar': $svc->enviarAssinatura($id, $cid); return ['message' => 'Contrato enviado para assinatura. O conteúdo foi congelado.'];
                case 'ativar': $x = $svc->ativar($id, $cid); $pf = $x['permuta_fluxo'] ?? []; return ['message' => 'Contrato ativado: unidade vendida, ' . $x['recebiveis']['criados'] . ' recebível(is) gerado(s) e comissão prevista.' . ($pf ? ' Permuta lançada no fluxo: ' . implode('; ', array_map(function ($q) { return $q['permuta'] . ' entrada #' . $q['entrada'] . ' e saída #' . $q['saida'] . ' (R$ ' . number_format($q['valor'], 2, ',', '.') . ')'; }, $pf)) . '.' : '')];
                case 'cancelar': $svc->cancelar($id, $cid, $r->input('motivo')); return ['message' => 'Contrato cancelado.'];
                case 'reabrir': $svc->reabrir($id, $cid, $r->input('motivo')); return ['message' => 'Contrato reaberto para alteração. A minuta enviada foi preservada; as mudanças vão gerar a versão nova.'];
            }
            throw new TerrenoException('Ação inválida.');
        });
    }

    public function assinaturaTodas(Request $r, ComContratoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            if (!$r->hasFile('arquivo')) { throw new TerrenoException('Anexe o contrato assinado em PDF.'); }
            $n = $svc->registrarTodas((int) $id, (int) $cid, $r->input('data'), $r->file('arquivo'));
            return ['message' => 'Contrato assinado importado: ' . $n . ' assinatura(s) registrada(s). Agora o contrato pode ser ativado.'];
        });
    }

    public function assinaturaRegistrar(Request $r, ComContratoService $svc, $id, $aid)
    {
        return $this->executar(function () use ($r, $svc, $id, $aid) {
            if (!$r->hasFile('arquivo')) { throw new TerrenoException('Anexe o documento assinado em PDF.'); }
            $svc->registrarAssinatura((int) $id, (int) $aid, $r->input('data'), $r->file('arquivo'));
            return ['message' => 'Assinatura registrada.'];
        });
    }

    public function assinaturaArquivo(ComContratoService $svc, $id, $aid)
    {
        try {
            abort_unless(ComPermissao::empresaValida(), 403);
            $a = $svc->documento((int) $id, (int) $aid);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        return \Illuminate\Support\Facades\Storage::disk('local')->download($a->caminho, $a->nome_arquivo);
    }

    /* ----------------------------------------------------------------- modelo da minuta do contrato */

    public function contratoModelo(\App\Services\Comercial\ComContratoModelo $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) { return ['modelo' => $svc->carregar((int) $id)]; });
    }

    public function contratoModeloSalvar(Request $r, \App\Services\Comercial\ComContratoModelo $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) { return ['message' => 'Modelo da minuta salvo.'] + $svc->salvar((int) $id, (string) $r->input('conteudo')); });
    }

    public function contratoModeloRestaurar(\App\Services\Comercial\ComContratoModelo $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) { $svc->restaurar((int) $id); return ['message' => 'Modelo padrão da minuta restaurado.']; });
    }

    public function contratoModeloPrevia(Request $r, \App\Services\Comercial\ComContratoModelo $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) { return $svc->previa((int) $id, (int) $r->input('contrato'), (string) $r->input('conteudo')); });
    }

    /** Prévias em PDF (abertas numa nova aba por formulário POST): modelo com os dados de um contrato, ou a minuta ajustada antes de salvar. */
    public function contratoModeloPreviaPdf(Request $r, \App\Services\Comercial\ComContratoModelo $svc, $id)
    {
        return $this->pdfOuErro(function () use ($r, $svc, $id) { return $svc->previaPdf((int) $id, (int) $r->input('contrato'), (string) $r->input('conteudo')); });
    }

    public function contratoMinutaPreviaPdf(Request $r, ComContratoService $svc, $id, $cid)
    {
        return $this->pdfOuErro(function () use ($r, $svc, $id, $cid) { return $svc->minutaPreviaPdf((int) $id, (int) $cid, (string) $r->input('texto')); });
    }

    private function pdfOuErro(callable $f)
    {
        try {
            abort_unless(ComPermissao::empresaValida(), 403);
            return $f();
        } catch (TerrenoException $e) {
            $msg = method_exists($e, 'erros') ? implode(' ', (array) $e->erros()) : $e->getMessage();
            return response('<!DOCTYPE html><meta charset="utf-8"><title>Prévia</title><p style="font-family:sans-serif;padding:24px">' . e($msg ?: 'Não foi possível gerar a prévia.') . '</p>', $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422);
        }
    }

    public function contratoModeloImportar(Request $r, \App\Services\Comercial\ComContratoModelo $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) { return ['message' => 'Contrato lido. Revise o modelo antes de salvar.'] + $svc->importarPdf((int) $id, $r->file('arquivo')); });
    }

    public function contratoMinutaTexto(ComContratoService $svc, Request $r, $id, $cid)
    {
        return $this->executar(function () use ($svc, $r, $id, $cid) { return $svc->minutaTexto((int) $id, (int) $cid, (int) $r->query('v', 0)); });
    }

    /** Valor publicado de um índice numa competência (ex.: CUB-SC em 2026-12), para conferência na tela. */
    public function indiceConsulta(Request $r, \App\Services\Comercial\ComIndiceService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            abort_unless(ComPermissao::empresaValida(), 403);
            $cod = (string) $r->query('codigo'); $comp = (string) $r->query('comp');
            if ($cod === '' || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $comp)) { return ['valor' => null, 'origem' => 'informe o índice e o mês']; }
            [$v, $pct, $origem] = $svc->valor($cod, $comp);
            return ['valor' => $v, 'percentual' => $pct, 'origem' => $origem];
        });
    }

    public function contratoMinuta(ComContratoService $svc, $id, $cid, $v)
    {
        try {
            abort_unless(ComPermissao::empresaValida(), 403);
            $t = $svc->minuta((int) $id, (int) $cid, (int) $v);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        return \App\Support\PdfSaida::contrato((string) $t, 'Minuta V' . (int) $v . ' — contrato ' . (int) $cid, 'minuta-contrato-' . (int) $cid . '-v' . (int) $v . '.pdf', false, []);
    }
    /* ----------------------------------------------------------------- indices e reajustes */

    public function indiceSalvar(Request $r, ComIndiceService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Índice salvo.', 'id' => $svc->salvar((int) $id, $r->all())];
        });
    }

    public function indiceValor(Request $r, ComIndiceService $svc, $id, $iid)
    {
        return $this->executar(function () use ($r, $svc, $id, $iid) {
            return ['message' => 'Valor do índice lançado.', 'id' => $svc->lancar((int) $id, (int) $iid, $r->all())];
        });
    }

    public function indiceImportar(Request $r, ComIndiceService $svc, $id, $iid)
    {
        return $this->executar(function () use ($r, $svc, $id, $iid) {
            if (!$r->hasFile('arquivo')) { throw new TerrenoException('Selecione o arquivo CSV.'); }
            return $svc->importar((int) $id, (int) $iid, $r->file('arquivo'));
        });
    }

    public function reajusteRegra(Request $r, ComReajusteService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            return ['message' => 'Regra de reajuste salva.', 'id' => $svc->salvarRegra((int) $id, (int) $cid, $r->all())];
        });
    }

    public function reajusteValidar(ComReajusteService $svc, $id, $cid)
    {
        return $this->executar(function () use ($svc, $id, $cid) {
            $svc->validarJuridico((int) $id, (int) $cid);
            return ['message' => 'Regra validada pelo Jurídico.'];
        });
    }

    public function reajusteEvento(Request $r, ComReajusteService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            $svc->registrarEvento((int) $id, (int) $cid, $r->all());
            return ['message' => 'Evento de transição registrado.'];
        });
    }

    /** Entrega das chaves: simula (acao=simular) ou aplica a conversão das parcelas abertas para o índice após as chaves. */
    public function entregaChaves(Request $r, $id, $cid)
    {
        return $this->executar(function () use ($r, $id, $cid) {
            $svc = app(\App\Services\Comercial\ComChavesService::class);
            $data = (string) $r->input('data', '');
            return $r->input('acao') === 'aplicar' ? $svc->aplicar((int) $id, (int) $cid, $data, $r->input('observacao')) : $svc->simular((int) $id, (int) $cid, $data);
        });
    }

    public function reajusteCalcular(Request $r, ComReajusteService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            $def = (string) $r->input('modo') === 'definitivo';
            $x = $svc->calcular((int) $id, (int) $cid, $r->input('data_referencia'), $def, (bool) $r->input('permite_ultimo'));
            return ['calculo' => $x] + ($def ? ['message' => 'Reajuste calculado e registrado com a memória de cálculo.'] : []);
        });
    }

    public function reajusteMemoria(ComReajusteService $svc, $id, $mid)
    {
        return $this->executar(function () use ($svc, $id, $mid) {
            return $svc->memoria((int) $id, (int) $mid);
        });
    }
    /* ----------------------------------------------------------------- permutas */

    public function permutaCriar(Request $r, ComPermutaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Bem registrado para permuta.', 'id' => $svc->criar((int) $id, $r->all())];
        });
    }

    public function permutaSalvar(Request $r, ComPermutaService $svc, $id, $pid)
    {
        return $this->executar(function () use ($r, $svc, $id, $pid) {
            $svc->salvar((int) $id, (int) $pid, $r->all());
            return ['message' => 'Dados do bem atualizados.'];
        });
    }

    public function permutaAcao(Request $r, ComPermutaService $svc, $id, $pid)
    {
        return $this->executar(function () use ($r, $svc, $id, $pid) {
            return $svc->acao((int) $id, (int) $pid, (string) $r->input('acao'), $r->all());
        });
    }

    public function permutaDocumento(Request $r, ComPermutaService $svc, $id, $pid)
    {
        return $this->executar(function () use ($r, $svc, $id, $pid) {
            if (!$r->hasFile('arquivo')) { throw new TerrenoException('Selecione o arquivo.'); }
            $svc->anexarDocumento((int) $id, (int) $pid, (string) $r->input('tipo'), $r->file('arquivo'));
            return ['message' => 'Documento anexado.'];
        });
    }

    public function permutaArquivo(ComPermutaService $svc, $id, $did)
    {
        try {
            abort_unless(ComPermissao::empresaValida(), 403);
            $d = $svc->documento((int) $id, (int) $did);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        return \Illuminate\Support\Facades\Storage::disk('local')->download($d->caminho, $d->nome_arquivo);
    }
    /* ----------------------------------------------------------------- renegociacoes */

    public function renegCriar(Request $r, ComRenegociacaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Renegociação simulada.', 'id' => $svc->criar((int) $id, $r->all())];
        });
    }

    public function renegSalvar(Request $r, ComRenegociacaoService $svc, $id, $rid)
    {
        return $this->executar(function () use ($r, $svc, $id, $rid) {
            $svc->salvar((int) $id, (int) $rid, $r->all());
            return ['message' => 'Simulação refeita.'];
        });
    }

    public function renegAcao(Request $r, ComRenegociacaoService $svc, $id, $rid)
    {
        return $this->executar(function () use ($r, $svc, $id, $rid) {
            return $svc->acao((int) $id, (int) $rid, (string) $r->input('acao'), $r->all());
        });
    }

    public function renegDocumento(Request $r, ComRenegociacaoService $svc, $id, $rid)
    {
        return $this->executar(function () use ($r, $svc, $id, $rid) {
            if (!$r->hasFile('arquivo')) { throw new TerrenoException('Selecione o arquivo.'); }
            $svc->anexarDocumento((int) $id, (int) $rid, (string) $r->input('tipo'), $r->file('arquivo'), $r->input('assinado_em'));
            return ['message' => 'Documento anexado.'];
        });
    }

    public function renegArquivo(ComRenegociacaoService $svc, $id, $did)
    {
        try {
            abort_unless(ComPermissao::empresaValida(), 403);
            $d = $svc->documento((int) $id, (int) $did);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        return \Illuminate\Support\Facades\Storage::disk('local')->download($d->caminho, $d->nome_arquivo);
    }
    /* ----------------------------------------------------------------- comissoes, carteira, relatorios, auditoria */

    public function comissaoBeneficiarios(Request $r, ComComissaoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            $svc->beneficiarios((int) $id, (int) $cid, (array) $r->input('beneficiarios', []));
            return ['message' => 'Rateio da comissão salvo.'];
        });
    }

    public function comissaoRecalcular(Request $r, ComComissaoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            return $svc->recalcular((int) $id, (int) $cid, (string) $r->input('justificativa'));
        });
    }

    public function comissaoPagamento(Request $r, ComComissaoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            return ['message' => 'Pagamento solicitado.', 'id' => $svc->solicitar((int) $id, (int) $cid, $r->all())];
        });
    }

    public function comissaoPagamentoAcao(Request $r, ComComissaoService $svc, $id, $pid)
    {
        return $this->executar(function () use ($r, $svc, $id, $pid) {
            return $svc->acaoPagamento((int) $id, (int) $pid, (string) $r->input('acao'), $r->all());
        });
    }

    public function carteiraSincronizar(ComCarteiraService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            return $svc->sincronizar((int) $id);
        });
    }

    public function relatorio(Request $r, ComRelatorioService $svc, $id, $tipo)
    {
        return $this->executar(function () use ($r, $svc, $id, $tipo) {
            return ['relatorio' => $svc->gerar((int) $id, (string) $tipo, $r->only(['de', 'ate', 'usuario', 'entidade', 'acao']), 'TELA')];
        });
    }

    public function relatorioCsv(Request $r, ComRelatorioService $svc, $id, $tipo)
    {
        try {
            abort_unless(ComPermissao::empresaValida(), 403);
            $rel = $svc->gerar((int) $id, (string) $tipo, $r->only(['de', 'ate', 'usuario', 'entidade', 'acao']), 'CSV');
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422, $e->getMessage());
        }
        return response($svc->csv($rel), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="comercial_' . strtolower((string) $tipo) . '_' . date('Ymd_His') . '.csv"']);
    }

    public function auditoriaConsultar(Request $r, ComAuditoriaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return $svc->consultar((int) $id, $r->only(['de', 'ate', 'usuario', 'entidade', 'acao']));
        });
    }

    public function auditoriaConferir(ComAuditoriaService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            return ['conferencia' => $svc->conferir((int) $id)];
        });
    }
    /* ----------------------------------------------------------------- carteira de vendas do cadastro antigo */

    public function legadoDados(ComLegadoService $svc)
    {
        return $this->executar(function () use ($svc) {
            return $svc->painel() + ['pode_importar' => ComPermissao::pode('importar_legado')];
        });
    }

    public function legadoUnidades(ComLegadoService $svc, $lid)
    {
        return $this->executar(function () use ($svc, $lid) {
            return ['unidades' => $svc->unidades((int) $lid)];
        });
    }

    public function legadoUnidade(ComLegadoService $svc, $uid)
    {
        return $this->executar(function () use ($svc, $uid) {
            return $svc->detalheUnidade((int) $uid);
        });
    }

    public function legadoSimular(ComLegadoService $svc)
    {
        return $this->executar(function () use ($svc) {
            return ['simulacao' => $svc->simular()];
        });
    }

    public function legadoConferir(ComLegadoService $svc)
    {
        return $this->executar(function () use ($svc) {
            return ['divergencias' => $svc->conferir()];
        });
    }

    public function legadoImportar(ComLegadoService $svc)
    {
        return $this->executar(function () use ($svc) {
            $x = $svc->importar();
            return ['message' => 'Importação concluída: ' . $x['criadas'] . ' unidade(s) nova(s), ' . $x['atualizadas'] . ' atualizada(s), ' . $x['inalteradas'] . ' sem mudança, ' . $x['ausentes'] . ' ausente(s); ' . $x['movimentos'] . ' movimento(s) novo(s).'] + $x;
        });
    }

    public function legadoTitulos(ComLegadoService $svc)
    {
        return $this->executar(function () use ($svc) {
            $x = $svc->sincronizarTitulos();
            return ['message' => 'Retrato dos títulos: ' . $x['criados'] . ' novo(s), ' . $x['atualizados'] . ' atualizado(s), ' . $x['inalterados'] . ' sem mudança.'] + $x;
        });
    }

    /* ----------------------------------------------------------------- contratos da base histórica (cadastro antigo) */

    public function legadoContratosAnalisar(ComLegadoContratoService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            return ['analise' => $svc->analisar((int) $id), 'pode_gerar' => ComPermissao::pode('contratos_legado')];
        });
    }

    public function legadoContratosConferir(ComLegadoContratoService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            return $svc->conferir((int) $id);
        });
    }

    public function legadoContratosGerar(Request $r, ComLegadoContratoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return $svc->gerar((int) $id, array_map('intval', (array) $r->input('reservas', [])), (array) $r->input('valores', []));
        });
    }

    public function legadoContratoDesfazer(Request $r, ComLegadoContratoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            return $svc->desfazer((int) $id, (int) $cid, $r->input('motivo'));
        });
    }

    /* ----------------------------------------------------------------- permissoes */

    public function permissoesDados(Request $r)
    {
        return $this->executar(function () use ($r) {
            abort_unless(ComPermissao::podeAdministrar(), 403);
            $base = (string) session('base');
            $usuarios = DB::connection(config('database.default'))->table('users')
                ->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('bases.base', $base)->orderBy('users.name')->get(['users.id', 'users.name'])->all();
            $uid = (int) $r->query('usuario_id');
            $db = DB::connection($base);
            $atuais = $uid ? $db->table('com_permissoes')->where('usuario_id', $uid)->get(['acao', 'valor_limite'])->all() : [];
            $resumo = [];
            foreach ($db->table('com_permissoes')->selectRaw('usuario_id, COUNT(*) as n, MAX(valor_limite) as lim')->groupBy('usuario_id')->get() as $l) {
                $resumo[$l->usuario_id] = ['n' => (int) $l->n, 'lim' => $l->lim];
            }
            return ['usuarios' => $usuarios, 'acoes' => config('comercial.acoes'), 'atuais' => $atuais, 'resumo' => $resumo,
                'empreendimentos' => $db->table('emp_empreendimentos')->orderBy('codigo')->get(['id', 'codigo', 'nome'])->all(),
                'acessos' => $uid ? $db->table('com_acessos')->where('usuario_id', $uid)->pluck('emp_id')->all() : []];
        });
    }

    public function permissoesSalvar(Request $r)
    {
        return $this->executar(function () use ($r) {
            abort_unless(ComPermissao::podeAdministrar(), 403);
            $base = (string) session('base');
            $uid = (int) $r->input('usuario_id');
            $pertence = DB::connection(config('database.default'))->table('usuario_base')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('bases.base', $base)->where('usuario_base.usuario_id', $uid)->exists();
            if (!$pertence) {
                throw new TerrenoException('O usuário não pertence a esta empresa.');
            }
            $marcadas = array_values(array_intersect(array_keys(config('comercial.acoes')), (array) $r->input('acoes', [])));
            $limite = $r->input('valor_limite');
            $limite = ($limite === null || $limite === '') ? null : round((float) str_replace(',', '.', str_replace('.', '', (string) $limite)), 2);
            if ($limite !== null && $limite <= 0) {
                throw new TerrenoException('A alçada deve ser maior que zero (ou deixe em branco para sem limite).');
            }
            $db = DB::connection($base);
            $emps = array_values(array_intersect($db->table('emp_empreendimentos')->pluck('id')->map(function ($x) { return (int) $x; })->all(), array_map('intval', (array) $r->input('empreendimentos', []))));
            $db->transaction(function () use ($db, $uid, $marcadas, $limite, $emps) {
                $antes = ['permissoes' => $db->table('com_permissoes')->where('usuario_id', $uid)->get(['acao', 'valor_limite'])->all(), 'empreendimentos' => $db->table('com_acessos')->where('usuario_id', $uid)->pluck('emp_id')->all()];
                $db->table('com_permissoes')->where('usuario_id', $uid)->delete();
                foreach ($marcadas as $a) {
                    $db->table('com_permissoes')->insert(['usuario_id' => $uid, 'acao' => $a, 'valor_limite' => $a === 'aprovar' ? $limite : null, 'created_at' => now(), 'updated_at' => now()]);
                }
                $db->table('com_acessos')->where('usuario_id', $uid)->delete();
                foreach ($emps as $e) {
                    $db->table('com_acessos')->insert(['usuario_id' => $uid, 'emp_id' => $e, 'created_at' => now(), 'updated_at' => now()]);
                }
                $db->table('com_historicos')->insert([
                    'emp_id' => 0, 'acao' => 'PERMISSÕES ALTERADAS', 'dados_anteriores' => json_encode(['usuario_id' => $uid] + $antes, JSON_UNESCAPED_UNICODE),
                    'dados_novos' => json_encode(['usuario_id' => $uid, 'permissoes' => $marcadas, 'alcada' => $limite, 'empreendimentos' => $emps], JSON_UNESCAPED_UNICODE),
                    'usuario_id' => auth()->id(), 'usuario' => auth()->user()->usuario ?? auth()->user()->name, 'ip' => request()->ip(),
                ]);
            });
            if ($marcadas) {
                \App\Support\MenuAcesso::liberar($uid, config('comercial.rota_menu')); // libera o item e o grupo (titulo) do menu
            }
            ComPermissao::limpar();
            return ['message' => 'Permissões salvas.'];
        });
    }
}

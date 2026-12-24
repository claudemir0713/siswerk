<?php

namespace App\Http\Controllers\Reservas;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\reservas;
use App\Models\reservas_projetos;
use App\Models\reservas_movimentacao;
use App\Models\reservas_alteracao_projeto;
use App\Models\reservas_alteracao_custo;
use App\Models\reservas_alteracao_anexo;
use App\Models\reservas_aleteracao_servico;
use App\Models\ca;
use App\Models\diarioObra;
use App\Models\fluxo;
use App\Helpers\Helper;
use App\Helpers\HelperReservas;
use App\Models\clientes;
use App\Models\cub;
use App\Models\moeda;
use App\Models\moeda_ptax;
use App\Models\reservas_anexos;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
// use Storage;
use Illuminate\Support\Facades\Storage;
Paginator::useBootstrap();


class ReservasProjetosController extends Controller
{
    public function listAllProjetos(Request $request)
    {
        $dateForm = $request->except('_token');
        session()->put('dateForm', $dateForm);

        $filtros = [];

        if ($request->filled('cliente')) {
            $filtros[] = ['cli.Razao', 'like', '%' . $request->get('cliente') . '%'];
        }

        if ($request->filled('centroCusto') && (int) $request->get('centroCusto') !== 0) {
            $filtros[] = ['ca.Cod', $request->get('centroCusto')];
        }

        if ($request->filled('nr')) {
            $filtros[] = ['reservas.no_apto', 'like', '%' . $request->get('nr') . '%'];
        }

        if ($request->filled('alteracao')) {
            $servicoAlteracao = reservas_aleteracao_servico::where('Id', $request->get('alteracao'))->first();
            if ($servicoAlteracao) {
                $filtros[] = ['reservas_alteracao_projeto.servico', $servicoAlteracao->servico];
            }
        }

        if ($request->filled('Status')) {
            $filtros[] = ['reservas.Status', $request->get('Status')];
        }

        $projetos = reservas::select([
                'reservas.Id',
                'reservas.grupo_id',
                'cli.Cod as cod_cli',
                'cli.Razao',
                'ca.Cod as cod_cc',
                'ca.Ca',
                'reservas.no_apto',
                'reservas.Desc_apto',
                'reservas.no_vagas_garagem',
                'reservas.vl_negociado',
                'reservas.Vlr_comissao',
                'reservas.cubs',
                'reservas.dt_reserva',
                'reservas.Status',
                'reservas.m2',
                'reservas.m2_total',
                'reservas.arquiteto',
                'reservas.arquiteto_contato',
                'reservas.arquiteto_fone',
                'reservas.designer',
                'reservas.designer_contato',
                'reservas.designer_fone',
                DB::raw('(SELECT count(*) FROM fluxo WHERE id_reserva = coalesce(grupo_id, reservas.Id)) as financeiro')
            ])
            ->leftJoin('Ca', 'ca.Cod', 'reservas.centro_custo')
            ->leftJoin('cli', 'cli.Cod', 'reservas.cod_cli')
            ->leftJoin('reservas_alteracao_projeto', 'reservas_alteracao_projeto.id_reserva', 'reservas.Id')
            ->where($filtros)
            ->groupBy([
                'reservas.Id', 'reservas.grupo_id', 'cli.Cod', 'cli.Razao', 'ca.Cod', 'ca.Ca',
                'reservas.no_apto', 'reservas.Desc_apto', 'reservas.no_vagas_garagem',
                'reservas.vl_negociado', 'reservas.Vlr_comissao', 'reservas.cubs',
                'reservas.dt_reserva', 'reservas.Status', 'reservas.m2', 'reservas.m2_total',
                'reservas.arquiteto', 'reservas.arquiteto_contato', 'reservas.arquiteto_fone',
                'reservas.designer', 'reservas.designer_contato', 'reservas.designer_fone'
            ])
            ->orderBy('ca.Cod')
            ->orderBy('reservas.no_apto')
            ->orderBy('reservas.Id')
            ->paginate(7)
            ->appends($request->query());

        $servicos = reservas_aleteracao_servico::orderBy('servico')->get();
        $centroCusto = ca::where('Cod', '>=', '2000')->where('Cod', '<=', '2999')->orderBy('Ca')->get();

        return view('projetos.listAllProjetos', compact('projetos', 'dateForm', 'servicos', 'centroCusto'));
    }
    public function formAddProjetos(Request $request)
    {
        $dataForm = $request->all();

        $nomeClientes=clientes::where('Cli',-1)->orderBy('Razao')->get(['N','Cod','Razao']);
        $clientes=[];
        foreach($nomeClientes as $nomeCliente){
            $clientes[] =array(
                'id'    => $nomeCliente->Cod,
                'nome'  => strtoupper($nomeCliente->Razao)
            );
        }
        $centro_custos = Ca::whereBetween('Cod', [2000, 2999])->orWhere('Cod', 3500)->orderBy('Ca')->get();
        $centroCustos=[];
        foreach($centro_custos as $item){
            $centroCustos[] =array(
                'id'    => $item->Cod,
                'nome'  => strtoupper($item->Ca)
            );
        }

        $servicos= reservas_aleteracao_servico::orderBy('servico')->get();
        $servicosArr=[];
        foreach($servicos as $servico){
            $servicosArr[] =array(
                'id'    => $servico->Id,
                'servico'  => strtoupper($servico->servico)
            );
        }

        $cubAtual = cub::where('ano', date('Y'))->where('mes', date('m'))->first();
        if (!$cubAtual) {
            $cubAtual = cub::orderBy('ano', 'desc')->orderBy('mes', 'desc')->first();
        }
        $cubs = array(
            'ano' => $cubAtual ? $cubAtual->ano : date('Y'),
            'mes' => $cubAtual ? $cubAtual->mes : date('m'),
            'vlrCub' => $cubAtual ? $cubAtual->valor_cub : 0
        );

        $moeda = moeda::orderBY('moeda')->get();

        return view('projetos.addProjetos',compact('clientes','centroCustos','cubs','moeda','servicosArr','dataForm'));
    }

    public function destroy(Request $request) {

        $id = $request->id;
        $fluxo = fluxo::where('id_reserva',$id)->count();
        $alteracao = reservas_alteracao_projeto::where('id_reserva',$id)->count();
        if(($fluxo+$alteracao)>0){
            return response()->json([
                    'message'   => 'Erro',
                    'title'     => 'Error',
                    'type'      => 'error',
                    'acao'      => 'voltar',
                    'html'      => 'Resarva com movimentação!',
                    'timer'     => 3500
                ], 200);
        }else{
            reservas::where('Id', $id)->delete();
            reservas_projetos::where('id_reserva', $id)->delete();
            reservas_movimentacao::where('id_reserva', $id)->delete();

            $reserva_alteracao = reservas_alteracao_projeto::where('id_reserva',$id)->get();
            foreach($reserva_alteracao as $item){
                reservas_alteracao_anexo::where('id_reserva_alteracao',$item->Id)->delete();
                reservas_alteracao_custo::where('id_reserva_alteracao',$item->Id)->delete();
            }
            reservas_alteracao_projeto::where('id_reserva',$id)->delete();


            return response()->json([
                    'message'   => 'Success',
                    'title'     => 'Success',
                    'type'      => 'success',
                    'acao'      => 'voltar',
                    'html'      => 'Cadastro Eliminado!',
                    'timer'     => 500
                ], 200);

        }

    }

    /**************************** REFAZER FINANCEIRO E PERMUTAS ****************************
     * Remove SOMENTE o que a geracao financeira criou (fluxo do plano, PMT-E/PMT-S, permutas e
     * seus historicos). A unidade/negociacao (reservas), contratos, anexos, alteracoes e
     * comissao NUNCA sao alterados. Tabelas MyISAM nao tem rollback nativo: alem da transacao,
     * a restauracao em caso de falha e feita por snapshot das linhas removidas.
     ***************************************************************************************/
    private function refazerFinanceiroAnalise($db, $id)
    {
        $reserva = $db->table('reservas')->where('Id', (int)$id)->first();
        if (!$reserva) return ['erro' => 'Unidade não encontrada.'];
        if ($reserva->Status !== 'Vendido') return ['erro' => 'Somente unidades com status Vendido possuem financeiro para refazer.'];

        $chave = $reserva->grupo_id ?: $reserva->Id;
        $vazia = function ($v) { return $v === null || $v === '' || $v === '0000-00-00' || $v === '0000-00-00 00:00:00'; };
        $bloqueios = [];

        // Financeiro agrupado com outras unidades vendidas = vinculo compartilhado.
        $outras = $db->table('reservas')->where('Id', '<>', $reserva->Id)->where('Status', 'Vendido')
            ->where(function ($q) use ($chave) { $q->where('grupo_id', $chave)->orWhere('Id', $chave); })
            ->get(['Id', 'no_apto']);
        foreach ($outras as $o) {
            $bloqueios[] = 'Financeiro compartilhado com a unidade #' . $o->Id . ' (' . $o->no_apto . '). Refazê-lo alteraria a outra venda.';
        }

        $fluxo = $db->table('fluxo')->where('id_reserva', $chave)->get();
        $permutas = $db->table('permutas')->where('id_reserva', $chave)->get();
        $idsPermutaFluxo = [];
        foreach ($permutas as $p) { $idsPermutaFluxo[] = (int)$p->fluxo_entrada_id; $idsPermutaFluxo[] = (int)$p->fluxo_saida_id; }

        $plano = []; $pmt = [];
        foreach ($fluxo as $f) {
            if (in_array((int)$f->N, $idsPermutaFluxo, true) || preg_match('#/PMT-[ES]$#', (string)$f->Dpl)) $pmt[] = $f; else $plano[] = $f;
        }
        $descrever = function ($f, $motivo) {
            $venc = $f->DataVenc ? date('d/m/Y', strtotime($f->DataVenc)) : '-';
            return 'Lançamento #' . $f->N . ' · NF ' . $f->NF . ' · Dpl ' . $f->Dpl . ' · venc. ' . $venc . ' · R$ ' . number_format((float)$f->Valor, 2, ',', '.') . ' — ' . $motivo;
        };
        foreach ($plano as $f) {
            $m = [];
            if (!$vazia($f->DataPagto)) $m[] = 'pago/recebido em ' . date('d/m/Y', strtotime($f->DataPagto));
            elseif (abs((float)$f->ValorPagto) > 0.00001) $m[] = 'com valor pago/recebido';
            if (!$vazia($f->DataConc)) $m[] = 'conciliado em ' . date('d/m/Y', strtotime($f->DataConc));
            if ((int)$f->CodBancoMov > 0) $m[] = 'vinculado a movimento bancário';
            if (!$vazia($f->BaixaCh)) $m[] = 'cheque baixado';
            if ($m) $bloqueios[] = $descrever($f, implode(', ', $m));
        }
        // PMT-E/PMT-S nascem com baixa automatica: so impedem se conciliados/ligados a banco.
        foreach ($pmt as $f) {
            $m = [];
            if (!$vazia($f->DataConc)) $m[] = 'conciliado em ' . date('d/m/Y', strtotime($f->DataConc));
            if ((int)$f->CodBancoMov > 0) $m[] = 'vinculado a movimento bancário';
            if ($m) $bloqueios[] = $descrever($f, implode(', ', $m));
        }

        $idsPermuta = $permutas->pluck('id')->map(function ($v) { return (int)$v; })->all();
        $historicos = $idsPermuta ? $db->table('permuta_historicos')->whereIn('permuta_id', $idsPermuta)->get() : collect();
        foreach ($historicos as $h) {
            if (stripos((string)$h->acao, 'CADASTRO AUTOM') === false) {
                $bloqueios[] = 'Permuta #' . $h->permuta_id . ' possui movimentação posterior ao cadastro (' . $h->acao . ').';
            }
        }
        foreach ($permutas as $p) {
            if (abs((float)$p->valor_atual - (float)$p->valor) > 0.009) {
                $bloqueios[] = 'Permuta ' . ($p->codigo ?: '#' . $p->id) . ' teve o valor do bem alterado (atual R$ ' . number_format((float)$p->valor_atual, 2, ',', '.') . ').';
            }
        }

        $cliente = $db->table('cli')->where('Cod', $reserva->cod_cli)->value('Razao') ?: $reserva->nome_cli;
        $empreend = $db->table('ca')->where('Cod', $reserva->centro_custo)->value('Ca');
        $fmt = function ($f) {
            return [
                'n' => $f->N, 'nf' => $f->NF, 'dpl' => $f->Dpl, 'venc' => $f->DataVenc ? date('d/m/Y', strtotime($f->DataVenc)) : '-',
                'valor' => number_format((float)$f->Valor, 2, ',', '.'),
            ];
        };

        return [
            'reserva' => $reserva, 'chave' => $chave, 'bloqueios' => $bloqueios,
            'rows' => ['plano' => $plano, 'pmt' => $pmt, 'permutas' => $permutas->all(), 'permuta_historicos' => $historicos->all()],
            'unidade' => [
                'id' => $reserva->Id, 'descricao' => trim(($empreend ?: '') . ' - ' . $reserva->no_apto, ' -'),
                'cliente' => $cliente ?: 'Sem cliente', 'valor' => number_format((float)$reserva->vl_negociado, 2, ',', '.'),
            ],
            'previa' => [
                'plano' => array_map($fmt, $plano),
                'pmt' => array_map($fmt, $pmt),
                'permutas' => array_map(function ($p) {
                    return ['codigo' => $p->codigo ?: ('#' . $p->id), 'bem' => trim(($p->tipo_bem ?: '') . ' ' . ($p->descricao ?: '')),
                        'valor' => number_format((float)$p->valor, 2, ',', '.')];
                }, $permutas->all()),
            ],
        ];
    }

    public function refazerFinanceiroAnalisar(Request $request)
    {
        $db = DB::connection(session('base'));
        $a = $this->refazerFinanceiroAnalise($db, $request->id);
        if (isset($a['erro'])) return response()->json(['success' => false, 'message' => $a['erro']], 422);
        return response()->json([
            'success' => true, 'bloqueado' => count($a['bloqueios']) > 0, 'bloqueios' => $a['bloqueios'],
            'unidade' => $a['unidade'], 'previa' => $a['previa'],
            'vazio' => !$a['rows']['plano'] && !$a['rows']['pmt'] && !$a['rows']['permutas'],
        ]);
    }

    public function refazerFinanceiroConfirmar(Request $request)
    {
        $base = session('base');
        $db = DB::connection($base);
        $id = (int)$request->id;
        if (strtoupper(trim((string)$request->confirmacao)) !== 'REFAZER') {
            return response()->json(['success' => false, 'message' => 'Digite REFAZER para confirmar.'], 422);
        }
        $lock = 'refazer_financeiro_' . $id;
        $obteve = $db->selectOne('SELECT GET_LOCK(?, 0) AS l', [$lock]);
        if (!$obteve || (int)$obteve->l !== 1) {
            return response()->json(['success' => false, 'message' => 'O financeiro desta unidade já está sendo refeito. Aguarde.'], 423);
        }
        $usuario = Auth::user()->usuario ?? (Auth::user()->name ?? null);
        $auditId = null; $snapshot = [];
        try {
            $a = $this->refazerFinanceiroAnalise($db, $id);
            if (isset($a['erro'])) return response()->json(['success' => false, 'message' => $a['erro']], 422);
            if ($a['bloqueios']) {
                return response()->json(['success' => false, 'bloqueado' => true, 'bloqueios' => $a['bloqueios'], 'message' => 'Existem registros impeditivos.'], 422);
            }
            $reserva = $a['reserva']; $rows = $a['rows'];
            $toArr = function ($lista) { return array_map(function ($o) { return (array)$o; }, $lista); };
            $fluxoRows = array_merge($rows['plano'], $rows['pmt']);
            $snapshot = [
                'fluxo' => $toArr($fluxoRows), 'permutas' => $toArr($rows['permutas']), 'permuta_historicos' => $toArr($rows['permuta_historicos']),
            ];
            $contagens = ['plano' => count($rows['plano']), 'pmt' => count($rows['pmt']), 'permutas' => count($rows['permutas'])];

            // Auditoria ANTES da exclusao (tabela propria, fora do rollback).
            $schema = \Illuminate\Support\Facades\Schema::connection($base);
            if (!$schema->hasTable('reservas_desfazer_venda_auditorias')) {
                $schema->create('reservas_desfazer_venda_auditorias', function ($t) {
                    $t->bigIncrements('id');
                    $t->integer('id_reserva'); $t->integer('chave_financeira')->nullable();
                    $t->integer('cod_cli')->nullable(); $t->string('nome_cli', 255)->nullable();
                    $t->double('vl_negociado')->nullable(); $t->string('status', 30);
                    $t->string('usuario', 100)->nullable(); $t->string('ip', 45)->nullable();
                    $t->longText('contagens')->nullable(); $t->longText('snapshot')->nullable(); $t->text('erro')->nullable();
                    $t->timestamps();
                });
            }
            $auditId = $db->table('reservas_desfazer_venda_auditorias')->insertGetId([
                'id_reserva' => $id, 'chave_financeira' => $a['chave'], 'cod_cli' => $reserva->cod_cli, 'nome_cli' => $a['unidade']['cliente'],
                'vl_negociado' => $reserva->vl_negociado, 'status' => 'REFAZER_INICIADO', 'usuario' => $usuario, 'ip' => $request->ip(),
                'contagens' => json_encode($contagens),
                // snapshot em base64 do JSON: preserva bytes latin1 sem corromper a decodificacao.
                'snapshot' => base64_encode(serialize($snapshot)),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            \Illuminate\Support\Facades\Log::info('refazer_financeiro iniciado', ['reserva' => $id, 'auditoria' => $auditId, 'usuario' => $usuario, 'contagens' => $contagens]);

            $db->transaction(function () use ($db, $fluxoRows, $rows) {
                $col = function ($lista, $campo) { return array_values(array_map(function ($o) use ($campo) { return $o->$campo; }, $lista)); };
                if ($fluxoRows) $db->table('fluxo')->whereIn('N', $col($fluxoRows, 'N'))->delete();
                if ($rows['permuta_historicos']) $db->table('permuta_historicos')->whereIn('id', $col($rows['permuta_historicos'], 'id'))->delete();
                if ($rows['permutas']) $db->table('permutas')->whereIn('id', $col($rows['permutas'], 'id'))->delete();
            });

            $db->table('reservas_desfazer_venda_auditorias')->where('id', $auditId)->update(['status' => 'REFAZER_CONCLUIDO', 'updated_at' => now()]);
            \Illuminate\Support\Facades\Log::info('refazer_financeiro concluido', ['reserva' => $id, 'auditoria' => $auditId]);
            return response()->json(['success' => true, 'message' => 'Financeiro e permutas removidos. A unidade segue Vendida; refaça o financeiro no formulário.', 'auditoria' => $auditId]);
        } catch (\Throwable $e) {
            // Restauracao integral por snapshot (MyISAM nao reverte DELETE).
            $restaurou = true;
            try {
                foreach (['fluxo' => 'N', 'permutas' => 'id', 'permuta_historicos' => 'id'] as $tabela => $pk) {
                    if (empty($snapshot[$tabela])) continue;
                    $db->table($tabela)->whereIn($pk, array_column($snapshot[$tabela], $pk))->delete();
                    foreach (array_chunk($snapshot[$tabela], 100) as $bloco) $db->table($tabela)->insert($bloco);
                }
            } catch (\Throwable $e2) { $restaurou = false; }
            if ($auditId) {
                try { $db->table('reservas_desfazer_venda_auditorias')->where('id', $auditId)->update([
                    'status' => $restaurou ? 'REFAZER_FALHA_REVERTIDA' : 'REFAZER_FALHA_REVERSAO_INCOMPLETA', 'erro' => substr($e->getMessage(), 0, 1000), 'updated_at' => now()]); } catch (\Throwable $e3) {}
            }
            \Illuminate\Support\Facades\Log::error('refazer_financeiro falhou', ['reserva' => $id, 'erro' => $e->getMessage(), 'revertido' => $restaurou]);
            return response()->json(['success' => false, 'message' => 'Falha ao remover o financeiro; nenhuma alteração foi mantida. ' . $e->getMessage()], 500);
        } finally {
            $db->select('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    public function storeProjetos(Request $request)
    {
        try{

            $projetos = new reservas([
                "Id"						=> $request->Id
                , "centro_custo"            => $request->centro_custo
                , "no_apto"                 => $request->no_apto
                , "Desc_apto"               => $request->Desc_apto
                , "no_vagas_garagem"        => $request->no_vagas_garagem
                , "vl_negociado"            => $request->vl_negociado
                , "vlrPermuta"              => $request->vlrPermuta
                , "Vlr_comissao"            => $request->Vlr_comissao
                , "cubs"                    => $request->cubs
                , "dt_reserva"              => $request->dt_reserva
                , "Status"                  => $request->Status
                , "cod_cli"                 => $request->cod_cli
                , "nome_cli"                => $request->nome_cli
                , "m2"                      => $request->m2
                , "m2_total"                => $request->m2_total
                , "Vlr_comissao"            => $request->Vlr_comissao

                , "data_base"               => $request->data_base
                , "moeda_id"                => $request->moeda_id
                , "valor_cotacao"           => $request->valor_cotacao
                , "valor_convertido"        => $request->valor_convertido
                , "entrega_moeda_id"        => $request->entrega_moeda_id
                , "entrega_data"            => $request->entrega_data
                , "entrega_acrescimo"       => $request->entrega_acrescimo

            ]);

            $projetos->save();
            $projeto_id               = $projetos->Id;
        }catch(\Exception $e){
            return response()->json([
                'message'   => 'Error',
                'title'     => 'Error',
                'type'      => 'error',
                'acao'      => '',
                'html'      => $e->getMessage(),
                'timer'     => 3000
            ], 200);
        };
        try{
            $nome_cliente = $request->nome_cliente;
            if($nome_cliente=='Selecione'){$nome_cliente='';};
            $reservas_movimentacao = new reservas_movimentacao();
            $reservas_movimentacao->id_reserva      = $projeto_id;
            $reservas_movimentacao->indicador       = $request->indicador;
            $reservas_movimentacao->nome_cliente    = $nome_cliente;
            $reservas_movimentacao->obs             = $request->Desc_apto;
            $reservas_movimentacao->dt_movimento    = date('Y-m-d');
            $reservas_movimentacao->dt_reserva      = $request->dt_reserva;
            $reservas_movimentacao->status          = $request->Status;
            $reservas_movimentacao->usuario         = $request->usuario;
            $reservas_movimentacao->save();
        }catch(\Exception $e){
            return response()->json([
                'message'   => 'Error',
                'title'     => 'Error',
                'type'      => 'error',
                'acao'      => '',
                'html'      => $e->getMessage(),
                'timer'     => 3000
            ], 200);
        }
        return response()->json([
                'message'   => 'Success',
                'title'     => 'Success',
                'type'      => 'success',
                'acao'      => 'voltar',
                'html'      => 'Cadastro alterado com sucesso!',
                'timer'     => 500
            ], 200);
    }
    public function formEditProjetos(Request $request, $idProjetos)
    {
        $dataForm = $request->except('_token');

        $clientes= clientes::where('Cli',-1)->orderBy('Razao')->get(['N','Cod','Razao']);

        $centro_custos = Ca::whereBetween('Cod', [2000, 2999])->orWhere('Cod', 3500)->orderBy('Ca')->get();
        $centroCustos=[];
        foreach($centro_custos as $item){
            $centroCustos[] =array(
                'id'    => $item->Cod,
                'nome'  => strtoupper($item->Ca)
            );
        }
        $projetos = reservas::where('Id','=',$idProjetos)->first();

        $servicos= reservas_aleteracao_servico::orderBy('servico')->get();
        $servicosArr=[];
        foreach($servicos as $servico){
            $servicosArr[] =array(
                'id'    => $servico->Id,
                'servico'  => strtoupper($servico->servico)
            );
        }
    /*******************biusca ultimo indicador *************************************/
        $movimentacao = reservas_movimentacao::where('id_reserva', $idProjetos)->orderBy('Id', 'Desc')->first();
        $movimentacoes = [];
        $movimentacoes[] = array(
            'id' => $movimentacao ? $movimentacao->Id : '',
            'indicador' => $movimentacao ? $movimentacao->indicador : ''
        );



    /****************** buscando os sereviços e jogando para um array ******************************************************/
        $projetoServicos  = reservas_projetos::where('id_reserva' , '=', $idProjetos)->orderBy('id', 'ASC')->get();
        $SevicosCadastrados =[];
        foreach($projetoServicos as $projetoServico){
            $SevicosCadastrados[] =array(
                'id_reserva_alteracao_servico'  => $projetoServico->id_reserva_alteracao_servico,
                'data_envio'                    => $projetoServico->data_envio,
                'tipo_envio'                    => $projetoServico->tipo_envio,
                'data_recebimento'              => $projetoServico->data_recebimento,
                'obs'                           => $projetoServico->obs,
            );
        };
    /*********************************************************************************************************************** */


    /***********************busca cubs*************************************/
        $cubAtual = cub::where('ano', date('Y'))->where('mes', date('m'))->first();
        if (!$cubAtual) {
            $cubAtual = cub::orderBy('ano', 'desc')->orderBy('mes', 'desc')->first();
        }
        $cubs = array(
            'ano' => $cubAtual ? $cubAtual->ano : date('Y'),
            'mes' => $cubAtual ? $cubAtual->mes : date('m'),
            'vlrCub' => $cubAtual ? $cubAtual->valor_cub : 0
        );
    /*********************************************************************************************************************** */
        $moeda = moeda::orderBY('moeda')->get();
        $servicoFin = app(\App\Services\Financeiro\VinculoMoedaUnidade::class);
        $financeiroUnidade = $servicoFin->resumo($idProjetos);
        $dataBaseInfo = $servicoFin->dataBaseUnidade($projetos);
        return view('projetos.editProjetos' , compact('projetos','clientes','cubs','moeda','centroCustos','servicosArr','SevicosCadastrados','movimentacoes','dataForm','financeiroUnidade','dataBaseInfo'));
    }

    /** Cotacao historica da competencia da data-base (preenche Cotacao e Valor convertido na edicao da unidade). */
    public function cotacaoCompetencia(Request $request)
    {
        return response()->json(app(\App\Services\Financeiro\VinculoMoedaUnidade::class)->cotacaoPorCompetencia($request->moeda_id, $request->data_base));
    }

    /** Financeiro da unidade: contadores do bloco (JSON). */
    public function resumoFinanceiro($id_reserva)
    {
        return response()->json(app(\App\Services\Financeiro\VinculoMoedaUnidade::class)->resumo($id_reserva));
    }

    /** Financeiro da unidade: previa do vinculo de moeda (nao grava nada). */
    public function previaVincularMoeda($id_reserva)
    {
        $previa = app(\App\Services\Financeiro\VinculoMoedaUnidade::class)->previa($id_reserva);
        $status = !empty($previa['bloqueio']) ? 422 : 200;
        return response()->json(['status' => $status == 200 ? 'success' : 'error'] + $previa, $status);
    }

    /** Financeiro da unidade: aplica o vinculo de moeda/CUB aos titulos da unidade, com auditoria. */
    public function vincularMoedaFinanceiro($id_reserva, Request $request)
    {
        if ($request->confirmar !== 'S') {
            return response()->json(['status' => 'error', 'message' => 'Confirme a operação após conferir a prévia.'], 422);
        }
        $servico = app(\App\Services\Financeiro\VinculoMoedaUnidade::class);
        try {
            $r = $servico->aplicar($id_reserva);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Vincular moeda ao financeiro da unidade', ['reserva' => $id_reserva, 'erro' => $e->getMessage()]);
            return response()->json(['status' => 'error', 'message' => 'Não foi possível vincular a moeda ao financeiro. Nenhum título novo foi gerado; confira a auditoria e tente novamente.'], 500);
        }
        if (!$r['ok']) {
            return response()->json(['status' => 'error', 'campo' => $r['campo'] ?? null, 'message' => $r['mensagem']], 422);
        }
        return response()->json([
            'status'      => 'success',
            'atualizados' => $r['atualizados'],
            'auditoria'   => $r['auditoria'],
            'cub_sem_cotacao' => $r['plano']['cub_sem_cotacao'],
            'resumo'      => $servico->resumo($id_reserva),
        ]);
    }

    public function edit($id_reserva, Request $request)
    {
        try{
            $projetos = reservas::find($id_reserva);
            $projetos->centro_custo                     = $request->centro_custo;
            $projetos->no_apto                          = $request->no_apto;
            $projetos->Desc_apto                        = $request->Desc_apto;
            $projetos->no_vagas_garagem                 = $request->no_vagas_garagem;
            $projetos->vl_negociado                     = $request->vl_negociado;
            $projetos->vlrPermuta                       = $request->vlrPermuta;
            $projetos->Vlr_comissao                     = $request->Vlr_comissao;
            $projetos->cubs                             = $request->cubs;
            $projetos->dt_reserva                       = $request->dt_reserva;
            $projetos->Status                           = $request->Status;
            $projetos->cod_cli                          = $request->cod_cli;
            $projetos->nome_cli                         = $request->nome_cli;
            $projetos->m2                               = $request->m2;
            $projetos->m2_total                         = $request->m2_total;
            $projetos->Vlr_comissao                     = $request->Vlr_comissao;
            $projetos->data_base                        = $request->data_base;
            $projetos->moeda_id                         = $request->moeda_id;
            $projetos->valor_cotacao                    = $request->valor_cotacao;
            $projetos->valor_convertido                 = $request->valor_convertido;
            $projetos->entrega_moeda_id                 = $request->entrega_moeda_id;
            $projetos->entrega_data                     = $request->entrega_data;
            $projetos->entrega_acrescimo                = $request->entrega_acrescimo;
            // Só grava onde a base já tem a coluna.
            if ($request->has('tipo_envio') && array_key_exists('tipo_envio', $projetos->getAttributes())) {
                $projetos->tipo_envio                   = $request->tipo_envio;
            }
            $projetos->save();

            // "Alteração do índice da unidade": recalculo escolhido no modal (tudo | abertos | nao), com auditoria.
            if (in_array($request->recalculo_modo, ['tudo', 'abertos'])) {
                app(\App\Services\Financeiro\VinculoMoedaUnidade::class)->recalcular($projetos, $request->recalculo_modo);
            }

            $projeto_id               = $projetos->Id;

            $nome_cliente = $request->nome_cliente;
            if($nome_cliente=='Selecione'){$nome_cliente='';};
            $reservas_movimentacao = new reservas_movimentacao();
            $reservas_movimentacao->id_reserva      = $projeto_id;
            $reservas_movimentacao->indicador       = $request->indicador;
            $reservas_movimentacao->nome_cliente    = $nome_cliente;
            $reservas_movimentacao->obs             = $request->Desc_apto;
            $reservas_movimentacao->dt_movimento    = date('Y-m-d');
            $reservas_movimentacao->dt_reserva      = $request->dt_reserva;
            $reservas_movimentacao->status          = $request->Status;
            $reservas_movimentacao->usuario         = $request->usuario;

            $reservas_movimentacao->save();
        }catch(\Exception $e){
            return response()->json([
                'message'   => 'Error',
                'title'     => 'Error',
                'type'      => 'error',
                'acao'      => '',
                'html'      => $e->getMessage(),
                'timer'     => 3000
            ], 200);
        }
        return response()->json([
                'message'   => 'Success',
                'title'     => 'Success',
                'type'      => 'success',
                'acao'      => 'voltar',
                'html'      => 'Cadastro alterado com sucesso!',
                'timer'     => 500
            ], 200);
    }

    public function formListAlteracaoApto($idProjeto, Request $request ){

        $dataForm = $request->all();
        if(!array_key_exists('cliente', $dataForm)){$dataForm=array("cliente"=>'')+$dataForm;};
        if(!array_key_exists('centroCusto', $dataForm)){$dataForm=array("centroCusto"=>'')+$dataForm;};
        if(!array_key_exists('nr', $dataForm)){$dataForm=array("nr"=>'')+$dataForm;};
        if(!array_key_exists('Status', $dataForm)){$dataForm=array("Status"=>'')+$dataForm;};


        $sql=("
            SELECT
                reservas_alteracao_projeto.Id as Id
                , reservas_alteracao_projeto.Tipo
                , reservas_alteracao_projeto.id_reserva
                , reservas_alteracao_projeto.data
                , reservas_alteracao_projeto.hora
                , reservas_alteracao_projeto.descricao
                , reservas_alteracao_projeto.status
                , reservas_alteracao_projeto.servico
                , reservas_alteracao_projeto.obs
                , reservas_alteracao_projeto.usuario
                , reservas_alteracao_projeto.data_conclusao
                , reservas_alteracao_projeto.solicitante
                , reservas_alteracao_projeto.cobranca_gerada
                , reservas_alteracao_projeto.id_financeiro
                , reservas_alteracao_projeto.hora_agendamento
                , reservas.no_apto
                , ca.Cod
                , ca.Ca
                , (SELECT sum(coalesce(vlr_cobrar,0)) vlr_cobrar FROM  reservas_alteracao_custo WHERE gera_fatura = 'S'  and id_reserva_alteracao = reservas_alteracao_projeto.Id) as vlr_cobrar
            FROM reservas_alteracao_projeto
            LEFT JOIN reservas  ON reservas.id = reservas_alteracao_projeto.id_reserva
            LEFT JOIN ca  ON ca.Cod = reservas.centro_custo

            WHERE reservas_alteracao_projeto.id_reserva = $idProjeto

            ORDER BY
                reservas_alteracao_projeto.Id DESC
            "
        );
        $alteracao = DB::connection(session('base'))->select($sql);
        $alteracao = Helper::arrayPaginator($alteracao,$request,20);
        $reserva = DB::connection(session('base'))->table('reservas')
                        ->where('reservas.Id','=',$idProjeto)
                        ->leftJoin('ca','ca.Cod','=','reservas.centro_custo')
                        ->first();

        $anexos = DB::connection(session('base'))->select("
            SELECT
                reservas_alteracao_projeto.id
                ,reservas_alteracao_anexo.descricao
                , reservas_alteracao_anexo.anexo
            FROM reservas_alteracao_projeto
            LEFT JOIN reservas_alteracao_anexo ON reservas_alteracao_anexo.id_reserva_alteracao = reservas_alteracao_projeto.Id
            WHERE id_reserva =  $idProjeto
        ");

        return view('projetos.listAlteracaoApto' , compact('alteracao','reserva','anexos','dataForm'));
    }
    public function formListAlteracao(Request $request ){
        $dataForm = $request->all();
        if(!array_key_exists('cliente', $dataForm)){$dataForm=array("cliente"=>'')+$dataForm;};
        if(!array_key_exists('centroCusto', $dataForm)){$dataForm=array("centroCusto"=>'')+$dataForm;};
        if(!array_key_exists('nr', $dataForm)){$dataForm=array("nr"=>'')+$dataForm;};
        if(!array_key_exists('Status', $dataForm)){$dataForm=array("Status"=>'')+$dataForm;};

        $financeiro ='';
        $Status = '%';
        if($request->get('Status')){
            if($request->get('Status')=='Concluído'){
                $financeiro = " and reservas_alteracao_projeto.cobranca_gerada <> 'S'";
            }
            $Status=$request->get('Status');

        }

        $filtroCliente      = $request->get('cliente');
        $filtrocentroCusto  = $request->get('centroCusto');
        $filtroStatus       = $request->get('Status');
        $filtroNr           = $request->get('nr');
        $filtroNrOrcamento  = $request->get('nrOrcamento');
        $filtroServico      = $request->get('servico');

        $filtros=[];

        $cli='';
        $filtro_Nr = '';
        $centro_custo = '';
        $filtro_Nr_orcamento='';
        $filtro_servico = '';

        if($request->get('cliente')){
            $cli=" and cli.Razao like '%$filtroCliente%'";
        };
        if($request->get('centroCusto')){
            $centro_custo=" and ca.Ca like '$filtrocentroCusto%'";
        };
        if($request->get('nr')){
            $filtro_Nr=" and reservas.no_apto = '$filtroNr'";
        };
        if($request->get('nrOrcamento')){
            $filtro_Nr_orcamento=" and reservas_alteracao_projeto.Id  = '$filtroNrOrcamento'";
        };
        if($request->get('servico')){
            $filtro_servico=" and reservas_alteracao_projeto.servico  = '$filtroServico'";
        };

        $servicos = reservas_aleteracao_servico::orderBy('servico')->get();


        $sql=("
            SELECT
                reservas_alteracao_projeto.Id as Id
                , ca.Ca
                , ca.Cod
                , Cli.Razao
                , reservas.no_apto
                , reservas_alteracao_projeto.Tipo
                , reservas_alteracao_projeto.id_reserva
                , reservas_alteracao_projeto.data
                , reservas_alteracao_projeto.hora
                , reservas_alteracao_projeto.descricao
                , reservas_alteracao_projeto.status
                , reservas_alteracao_projeto.servico
                , reservas_alteracao_projeto.obs
                , reservas_alteracao_projeto.usuario
                , reservas_alteracao_projeto.data_conclusao
                , reservas_alteracao_projeto.solicitante
                , reservas_alteracao_projeto.cobranca_gerada
                , reservas_alteracao_projeto.id_financeiro
                , reservas_alteracao_projeto.hora_agendamento
                , reservas.no_apto
                , ca.Ca
                , (SELECT sum(coalesce(vlr_cobrar,0)) vlr_cobrar FROM  reservas_alteracao_custo WHERE gera_fatura = 'S'  and id_reserva_alteracao = reservas_alteracao_projeto.Id) as vlr_cobrar
            FROM reservas_alteracao_projeto
            LEFT JOIN reservas  ON reservas.id = reservas_alteracao_projeto.id_reserva
            LEFT JOIN ca  ON ca.Cod = reservas.centro_custo
            LEFT JOIN cli ON cli.Cod = reservas.cod_cli
            where reservas_alteracao_projeto.status like '$Status'
            $financeiro
            $cli
            $centro_custo
            $filtro_Nr
            $filtro_Nr_orcamento
            $filtro_servico

            ORDER BY
                cli.Razao
                ,reservas.no_apto
                ,ca.Ca
                ,reservas_alteracao_projeto.Id DESC
            "
        );
        $alteracao = DB::connection(session('base'))->select($sql);
        // $alteracao = Helper::arrayPaginator($alteracao,$request,5);
        return view('projetos.listAlteracao' , compact('alteracao','servicos','dataForm','filtroCliente','filtrocentroCusto','filtroNr','filtroNrOrcamento','filtroServico'));
    }

    public function formListAlteracaoFinanceiro(Request $request ){
        $dataForm = $request->all();
        if(!array_key_exists('cliente', $dataForm)){$dataForm=array("cliente"=>'')+$dataForm;};
        if(!array_key_exists('centroCusto', $dataForm)){$dataForm=array("centroCusto"=>'')+$dataForm;};
        if(!array_key_exists('nr', $dataForm)){$dataForm=array("nr"=>'')+$dataForm;};
        if(!array_key_exists('Status', $dataForm)){$dataForm=array("Status"=>'')+$dataForm;};

        $filtroCliente      = $request->get('cliente');
        $filtrocentroCusto  = $request->get('centroCusto');
        $filtroStatus       = $request->get('status');
        $filtroNr           = $request->get('nr');
        $Financeiro         = $request->get('Financeiro');
        $Status             = $request->get('Status');
        $filtroNrOrcamento  = $request->get('nrOrcamento');

        $filtros=[];

        $cli='';
        $filtro_Nr = '';
        $centro_custo = '';
        $filtro_Financeiro = " and cobranca_gerada = 'N'";
        $filtro_Status='';
        $filtro_Nr_orcamento='';

        if($request->get('cliente')){
            $cli=" and cli.Razao like '%$filtroCliente%'";
        };
        if($request->get('centroCusto')){
            $centro_custo=" and ca.Ca like '$filtrocentroCusto%'";
        };
        if($request->get('nr')){
            $filtro_Nr=" and reservas.no_apto = '$filtroNr'";
        };
        if($request->get('Financeiro')){
            $filtro_Financeiro=" and cobranca_gerada = '$Financeiro'";
        };
        if($request->get('Status')){
            $filtro_Status=" and reservas_alteracao_projeto.status  = '$Status'";
        };

        if($request->get('nrOrcamento')){
            $filtro_Nr_orcamento=" and reservas_alteracao_projeto.Id  = '$filtroNrOrcamento'";
        };

        $sql=("
            SELECT
                coalesce(cli.Cod,0) Cod
                ,cli.Razao
                ,sum(case
                        WHEN tipo = 'Crédito' THEN reservas_alteracao_custo.vlr_cobrar *-1
                        ELSE reservas_alteracao_custo.vlr_cobrar
                    END ) custo
                ,sum(case
                        WHEN tipo = 'Crédito' THEN reservas_alteracao_custo.cub_cobrar *-1
                        ELSE reservas_alteracao_custo.cub_cobrar
                    END ) custos_cub

            FROM reservas_alteracao_projeto
            LEFT JOIN reservas_alteracao_custo ON reservas_alteracao_custo.id_reserva_alteracao = reservas_alteracao_projeto.Id
            LEFT JOIN reservas ON reservas.Id = reservas_alteracao_projeto.id_reserva
            LEFT JOIN ca ON ca.Cod = reservas.centro_custo
            LEFT JOIN cli ON cli.Cod = reservas.cod_cli

            WHERE 1=1
            AND gera_fatura = 'S'
            $cli
            $centro_custo
            $filtro_Nr
            $filtro_Financeiro
            $filtro_Status
            $filtro_Nr_orcamento

            GROUP BY
                cli.Cod
                ,cli.Razao

            ORDER BY
                cli.Razao
            "
        );
        // dd($sql);
        $alteracao = DB::connection(session('base'))->select($sql);
        // $alteracao = Helper::arrayPaginator($alteracao,$request,5);
        return view('projetos.listAlteracaoFinanceiro' , compact('alteracao','dataForm','filtroCliente','filtrocentroCusto','filtroNr','filtroNrOrcamento'));
    }


    public function formListaFinanceiro($codCli,Request $request ){
        $dataForm = $request->all();
        $Status = $request->get('Status');
        if($request->get('Status')){
            $filtro_Status=" and reservas_alteracao_projeto.status  = '$Status'";
        };

        $sql=("
                SELECT
                    ca.Cod
                    ,ca.Ca
                    ,cli.Cod as codCli
                    ,cli.Razao
                    ,reservas_alteracao_projeto.Id AS orcamento
                    ,reservas.no_apto
                    ,reservas_alteracao_projeto.Tipo
                    ,reservas_alteracao_projeto.status
                    ,reservas_alteracao_projeto.cobranca_gerada
                    ,geraFinanceiro
                    ,sum(case
                            WHEN tipo = 'Crédito' THEN reservas_alteracao_custo.vlr_cobrar *-1
                            ELSE reservas_alteracao_custo.vlr_cobrar
                        END ) custo
                    ,sum(case
                            WHEN tipo = 'Crédito' THEN reservas_alteracao_custo.cub_cobrar *-1
                            ELSE reservas_alteracao_custo.cub_cobrar
                        END ) custos_cub

                FROM reservas_alteracao_projeto
                LEFT JOIN reservas_alteracao_custo ON reservas_alteracao_custo.id_reserva_alteracao = reservas_alteracao_projeto.Id
                LEFT JOIN reservas ON reservas.Id = reservas_alteracao_projeto.id_reserva
                LEFT JOIN ca ON ca.Cod = reservas.centro_custo
                LEFT JOIN cli ON cli.Cod = reservas.cod_cli

                WHERE reservas.cod_cli = $codCli
                AND cobranca_gerada = 'N'
                and gera_fatura = 'S'
                $filtro_Status
                GROUP BY
                    ca.Cod
                    ,ca.Ca
                    ,cli.Cod
                    ,cli.Razao
                    ,reservas.no_apto
                    ,reservas_alteracao_projeto.Tipo
                    ,reservas_alteracao_projeto.status
                    ,reservas_alteracao_projeto.Id
                    ,geraFinanceiro
                    ,reservas_alteracao_projeto.cobranca_gerada
            "
        );
        $alteracao = DB::connection(session('base'))->select($sql);
        return view('projetos.listaFinanceiro' , compact('alteracao','dataForm'));
    }
    public function formGeraFinanceiroAlteracao($codCli,Request $request ){
        $dataForm = $request->all();
        $Valor = $request->Valor;
        $sql=("
                SELECT
                    ca.Cod
                    ,ca.Ca
                    ,cli.Cod as codCli
                    ,cli.Razao
                    ,reservas_alteracao_projeto.Id AS orcamento
                    ,reservas.no_apto
                    ,reservas_alteracao_projeto.Tipo
                    ,reservas_alteracao_projeto.status
                    ,geraFinanceiro
                    ,sum(case
                            WHEN tipo = 'Crédito' THEN reservas_alteracao_custo.custo *-1
                            ELSE reservas_alteracao_custo.custo
                        END ) custo
                    ,sum(case
                            WHEN tipo = 'Crédito' THEN reservas_alteracao_custo.custos_cub *-1
                            ELSE reservas_alteracao_custo.custos_cub
                        END ) custos_cub

                FROM reservas_alteracao_projeto
                LEFT JOIN reservas_alteracao_custo ON reservas_alteracao_custo.id_reserva_alteracao = reservas_alteracao_projeto.Id
                LEFT JOIN reservas ON reservas.Id = reservas_alteracao_projeto.id_reserva
                LEFT JOIN ca ON ca.Cod = reservas.centro_custo
                LEFT JOIN cli ON cli.Cod = reservas.cod_cli

                WHERE reservas.cod_cli = $codCli
                AND cobranca_gerada = 'N'
                and geraFinanceiro = 'S'
                AND reservas_alteracao_projeto.status in ('Concluído','Financeiro')

                GROUP BY
                    ca.Cod
                    ,ca.Ca
                    ,cli.Cod
                    ,cli.Razao
                    ,reservas.no_apto
                    ,reservas_alteracao_projeto.Tipo
                    ,reservas_alteracao_projeto.status
                    ,reservas_alteracao_projeto.Id
                    ,geraFinanceiro
            "
        );

        $sql_desp="SELECT Cod, ltrim(rtrim(Conta)) Conta FROM conta WHERE Credito=-1 order by Conta";
        $nomeContas=DB::connection(session('base'))->select($sql_desp);
        $Contas=[];
        foreach($nomeContas as $nomeConta){
            $Contas[] =array(
                'Cod'    => $nomeConta->Cod,
                'Conta'  => strtoupper($nomeConta->Conta)
            );
        }
        $alteracao = DB::connection(session('base'))->select($sql);
        $alteracao = Helper::arrayPaginator($alteracao,$request,5);

        $NumNf = DB::connection(session('base'))->select("SELECT NumNf FROM serie WHERE Cod = 1;");
        DB::connection(session('base'))->select("UPDATE serie SET NumNf = coalesce(NumNf,0)+1 WHERE Cod = 1");

        return view('projetos.addFinanceiroAlteracao' , compact('alteracao','Contas','dataForm','Valor','NumNf'));
    }

    public function gravaFinanceiroAlteracao(Request $request){
        $erro=0;
        $fornecedor         = $request->fornecedor;
        $dtEmissao          = $request->dtEmissao;
        $nrNota             = $request->nrNota;
        $Ca                 = $request->Ca;
        $Conta              = $request->Conta;
        $Status             = $request->Status;
        $Lanc               = 'CONTA';
        $Tipo               = 'CRÉDITO';
        $CodSerie           = '1';
        $Obs                = '';
    /*************************************************************/

        foreach ($request->vencimento as $key => $vencimentos) {
            try{
                if($request->obsDpl[$key]){$Obs=$request->obsDpl[$key];};
                if(trim($Obs)==''){$Obs='Receita alteração de projeto nf.:'.$nrNota;};

                $valorDpl = $request->valorDpl[$key];
                if($valorDpl<0){$Tipo = 'DÉBITO';}
                $fluxo = new fluxo();
                $fluxo->NF			= $nrNota;
                $fluxo->Dpl			= $request->dpl[$key];
                $fluxo->Fornecedor	= $fornecedor;
                $fluxo->Desp		= $Conta;
                $fluxo->Valor		= $valorDpl;
                $fluxo->DataCom		= $dtEmissao;
                $fluxo->DataVenc	= $vencimentos;
                $fluxo->CodCa		= $Ca;
                $fluxo->Obs			= $Obs;
                $fluxo->Lanc		= $Lanc;
                $fluxo->Tipo		= $Tipo;
                $fluxo->CodSerie	= $CodSerie;
                $fluxo->save();
            }
            catch(\Exception $e){
                $erro=1;
                return response()->json($e);
            }
        }
        if($erro==0){
            if($Status=='Financeiro'){
                $update_alteracao = "
                    UPDATE reservas_alteracao_projeto
                    LEFT JOIN reservas ON reservas.Id =reservas_alteracao_projeto.id_reserva
                        SET
                            reservas_alteracao_projeto.Status = 'Execução'
                            ,id_financeiro = $nrNota
                            ,cobranca_gerada = 'S'
                    WHERE reservas.cod_cli = $fornecedor
                    AND cobranca_gerada = 'N'
                    AND geraFinanceiro = 'S'
                    AND reservas_alteracao_projeto.status in ('Financeiro')
                                    ";
            }else{
                $update_alteracao = "
                    UPDATE reservas_alteracao_projeto
                    LEFT JOIN reservas ON reservas.Id =reservas_alteracao_projeto.id_reserva
                        SET cobranca_gerada='S'
                    WHERE reservas.cod_cli = $fornecedor AND geraFinanceiro ='S'
                ";
            }
            try{
                DB::connection(session('base'))->select($update_alteracao);
            }
            catch(\Exception $e){
                return response()->json($e);

            }
        };
        return response()->json('success');

    }


    public function formAddAlteracao($idProjetos, Request $request)
    {
        $dataForm = $request->all();

        $alteracao = DB::connection(session('base'))->table('reservas')
                        ->where('reservas.Id','=',$idProjetos)
                        ->leftJoin('ca','ca.Cod','=','reservas.centro_custo')
                        ->first();

        $sql_servico="SELECT * FROM reservas_alteracao_servico order by servico";
        $servicos=DB::connection(session('base'))->select($sql_servico);
        $servicosArr=[];
        foreach($servicos as $servico){
            $servicosArr[] =array(
                'id'    => $servico->Id,
                'servico'  => $servico->servico
            );
        }

        return view('projetos.addAlteracao',compact('alteracao','idProjetos','servicosArr','dataForm'));
    }

    public function storeAlteracao(Request $request)
    {
        try{
            $projetoAlteracao = new reservas_alteracao_projeto([
                "servico"				=> $request->servico
                ,"descricao"			=> $request->descricao
                ,"Tipo"					=> $request->Tipo
                ,"status"				=> $request->status
                ,"solicitante"			=> $request->solicitante
                ,"obs"					=> $request->obs
                ,"id_reserva"           => $request->idProjeto
                ,"data"                 => $request->data
                ,"storeAlteracao"       => $request->storeAlteracao
            ]);

            $projetoAlteracao->save();

        }catch(\Exception $e){
            return response()->json($e);
        }
        $result =array(
            'id_reserva' => $projetoAlteracao->Id
            ,'success'   => 'success'
        );
        return response()->json($result);

    }


    public function formEditAlteracao($idProjetos,$idAlteracao, Request $request)
    {
        $dataForm = $request->all();
        $alteracao = DB::connection(session('base'))->table('reservas_alteracao_projeto')
                        ->leftJoin('reservas','reservas.id','=','reservas_alteracao_projeto.id_reserva')
                        ->leftJoin('ca','ca.Cod','=','reservas.centro_custo')
                        ->where('reservas_alteracao_projeto.Id','=',$idAlteracao)
                        ->orderBy('reservas_alteracao_projeto.Id','DESC')
                        ->select('reservas_alteracao_projeto.Id as Id'
                                , 'reservas_alteracao_projeto.Tipo'
                                , 'reservas_alteracao_projeto.id_reserva'
                                , 'reservas_alteracao_projeto.data'
                                , 'reservas_alteracao_projeto.hora'
                                , 'reservas_alteracao_projeto.descricao'
                                , 'reservas_alteracao_projeto.status'
                                , 'reservas_alteracao_projeto.servico'
                                , 'reservas_alteracao_projeto.obs'
                                , 'reservas_alteracao_projeto.usuario'
                                , 'reservas_alteracao_projeto.data_conclusao'
                                , 'reservas_alteracao_projeto.solicitante'
                                , 'reservas_alteracao_projeto.cobranca_gerada'
                                , 'reservas_alteracao_projeto.id_financeiro'
                                , 'reservas_alteracao_projeto.hora_agendamento'
                                , 'reservas.no_apto'
                                , 'reservas_alteracao_projeto.validadeProposta'
                                , 'ca.Ca'
                                )
                        ->first();

        $sql_servico="SELECT * FROM reservas_alteracao_servico order by servico";
        $servicos=DB::connection(session('base'))->select($sql_servico);
        $servicosArr=[];
        foreach($servicos as $servico){
            $servicosArr[] =array(
                'id'    => $servico->Id,
                'servico'  => $servico->servico
            );
        }
        return view('projetos.editAlteracao',compact('alteracao','idProjetos','idAlteracao','servicosArr','dataForm')  );
    }

    public function editAlteracao1($idAlteracao, Request $request)
    {
        $resercaAlteracao = reservas_alteracao_projeto::find($idAlteracao);
        $resercaAlteracao->servico                  = $request->servico;
        $resercaAlteracao->Tipo                     = $request->Tipo;
        $resercaAlteracao->descricao                = $request->descricao;
        $resercaAlteracao->obs                      = $request->obs;
        $resercaAlteracao->solicitante              = $request->solicitante;
        $resercaAlteracao->status                   = $request->status;
        $resercaAlteracao->data                     = $request->data;
        $resercaAlteracao->validadeProposta         = $request->validadeProposta;

        $resercaAlteracao->save();

        // dd($resercaAlteracao);

        return null;
    }

    public function formEditAlteracaoCusto($idProjetos,$idAlteracao)
    {
        $alteracao = DB::connection(session('base'))->table('reservas_alteracao_custo')
                        ->leftJoin('reservas_alteracao_projeto','reservas_alteracao_projeto.Id','=','reservas_alteracao_custo.id_reserva_alteracao')
                        ->leftJoin('reservas','reservas.id','=','reservas_alteracao_projeto.id_reserva')
                        ->leftJoin('prod','prod.Id','=','reservas_alteracao_custo.cod_prod')
                        ->leftJoin('ca','ca.Cod','=','reservas.centro_custo')
                        ->where('reservas_alteracao_projeto.Id','=',$idAlteracao)
                        ->orderBy('reservas_alteracao_projeto.Id','DESC')
                        ->select(
                            'reservas_alteracao_custo.Id'
                            , 'reservas_alteracao_custo.id_reserva_alteracao'
                            , 'reservas_alteracao_custo.cod_prod'
                            , 'reservas_alteracao_custo.descricao'
                            , 'reservas_alteracao_custo.qtd'
                            , 'reservas_alteracao_custo.und'
                            , 'reservas_alteracao_custo.custo'
                            , 'reservas_alteracao_custo.custos_cub'
                            , 'reservas_alteracao_custo.data'
                            , 'reservas_alteracao_custo.markup'
                            , 'reservas_alteracao_custo.vlr_cobrar'
                            , 'reservas_alteracao_custo.cub_cobrar'
                            , 'reservas_alteracao_custo.gera_fatura'
                            , 'prod.descricao as produto'
                            )
                        ->first();

        $sql_produto="SELECT * FROM prod order by ddescricao";
        $produtos=DB::connection(session('base'))->select($sql_produto);
        $produtoArr=[];
        foreach($produtos as $produto){
            $produtosArr[] =array(
                'id'    => $produto->Id,
                'produto'  => $produto->descricao
            );
        }

        return view('projetos.editAlteracao',compact('alteracao','idProjetos','idAlteracao','servicosArr')  );
    }

    public function formListAllCusto($idAlteracao,$idReserva, Request $request ){
        $dataForm = $request->all();
        if(!array_key_exists('cliente', $dataForm)){$dataForm=array("cliente"=>'')+$dataForm;};
        if(!array_key_exists('centroCusto', $dataForm)){$dataForm=array("centroCusto"=>'')+$dataForm;};
        if(!array_key_exists('nr', $dataForm)){$dataForm=array("nr"=>'')+$dataForm;};
        if(!array_key_exists('Status', $dataForm)){$dataForm=array("Status"=>'')+$dataForm;};

        $sql="
            select
                reservas_alteracao_custo.Id as IdCusto
                ,reservas_alteracao_custo.id_reserva_alteracao as id_reserva_alteracao
                ,reservas_alteracao_custo.cod_prod as cod_prod
                ,reservas_alteracao_custo.qtd as qtd
                ,reservas_alteracao_custo.und as und
                ,reservas_alteracao_custo.custo as custo
                ,reservas_alteracao_custo.data as data
                ,reservas_alteracao_custo.hora
                ,coalesce(prod.descricao,reservas_alteracao_custo.descricao) as descricao
                ,reservas_alteracao_custo.markup
                ,reservas_alteracao_custo.imposto
                ,reservas_alteracao_custo.vlr_cobrar
                ,reservas_alteracao_custo.gera_fatura
                ,reservas_alteracao_custo.custos_cub
                ,cub.valor_cub
                ,prod.descricao
                ,reservas_alteracao_projeto.Id as Id_alteracao
                ,reservas_alteracao_projeto.id_reserva as Id_reserva
                ,reservas_alteracao_projeto.status as statusAlteracao


            from reservas_alteracao_custo
            left join prod on prod.Id = reservas_alteracao_custo.cod_prod
            LEFT JOIN reservas_alteracao_projeto ON reservas_alteracao_projeto.Id = reservas_alteracao_custo.id_reserva_alteracao
            LEFT JOIN cub ON cub.ano = year(reservas_alteracao_custo.DATA) AND cub.mes = month(reservas_alteracao_custo.DATA)
            where id_reserva_alteracao = $idAlteracao
        ";
        $custos = DB::connection(session('base'))->select($sql);

        // $custos = Helper::arrayPaginator($custos,$request,5);

        $reserva = DB::connection(session('base'))->table('reservas')
                        ->leftJoin('ca','ca.Cod','=','centro_custo')
                        ->where('id','=',$idReserva)->first();

        return view('projetos.listAllCusto' , compact('custos','reserva','idAlteracao','idReserva','dataForm'));
    }

    public function formEditCusto($idProjetos,$idAlteracao,$idCusto, Request $request)
    {
        $dataForm = $request->all();
        $custo = DB::connection(session('base'))->table('reservas_alteracao_custo')
                        ->leftJoin('reservas_alteracao_projeto','reservas_alteracao_projeto.id','=','reservas_alteracao_custo.id_reserva_alteracao')
                        ->leftJoin('reservas','reservas.id','=','reservas_alteracao_projeto.id_reserva')
                        ->leftJoin('ca','ca.Cod','=','reservas.centro_custo')
                        ->where('reservas_alteracao_custo.Id','=',$idCusto)
                        ->first();
        if($custo){$data=$custo->data;}else{$data = date('Y-m-d');};
        $data = explode('-',$data);
        $ano = $data[0];
        $mes = $data[1];

        $sql_prod="SELECT * FROM prod order by descricao";
        $produtos=DB::connection(session('base'))->select($sql_prod);
        $produtoArr=[];
        foreach($produtos as $produto){
            $produtoArr[] =array(
                'id'    => $produto->Id,
                'produto'  => $produto->descricao
            );
        }

        $sql_cub = "SELECT valor_cub FROM cub WHERE ano = $ano AND mes = $mes";
        $cubs = DB::connection(session('base'))->select($sql_cub);
        if(!$cubs){
            $sql_cub = "SELECT valor_cub FROM cub order by ano desc ,mes desc limit 1";
            $cubs = DB::connection(session('base'))->select($sql_cub);
        }
        $cubArr=[];
        foreach($cubs as $cub){
            $cubArr[] =array(
                'valor_cub'  => $cub->valor_cub
            );
        }

        $sql="
            select
                reservas_alteracao_custo.Id as IdCusto
                ,reservas_alteracao_custo.id_reserva_alteracao as id_reserva_alteracao
                ,reservas_alteracao_custo.cod_prod as cod_prod
                ,reservas_alteracao_custo.qtd as qtd
                ,reservas_alteracao_custo.und as und
                ,reservas_alteracao_custo.custo as custo
                ,reservas_alteracao_custo.data as data
                ,reservas_alteracao_custo.hora
                ,coalesce(prod.descricao,reservas_alteracao_custo.descricao) as descricao
                ,reservas_alteracao_custo.markup
                ,reservas_alteracao_custo.vlr_cobrar
                ,reservas_alteracao_custo.gera_fatura
                ,reservas_alteracao_custo.custos_cub
                ,cub.valor_cub
                ,prod.descricao
                ,reservas_alteracao_projeto.Id as Id_alteracao
                ,reservas_alteracao_projeto.id_reserva as Id_reserva
                ,reservas_alteracao_projeto.status as statusAlteracao
                ,reservas_alteracao_projeto.servico
                ,ca.Ca
                ,reservas.no_apto

            from reservas_alteracao_custo
            left join prod on prod.Id = reservas_alteracao_custo.cod_prod
            LEFT JOIN reservas_alteracao_projeto ON reservas_alteracao_projeto.Id = reservas_alteracao_custo.id_reserva_alteracao
            LEFT JOIN reservas ON reservas.Id = reservas_alteracao_projeto.id_reserva
            LEFT JOIN ca ON ca.Cod = reservas.centro_custo
            LEFT JOIN cub ON cub.ano = year(reservas_alteracao_custo.DATA) AND cub.mes = month(reservas_alteracao_custo.DATA)
            where id_reserva_alteracao = $idAlteracao
        ";
        $custos = DB::connection(session('base'))->select($sql);

        return view('projetos.editCusto',compact('custo','idProjetos','idAlteracao','idCusto','produtoArr','cubArr','dataForm','custos')  );
    }

    public function novoCusto($idProjetos,$idAlteracao, Request $request)
    {
        $dataForm = $request->all();

        $ano = date('Y');
        $mes = date('m');

        $sql_prod="SELECT * FROM prod order by descricao";
        $produtos=DB::connection(session('base'))->select($sql_prod);
        $produtoArr=[];
        foreach($produtos as $produto){
            $produtoArr[] =array(
                'id'    => $produto->Id,
                'produto'  => $produto->descricao
            );
        }

        $sql_cub = "SELECT valor_cub, ano, mes FROM cub order by ano desc, mes desc limit 1";
        $cubs = DB::connection(session('base'))->select($sql_cub);
        $cubArr=[];
        foreach($cubs as $cub){
            $cubArr[] =array(
                'valor_cub'  => $cub->valor_cub
                ,'ano_cub'  => $cub->ano
                ,'mes_cub'  => $cub->mes
            );
        }
        // dd($cubArr, $sql_cub);
        $sqlProjeto = "
            select
                reservas_alteracao_projeto.servico
                ,ca.Ca
                ,reservas.no_apto

            from reservas_alteracao_projeto
            LEFT JOIN reservas ON reservas.Id = reservas_alteracao_projeto.id_reserva
            LEFT JOIN ca ON ca.Cod = reservas.centro_custo
            where reservas_alteracao_projeto.Id = $idAlteracao
        ";

        $Projeto = DB::connection(session('base'))->select($sqlProjeto);

        $sql="
            select
                reservas_alteracao_custo.Id as IdCusto
                ,reservas_alteracao_custo.id_reserva_alteracao as id_reserva_alteracao
                ,reservas_alteracao_custo.cod_prod as cod_prod
                ,reservas_alteracao_custo.qtd as qtd
                ,reservas_alteracao_custo.und as und
                ,reservas_alteracao_custo.custo as custo
                ,reservas_alteracao_custo.data as data
                ,reservas_alteracao_custo.hora
                ,coalesce(prod.descricao,reservas_alteracao_custo.descricao) as descricao
                ,reservas_alteracao_custo.markup
                ,reservas_alteracao_custo.vlr_cobrar
                ,reservas_alteracao_custo.gera_fatura
                ,reservas_alteracao_custo.custos_cub
                ,cub.valor_cub
                ,prod.descricao
                ,reservas_alteracao_projeto.Id as Id_alteracao
                ,reservas_alteracao_projeto.id_reserva as Id_reserva
                ,reservas_alteracao_projeto.status as statusAlteracao
                ,reservas_alteracao_projeto.servico
                ,ca.Ca
                ,reservas.no_apto

            from reservas_alteracao_custo
            left join prod on prod.Id = reservas_alteracao_custo.cod_prod
            LEFT JOIN reservas_alteracao_projeto ON reservas_alteracao_projeto.Id = reservas_alteracao_custo.id_reserva_alteracao
            LEFT JOIN reservas ON reservas.Id = reservas_alteracao_projeto.id_reserva
            LEFT JOIN ca ON ca.Cod = reservas.centro_custo
            LEFT JOIN cub ON cub.ano = year(reservas_alteracao_custo.DATA) AND cub.mes = month(reservas_alteracao_custo.DATA)
            where id_reserva_alteracao = $idAlteracao
        ";
        $custos = DB::connection(session('base'))->select($sql);


        return view('projetos.addCusto',compact('idAlteracao','idProjetos','produtoArr','cubArr','dataForm','custos','Projeto'));
    }

    public function alteraCusto($idCusto, Request $request)
    {
        try{

            DB::connection(session('base'))->table('reservas_alteracao_custo')
                ->where('Id',$idCusto)
                ->update([
                    'cod_prod'     => $request->produto,
                    'qtd'          => $request->qtd,
                    'und'          => $request->und,
                    'custo'        => $request->total,
                    'custos_cub'   => $request->custos_cub,
                    'data'         => $request->data,
                    'descricao'    => $request->descricao,
                    'descricao'    => $request->descricao,
                    'gera_fatura'  => 'N'
                ]);

            }catch(\Exception $e){
                return response()->json($e);
            }
            return response()->json('success');
        }

    public function incluirCusto(Request $request)
    {
        $markup = 0;
        $imposto = 0;
        try{
            $reservas_alteracao_custo = new reservas_alteracao_custo([
                "cod_prod"			    => $request->produto
                ,"descricao"            => $request->descricao
                ,"data"                 => $request->data
                ,"qtd"			        => $request->qtd
                ,"und"				    => $request->und
                ,"custo"			    => $request->total
                ,"custos_cub"		    => $request->custos_cub
                ,"id_reserva_alteracao" => $request->idAlteracao
                ,"markup"               => $markup
                ,"imposto"              => $imposto
            ]);

            $reservas_alteracao_custo->save();

        }catch(\Exception $e){
            return response()->json($e);
        }
        return response()->json('success');
    }

    public function atualizaBDI($id_altercaco,Request $request){
        if($request->markup==0.00 || $request->markup==''){
            $sql = "UPDATE reservas_alteracao_custo
                        SET markup = $request->markup
                            ,vlr_cobrar = custo
                            ,cub_cobrar = custos_cub
                    WHERE Id = $id_altercaco";
        }else{
            $sql = "UPDATE reservas_alteracao_custo
                        SET markup = $request->markup
                            ,vlr_cobrar = custo * (1+($request->markup/100))
                            ,cub_cobrar = custos_cub * (1+($request->markup/100))
                    WHERE Id = $id_altercaco";
        }
        DB::connection(session('base'))->select($sql);
    }
    public function atualizaImposto($id_altercaco,Request $request){
        if($request->imposto==0.00 || $request->imposto==''){
            $sql = "UPDATE reservas_alteracao_custo
                        SET imposto = $request->imposto
                            ,vlr_cobrar = custo
                            ,cub_cobrar = custos_cub
                    WHERE Id = $id_altercaco";
        }else{
            $taxa =  (100-($request->imposto))/100;
            $sql = "UPDATE reservas_alteracao_custo
                        SET imposto = $request->imposto
                            ,vlr_cobrar = (custo * (1+($request->markup/100)))/$taxa
                            ,cub_cobrar = (custos_cub * (1+($request->markup/100)))/$taxa
                    WHERE Id = $id_altercaco";
        }
        DB::connection(session('base'))->select($sql);
    }

    public function atualizaCobraCli($id_altercaco,Request $request){
        if($request->markup==0.00 || $request->markup==''){
            $sql = "UPDATE reservas_alteracao_custo
                        SET gera_fatura =  '$request->gera_fatura'
                            ,markup = $request->markup
                            ,vlr_cobrar = custo
                            ,cub_cobrar = custos_cub
                    WHERE Id = $id_altercaco";
        }else{
            $taxa =  (100-($request->imposto))/100;
            $markup = $request->markup;

            $sql = "UPDATE reservas_alteracao_custo
                        SET gera_fatura =  '$request->gera_fatura'
                            ,markup = $request->markup
                            ,imposto = $request->imposto
                            ,vlr_cobrar = (custo * (1+($markup/100)))/$taxa
                            ,cub_cobrar = (custos_cub * (1+($markup/100)))/$taxa
                    WHERE Id = $id_altercaco";
        }

        DB::connection(session('base'))->select($sql);
    }

    public function atualizaStatus($id_altercaco,Request $request){
        $sql = "UPDATE reservas_alteracao_projeto
                    SET status =  '$request->status'
                WHERE Id = $id_altercaco";
        DB::connection(session('base'))->select($sql);
        $dados =[];
        $dados = array(
            'status'    =>$request->status
            ,'orcamento'=>$id_altercaco
        );
        return response()->json($dados);
    }

    public function email(Request $request)
    {
        $usuario = Auth::user()->usuario;
        $status = $request->status;
        $orcamento = $request->orcamento;
        $unidade = reservas_alteracao_projeto::leftJoin('reservas','reservas.Id','reservas_alteracao_projeto.id_reserva')
                                ->leftJoin('cli','cli.Cod','reservas.cod_cli')
                                ->leftJoin('ca','ca.Cod','reservas.centro_custo')
                                ->where('reservas_alteracao_projeto.Id',$orcamento)
                                ->select([
                                    'reservas.no_apto'
                                    ,'ca.Ca'
                                    ,'cli.Razao'
                                    ,'servico'
                                ])
                                ->first();
        $mail = explode(';',$request->email);
        $nome = explode(';',$request->nome);
        foreach($mail as $key => $email)
        {
            $data=array(
                'email'          => $email
                ,'name'          => $nome[$key]
                ,'status'        => $status
                ,'orcamento'     => $orcamento
                ,'no_apto'       => $unidade->no_apto
                ,'empreendimento'=> $unidade->Ca
                ,'cliente'       => $unidade->Razao
                ,'servico'       => $unidade->servico
                ,'usuario'       => $usuario
            );

            Helper::env_email($data);
        }
    }


    public function atualizaGeraFinanceiro($id_altercaco,Request $request){
        $sql = "UPDATE reservas_alteracao_projeto
                    SET geraFinanceiro =  '$request->geraFinanceiro'
                WHERE Id = $id_altercaco";
        DB::connection(session('base'))->select($sql);
    }

    public function orcamentoPdf($id_altercaco)
    {
        $sqlAlteracao="
            SELECT
                alteracao.id AS idAlteracao
                ,cli.Razao
                ,cli.Ender
                ,cli.Bairro
                ,cli.Mun
                ,cli.Uf
                ,cli.Cep
                ,cli.Cnpj
                ,ca.Ca
                ,reservas.no_apto
                ,reservas.Desc_apto
                ,alteracao.tipo
                ,alteracao.status
                ,alteracao.servico
                ,alteracao.obs
                ,alteracao.solicitante
                ,alteracao.`data` AS dataAlteracao
                ,Ca.cep         as caCep
                ,Ca.endereco    as caEndereco
                ,Ca.bairro      as caBairro
                ,Ca.cidade      as caCidade
                ,Ca.uf          as caUf
                ,coalesce(validadeProposta,7) validadeProposta
            FROM reservas
            LEFT JOIN reservas_alteracao_projeto AS alteracao ON alteracao.id_reserva = reservas.Id
            LEFT JOIN ca ON ca.Cod = reservas.centro_custo
            LEFT JOIN cli ON cli.Cod = reservas.cod_cli
            WHERE alteracao.Id = $id_altercaco
        ";
        $alteracao = DB::connection(session('base'))->select($sqlAlteracao);

        $produto = DB::connection(session('base'))->table('reservas_alteracao_custo')->where('id_reserva_alteracao','=',$id_altercaco)->get();
        $total = DB::connection(session('base'))->select("SELECT SUM(vlr_cobrar) AS vlr_cobrar, sum(cub_cobrar) AS cub_cobrar FROM reservas_alteracao_custo WHERE id_reserva_alteracao = $id_altercaco AND gera_fatura = 'S'");
        $empresa = DB::connection(session('base'))->table('empresa')->first();
        $obs =($alteracao[0]->obs);
        $fileName = 'orcamento.pdf';
        $mpdf = new \Mpdf\Mpdf([
            'format' => 'A4',
            'margin_left'   => 15,
            'margin_rigth'  => 10,
            'margin_top'    => 5,
            'margin_bottom' => 5,
            'margin_header' => 5,
            'margin_footer' => 5
        ]);

        $html = view('projetos.orcamentoPdf',compact('alteracao','produto','empresa','total','obs'));
        $html->render();
        $mpdf->SetHTMLFooter('<hr>
                                <div style="text-align: right; font-size: 10px;;">
                                    {DATE j/m/Y} | {PAGENO}/{nbpg}
                                </div>
                            ');
        $mpdf->AddPage('P');
        $mpdf->WriteHTML($html);
        $mpdf->Output($fileName, 'I');

    }
    public function cobrancaPdf($codCli)
    {
        $sql=("
                SELECT
                    ca.Cod
                    ,ca.Ca
                    ,cli.Cod as codCli
                    ,cli.Razao
                    ,reservas_alteracao_projeto.Id AS orcamento
                    ,reservas.no_apto
                    ,reservas_alteracao_projeto.Tipo
                    ,reservas_alteracao_projeto.status
                    ,geraFinanceiro
                    ,Ca.cep         as caCep
                    ,Ca.endereco    as caEndereco
                    ,Ca.bairro      as caBairro
                    ,Ca.cidade      as caCidade
                    ,Ca.uf          as caUf
                    ,cli.Razao
                    ,cli.Ender
                    ,cli.Bairro
                    ,cli.Mun
                    ,cli.Uf
                    ,cli.Cep
                    ,cli.Cnpj
                    ,reservas_alteracao_projeto.descricao
                    ,reservas_alteracao_projeto.obs
                    ,sum(case
                            WHEN tipo = 'Crédito' THEN reservas_alteracao_custo.vlr_cobrar *-1
                            ELSE reservas_alteracao_custo.vlr_cobrar
                        END ) custo
                    ,sum(case
                            WHEN tipo = 'Crédito' THEN reservas_alteracao_custo.cub_cobrar *-1
                            ELSE reservas_alteracao_custo.cub_cobrar
                        END ) custos_cub



                FROM reservas_alteracao_projeto
                LEFT JOIN reservas_alteracao_custo ON reservas_alteracao_custo.id_reserva_alteracao = reservas_alteracao_projeto.Id
                LEFT JOIN reservas ON reservas.Id = reservas_alteracao_projeto.id_reserva
                LEFT JOIN ca ON ca.Cod = reservas.centro_custo
                LEFT JOIN cli ON cli.Cod = reservas.cod_cli

                WHERE reservas.cod_cli = $codCli
                AND cobranca_gerada = 'N'
                and geraFinanceiro = 'S'
                AND gera_fatura = 'S'
                AND reservas_alteracao_projeto.status in ('Concluído','Financeiro')

                GROUP BY
                    ca.Cod
                    ,ca.Ca
                    ,cli.Cod
                    ,cli.Razao
                    ,reservas.no_apto
                    ,reservas_alteracao_projeto.Tipo
                    ,reservas_alteracao_projeto.status
                    ,reservas_alteracao_projeto.Id
                    ,geraFinanceiro
                    ,Ca.cep
                    ,Ca.endereco
                    ,Ca.bairro
                    ,Ca.cidade
                    ,Ca.uf
                    ,cli.Razao
                    ,cli.Ender
                    ,cli.Bairro
                    ,cli.Mun
                    ,cli.Uf
                    ,cli.Cep
                    ,cli.Cnpj
                    ,reservas_alteracao_projeto.descricao
                    ,reservas_alteracao_projeto.obs

            "
        );

        $alteracao = DB::connection(session('base'))->select($sql);
        $empresa = DB::connection(session('base'))->table('empresa')->first();

        $fileName = 'cobranca.pdf';
        $mpdf = new \Mpdf\Mpdf([
            'format' => 'A4',
            'margin_left'   => 15,
            'margin_rigth'  => 10,
            'margin_top'    => 5,
            'margin_bottom' => 15,
            'margin_header' => 5,
            'margin_footer' => 5
        ]);

        $html = view('projetos.cobrancaPdf',compact('alteracao','empresa'));
        $html->render();
        $mpdf->SetHTMLFooter('<hr>
                                <div style="text-align: right; font-size: 10px;;">
                                    {DATE j/m/Y} | {PAGENO}/{nbpg}
                                </div>
                            ');
        $mpdf->AddPage('P');
        $mpdf->WriteHTML($html);
        $mpdf->Output($fileName, 'I');

    }

    public function atualizaCard(Request $request)
    {
        $return_arr 	= array();

        $sql = "
            SELECT
                count(reservas_alteracao_projeto.id) qtd
                ,reservas_alteracao_projeto.status
            FROM reservas_alteracao_projeto
            LEFT JOIN reservas ON reservas.Id = reservas_alteracao_projeto.id_reserva
            LEFT JOIN ca ON ca.Cod = reservas.centro_custo
            LEFT JOIN cli ON cli.Cod = reservas.cod_cli

            WHERE reservas_alteracao_projeto.status not in ('Financeiro','Concluído')
            group by reservas_alteracao_projeto.status
        ";
        $y = DB::connection(session('base'))->select( $sql);
        foreach($y as $row) {
            $return_arr[] =array(
                "status"=>$row->status
                ,"qtd"=>$row->qtd
            );
        };

        $sql = "
            SELECT
                count(reservas_alteracao_projeto.id) qtd
                ,reservas_alteracao_projeto.status
            FROM reservas_alteracao_projeto
            LEFT JOIN reservas ON reservas.Id = reservas_alteracao_projeto.id_reserva
            LEFT JOIN ca ON ca.Cod = reservas.centro_custo
            LEFT JOIN cli ON cli.Cod = reservas.cod_cli

            WHERE reservas_alteracao_projeto.cobranca_gerada = 'N' AND reservas_alteracao_projeto.status in ('Financeiro')
            group by reservas_alteracao_projeto.status
        ";
        $y = DB::connection(session('base'))->select( $sql);
        foreach($y as $row) {
            $return_arr[] =array(
                "status"=>$row->status
                ,"qtd"=>$row->qtd
            );
        };

        $sql = "
            SELECT
                count(reservas_alteracao_projeto.id) qtd
                ,reservas_alteracao_projeto.status
            FROM reservas_alteracao_projeto
            LEFT JOIN reservas ON reservas.Id = reservas_alteracao_projeto.id_reserva
            LEFT JOIN ca ON ca.Cod = reservas.centro_custo
            LEFT JOIN cli ON cli.Cod = reservas.cod_cli

            WHERE reservas_alteracao_projeto.cobranca_gerada = 'N'
            AND reservas_alteracao_projeto.status = 'Concluído'
            AND reservas_alteracao_projeto.Tipo NOT IN ('Bonificacao')
            group by reservas_alteracao_projeto.status
        ";

        $y = DB::connection(session('base'))->select( $sql);
        foreach($y as $row) {
            $return_arr[] =array(
                "status"=>$row->status
                ,"qtd"=>$row->qtd
            );

        };
        return response($return_arr);
    }

    public function custoDestroy(reservas_alteracao_custo $custo, request $request )
    {
        $dataForm = $request->all();
        $idAlteracao = $dataForm['id_reserva_alteracao'];
        $idReserva = $dataForm['Id_reserva'];
        $idCusto = $dataForm['id_reserva_alteracao_custo'];

        $sql = "DELETE from reservas_alteracao_custo WHERE Id = $idCusto";
        DB::delete($sql);

        $sql="
            select
                reservas_alteracao_custo.Id as IdCusto
                ,reservas_alteracao_custo.id_reserva_alteracao as id_reserva_alteracao
                ,reservas_alteracao_custo.cod_prod as cod_prod
                ,reservas_alteracao_custo.qtd as qtd
                ,reservas_alteracao_custo.und as und
                ,reservas_alteracao_custo.custo as custo
                ,reservas_alteracao_custo.data as data
                ,reservas_alteracao_custo.hora
                ,coalesce(prod.descricao,reservas_alteracao_custo.descricao) as descricao
                ,reservas_alteracao_custo.markup
                ,reservas_alteracao_custo.vlr_cobrar
                ,reservas_alteracao_custo.gera_fatura
                ,reservas_alteracao_custo.custos_cub
                ,reservas_alteracao_custo.imposto
                ,cub.valor_cub
                ,prod.descricao
                ,reservas_alteracao_projeto.Id as Id_alteracao
                ,reservas_alteracao_projeto.id_reserva as Id_reserva
                ,reservas_alteracao_projeto.status as statusAlteracao

            from reservas_alteracao_custo
            left join prod on prod.Id = reservas_alteracao_custo.cod_prod
            LEFT JOIN reservas_alteracao_projeto ON reservas_alteracao_projeto.Id = reservas_alteracao_custo.id_reserva_alteracao
            LEFT JOIN cub ON cub.ano = year(reservas_alteracao_custo.DATA) AND cub.mes = month(reservas_alteracao_custo.DATA)
            where id_reserva_alteracao = $idAlteracao
        ";
        $custos = DB::connection(session('base'))->select($sql);

        $reserva = DB::connection(session('base'))->table('reservas')
                        ->leftJoin('ca','ca.Cod','=','centro_custo')
                        ->where('id','=',$idReserva)->first();

        return view('projetos.listAllCusto' , compact('custos','reserva','idAlteracao','idReserva','dataForm'));
    }

    public function orcamentoAnexo($id_altercaco,$codCa, Request $request){
        $anexos = DB::connection(session('base'))->table('reservas')
                    ->leftjoin('reservas_alteracao_projeto','reservas_alteracao_projeto.id_reserva','=','reservas.Id')
                    ->leftjoin('reservas_alteracao_anexo','reservas_alteracao_anexo.id_reserva_alteracao','=','reservas_alteracao_projeto.Id')
                    ->leftjoin('ca','ca.Cod','=','reservas.centro_custo')
                    ->where('reservas_alteracao_projeto.Id','=',$id_altercaco)
                    ->get([
                        'reservas_alteracao_anexo.descricao'
                        , 'anexo'
                        , 'Tipo'
                        , 'id_reserva'
                        , 'DATA'
                        , 'hora'
                        , 'servico'
                        , 'reservas.centro_custo'
                        , 'no_apto'
                        , 'reservas_alteracao_projeto.Id AS idAlteracao'
                        , 'reservas_alteracao_projeto.servico'
                        , 'ca.Ca'
                        , DB::raw('ifnull(reservas_alteracao_anexo.Id,0) as idAnexo')
                        , 'Desc_apto'
                    ]);
        $centro_custo = $anexos[0]->centro_custo;
        $no_apto = $anexos[0]->no_apto;
        $idAlteracao = $anexos[0]->idAlteracao;
        $idAnexo = $anexos[0]->idAnexo;

        $nomeAnexo = $centro_custo.'_'.$no_apto.'_'.$idAlteracao;
        $nomeAnexo = str_replace('/','_',$nomeAnexo);
        return view('projetos.orcamentoAnexo', compact('anexos','nomeAnexo') );
    }

    public function upload(request $request ){
        $nome = $request->nomeArquivo;
        $id_reserva_alteracao = $request->idAlteracao;
        $codCa = $request->codCa;
        $idAnexo = DB::connection(session('base'))->select("SELECT coalesce(max(Id),1)+1 AS Id FROM reservas_alteracao_anexo ");
        $idAnexo = $idAnexo[0]->Id;

        $extensao = $request->file('arquivo')->guessExtension();
        $nomeAnexo = $request->nomeAnexo.'_'.$idAnexo.'.'.$extensao;

        $anexo = new reservas_alteracao_anexo([
            "id_reserva_alteracao"  =>$id_reserva_alteracao
            ,"descricao"            =>$nome
            ,"anexo"                =>$nomeAnexo
        ]);
        $anexo->save();
        $request->file('arquivo')->storeAs('arquivos',$nomeAnexo);
        return redirect()->route('projetos.orcamentoAnexo',['id_altercaco' =>  $id_reserva_alteracao,'codCa'=>$codCa]);
    }

    public function destroyAnexo(reservas_alteracao_anexo $idAnexo, request  $request)
    {
        $nomeAnexo = $request->nomeAnexo;
        $id_reserva_alteracao = $request->idAlteracao;
        $codCa = $request->codCa;

        if( $idAnexo->delete() ){
            // Storage::delete([$nomeAnexo]);
        };

        return redirect()->route('projetos.orcamentoAnexo',['id_altercaco' =>  $id_reserva_alteracao,'codCa'=>$codCa]);
    }

    public function copiar(request $request){
        $nrAlteracao = $request->nrAlteracao;
        $data = date('Y-m-d');
        $updated_at = date('Y-m-d H:i:s');
        $created_at = date('Y-m-d H:i:s');
        $status = 'Orçamento';
        $id_reserva = $request->idProjeto;
        $cobranca_gerada = 'N';

        $sql = "SELECT Tipo, hora, descricao,  servico, obs, usuario, data_conclusao, solicitante,  hora_agendamento, geraFinanceiro, validadeProposta FROM reservas_alteracao_projeto WHERE Id = $nrAlteracao";
        $alteracoes=DB::connection(session('base'))->select($sql);

        foreach($alteracoes as $alteracao){
            $Tipo             = $alteracao->Tipo;
            $id_reserva       = $id_reserva;
            $data             = $data;
            $hora             = $alteracao->hora;
            $descricao        = $alteracao->descricao;
            $status           = $status;
            $servico          = $alteracao->servico;
            $obs              = $alteracao->obs;
            $usuario          = $alteracao->usuario;
            $data_conclusao   = $alteracao->data_conclusao;
            $solicitante      = $alteracao->solicitante;
            $cobranca_gerada  = $cobranca_gerada;
            $hora_agendamento = $alteracao->hora_agendamento;
            $geraFinanceiro   = $alteracao->geraFinanceiro;
            $validadeProposta = $alteracao->validadeProposta;
        };

        $reservas_alteracao_projeto = new reservas_alteracao_projeto([
            "Tipo"              => $Tipo
            , "id_reserva"      => $id_reserva
            , "data"            => $data
            , "hora"            => $hora
            , "descricao"       => $descricao
            , "status"          => $status
            , "servico"         => $servico
            , "obs"             => $obs
            , "usuario"         => $usuario
            , "data_conclusao"  => $data_conclusao
            , "solicitante"     => $solicitante
            , "cobranca_gerada" => $cobranca_gerada
            , "hora_agendamento"=> $hora_agendamento
            , "geraFinanceiro"  => $geraFinanceiro
            , "validadeProposta"=> $validadeProposta

        ]);

        $reservas_alteracao_projeto->save();
        $id_reserva_alteracao = $reservas_alteracao_projeto->Id;

        $sql = "
            INSERT INTO reservas_alteracao_custo (id_reserva_alteracao, cod_prod, descricao, qtd, und, custo, custos_cub, `data`, markup, vlr_cobrar, cub_cobrar, gera_fatura, hora, updated_at, created_at)
            SELECT $id_reserva_alteracao, cod_prod, descricao, qtd, und, custo, custos_cub,'$data', markup, vlr_cobrar, cub_cobrar, gera_fatura, hora, '$updated_at', '$created_at' FROM reservas_alteracao_custo WHERE id_reserva_alteracao = $nrAlteracao
        ";
        DB::insert($sql);
        return response()->json('success');
    }

    public function copiarCusto(request $request){
        $nrAlteracao            = $request->nrAlteracao;
        $id_reserva_alteracao   = $request->idAlteracao;
        $data = date('Y-m-d');
        $updated_at = date('Y-m-d H:i:s');
        $created_at = date('Y-m-d H:i:s');

        $sql = "
            INSERT INTO reservas_alteracao_custo (id_reserva_alteracao, cod_prod, descricao, qtd, und, custo, custos_cub, `data`, markup, vlr_cobrar, cub_cobrar, gera_fatura, hora, updated_at, created_at)
            SELECT $id_reserva_alteracao, cod_prod, descricao, qtd, und, custo, custos_cub,'$data', markup, vlr_cobrar, cub_cobrar, gera_fatura, hora, '$updated_at', '$created_at' FROM reservas_alteracao_custo WHERE id_reserva_alteracao = $nrAlteracao
        ";
        DB::insert($sql);
        return response()->json('success');
    }


    public function destroyAlteraco(reservas_alteracao_projeto $idAlteracao, request  $request)
    {
        $idAlteracao->delete();
        $projeto = $request->projeto;
        return redirect()->route('projetos.formListAlteracaoApto',['idProjeto' =>  $projeto]);
    }

    public function listServicosObras(){
        $cc = ca::whereBetween('Cod',['2000','2999'])->orderBy('Cod')->get();
        $servico = reservas_aleteracao_servico::orderBy('servico')->get(['Id','servico']);
        return view('projetos.listServicoObra',compact('cc','servico'));

    }

    public function servicosObra(Request $request)
    {
        // DB::connection()->enableQueryLog();
        $filtros=[];
        $origem = $request->origem;

        if($request->get('empreendimento')){
            $filtros[] = ['ca.Cod', '=', $request->get('empreendimento')];
        };
        if($request->get('servico')){
            $filtros[] = ['reservas_alteracao_projeto.servico','=',$request->get('servico')];
        };
        if($request->get('unidade')){
            $filtros[] = ['reservas.no_apto', '=', $request->get('unidade')];
        };

        $alteracao = reservas_alteracao_projeto::leftJoin('reservas','reservas.Id','reservas_alteracao_projeto.id_reserva')
                                                ->leftJoin('ca','ca.Cod','reservas.centro_custo')
                                                ->leftJoin('cli','cli.Cod','reservas.cod_cli')
                                                ->where($filtros)
                                                ->whereIn('reservas_alteracao_projeto.status',$request->get('status'))
                                                ->orderBy('Ca')
                                                ->orderBy('no_apto')
                                                ->orderBy('servico')
                                                ->get([
                                                    'reservas_alteracao_projeto.Id'
                                                    ,'reservas.no_apto'
                                                    , (DB::raw("left(cli.Razao,20) AS cliente"))
                                                    ,'reservas_alteracao_projeto.Tipo'
                                                    ,'ca.Ca'
                                                    ,'Ca.Cod as CodCa'
                                                    ,'reservas_alteracao_projeto.servico'
                                                    ,'reservas_alteracao_projeto.descricao'
                                                    ,'reservas_alteracao_projeto.obs'
                                                    ,'reservas_alteracao_projeto.status'
                                                    ,(DB::raw("(SELECT sum(vlr_cobrar)  FROM reservas_alteracao_custo WHERE id_reserva_alteracao = reservas_alteracao_projeto.id AND gera_fatura = 'S') AS vlr_alteracao"))
                                                    ,'cobranca_gerada'
                                                ]);
        // $queries = DB::getQueryLog();
        // dd($queries);

        if($origem=='listar'){
            return response()->json($alteracao);
        }
    }

    public function listServicosObrasPdf(Request $request)
    {
        $filtros=[];

        $origem = $request->origem;

        if($request->get('cc')){
            $filtros[] = ['ca.Cod', '=', $request->get('cc')];
        };
        if($request->get('servico')){
            $filtros[] = ['reservas_alteracao_projeto.servico','=',$request->get('servico')];
        };
        if($request->get('unidade')){
            $filtros[] = ['reservas.no_apto', '=', $request->get('unidade')];
        };

        $alteracao = reservas_alteracao_projeto::leftJoin('reservas','reservas.Id','reservas_alteracao_projeto.id_reserva')
                                                ->leftJoin('ca','ca.Cod','reservas.centro_custo')
                                                ->leftJoin('cli','cli.Cod','reservas.cod_cli')
                                                ->where($filtros)
                                                ->whereIn('reservas_alteracao_projeto.status',$request->get('status'))
                                                ->orderBy('Ca')
                                                ->orderBy('no_apto')
                                                ->orderBy('servico')
                                                ->get([
                                                    'reservas_alteracao_projeto.Id'
                                                    ,'reservas.no_apto'
                                                    , (DB::raw("left(cli.Razao,20) AS cliente"))
                                                    ,'reservas_alteracao_projeto.Tipo'
                                                    ,'ca.Ca'
                                                    ,'Ca.Cod as CodCa'
                                                    ,'reservas_alteracao_projeto.servico'
                                                    ,'reservas_alteracao_projeto.descricao'
                                                    ,'reservas_alteracao_projeto.obs'
                                                    ,'reservas_alteracao_projeto.status'
                                                    ,(DB::raw("(SELECT sum(vlr_cobrar)  FROM reservas_alteracao_custo WHERE id_reserva_alteracao = reservas_alteracao_projeto.id AND gera_fatura = 'S') AS vlr_alteracao"))
                                                    ,'cobranca_gerada'
                                                ]);


        $empresa = DB::connection(session('base'))->table('empresa')->first();
        $fileName = 'listaServicos.Pdf';
        $mpdf = new \Mpdf\Mpdf([
            'format' => 'A4',
            'margin_left'   => 15,
            'margin_rigth'  => 10,
            'margin_top'    => 10,
            'margin_bottom' => 15,
            'margin_header' => 0,
            'margin_footer' => 5
        ]);
        $html = view('projetos.listaServicoObraPdf',compact('alteracao','empresa'));
        $html->render();
        $mpdf->AddPage('P');
        $mpdf->SetHTMLFooter('<hr>
        <table width="100%">
        <tr>
        <td width="33%">{DATE j-m-Y}</td>
        <td width="33%" style="text-align: right;"></td>
        <td width="33%" align="center">{PAGENO}/{nbpg}</td>
        </tr>
        </table>');
        $mpdf->WriteHTML($html);
        // dd( $html );
        $mpdf->Output($fileName, 'I');
    }

    public function diario()
    {
        $cc = ca::whereBetween('Cod',['2000','2999'])->orderBy('Cod')->get();
        return view('projetos.listAllDiario',compact('cc'));
    }

    public function listaDiario(Request $request)
    {
        $cod_cc = $request->cc;
        $no_apto = $request->apto;
        $diario = diarioObra::where('cod_cc','=',$cod_cc)->where('no_apto','=',$no_apto)->get();
        return response()->json($diario);
    }

    public function formListFinanceiroApto(Request $request)
    {
        $aptos = reservas::leftJoin('cli','cli.Cod','reservas.cod_cli')
                        ->leftJoin('ca','ca.Cod','reservas.centro_custo')
                        ->where('centro_custo',$request->empreendimento)
                        ->where('cod_cli',$request->cliente_id)
                        ->where('Status','Vendido')
                        ->get([
                            'reservas.Id'
                            ,'reservas.grupo_id'
                            ,'centro_custo'
                            ,'no_apto'
                            ,'Desc_apto'
                            ,'vl_negociado'
                            ,'vlrPermuta'
                            ,'cod_cli'
                            ,'Vlr_comissao'
                            ,'cli.Razao'
                            ,'ca.Ca'
                            ,DB::raw("(SELECT count(*) FROM fluxo WHERE id_reserva = coalesce(grupo_id,Id)) as financeiro")
                        ]);
        return view('projetos.listAllFinanceiroApto',compact('aptos'));
    }
    public function gravaGrupo(Request $request)
    {
        foreach($request->dados as $item)
        {
            $id = $item['id'];
            $grupo_id = $item['grupo_id'];
            $reserva = reservas::find($id);
            $reserva->grupo_id = $grupo_id;
            $reserva->save();
        }
    }
    public function formFinanceiroApto($cod_cli,$centro_custo,$grupo_id,$reserva_id)
    {
        $empreendimento = ca::where('Cod',$centro_custo)->first(['Ca'])->Ca;
        $cliente = clientes::where('Cod',$cod_cli)->first(['Razao'])->Razao;
        $cubs = cub::orderby('ano','desc')->orderby('mes','desc')->first();

        $dadosReserva = reservas::where('Id',$reserva_id)->first();
        $unidade = $dadosReserva->no_apto;
        $moeda = moeda::find($dadosReserva->moeda_id);
        if(!$moeda){
            $moeda = moeda::first();
        }

        $moedaPtax = moeda_ptax::where('moeda_id',$moeda->id)->orderBy('ano','desc')->orderBy('mes','desc')->first();

        $sql_desp = "SELECT Cod, ltrim(rtrim(Conta)) Conta FROM conta WHERE Credito=-1 and Conta LIKE '%rece%' AND Conta NOT LIKE '%jur%' order by Conta";
        $nomeContas = DB::connection(session('base'))->select($sql_desp);
        $Contas = [];
        foreach ($nomeContas as $nomeConta) {
            $Contas[] = array(
                'Cod'    => $nomeConta->Cod,
                'Conta'  => strtoupper($nomeConta->Conta)
            );
        }
        $ContasDebito = DB::connection(session('base'))->select("SELECT Cod, UPPER(TRIM(Conta)) Conta FROM conta WHERE Debito = -1 OR Cod = 104 ORDER BY Conta");

        $NumNf = DB::connection(session('base'))->select("SELECT NumNf FROM serie WHERE Cod = 2;");
        DB::connection(session('base'))->select("UPDATE serie SET NumNf = coalesce(NumNf,0)+1 WHERE Cod = 2");


        $reservas = reservas::where('grupo_id',$grupo_id)
                            ->where('centro_custo',$centro_custo)
                            ->where('cod_cli',$cod_cli)
                            ->get([
                                'Id'
                                , 'grupo_id'
                                , 'vl_negociado'
                                , 'vlrPermuta'
                                , 'Vlr_comissao'
                            ]);
        $vl_negociado =  $reservas->sum('vl_negociado');
        $vlrPermuta =  $reservas->sum('vlrPermuta');
        $Vlr_comissao =  $reservas->sum('Vlr_comissao');

        return view('projetos.addFinanceiroApto',compact('cod_cli','centro_custo','grupo_id','vl_negociado','vlrPermuta','Vlr_comissao','NumNf','Contas','empreendimento','cliente','unidade','cubs','moeda','moedaPtax','ContasDebito'));
    }
    public function gravaFinanceiroApto(Request $request)
    {
        $db = DB::connection(session('base'));
        $fluxosCriados = [];
        $permutaId = null;
        try {
            $valorPermuta = (float) $request->vlrPermuta;
            $notaPmt = trim((string)$request->nrNota);
            if ($valorPermuta > 0) {
                $existente = $db->table('permutas')->where('id_reserva',(int)$request->id_reserva)->where('nf',(int)$request->nrNota)->where('cod_cliente',(int)$request->fornecedor)->whereRaw('ABS(valor - ?) < 0.01',[$valorPermuta])->first();
                $jaNoFluxo = $db->table('fluxo')->where('NF',(int)$request->nrNota)->where('Fornecedor',(int)$request->fornecedor)->whereIn('Dpl',[$notaPmt.'/PMT-E',$notaPmt.'/PMT-S'])->exists();
                if ($jaNoFluxo && !$existente) {
                    return response()->json(['success'=>false,'duplicidade'=>true,'message'=>'Já existem lançamentos PMT-E/PMT-S para a NF '.$request->nrNota.'.'],422);
                }
                if ($existente) {
                    return response()->json(['success'=>false,'duplicidade'=>true,'message'=>'A permuta desta venda já foi gerada.','permuta'=>$existente->codigo],422);
                }
            }
            foreach ((array)$request->vencimento as $key => $vencimento) {
                $valor = isset($request->valorDpl[$key]) ? (float)$request->valorDpl[$key] : 0;
                if (abs($valor) < 0.00001) continue;
                $obs = !empty($request->obsDpl[$key]) ? $request->obsDpl[$key] : 'Receita venda :'.$request->nrNota;
                $id = $db->table('fluxo')->insertGetId([
                    'NF'=>(int)$request->nrNota,'Dpl'=>$request->dpl[$key],'Fornecedor'=>(int)$request->fornecedor,'Desp'=>(int)$request->Conta,'Valor'=>$valor,
                    'DataCom'=>$request->dtEmissao,'DataVenc'=>$vencimento,'DataVencBaixa'=>$vencimento,'ValorVenc'=>$valor,
                    'valor_em_cub'=>$request->valor_em_cub[$key] ?? 0,'valor_do_cub'=>$request->valor_do_cub,
                    'moeda_id'=>$request->moeda_id,'valor_cotacao'=>$request->valor_da_moeda,'valor_convertido'=>$request->valor_em_moeda[$key] ?? 0,
                    'CodCa'=>(int)$request->Ca,'Obs'=>substr($obs,0,200),'Lanc'=>$request->Lanc[$key] ?? 'CONTA','Tipo'=>$valor < 0 ? 'DÉBITO' : 'CRÉDITO','CodSerie'=>1,'id_reserva'=>(int)$request->id_reserva
                ]);
                $fluxosCriados[]=$id;
            }
            $entradaId=$saidaId=null;
            if ($valorPermuta > 0) {
                if (!$request->permuta_tipo_bem || !$request->permuta_descricao || !$request->permuta_conta_saida) throw new \Exception('Preencha tipo, descrição e conta de saída do bem em permuta.');
                $data=$request->permuta_data_entrega ?: $request->dtEmissao;
                $entradaId=$db->table('fluxo')->insertGetId(['NF'=>(int)$request->nrNota,'Dpl'=>$notaPmt.'/PMT-E','Fornecedor'=>(int)$request->fornecedor,'Desp'=>(int)$request->Conta,'Valor'=>$valorPermuta,'DataCom'=>$request->dtEmissao,'DataVenc'=>$data,'DataVencBaixa'=>$data,'DataPagto'=>$data,'ValorVenc'=>$valorPermuta,'ValorPagto'=>$valorPermuta,'CodCa'=>(int)$request->Ca,'Obs'=>'permuta','Lanc'=>'CONTA','Tipo'=>'CRÉDITO','CodSerie'=>1,'id_reserva'=>(int)$request->id_reserva]);
                $fluxosCriados[]=$entradaId;
                $obsSaida='permuta '.$request->permuta_descricao.' referente a Venda '.$request->permuta_referencia;
                $saidaId=$db->table('fluxo')->insertGetId(['NF'=>(int)$request->nrNota,'Dpl'=>$notaPmt.'/PMT-S','Fornecedor'=>(int)$request->fornecedor,'Desp'=>(int)$request->permuta_conta_saida,'Valor'=>-$valorPermuta,'DataCom'=>$request->dtEmissao,'DataVenc'=>$data,'DataVencBaixa'=>$data,'DataPagto'=>$data,'ValorVenc'=>-$valorPermuta,'ValorPagto'=>-$valorPermuta,'CodCa'=>(int)$request->Ca,'Obs'=>substr($obsSaida,0,200),'Lanc'=>'CONTA','Tipo'=>'DÉBITO','CodSerie'=>2,'id_reserva'=>(int)$request->id_reserva]);
                $fluxosCriados[]=$saidaId;
                $permutaId=$db->table('permutas')->insertGetId(['id_reserva'=>(int)$request->id_reserva,'grupo_id'=>(int)$request->id_reserva,'cod_cliente'=>(int)$request->fornecedor,'centro_custo'=>(int)$request->Ca,'nf'=>(int)$request->nrNota,'data_permuta'=>$request->dtEmissao,'valor'=>$valorPermuta,'tipo_bem'=>$request->permuta_tipo_bem,'descricao'=>$request->permuta_descricao,'identificacao'=>$request->permuta_identificacao,'cartorio'=>$request->permuta_cartorio,'endereco'=>$request->permuta_endereco,'data_entrega'=>$data,'situacao'=>$request->permuta_situacao ?: 'Pendente de recebimento','conta_entrada'=>(int)$request->Conta,'conta_saida'=>(int)$request->permuta_conta_saida,'fluxo_entrada_id'=>$entradaId,'fluxo_saida_id'=>$saidaId,'valor_atual'=>$valorPermuta,'observacoes'=>$request->permuta_observacoes,'usuario'=>Auth::user()->usuario ?? null]);
                $codigo='PMT-'.str_pad($permutaId,6,'0',STR_PAD_LEFT); $db->table('permutas')->where('id',$permutaId)->update(['codigo'=>$codigo]);
                $db->table('permuta_historicos')->insert(['permuta_id'=>$permutaId,'acao'=>'CADASTRO AUTOMÁTICO PELO FINANCEIRO','dados_novos'=>json_encode(['entrada'=>$entradaId,'saida'=>$saidaId,'valor'=>$valorPermuta]),'usuario'=>Auth::user()->usuario ?? null]);
            }
            HelperReservas::editReserva($request->id_reserva,$request->vlrTotalNf,$valorPermuta,$request->total_geral_cub);
            return response()->json(['success'=>true,'message'=>'Success','entrada_id'=>$entradaId,'saida_id'=>$saidaId,'permuta_id'=>$permutaId,'permuta_codigo'=>$permutaId?'PMT-'.str_pad($permutaId,6,'0',STR_PAD_LEFT):null]);
        } catch (\Exception $e) {
            if ($permutaId) $db->table('permuta_historicos')->where('permuta_id',$permutaId)->delete();
            if ($permutaId) $db->table('permutas')->where('id',$permutaId)->delete();
            if ($fluxosCriados) $db->table('fluxo')->whereIn('N',$fluxosCriados)->delete();
            return response()->json(['success'=>false,'message'=>$e->getMessage()],422);
        }
    }


    public function buscaValorCub(Request $request){
        $ano = $request->ano;
        $mes = $request->mes;
        $moeda_id = $request->moeda_id;
        $moedaPtax = moeda_ptax::where('moeda_id',$moeda_id)->where('ano',$ano)->where('mes',$mes)->first();
        $cub = cub::where('ano',$ano)->where('mes',$mes)->first();

        if($cub && $moedaPtax){
            return response()->json([
                'success'    => true,
                'valor_cub'  => $cub->valor_cub,
                'moeda'      => $moedaPtax->valor,
                'ano'        =>$ano,
                'mes'        =>$mes,
                'message'    => 'OK'
            ], 200);
        }else if($cub && !$moedaPtax){
            return response()->json([
                'success'    => false,
                'valor_cub'  => $cub->valor_cub,
                'moeda'      => 0,
                'ano'        =>$ano,
                'mes'        =>$mes,
                'message'    => 'Sem dados para Moeda'
            ], 200);
        }else if(!$cub && $moedaPtax){
            return response()->json([
                'success'    => false,
                'valor_cub'        => 0,
                'moeda'      => $moedaPtax->valor,
                'ano'        =>$ano,
                'mes'        =>$mes,
                'message'    => 'Sem dados para o Cub'
            ], 200);
        }else{
            return response()->json([
                'success'    => false,
                'valor_cub'  => 0,
                'moeda'      => 0,
                'ano'        =>$ano,
                'mes'        =>$mes,
                'message'    => 'sem dados para o período'
            ], 200);
        }
    }

    public function buscaValorMoeda(Request $request){
        $ano = $request->ano;
        $mes = $request->mes;
        $moeda_id = $request->moeda_id;
        $moedaPtax = moeda_ptax::where('moeda_id',$moeda_id)->where('ano',$ano)->where('mes',$mes)->first();
        if(!$moedaPtax){
            $moedaPtax = moeda_ptax::where('moeda_id',$moeda_id)->orderBy('ano','Desc')->orderBy('mes','Desc')->first();
        }
        if($moedaPtax){
            return response()->json([
                'success'    => true,
                'moeda'      => $moedaPtax->valor,
                'ano'        => $ano,
                'mes'        => $mes,
                'message'    => 'OK'
            ], 200);
        }else{
            return response()->json([
                'success'    => false,
                'moeda'      => 0,
                'ano'        =>$ano,
                'mes'        =>$mes,
                'message'    => 'sem dados para o período'
            ], 200);
        }
    }

    public function formListComissao(Request $request)
    {
        $Venda = reservas::leftJoin('ca','ca.Cod','reservas.centro_custo')
                ->leftJoin('cli','cli.Cod','reservas.cod_cli')
                ->select([
                    'reservas.id'
                    ,'reservas.grupo_id'
                    ,'reservas.dt_reserva'
                    ,'ca.Ca'
                    ,'no_apto'
                    ,'cli.Razao'
                    ,'vl_negociado'
                    ,'vlrPermuta'
                    ,DB::raw("(vl_negociado-coalesce(vlrPermuta,0)) base_comissao")
                    ,DB::raw("CASE
                                WHEN Vlr_comissao >0 THEN
                                    Vlr_comissao / (vl_negociado-coalesce(vlrPermuta,0))
                                ELSE 0
                            END PERC_COMISSAO")
                    ,DB::raw("(SELECT indicador  FROM reservas_movimentacao WHERE id_reserva = reservas.id AND status = 'Vendido' ORDER BY Id DESC LIMIT 1) AS indicador")
                    ,'Vlr_comissao'
                ])
                ->find($request->projeto);


        $recebimento = fluxo::where('id_reserva',$request->projeto)
                            ->where('ValorPagto','>','0')
                            ->orderBy('DataPagto')
                            ->groupBy( DB::raw("year(DataPagto)"))
                            ->groupBy( DB::raw("month(DataPagto)"))
                            ->get([
                                DB::raw("year(DataPagto) as ano")
                                ,DB::raw("month(DataPagto) as mes")
                                ,DB::raw("sum(Valor) as ValorPagto")
                                ,DB::raw("$Venda->Vlr_comissao as comissaoTotal")
                            ]);

        // dd($recebimento);

        $fileName = 'comissao.pdf';
        $mpdf = new \Mpdf\Mpdf([
            'format' => 'A4',
            'margin_left'   => 15,
            'margin_rigth'  => 10,
            'margin_top'    => 5,
            'margin_bottom' => 5,
            'margin_header' => 5,
            'margin_footer' => 5
        ]);

        $html = view('projetos.comissaoPdf',compact('Venda','recebimento'));
        $html->render();
        $mpdf->SetHTMLFooter('<hr>
                                <div style="text-align: right; font-size: 10px;;">
                                    {DATE j/m/Y} | {PAGENO}/{nbpg}
                                </div>
                            ');
        $mpdf->AddPage('P');
        $mpdf->WriteHTML($html);
        $mpdf->Output($fileName, 'I');

    }


    public function projetoAnexo($reserva_id, Request $request){
        $reserva = reservas::leftJoin('ca','ca.Cod','reservas.centro_custo')
                    ->find($reserva_id);
        $nomeAnexo = '';
        $anexos = reservas_anexos::where('reserva_id',$reserva_id)->get();
        return view('projetos.orcamentoAnexo', compact('reserva','anexos','nomeAnexo') );
    }

    public function uploadReserva(Request $request)
    {
        try {
            $request->validate([
                'reserva_id' => 'required|integer',
                'nomeArquivo' => 'required|string|max:150',
                'arquivo' => 'required|file|max:20480|mimes:pdf,png,jpg,jpeg,doc,docx,xls,xlsx,txt',
            ]);

            $reserva = reservas::findOrFail($request->reserva_id);
            $idAnexo = DB::connection(session('base'))->select("SELECT coalesce(max(Id),0)+1 AS Id FROM reservas_anexos");
            $idAnexo = $idAnexo[0]->Id;
            $extensao = strtolower($request->file('arquivo')->getClientOriginalExtension());
            $nomeOriginal = $request->nomeArquivo.'_'.$reserva->no_apto;
            $nomeAscii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nomeOriginal);
            if ($nomeAscii === false) {
                $nomeAscii = $nomeOriginal;
            }
            $nomeBase = preg_replace('/[^A-Za-z0-9_-]+/', '_', $nomeAscii);
            $nomeAnexo = trim($nomeBase, '_').'_'.$idAnexo.'.'.$extensao;

            Storage::disk('public')->putFileAs('reservas/anexo', $request->file('arquivo'), $nomeAnexo);

            $anexo = new reservas_anexos([
                'reserva_id' => $reserva->Id,
                'titulo' => $request->nomeArquivo,
                'anexo' => $nomeAnexo,
            ]);
            $anexo->save();

            return response()->json([
                'success' => true,
                'title' => 'Arquivo enviado',
                'message' => 'Anexo incluído com sucesso.',
                'url' => route('projetos.projetoAnexo', ['reserva_id' => $reserva->Id]),
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'title' => 'Revise o arquivo', 'message' => implode('<br>', $e->validator->errors()->all())], 422);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'title' => 'Erro ao enviar', 'message' => $e->getMessage()], 500);
        }
    }

    public function destroyAnexoReserva(Request $request)
    {
        try {
            $reservaAnexo = reservas_anexos::findOrFail($request->id);
            $reservaId = $reservaAnexo->reserva_id;
            $arquivo = 'reservas/anexo/'.basename($reservaAnexo->anexo);
            DB::connection(session('base'))->transaction(function () use ($reservaAnexo, $arquivo) {
                $reservaAnexo->delete();
                Storage::disk('public')->delete($arquivo);
            });

            return response()->json(['success' => true, 'title' => 'Anexo excluído', 'message' => 'Arquivo removido com sucesso.', 'reserva_id' => $reservaId], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'title' => 'Erro ao excluir', 'message' => $e->getMessage()], 500);
        }
    }

}


<?php
namespace App\Http\Controllers\financeiro;

use App\Exports\BaixaContabilidadeExport;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\ca;
use App\Models\clientes;
use App\Models\serie;
use App\Models\bancos;
use App\Models\conta;
use App\Models\cub;
use App\Models\fluxo;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use App\Helpers\addFluxo;
use App\Helpers\ConsultaFluxo;
use App\Helpers\Helper;
use App\Exports\FluxoExcel;
use App\Exports\SaldoExcel;
use Carbon\Carbon;

class financeiroController extends Controller
{
    public function listAll(Request $request)
    {
        $dateForm = $request->except('_token');
        session()->put('dateForm', $dateForm);
        $pessoaSelecionada = 'N';
        $filtros = [];
        $TipoDataF = 'DataCom';

        if(array_key_exists('transferencia',$dateForm)){
            if($dateForm['transferencia']){
                session()->put('transferencia', $dateForm['transferencia']);
            }
        };

        if(array_key_exists('Tipo',$dateForm)){
            if($dateForm['Tipo']){
                $filtros[]=['Tipo',$dateForm['Tipo']];
                session()->put('Tipo', $dateForm['Tipo']);
            }
        };
        if(array_key_exists('Cli',$dateForm)){
            if($dateForm['Cli']||$dateForm['Cli']=='0'){
                $filtros[]=['Fornecedor',Helper::inteiro($dateForm['Cli'])];
                session()->put('Cli', Helper::inteiro($dateForm['Cli']));
                $pessoaSelecionada = 'S';
            }
        };

        if(array_key_exists('Conta',$dateForm)){
            if($dateForm['Conta']){
                $filtros[]=['Desp',$dateForm['Conta']];
                session()->put('Conta', $dateForm['Conta']);
            }
        };

        if(array_key_exists('Cnpj',$dateForm)){
            if($dateForm['Cnpj']){
                $filtros[]=['cli.Cnpj',$dateForm['Cnpj']];
                session()->put('Cnpj', $dateForm['Cnpj']);
            }
        };

        if(array_key_exists('Obs',$dateForm)){
            if($dateForm['Obs']){
                $filtros[]=['fluxo.Obs','like','%'.$dateForm['Obs'].'%'];
                session()->put('Obs', $dateForm['Obs']);
            }
        };

        if(array_key_exists('Ca',$dateForm)){
            if($dateForm['Ca']){
                $filtros[]=['CodCa',$dateForm['Ca']];
                session()->put('Ca', $dateForm['Ca']);
            }
        };

        if(array_key_exists('TipoDataF',$dateForm)){
            if($dateForm['TipoDataF']){
                $TipoDataF = $dateForm['TipoDataF'];
                session()->put('TipoDataF', $dateForm['TipoDataF']);
            }
        };

        if(array_key_exists('situacao',$dateForm)){
            if($dateForm['situacao']){
                $situacao = $dateForm['situacao'];
                if($situacao=='abertos'){
                    $filtros[]=['ValorPagto', NULL];
                }elseif($situacao=='pagos'){
                    $filtros[]=['ValorPagto','<>',0];
                }
                session()->put('situacao', $dateForm['situacao']);
            }
        }

        if(array_key_exists('dtI',$dateForm)){
            if($dateForm['dtI']){
                $filtros[]=[$TipoDataF,'>=',$dateForm['dtI']];
                $filtros[]=[$TipoDataF,'<=',$dateForm['dtF']];
            }
        }else{
            $filtros[]=['DataCom','>=',date('Y-m-d')];
            $filtros[]=['DataCom','<=',date('Y-m-d')];
            $dateForm['dtI'] = date('Y-m-d');
            $dateForm['dtF'] = date('Y-m-d');
            session()->put('dtI', $dateForm['dtI']);
            session()->put('dtF', $dateForm['dtF']);
        }

        if(array_key_exists('nf',$dateForm)){
            if($dateForm['nf']){
                $filtros=[];
                $nf = $dateForm['nf'];
                $nf = Helper::inteiro($nf);
                $filtros[]=['NF',$nf];
                session()->put('nf', $dateForm['nf']);
            }
        };
        if(array_key_exists('dpl',$dateForm)){
            if($dateForm['dpl']){
                $filtros=[];
                $dpl = $dateForm['dpl'];
                $dpl = ($dpl);
                $filtros[]=['Dpl','like',$dpl.'%'];
                session()->put('dpl', $dateForm['dpl']);
            }
        };

        // NF-e ABI emitida e número da unidade: todos os títulos da unidade, em qualquer data
        $unidadesBusca = null;
        $con = (new fluxo)->getConnection();
        if(!empty($dateForm['nfeabi']) && $con->getSchemaBuilder()->hasTable('nfeabi_notas')){
            $unidadesBusca = $con->table('nfeabi_notas')->where('numero', Helper::inteiro($dateForm['nfeabi']))->pluck('id_reserva')->all();
            session()->put('nfeabi', $dateForm['nfeabi']);
        }
        if(!empty($dateForm['unidade'])){
            $q = $con->table('reservas')->where('no_apto', trim($dateForm['unidade']));
            if(!empty($dateForm['Ca'])) $q->where('centro_custo', $dateForm['Ca']);
            $ids = $q->pluck('Id')->all();
            $unidadesBusca = $unidadesBusca === null ? $ids : array_values(array_intersect($unidadesBusca, $ids));
            session()->put('unidade', $dateForm['unidade']);
        }
        // contrato do Comercial (ex.: CTR-153-00001): todos os títulos dele, em qualquer data
        if(!empty($dateForm['contrato']) && $con->getSchemaBuilder()->hasTable('com_contratos')){
            $num = trim((string) $dateForm['contrato']);
            $cts = $con->table('com_contratos')->where('numero', 'like', '%' . $num . '%')->get(['id', 'numero']);
            $filtros = array_values(array_filter($filtros, fn ($f) => !in_array($f[0], ['DataCom', 'DataVenc', 'DataPagto'], true)));
            $filtros[] = [function ($q) use ($cts) {
                $q->where(function ($w) use ($cts) {
                    if ($cts->isEmpty()) { $w->whereRaw('1 = 0'); return; }
                    foreach ($cts as $ct) {
                        // títulos gerados pelo contrato (C = parcelas e permuta, K = após as chaves) e os que citam o contrato (renegociações)
                        $w->orWhere(fn ($x) => $x->where('fluxo.NF', (int) $ct->id)->where(fn ($d) => $d->where('fluxo.Dpl', 'like', 'C' . (int) $ct->id . '/%')->orWhere('fluxo.Dpl', 'like', 'K' . (int) $ct->id . '/%')))
                          ->orWhere('fluxo.Obs', 'like', '%' . $ct->numero . '%');
                    }
                });
            }];
            session()->put('contrato', $num);
        }
        // tipo da parcela pelo sufixo do documento (padrão da tela financeira da unidade e do Comercial)
        $tpParc = ['ENTRADA' => '^E[0-9]+$', 'REFORCO' => '^R[0-9]+$', 'MENSAL' => '^[0-9]+$', 'PERMUTA' => '^PMT-[ES]$', 'SINAL' => '^S[0-9]+$', 'CHAVES' => '^CH[0-9]+$', 'FINANCIAMENTO' => '^F[0-9]+$'];
        if(!empty($dateForm['tipo_parcela']) && isset($tpParc[$dateForm['tipo_parcela']])){
            $rx = $tpParc[$dateForm['tipo_parcela']];
            $filtros[] = [function ($q) use ($rx) {
                $q->where('fluxo.Dpl', 'like', '%/%')->whereRaw("UPPER(SUBSTRING_INDEX(fluxo.Dpl, '/', -1)) REGEXP ?", [$rx]);
                // mensal = número puro: só títulos de venda (unidade ou contrato do Comercial), não qualquer duplicata numerada
                if ($rx === '^[0-9]+$') { $q->where(fn ($w) => $w->whereNotNull('fluxo.id_reserva')->where('fluxo.id_reserva', '>', 0)->orWhere('fluxo.Dpl', 'REGEXP', '^[CK][0-9]+/')); }
            }];
            session()->put('tipo_parcela', $dateForm['tipo_parcela']);
        }
        if($unidadesBusca !== null){
            $filtros = array_values(array_filter($filtros, fn ($f) => !in_array($f[0], ['DataCom', 'DataVenc', 'DataPagto'], true)));
            $filtros[] = [fn ($q) => $q->whereIn('fluxo.id_reserva', $unidadesBusca ?: [0])];
        }

        if(array_key_exists('serie',$dateForm)){
            if($dateForm['serie']){
                $filtros[]=['CodSerie',$dateForm['serie']];
                session()->put('serie', $dateForm['serie']);
            }
        };

        if(array_key_exists('moeda',$dateForm)){
            if($dateForm['moeda']){
                $filtros[]=['fluxo.moeda_id',$dateForm['moeda']];
                session()->put('moeda', $dateForm['moeda']);
            }
        };

        $moedas = \App\Models\moeda::orderBy('moeda')->get(['id','moeda']);
        $cli = clientes::orderBy('Razao')->get(['N','Cod','Razao','Cnpj']);
        $conta = conta::orderBy('Conta')->get(['Cod','Conta']);
        $Ca = ca::orderBy('Ca')->get(['Cod','Ca']);
        $serie = serie::orderBY('Serie')->get();
        $banco = bancos::where('Banco','not like','%NÃO USAR%')->orderBy('Banco')->get();

        // Filtro de autorização do diretor: descobre antes quais títulos servem (poucos) e filtra no SQL, sem trazer a lista toda
        $filtroAut = (string) ($dateForm['autorizacao'] ?? '');
        if($filtroAut === 'naoenviados' && $request->transferencia != 'S'){
            // débitos que nunca tiveram pedido de autorização (crédito não precisa de autorização)
            $env = \App\Services\Suprimentos\SupAutorizacao::titulosEnviados((new fluxo)->getConnection());
            $filtros[] = [fn ($q) => $q->where('fluxo.Valor', '<', 0)->whereNotIn('fluxo.N', $env['ns'] ?: [0])->where(fn ($w) => $w->whereNull('fluxo.id_nfc')->orWhereNotIn('fluxo.id_nfc', $env['nfc'] ?: [0]))];
            session()->put('autorizacao', $filtroAut);
        }elseif($filtroAut !== '' && $request->transferencia != 'S'){
            $critAut = \App\Services\Suprimentos\SupAutorizacao::titulosPorAutorizacao((new fluxo)->getConnection(), $filtroAut);
            $filtros[] = [fn ($q) => $q->where(fn ($w) => $w->whereIn('fluxo.N', $critAut['ns'] ?: [0])->orWhereIn('fluxo.id_nfc', $critAut['nfc'] ?: [0]))];
            session()->put('autorizacao', $filtroAut);
        }

        if($request->transferencia!='S'){
            $fluxo = ConsultaFluxo::consultaFluxo($filtros);
        }else{
            $filtros = [];
            $tipoData = 'DataPagto';
            $filtros[]=[$tipoData,'>=',$dateForm['dtI']];
            $filtros[]=[$tipoData,'<=',$dateForm['dtF']];
            $fluxo = ConsultaFluxo::consultaTransf($filtros);
        }

        $titulosOutrasNfs = collect();
        if(array_key_exists('nf',$dateForm) && $dateForm['nf'] && $request->transferencia != 'S'){
            $titulosOutrasNfs = ConsultaFluxo::consultaOutrosTitulos($dateForm,$fluxo);
        }

        if(array_key_exists('Destino',$dateForm)){
            if($dateForm['Destino']=='E'){
                $nomeArquivo = 'Fluxo.xls';
                return Excel::download(new FluxoExcel($fluxo, $titulosOutrasNfs), $nomeArquivo);
            }
            if($dateForm['Destino']=='I'){
                $empresa = clientes::where('Cod','1')->first(['Razao']);
                $dtI = date('d/m/Y', strtotime($dateForm['dtI']));
                $dtF = date('d/m/Y', strtotime($dateForm['dtF']));
                $Tipo = array_key_exists('Tipo',$dateForm) ? $dateForm['Tipo'] : '';

                $fileName = 'extrato.pdf';
                $mpdf = new \Mpdf\Mpdf([
                    'format'        => 'A4-L',
                    'margin_left'   => 15,
                    'margin_right'  => 10,
                    'margin_top'    => 15,
                    'margin_bottom' => 15,
                    'margin_header' => 0,
                    'margin_footer' => 10
                ]);
                $mpdf->SetHTMLFooter('<hr>
                    <table width="100%">
                        <tr>
                            <td width="33%">Sistema Werk</td>
                            <td width="33%" style="text-align: center;">
                                Relatório demonstrativo | {DATE d/m/Y H:i}
                            </td>
                            <td width="33%" align="right">
                                Página {PAGENO} de {nbpg}
                            </td>
                        </tr>
                    </table>');
                $html = view('financeiro.imprimeMovimentoPdf', compact('fluxo','titulosOutrasNfs','empresa','dtI','dtF','Tipo'));
                $mpdf->AddPage('L');
                $mpdf->WriteHTML($html->render());
                $mpdf->Output($fileName, 'I');
                return;
            }
        };
        $autDigital = \App\Services\Suprimentos\SupAutorizacao::statusDosTitulos((new fluxo)->getConnection(), collect($fluxo)->pluck('N')->all());
        $autExigida = \App\Services\Suprimentos\SupAutorizacao::parametroLigado((new fluxo)->getConnection());
        $anexosTitulo = \App\Services\Suprimentos\SupAnexos::dosTitulos((new fluxo)->getConnection(), collect($fluxo)->pluck('N')->all());
        return view('financeiro.listAll',compact('dateForm','fluxo','cli','conta','Ca','serie','moedas','banco','pessoaSelecionada','titulosOutrasNfs','autDigital','autExigida','anexosTitulo'));

    }

    public function consultaTitulo(Request $request)
    {
        $fluxo = fluxo::where('fluxo.N',$request->N)
            ->Join('cli','cli.Cod','fluxo.Fornecedor')
            ->Join('conta','conta.Cod','fluxo.Desp')
            ->Join('ca','ca.Cod','fluxo.CodCa')
            ->LeftJoin('bancos','bancos.Cod','fluxo.CodBancoMov')
            ->LeftJoin('serie','serie.Cod','fluxo.CodSerie')
            ->select([
                'fluxo.N'
                ,'cli.Razao'
                ,'conta.Conta'
                ,'ca.Ca'
                ,'bancos.Banco'
                ,'Serie'
                ,'fluxo.Tipo'
                ,'fluxo.NF'
                ,'fluxo.CodSerie'
                ,'fluxo.Dpl'
                ,'fluxo.Fornecedor'
                ,'fluxo.Desp'
                ,'fluxo.CodCa'
                ,'fluxo.Lanc'
                ,'fluxo.Boleto'
                ,'fluxo.Doc'
                ,'fluxo.Valor'
                ,'fluxo.DataCom'
                ,'fluxo.DataVenc'
                ,'fluxo.ValorVenc'
                ,DB::raw("coalesce(fluxo.DataPagto, current_date) as DataPagto")
                ,'fluxo.ValorPagto'
                ,'fluxo.Obs'
                ,'fluxo.CodBancoMov'
                ,'fluxo.DataConc'
                ,'fluxo.valor_em_cub'
                ,DB::raw("DATEDIFF(CURRENT_DATE,DataVenc) diasAtraso")
                ,DB::raw("if(ValorPagto>Valor , ValorPagto-Valor , 0) juros")
                ,DB::raw("if(ValorPagto<Valor , ValorPagto-Valor , 0) descontos")
                ,DB::raw("(SELECT Juros as taxaJuros FROM num LIMIT 1) as taxaJuros")
                ,DB::raw("(SELECT Multa FROM num LIMIT 1) as Multa")
                ,DB::raw("(SELECT DataFechamento FROM num LIMIT 1) as DataFechamento")
                ,DB::raw("
                    CASE
                        WHEN fluxo.DataPagto IS NOT NULL AND fluxo.DataPagto < fluxo.DataVenc THEN
                            (
                                SELECT
                                    valor_cub
                                FROM(
                                    SELECT
                                        concat(ano,'/',LPAD(mes, 2, '0')) AS periodo
                                        ,valor_cub
                                    FROM cub
                                )cub
                                WHERE periodo <= concat(YEAR(fluxo.DataPagto),'/',LPAD(MONTH(fluxo.DataPagto), 2, '0'))
                                ORDER BY periodo DESC
                                limit 1
                            )
                        ELSE
                            (
                                SELECT
                                    valor_cub
                                FROM(
                                    SELECT
                                        concat(ano,'/',LPAD(mes, 2, '0')) AS periodo
                                        ,valor_cub
                                    FROM cub
                                )cub
                                WHERE periodo <= concat(YEAR(fluxo.DataVenc),'/',LPAD(MONTH(fluxo.DataVenc), 2, '0'))
                                ORDER BY periodo DESC
                                limit 1
                            )
                    END AS vlr_cub
                ")

            ])
            ->first();
        if ($fluxo) {
            $cn = (new fluxo)->getConnection();
            $fluxo->setAttribute('autorizacao_digital', \App\Services\Suprimentos\SupAutorizacao::statusDosTitulos($cn, [(int) $request->N])[(int) $request->N] ?? null);
            $fluxo->setAttribute('autorizacao_exigida', \App\Services\Suprimentos\SupAutorizacao::parametroLigado($cn));
        }
        return response()->json($fluxo);
    }

    /** Com o parâmetro ligado, título de nota do Suprimentos só é pago com a aprovação digital do diretor. */
    private function bloqueioAutorizacao(array $ns)
    {
        $msgs = \App\Services\Suprimentos\SupAutorizacao::bloqueios((new fluxo)->getConnection(), $ns);
        if (!$msgs) { return null; }
        return response()->json([
            'message' => 'Error', 'title' => 'Pagamento bloqueado', 'type' => 'error', 'acao' => '',
            'html' => 'Falta a autorização digital do diretor para pagar:<br>' . implode('<br>', array_map('e', $msgs)) . '<br><br>Peça a autorização na nota (Suprimentos > Recebimento e notas) ou, para lançamento feito direto no Financeiro, marque o título e use o botão de enviar para autorização (avião de papel). Para liberar sem autorização, desligue o bloqueio em Suprimentos > Autorizações.',
        ], 422);
    }

    /** Títulos marcados que a baixa recusaria por falta de autorização (para desabilitar o botão antes). */
    public function baixaBloqueios(Request $request)
    {
        $msgs = \App\Services\Suprimentos\SupAutorizacao::bloqueios((new fluxo)->getConnection(), array_map('intval', (array) $request->N));
        return response()->json(['bloqueios' => array_values($msgs ?: [])]);
    }

    public function cotacaoCub(Request $request)
    {
        $request->validate(['ano'=>'required|integer|min:1900|max:2100','mes'=>'required|integer|min:1|max:12']);
        $cotacao=cub::where(function($q)use($request){$q->where('ano','<',$request->ano)->orWhere(function($x)use($request){$x->where('ano',$request->ano)->where('mes','<=',$request->mes);});})->orderBy('ano','desc')->orderBy('mes','desc')->first();
        if(!$cotacao || (float)$cotacao->valor_cub<=0){return response()->json(['message'=>'Error','html'=>'Cotação de CUB não encontrada para o período.'],422);}
        return response()->json(['message'=>'Success','valor'=>(float)$cotacao->valor_cub,'ano'=>(int)$cotacao->ano,'mes'=>(int)$cotacao->mes]);
    }

    private function baixaPorCub(Request $request)
    {
        $request->validate(['N'=>'required|integer','DataPagto'=>'required|date','ValorPagto'=>'required|numeric|min:0.01','CodBancoMov'=>'required','CubAno'=>'required|integer','CubMes'=>'required|integer|min:1|max:12','CubValor'=>'required|numeric|min:0.0001','CubTratamento'=>'nullable|in:saldo,desconto']);
        try {
            return DB::transaction(function() use ($request) {
                $titulo=fluxo::lockForUpdate()->findOrFail($request->N);
                $cotacao=(float)$request->CubValor;
                $cubOriginal=abs((float)$titulo->valor_em_cub);
                if($cubOriginal<=0){
                    $dataCadastro=Carbon::parse($titulo->DataCom?:$titulo->DataVenc);
                    $cotacaoCadastro=cub::where(function($q)use($dataCadastro){$q->where('ano','<',$dataCadastro->year)->orWhere(function($x)use($dataCadastro){$x->where('ano',$dataCadastro->year)->where('mes','<=',$dataCadastro->month);});})->orderBy('ano','desc')->orderBy('mes','desc')->first();
                    if(!$cotacaoCadastro||(float)$cotacaoCadastro->valor_cub<=0){throw new \Exception('Cotação da data do cadastro não encontrada.');}
                    $cubOriginal=abs((float)$titulo->Valor)/(float)$cotacaoCadastro->valor_cub;
                }
                $valorPago=abs((float)$request->ValorPagto);
                $cubPago=$valorPago/$cotacao;
                // atraso: o que passar do saldo atualizado em CUB é juros + encargos (gravado à parte)
                $atrasado=$titulo->DataVenc && $request->DataPagto > substr((string)$titulo->DataVenc,0,10);
                $saldoAtualizado=round($cubOriginal*$cotacao,2);
                $jurosEncargos=0;
                if($valorPago>$saldoAtualizado+0.004){
                    if(!$atrasado){throw new \Exception('O valor pago supera o saldo atualizado em CUB (R$ '.number_format($saldoAtualizado,2,',','.').'). Juros e encargos só cabem em título vencido.');}
                    $jurosEncargos=round($valorPago-$saldoAtualizado,2);$cubPago=$cubOriginal;
                }
                if(($cubOriginal-$cubPago)*$cotacao<0.005){$cubPago=$cubOriginal;}   // diferença de centavo não gera parcela de saldo
                $saldoOriginal=max(0,$cubOriginal-$cubPago);
                $tratamento=$request->CubTratamento?:'saldo';
                $descontoCub=0;$descontoReais=0;
                if($tratamento==='desconto' && $saldoOriginal>0.000001){
                    $descontoCub=$saldoOriginal;$descontoReais=$descontoCub*$cotacao;$cubBaixado=$cubOriginal;$saldoCub=0;
                }else{
                    $cubBaixado=$cubPago;$saldoCub=$saldoOriginal;
                    if($saldoCub<=0.000001){$saldoCub=0;$cubBaixado=$cubOriginal;}
                }
                $sinal=$titulo->Tipo=='DÉBITO'?-1:1;
                $obs=(string)$request->Obs;
                if($descontoCub>0){$obs=trim($obs.' | Desconto CUB: '.number_format($descontoCub,6,',','.').' CUB / R$ '.number_format($descontoReais,2,',','.').' - Ref. '.str_pad($request->CubMes,2,'0',STR_PAD_LEFT).'/'.$request->CubAno);}
                $titulo->Dpl=$request->Dpl;$titulo->Boleto=$request->Boleto;$titulo->Lanc=$request->Lanc;$titulo->Doc=$request->Doc;$titulo->Fornecedor=$request->Fornecedor;$titulo->CodCa=$request->CodCa;$titulo->Desp=$request->Desp;$titulo->DataPagto=$request->DataPagto;$titulo->DataVencBaixa=$request->DataPagto;$titulo->ValorPagto=$valorPago*$sinal;$titulo->ValorVenc=$valorPago*$sinal;$titulo->Obs=$obs;$titulo->CodBancoMov=$request->CodBancoMov;$titulo->DataConc=$request->DataConc;$titulo->valor_em_cub=$cubBaixado;$titulo->valor_cotacao=$cotacao;$titulo->save();
                // variação da moeda: CUB quitado x (cotação usada - cotação de origem do título)
                $cotOrigem=$cubOriginal>0?abs((float)$titulo->Valor)/$cubOriginal:$cotacao;
                $variacao=round($cubBaixado*($cotacao-$cotOrigem),2);
                $sbF=$titulo->getConnection()->getSchemaBuilder();
                $colsExtra=[];
                if($sbF->hasColumn('fluxo','valor_correcao')){$colsExtra['valor_correcao']=$variacao;}
                if($sbF->hasColumn('fluxo','valor_juros')){$colsExtra['valor_juros']=$jurosEncargos;}
                if($colsExtra){$titulo->getConnection()->table('fluxo')->where('N',$titulo->N)->update($colsExtra);}
                if($saldoCub>0){$novo=$titulo->replicate();$novo->valor_correcao=null;$novo->valor_juros=null;$novo->Valor=($saldoCub*$cotacao)*$sinal;$novo->ValorVenc=$novo->Valor;$novo->DataPagto=null;$novo->ValorPagto=null;$novo->CodBancoMov=null;$novo->DataConc=null;$novo->Doc='Em Aberto';$novo->valor_em_cub=$saldoCub;$novo->valor_cotacao=$cotacao;$novo->save();}
                if($descontoCub>0){\Illuminate\Support\Facades\Log::info('Desconto na baixa por CUB',['N'=>$titulo->N,'desconto_cub'=>$descontoCub,'desconto_reais'=>$descontoReais,'usuario'=>auth()->id()]);}
                if($request->CubManual=='S'){\Illuminate\Support\Facades\Log::info('Cotação CUB manual na baixa',['N'=>$titulo->N,'ano'=>$request->CubAno,'mes'=>$request->CubMes,'valor'=>$cotacao,'motivo'=>$request->CubMotivo,'usuario'=>auth()->id()]);}
                $extraMsg=' Variação da moeda: R$ '.number_format($variacao,2,',','.').($jurosEncargos>0?' · Juros e encargos: R$ '.number_format($jurosEncargos,2,',','.'):'').'.';
                $mensagem=$descontoCub>0?'Baixa concluída com desconto de '.number_format($descontoCub,6,',','.').' CUB (R$ '.number_format($descontoReais,2,',','.').').':($saldoCub>0?'Baixa parcial realizada e saldo em CUB gerado.':'Baixa integral em CUB realizada.');
                return response()->json(['message'=>'Success','title'=>'Baixa por CUB concluída','type'=>'success','acao'=>'voltar','html'=>$mensagem.$extraMsg,'tratamento'=>$tratamento,'desconto_cub'=>$descontoCub,'desconto_reais'=>$descontoReais,'saldo_cub'=>$saldoCub],200);
            });
        }catch(\Exception $e){\Illuminate\Support\Facades\Log::error('Erro na baixa por CUB',['N'=>$request->N,'erro'=>$e->getMessage()]);return response()->json(['message'=>'Error','title'=>'Baixa não realizada','type'=>'error','html'=>$e->getMessage()],422);}
    }

    public function estorna(Request $request)
    {
        $request->validate(['N'=>'required|integer']);
        try{
            $fluxo = fluxo::find($request->N);
            if(!$fluxo){
                return response()->json(['message'=>'Error','title'=>'Estorno não realizado','type'=>'error','html'=>'Título não encontrado.'],422);
            }
            if(!$fluxo->DataPagto && !$fluxo->CodBancoMov && !(float)$fluxo->ValorPagto){
                return response()->json(['message'=>'Error','title'=>'Estorno não realizado','type'=>'error','html'=>'Este título não possui baixa para estornar.'],422);
            }
            $fechamento = \App\Models\num::value('DataFechamento');
            if($fechamento && $fluxo->DataPagto && $fluxo->DataPagto <= $fechamento){
                return response()->json(['message'=>'Error','title'=>'Período já encerrado!','type'=>'error','html'=>'Não é permitido estornar, reabra o período primeiro.'],422);
            }
            // Devolve o título ao estado "em aberto", do mesmo jeito que o desfazer fatura (e que a baixa grava ao contrário):
            // limpa pagamento, banco e conciliação, e volta ValorVenc = Valor, DataVencBaixa = DataVenc e Doc = 'Em Aberto'.
            // O campo Valor nunca é alterado (se a baixa gerou parcela de saldo, ela continua como título separado).
            $anterior = $fluxo->only(['DataPagto','ValorPagto','CodBancoMov','DataConc','ValorVenc','DataVencBaixa','Doc']);
            $fluxo->DataPagto     = null;
            $fluxo->ValorPagto    = null;
            $fluxo->CodBancoMov   = null;
            $fluxo->DataConc      = null;
            $fluxo->ValorVenc     = $fluxo->Valor;
            $fluxo->DataVencBaixa = $fluxo->DataVenc;
            $fluxo->Doc           = 'Em Aberto';
            $fluxo->save();
            \Illuminate\Support\Facades\Log::info('Estorno de baixa',['N'=>$fluxo->N,'anterior'=>$anterior,'usuario'=>auth()->id()]);
        }catch(\Exception $e){
            return response()->json(['message'=>'Error','title'=>'Estorno não realizado','type'=>'error','html'=>$e->getMessage()],422);
        }
        return response()->json(['message'=>'Success','title'=>'Success','type'=>'success','acao'=>'voltar','html'=>'Baixa estornada com sucesso!','timer'=>800],200);
    }

    public function baixa(Request $request)
    {
        if ($request->CodBancoMov && ($bloq = $this->bloqueioAutorizacao([$request->N]))) { return $bloq; }
        if($request->BaixaCub=='S' && $request->CodBancoMov){return $this->baixaPorCub($request);}   // sem banco: só edição dos dados, sem baixa
        $N = $request->N;
        $NovaParcela = $request->NovaParcela;
        $ValorPagto  = $request->ValorPagto;
        $DataPagto   = $request->DataPagto;
        $return      = 'success';

        // Só gera parcela de saldo se ainda restar valor a pagar. Trabalha em módulo (valores do request
        // chegam positivos; o sinal do DÉBITO é aplicado depois), valendo igual para CRÉDITO e DÉBITO.
        // Pagou igual ou a maior (juros/atualização) => não há saldo, evita parcela negativa.
        if($NovaParcela=='S' && round(abs((float)$request->Valor) - abs((float)$request->ValorPagto), 2) <= 0){
            $NovaParcela = 'N';
        }

        if($NovaParcela=='S'){
            $Valor              = $request->ValorPagto;
            $ValorVenc      	= $request->ValorPagto;
        }else{
            $Valor              = $request->Valor;
            $ValorVenc      	= $request->ValorPagto;
        }
        if($request->Tipo=='DÉBITO'){
            $Valor              = $Valor*-1;
            $ValorVenc      	= $ValorPagto*-1;
            $ValorPagto         = $ValorPagto*-1;
        }
        if(!$request->CodBancoMov){
            $ValorPagto  = null;
            $DataPagto   = null;
            $NovaParcela = 'N';
            $Valor       = $request->Valor;
            $ValorVenc   = $request->Valor;
            if($request->Tipo=='DÉBITO'){
                $Valor              = $Valor*-1;
                $ValorVenc      	= $ValorVenc*-1;
            }
        }

        try{
            $fluxo = fluxo::find($N);
            $fluxo->Dpl    			= $request->Dpl;
            $fluxo->Boleto         	= $request->Boleto;
            $fluxo->Lanc           	= $request->Lanc;
            $fluxo->Doc            	= $request->Doc;
            $fluxo->Fornecedor     	= $request->Fornecedor;
            $fluxo->CodCa          	= $request->CodCa;
            $fluxo->Desp           	= $request->Desp;
            // Baixa sem divisão em parcelas nunca altera o Valor do título.
            // Com nova parcela, o Valor passa a ser o valor pago e o saldo vai para a parcela nova.
            if(!($request->CodBancoMov && $NovaParcela!='S')){
                $fluxo->Valor          	= $Valor;
            }
            $fluxo->DataCom        	= $request->DataCom;
            $fluxo->DataVenc       	= $request->DataVenc;
            $fluxo->ValorVenc      	= $ValorVenc;
            $fluxo->DataVencBaixa  	= $request->DataVencBaixa;
            $fluxo->DataPagto      	= $DataPagto;
            $fluxo->ValorPagto     	= $ValorPagto;
            $fluxo->Obs            	= $request->Obs;
            $fluxo->CodBancoMov    	= $request->CodBancoMov;
            $fluxo->DataConc       	= $request->DataConc;
            $fluxo->Cedente       	= $request->Cedente;
            $fluxo->CPFCedente      = $request->CPFCedente;
            $fluxo->save();
            // título vencido pago acima do valor: a diferença é juros + encargos (coluna própria)
            if($request->CodBancoMov && $fluxo->getConnection()->getSchemaBuilder()->hasColumn('fluxo','valor_juros')){
                $atras = $request->DataPagto && $request->DataVenc && $request->DataPagto > $request->DataVenc;
                $exc = round(abs((float)$request->ValorPagto) - abs((float)$request->Valor), 2);
                $fluxo->getConnection()->table('fluxo')->where('N',$N)->update(['valor_juros' => ($atras && $exc > 0) ? $exc : 0]);
            }
        }catch(\Exception $e){
            return response()->json([
                'message'   => 'Error',
                'title'     => 'Error',
                'type'      => 'error',
                'acao'      => 'atualizar',
                'html'      => $e->getMessage(),
                'timer'     => 3000
            ], 200);
        }

        if($NovaParcela=='S'){
            $fluxo = fluxo::find($N);
            $newfluxo = $fluxo->replicate();
            $newfluxo->save();

            $Valor = $request->Valor - $request->ValorPagto;
            $ValorVenc = $request->Valor - $request->ValorPagto;
            if($request->Tipo=='DÉBITO'){
                $Valor              = $Valor*-1;
                $ValorVenc      	= $ValorVenc*-1;
            }

            $N = $newfluxo->N;
            $fluxo = fluxo::find($N);
            $fluxo->Valor           = $Valor;
            $fluxo->ValorVenc      	= $ValorVenc;
            $fluxo->DataPagto      	= null;
            $fluxo->ValorPagto     	= null;
            $fluxo->CodBancoMov     = null;
            $fluxo->save();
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
    public function baixaComCheque(Request $request){
        if ($bloq = $this->bloqueioAutorizacao([$request->N])) { return $bloq; }
        $return      = 'success';
        ($request->Tipo=='DÉBITO')? $mult = -1 : $mult = 1;
        foreach($request->Dpl as $key=>$Dpl)
        {
            if($key<=0){
                try{
                    $fluxo = fluxo::find($request->N);
                    $fluxo->Dpl             = $Dpl;
                    $fluxo->Valor           = $request->Valor[$key] * $mult;
                    $fluxo->ValorVenc       = $request->ValorVenc[$key] * $mult;
                    $fluxo->DataCom         = $request->DataCom;
                    $fluxo->DataVenc        = $request->DataVenc;
                    $fluxo->VenctoCh        = $request->VenctoCh[$key];
                    $fluxo->DataVencBaixa   = $request->DataVencBaixa;
                    $fluxo->DataPagto       = $request->DataPagto;
                    $fluxo->ValorPagto      = $request->ValorPagto[$key] * $mult;
                    $fluxo->CodBancoMov     = $request->CodBancoMov;
                    $fluxo->CodBanco        = $request->CodBancoCh;
                    $fluxo->DataConc        = $request->DataConc;
                    $fluxo->Cedente         = $request->Cedente[$key];
                    $fluxo->CPFCedente      = $request->CPFCedente[$key];
                    $fluxo->save();
                }catch(\Exception $e){
                    dd($e);
                    $return =  $e;
                }
            }else{
                try{
                    $fluxo = fluxo::find($request->N);
                    $newfluxo = $fluxo->replicate();
                    $newfluxo->save();

                    $fluxo = fluxo::find($newfluxo->N);
                    $fluxo->Dpl             = $Dpl;
                    $fluxo->Valor           = $request->Valor[$key] * $mult;
                    $fluxo->ValorVenc       = $request->ValorVenc[$key] * $mult;
                    $fluxo->DataCom         = $request->DataCom;
                    $fluxo->DataVenc        = $request->DataVenc;
                    $fluxo->VenctoCh        = $request->VenctoCh[$key];
                    $fluxo->DataVencBaixa   = $request->DataVencBaixa;
                    $fluxo->DataPagto       = $request->DataPagto;
                    $fluxo->ValorPagto      = $request->ValorPagto[$key] * $mult;
                    $fluxo->CodBancoMov     = $request->CodBancoMov;
                    $fluxo->CodBanco        = $request->CodBancoCh;
                    $fluxo->DataConc        = $request->DataConc;
                    $fluxo->Cedente         = $request->Cedente[$key];
                    $fluxo->CPFCedente      = $request->CPFCedente[$key];

                    $fluxo->save();
                }catch(\Exception $e){
                    dd($e);
                    $return =  $e;
                }
            }
        }
        return response()->json($return);
    }

    public function pagtoComCheque(Request $request){
        dd($request);

        $return      = 'success';
        ($request->Tipo=='DÉBITO')? $mult = -1 : $mult = 1;
        foreach($request->Dpl as $key=>$Dpl)
        {
            try{

            }catch(\Exception $e){
                dd($e);
                $return =  $e;
            }
        }
        return response()->json($return);
    }

    public function destroy(Request $request)
    {
        $N = $request->id;
        $fluxo = fluxo::where('N',$N)->whereNotNull('DataPagto')->count();
        if($fluxo==0){
            $nr_fatura = fluxo::find($N)->nr_fatura;
            if($nr_fatura){
                $sql = "update fluxo
                        set DataVencBaixa   = DataVenc
                        , ValorVenc         = Valor
                        , DataPagto         = null
                        , ValorPagto        = null
                        , nr_fatura         = null
                        , CodBancoMov       = null
                        , Doc               = 'Em Aberto'
                        where nr_fatura = '$nr_fatura'
                    ";
                DB::update($sql);
            }
            try{
                fluxo::find($N)->delete();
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
        }
        return response()->json([
                'message'   => 'Success',
                'title'     => 'Success',
                'type'      => 'success',
                'acao'      => 'voltar',
                'html'      => 'Cadastro Eliminado com sucesso!',
                'timer'     => 500
            ], 200);

    }

    public function destroyVario(Request $request){
        $ns = (array) $request->input('N', []);
        $ns = array_map('intval', $ns);
        try{
            fluxo::whereIn('N', $ns)->delete();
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
                'html'      => 'Cadastro Eliminado com sucesso!',
                'timer'     => 500
            ], 200);
    }

    public function transferencia(Request $request)
    {
        $despTransf = fluxo::where('Desp','<',0)->orderBy('Desp')->first();
        if($despTransf){
            $despTransf = $despTransf->Desp -1;
        }else{
            $despTransf = -1;
        }
        try{
            $fluxo = new fluxo([
                'Boleto'            => 'Não'
                , 'Imprimir'        => 'Sim'
                , 'Doc'             => $request->tDoc
                , 'Desp'            => $despTransf
                , 'ValorVenc'       => $request->tValorPagto*-1
                , 'DataVencBaixa'   => $request->tDataPagto
                , 'DataPagto'       => $request->tDataPagto
                , 'ValorPagto'      => $request->tValorPagto*-1
                , 'Obs'             => $request->tObs
                , 'CodBancoMov'     => $request->tCodBancoMovD
                , 'DataConc'        => $request->tDataPagto
            ]);
            $fluxo->save();

            $fluxo = new fluxo([
                'Boleto'            => 'Não'
                , 'Imprimir'        => 'Sim'
                , 'Doc'             => $request->tDoc
                , 'Desp'            => $despTransf
                , 'ValorVenc'       => $request->tValorPagto
                , 'DataVencBaixa'   => $request->tDataPagto
                , 'DataPagto'       => $request->tDataPagto
                , 'ValorPagto'      => $request->tValorPagto
                , 'Obs'             => $request->tObs
                , 'CodBancoMov'     => $request->tCodBancoMovC
                , 'DataConc'        => $request->tDataPagto
            ]);
            $fluxo->save();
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

    public function destroyTransf(Request $Request)
    {
        $N =$Request->id;
        $Desp = fluxo::find($N)->Desp;
        if($Desp<0){
            fluxo::where('Desp',$Desp)->whereNull('Tipo')->delete();
        }
        return response()->json([
            'message'   => 'Success',
            'title'     => 'Success',
            'type'      => 'success',
            'acao'      => 'voltar',
            'html'      => 'Cadastro Eliminado com sucesso!',
            'timer'     => 500
        ], 200);

    }

    public function geraNrNotaFin(Request $Request)
    {
        $nrNorta = serie::find($Request->CodSerie)->NumNf;
        return $nrNorta;
    }

    public function fluxoNovo(Request $Request)
    {
        $Condicao       = $Request->Condicao;
        $Tipo           = $Request->Tipo;
        $NF             = $Request->NF;
        $CodSerie       = $Request->CodSerie;
        $Dpl            = $Request->Dpl;
        $Boleto         = $Request->Boleto;
        $Imprimir       = $Request->Imprimir;
        $Lanc           = $Request->Lanc;
        $Doc            = $Request->Doc;
        $Fornecedor     = $Request->Fornecedor;
        $CodCa          = $Request->CodCa;
        $Desp           = $Request->Desp;
        $Valor          = $Request->Valor;
        $DataCom        = $Request->DataCom;
        $DataVenc       = $Request->DataVenc;
        $ValorVenc      = $Request->ValorVenc;
        $DataVencBaixa  = $Request->DataVencBaixa;
        $DataPagto      = null;
        $ValorPagto     = $Request->ValorPagto;
        $Obs            = $Request->Obs;
        $CodBancoMov    = $Request->CodBancoMov;
        $DataConc       = $Request->DataConc;
        $emissao_vencimento = $Request->emissao_vencimento;

        if($Tipo=='CRÉDITO'){
            $NumNf = (serie::find($CodSerie)->NumNf)+1;
            $serie = serie::find($CodSerie);
            $serie->NumNf = $NumNf;
            $serie->save();
        }


        if($Condicao=='aVista'){
            $DataPagto      = $Request->DataCom;
            $fluxo = addFluxo::addFluxo($Tipo, $NF, $CodSerie, $Dpl, $Boleto, $Imprimir, $Lanc, $Doc, $Fornecedor, $CodCa, $Desp, $Valor, $DataCom, $DataVenc, $ValorVenc, $DataVencBaixa, $DataPagto, $ValorPagto, $Obs, $CodBancoMov, $DataConc);
            return $fluxo;
        }else{
            foreach($Dpl as $key=>$Dpl1){

                $Dpl1 ;
                $Valor1 = $Valor[$key];
                $ValorVenc = $Valor1;
                $DataVenc1 = $DataVenc[$key];
                $DataVencBaixa = $DataVenc1;
                if($emissao_vencimento=='S'){
                    $DataCom = $DataVenc1;
                }
                $fluxo = addFluxo::addFluxo($Tipo, $NF, $CodSerie, $Dpl1, $Boleto, $Imprimir, $Lanc, $Doc, $Fornecedor, $CodCa, $Desp, $Valor1, $DataCom, $DataVenc1, $ValorVenc, $DataVencBaixa, $DataPagto, $ValorPagto, $Obs, $CodBancoMov, $DataConc);

            };
            return $fluxo;
        }
    }

    public function listAllSaldoBancario(Request $request)
    {
        $dateForm = $request->except('_token');
        session()->put('dateForm', $dateForm);
        $imprimir = 'N';
        $consultar = 'N';
        $filtros = [];
        $filtrosSaldoInicial=[];
        $fluxo = [];
        $saldoInicial = 0;$saldoInicialAc = 0;$movAcC=0;$movAcD=0;$saldoRel=0;

        if(array_key_exists('origem',$dateForm)){
            if($dateForm['origem']){
                $imprimir = $dateForm['origem'];
            }
        }

        if(array_key_exists('CodBancoMov',$dateForm)){
            if($dateForm['CodBancoMov']){
                $filtros[]=['CodBancoMov',$dateForm['CodBancoMov']];
                $filtrosSaldoInicial[]=['CodBancoMov',$dateForm['CodBancoMov']];
                session()->put('CodBancoMov', $dateForm['CodBancoMov']);
                $consultar = 'S';
            }else{$consultar = 'N';}
        };
        if(array_key_exists('TipoData',$dateForm)){
            if($dateForm['TipoData']){
                $tipoData = $dateForm['TipoData'];
                session()->put('TipoData', $dateForm['TipoData']);
            }
        }else{
            $tipoData = 'DataPagto';
        }
        if(array_key_exists('dtI',$dateForm)){
            if($dateForm['dtI']){
                $filtros[]=[$tipoData,'>=',$dateForm['dtI']];
                $filtros[]=[$tipoData,'<=',$dateForm['dtF']];

                $filtrosSaldoInicial[]=[$tipoData,'<',$dateForm['dtI']];
            }
        }else{
            $filtros[]=['DataCom','>=',date('Y-m-d')];
            $filtros[]=['DataCom','<=',date('Y-m-d')];
            $dateForm['dtI'] = date('Y-m-d');
            $dateForm['dtF'] = date('Y-m-d');
            session()->put('dtI', $dateForm['dtI']);
            session()->put('dtF', $dateForm['dtF']);
        }

        $banco = bancos::orderBy('Banco')->get();

        if($consultar =='S'){
            $saldoInicial = fluxo::where($filtrosSaldoInicial)->sum('ValorVenc');
            $saldoInicialAc = fluxo::where('CodBancoMov',$dateForm['CodBancoMov'])->where('DataPagto','<',$dateForm['dtF'])->whereNull('DataConc')->sum('ValorPagto');
            $movAcC = fluxo::where('CodBancoMov',$dateForm['CodBancoMov'])->whereNull('DataConc')->where('ValorVenc','>','0')->whereBetween('DataPagto',[$dateForm['dtI'],$dateForm['dtF']])->sum('ValorPagto');
            $movAcD = fluxo::where('CodBancoMov',$dateForm['CodBancoMov'])->whereNull('DataConc')->where('ValorVenc','<','0')->whereBetween('DataPagto',[$dateForm['dtI'],$dateForm['dtF']])->sum('ValorPagto');
            $saldoRel = fluxo::where('CodBancoMov',$dateForm['CodBancoMov'])->where('DataPagto','<=',$dateForm['dtF'])->sum('ValorPagto');
            $fluxo = ConsultaFluxo::consultaExtrato($filtros);
        }


        if($imprimir != 'S' && $imprimir != 'E'){
            // listas do formulário "Lançar" da importação de extrato (só quando há banco escolhido)
            $conta = $Ca = $cli = $serie = collect();
            if (!empty($dateForm['CodBancoMov'])) {
                $conta = conta::orderBy('Conta')->get();
                $Ca    = ca::orderBy('Ca')->get();
                $cli   = clientes::orderBy('Razao')->get(['Cod', 'Razao']);
                $serie = serie::orderBy('Serie')->get();
            }
            return view('financeiro.listAllSaldoBanco', compact('fluxo','saldoInicial','saldoInicialAc','movAcC','movAcD','saldoRel','banco','dateForm','conta','Ca','cli','serie'));
        }elseif($imprimir =='E'){
            $bco = $fluxo[0]->Banco;
            $nomeArquivo = 'Saldo '.$bco.'.xls';
            return Excel::download(new SaldoExcel($fluxo,$saldoInicial,$saldoInicialAc,$movAcC,$movAcD,$saldoRel,$banco,$dateForm), $nomeArquivo);
        }else{
            $fileName = 'extrato.pdf';
            $mpdf = new \Mpdf\Mpdf([
                'format' => 'A4',
                'margin_left'   => 15,
                'margin_rigth'  => 10,
                'margin_top'    => 15,
                'margin_bottom' => 15,
                'margin_header' => 0,
                'margin_footer' => 0
            ]);

            $html = view('financeiro.imprimeExtratoPdf', compact('fluxo','saldoInicial','saldoInicialAc','movAcC','movAcD','saldoRel','banco','dateForm'));
            $html->render();
            $mpdf->AddPage('P');
            $mpdf->WriteHTML($html);
            $mpdf->Output($fileName, 'I');
        }
    }

    public function conciliar(Request $request)
    {
        $fluxo = fluxo::find($request->id);

        try{
            $fluxo = fluxo::find($request->id);
            $fluxo->DataConc = $request->DataConc;
            $fluxo->save();
        }catch(\Exception $e){
            return response()->json($e);
        }
        return response()->json('success');
    }
    public function conciliarVarios(Request $request)
    {
        foreach($request->id as $item)
        {
            try{
                $fluxo = fluxo::find($item);
                $fluxo->DataConc = $request->DataConc;
                $fluxo->save();
            }catch(\Exception $e){
                dd($e);
                return response()->json($e);
            }
        }
        return response()->json('success');
    }

    public function imprimeRecibo($N)
    {
        $recibo = fluxo::leftJoin('cli','cli.Cod','Fluxo.Fornecedor')
                        ->select([
                            'cli.Razao as ClienteRazao'
                            , 'cli.Ender as ClienteEnder'
                            , 'cli.Cep as ClienteCep'
                            , 'cli.Bairro as ClienteBairro'
                            , 'cli.Mun as ClienteCidade'
                            , 'cli.Uf  as ClienteUf'
                            , 'cli.Cnpj as ClienteCnpj'
                            , db::raw("coalesce(ValorPagto, Valor) as Valor")
                            , 'fluxo.Dpl'
                            , 'Fluxo.Obs'
                            , 'Fluxo.Tipo'
                            , 'Fluxo.Fornecedor'
                            , db::raw("coalesce(DataPagto, CURRENT_DATE()) as DataPagto")
                        ])
                        ->where('Fluxo.N',$N)
                        ->first();
        $ValorExtenso = Helper::extenso(($recibo->Valor<0)?$recibo->Valor*-1:$recibo->Valor);

        ($recibo->Tipo=='CRÉDITO')? $codEmp = 1 : $codEmp=$recibo->Fornecedor ;
        $empresa = clientes::where('Cod',$codEmp)->first([
            'cli.Razao as EmpresaRazao'
            , 'cli.Ender as EmpresaEnder'
            , 'cli.Cep as EmpresaCep'
            , 'cli.Bairro as EmpresaBairro'
            , 'cli.Mun as EmpresaMun'
            , 'cli.Uf  as EmpresaUf'
            , 'cli.Cnpj as EmpresaCnpj'
            , 'cli.Fone as EmpresaFone'
        ]);

        ($recibo->Tipo!='CRÉDITO')? $codCli = 1 : $codCli=$recibo->Fornecedor ;
        $cliente = clientes::where('Cod',$codCli)->first([
            'cli.Razao as EmpresaRazao'
            , 'cli.Ender as EmpresaEnder'
            , 'cli.Cep as EmpresaCep'
            , 'cli.Bairro as EmpresaBairro'
            , 'cli.Mun as EmpresaMun'
            , 'cli.Uf  as EmpresaUf'
            , 'cli.Cnpj as EmpresaCnpj'
            , 'cli.Fone as EmpresaFone'
        ]);

        $fileName = 'extrato.pdf';
        $mpdf = new \Mpdf\Mpdf([
            'format' => 'A4',
            'margin_left'   => 15,
            'margin_rigth'  => 10,
            'margin_top'    => 15,
            'margin_bottom' => 15,
            'margin_header' => 0,
            'margin_footer' => 0
        ]);

        $html = view('financeiro.imprimeReciboPdf', compact('empresa','cliente','recibo','ValorExtenso','N'));
        $html->render();
        $mpdf->AddPage('P');
        $mpdf->WriteHTML($html);
        $mpdf->Output($fileName, 'I');

    }

    public function baixaVarios(Request $request)
    {
        if ($bloq = $this->bloqueioAutorizacao((array) $request->N)) { return $bloq; }
        // dd($request);
        $DataPagto      = $request->mbvDatBaixa;
        $CodBancoMov    = $request->mbvCodBancoMov;
        $DataConc       = $request->DataConc;
        foreach($request->N as $N){
            if(is_numeric($N)){
                $fluxo = fluxo::find($N);
                try{
                    $fluxo->DataPagto       = $DataPagto;
                    $fluxo->ValorPagto      = $fluxo->Valor;
                    $fluxo->CodBancoMov     = $CodBancoMov;
                    $fluxo->DataConc        = $DataConc;
                    $fluxo->DataVencBaixa   = $DataPagto;
                    $fluxo->ValorVenc       = $fluxo->Valor;
                    $fluxo->Doc             = ($fluxo->Doc=='Em Aberto')? null : $fluxo->Doc;
                    $fluxo->save();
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
            }
        }
        return response()->json([
                'message'   => 'Success',
                'title'     => 'Success',
                'type'      => 'success',
                'acao'      => 'atualizar',
                'html'      => 'Baixa realizada com sucesso!',
                'timer'     => 500
            ], 200);
    }

    public function buscaDespesa(Request $request)
    {
        ($request->Tipo=='DÉBITO')? $Tipo ='Debito' : $Tipo = 'Credito';
        $despesas = conta::where($Tipo,-1)->get();
        return $despesas;
    }
    public function geraFatura(Request $request)
    {
        $nr_fatura = fluxo::max('nr_fatura');
        ($nr_fatura)? $nr_fatura = Helper::inteiro($nr_fatura)+1 : $nr_fatura=1;
        $nr_fatura = 'FT_'.str_pad($nr_fatura,6,'0',STR_PAD_LEFT);
        $total = 0;
        $obs = '';
        foreach($request->N as $N){
            if(is_numeric($N)){
                $fluxo = fluxo::find($N);
                $total = $total+$fluxo->Valor;

                $fluxo->Doc         = $nr_fatura;
                $fluxo->DataPagto   = date('Y-m-d');
                $fluxo->ValorPagto  = $fluxo->Valor;
                $fluxo->CodBancoMov = 0;
                $fluxo->DataVencBaixa=null;
                $fluxo->ValorVenc    = 0;
                $fluxo->nr_fatura   = $nr_fatura;
                $fluxo->save();

                $obs.=$fluxo->Dpl.', ';
            }
        }
        $fluxoInsert = fluxo::where('N',$N)->first();
        $fluxoNew = $fluxoInsert->replicate();
        $fluxoNew->save();
        $NewN = $fluxoNew->N;
        $fluxo = fluxo::find($NewN);

        ($total>0)? $Tipo = 'CRÉDITO' : $Tipo = 'DÉBITO';

        $fluxo->Tipo        = $Tipo;
        $fluxo->Dpl         = $nr_fatura;
        $fluxo->Valor       = $total;
        $fluxo->ValorVenc   = $total;
        $fluxo->Obs         = 'Fatura Gerada das Dpl: '.$obs;
        $fluxo->DataPagto   = null;
        $fluxo->ValorPagto  = null;
        $fluxo->CodBancoMov = null;
        $fluxo->save();
    }

    public function consultaChp(Request $request)
    {
        $dateForm = $request->except('_token');
        $filtros = [];
        $filtros[] = ['Tipo','CRÉDITO'];
        $filtros[] = ['CodBanco', $request->CodBancoMov];

        if(array_key_exists('Cedente',$dateForm)){
            if($dateForm['Cedente']){
                $filtros[] = ['Cedente', $dateForm['Cedente']];
            }
        };
        if(array_key_exists('CpfCedente',$dateForm)){
            if($dateForm['CpfCedente']){
                $filtros[] = ['CpfCedente', $dateForm['CpfCedente']];
            }
        };
        if(array_key_exists('cheque',$dateForm)){
            if($dateForm['cheque']){
                $filtros[] = ['Dpl', $dateForm['cheque']];
            }
        };
        if(array_key_exists('vencimento',$dateForm)){
            if($dateForm['VenctoCh']){
                $filtros[] = ['VenctoCh', $dateForm['VenctoCh']];
            }
        };
        if(array_key_exists('valor',$dateForm)){
            if($dateForm['valor']){
                $filtros[] = ['Valor', $dateForm['valor']];
            }
        };
        $cheques = fluxo::where($filtros)
                        ->whereNull('BaixaCh')
                        ->orderBy('VenctoCh')
                        ->get([
                            'N'
                            , 'Cedente'
                            , 'CPFCedente'
                            , 'VenctoCh'
                            , 'BaixaCh'
                            , 'DestinoCh'
                            , 'ValorVenc'
                            , 'Dpl'
                        ]);
        // dd($cheques);
        return response()->json($cheques);
    }


    /**********************************************************************/
    public function baixaCaConta(Request $request){
        $ca = ca::orderBy('Ca')->get();
        $conta = conta::orderBy('Conta')->get();
        return view('financeiro.baixaCaConta',compact('ca','conta'));
    }
    public function listBaixaContabilidade(Request $request){
        $conta = conta::orderBy('Conta')->get();
        return view('financeiro.listBaixaContabilidade',compact('conta'));
    }
    public function baixaContabildiade(Request $request){
        $ano = $request->ano;
        $mes = $request->mes;
        $Tipo =  $request->Tipo;
        $conta = '';
        if($request->conta){
            foreach($request->conta as $item)
            {
                $conta .= $item.',';
            }
            $conta = rtrim($conta, ',');
            $conta = " AND Desp in ($conta)";
        }

        $sql="
            SELECT
                fluxo.DataConc			AS Data_pagamento
                ,fluxo.Dpl 				AS Nr_Nota_fiscal
                ,bancos.Banco 			AS Banco_pago
                ,CASE
                    WHEN fluxo.ValorPagto < 0 THEN fluxo.ValorPagto*-1
                    ELSE fluxo.ValorPagto
                END AS Valor_pago
                ,CASE
                    WHEN fluxo.codca IS NOT NULL
                    THEN fluxo.CodCa
                ELSE 0
                END 					AS Cod_centro_custo
                ,CASE
                    WHEN fluxo.codca IS NOT NULL
                    THEN ca.Ca
                    ELSE 'TRANSFERENCIA'
                END  					AS Centro_custo

                ,cli.Cnpj AS Cnpj
                ,cli.Razao 				AS Forncedor
                ,CASE
                    WHEN fluxo.Desp IS NOT NULL
                    THEN fluxo.Desp
                    ELSE 0
                END					AS Cod_Despesa
                ,CASE
                    WHEN fluxo.codca IS NOT NULL
                    THEN conta.Conta
                    ELSE 'TRANSFERENCIA ENTRE CONTAS'
                END						AS Despesa
                ,fluxo.Tipo				AS Tipo
                ,fluxo.Lanc             as Lanc

            FROM fluxo
            LEFT JOIN bancos on bancos.Cod = fluxo.CodBancoMov
            LEFT JOIN conta ON conta.Cod = fluxo.Desp
            LEFT JOIN ca ON ca.Cod = fluxo.CodCa
            LEFT JOIN cli ON cli.Cod = fluxo.Fornecedor

            WHERE year(fluxo.DataConc) =  $ano
            AND month(fluxo.DataConc) = $mes
            and fluxo.Tipo	in ('$Tipo')
            $conta
            AND fluxo.Lanc = 'CONTA'
            AND fluxo.codbancomov IS NOT null
            AND fluxo.Fornecedor IS NOT null
        ";
        $resultado = DB::connection(session('base'))->select($sql);
        $nomeArquivo = 'BaixasContasPagar_'.$ano.'_'.$mes.'.xlsx';
        // return (new BaixaContabilidadeExport($resultado))->download('BaixasContasPagar.xlsx');
        return Excel::download(new BaixaContabilidadeExport($resultado), $nomeArquivo);

    }
    public function ImprimirbaixaCaConta(Request $request){
        $dataI = $request->dataI;
        $dataF = $request->dataF;
        $conta = '';
        foreach($request->conta as $item)
        {
            $conta .= $item.',';
        }
        $conta = rtrim($conta, ',');
        $cliente = $request->cliente;
        $ca = $request->ca;
        $tipo = $request->tipo;

        $ano = date('Y',strtotime($dataF));
        $mes = date('m',strtotime($dataF));
        $cub = cub::where('ano',$ano)->where('mes',$mes)->first();

        $sql = "
            SELECT
                Cod
                ,Razao
                ,Dpl
                ,Ca
                ,DataPagto
                ,ValorPagto
                ,Obs
                ,cub
                ,ValorPagto/cub AS VlrCub
                ,Valor
                ,DataVenc
            FROM
            (
                SELECT
                    cli.Cod
                    ,cli.Razao
                    ,fluxo.Dpl
                    ,ca.Ca
                    ,DataPagto
                    ,ValorPagto
                    ,Valor
                    ,DataVenc
                    ,fluxo.Obs
                    ,(SELECT valor_cub  FROM cub WHERE ano = year(DataPagto) AND mes =  MONTH(DataPagto)) AS cub
                FROM fluxo
                LEFT JOIN cli ON cli.Cod = fluxo.Fornecedor
                LEFT JOIN conta ON conta.Cod = fluxo.Desp
                LEFT JOIN ca ON ca.Cod = fluxo.CodCa
                WHERE CodCa = $ca
                AND Desp in ($conta)
                AND Tipo like '$tipo'
                AND DataPagto BETWEEN '$dataI' AND '$dataF'
                AND cli.Razao like '%$cliente%'
                ORDER BY Fornecedor,DataPagto
            )dados
        ";
        // dd($sql);
        $resultado = DB::connection(session('base'))->select($sql);
        $fileName = 'financeiro.Pdf';
        $mpdf = new \Mpdf\Mpdf([
            'format' => 'A4',
            'margin_left'   => 15,
            'margin_rigth'  => 10,
            'margin_top'    => 10,
            'margin_bottom' => 15,
            'margin_header' => 0,
            'margin_footer' => 5
        ]);

        $html = view('financeiro.Pdf',compact('resultado','dataI','dataF','cub','ano','mes'));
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
        $mpdf->Output($fileName, 'I');
    }

    public function vinculaFinanceiro(Request $request)
    {
        $dateForm = $request->except('_token');
        $filtros=[];

        if(array_key_exists('CodCa',$dateForm)){
            if($dateForm['CodCa']){
                $filtros[]=['CodCa',$dateForm['CodCa']];
            }
        };
        if(array_key_exists('Desp',$dateForm)){
            if($dateForm['Desp']){
                $filtros[]=['Desp',$dateForm['Desp']];
            }
        };

        $ca = ca::orderBy('Ca')->where('Cod','>=','2000')->where('Cod','<','3000')->OrderBy('Ca')->get();
        $conta = conta::orderBy('Conta')->where('Credito','-1')->where('conta','like','RECEITA%')->get();
        $cli = clientes::orderBy('Razao')->where('Cli','-1')->get(['Cod','Razao']);
        $fluxo = fluxo::where($filtros)
                        ->orderBy('N')
                        ->get();
        return view('financeiro.vinculaFinanceiro',compact('ca','conta','cli'));
    }

    public function listaRecebimento(Request $request)
    {
        $empreendimento = ca::where('Cod','>=',2000)->where('Cod','<=',2999)->orderBy('Ca')->get();
        return view('financeiro.listaRecebimento',compact('empreendimento'));
    }

    public function listaRecebimentoDados(Request $request)
    {
        $ca      = $request->ca;
        $ano     = $request->ano;
        $mes     = $request->mes;

        $inicio = Carbon::create($ano, $mes, 1)->startOfDay();           // 2026-02-01 00:00:00
        $fim    = Carbon::create($ano, $mes, 1)->endOfMonth()->endOfDay(); // 2026-02-29 23:59:59

        $fluxo = fluxo::leftJoin('cli','cli.Cod','fluxo.fornecedor')
                    ->leftJoin('Conta','Conta.Cod','fluxo.Desp')
                    ->leftJoin('reservas','reservas.Id','fluxo.id_reserva')
                    ->where('CodCa',$ca)
                    ->where(function ($q) use ($inicio, $fim) {
                            $q->whereNull('DataPagto')                       // a) ainda não pago
                            ->orWhereBetween('DataPagto', [$inicio, $fim]); // b) pago dentro do mês
                        })
                    ->where('conta.Conta','like','%receita%')
                    ->whereYear('DataVenc',$ano)
                    ->whereMonth('DataVenc',$mes)
                    ->orderBy('DataVenc')
                    ->orderBy('Razao')
                    ->get([
                        'DataVenc'
                        ,'Razao'
                        ,'valor_em_cub'
                        ,'Valor'
                        ,'DataPagto'
                        ,'Dpl'
                        ,'cli.tipo_envio'
                        ,'id_reserva'
                        ,'Dpl'
                        ,'fluxo.N'
                        ,'reservas.no_apto'
                        ,db::raw("(select max(Dpl) from fluxo as dpl where dpl.Fornecedor = fluxo.Fornecedor and dpl.NF = fluxo.NF and dpl.Desp = fluxo.Desp and dpl.CodCa = fluxo.CodCa )as maxDpl")
                    ]);


        if($fluxo){
            $valorEmCub = cub::where('ano',$ano)->where('mes',$mes)->first();
            if(!$valorEmCub){
                $valorEmCub = cub::orderBY('ano','Desc')->orderBy('mes','Desc')->first();
            }
            $ValorCub   = $valorEmCub->valor_cub;
            $dataCub    = $valorEmCub->ano.'/'.$valorEmCub->mes;
        }
        return response()->json([
            'valorCub'  => number_format($ValorCub,4,',','.'),
            'dataCub'   => $dataCub,
            'fluxo'     => $fluxo,
        ]);
    }

    /** Controle por unidade: unidades (reservas) de um empreendimento. */
    public function listaRecebimentoUnidades(Request $request)
    {
        $unidades = \App\Models\reservas::leftJoin('cli', 'cli.Cod', 'reservas.cod_cli')
            ->where('reservas.centro_custo', $request->ca)
            ->orderBy('reservas.no_apto')
            ->get(['reservas.Id', 'reservas.no_apto', 'cli.Razao']);

        return response()->json($unidades);
    }

    /**
     * Controle por unidade no formato da planilha: linhas = meses, colunas = anos,
     * cada ano com Cotação | Qtd moeda | Valor real. Somente leitura.
     */
    public function listaRecebimentoUnidadeDados(Request $request)
    {
        $dados = $this->planilhaUnidade((int) $request->reserva);
        return $dados ? response()->json($dados) : response()->json(['message' => 'Unidade não encontrada.'], 404);
    }

    /** Exporta a planilha da unidade para Excel. */
    public function listaRecebimentoUnidadeExcel($reserva)
    {
        $dados = $this->planilhaUnidade((int) $reserva);
        abort_if(!$dados, 404);
        $nome = 'controle_recebimentos_apto_' . preg_replace('/[^A-Za-z0-9_-]/', '', $dados['unidade']['apto']) . '.xlsx';
        return Excel::download(new \App\Exports\RecebimentoUnidadeExcel($dados), $nome);
    }

    /** PDF (mPDF, A4 paisagem) da planilha da unidade, aberto inline no navegador. */
    public function listaRecebimentoUnidadePdf($reserva)
    {
        $d = $this->planilhaUnidade((int) $reserva);
        abort_if(!$d, 404);
        $mpdf = new \Mpdf\Mpdf([
            'format' => 'A4-L',
            'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 15,
            'margin_header' => 0, 'margin_footer' => 5,
        ]);
        $mpdf->SetTitle('Controle de recebimentos - Apto ' . $d['unidade']['apto']);
        $mpdf->SetHTMLFooter('<table width="100%"><tr><td width="50%">{DATE j/m/Y}</td><td width="50%" align="right">{PAGENO}/{nbpg}</td></tr></table>');
        $mpdf->WriteHTML(view('financeiro.recebimentoUnidadePdf', compact('d'))->render());
        return response($mpdf->Output('controle_recebimentos.pdf', 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="controle_recebimentos_apto_' . preg_replace('/[^A-Za-z0-9_-]/', '', $d['unidade']['apto']) . '.pdf"',
        ]);
    }

    /** Cotações da moeda da unidade indexadas por AAAAMM (moeda_ptax; para CUB, completa com a tabela cub). */
    private function cotacoesDaMoeda($moedaId): array
    {
        if (!$moedaId) {
            return [];
        }
        $mapa = [];
        $moeda = \App\Models\moeda::find($moedaId);
        if ($moeda && strtolower(trim($moeda->moeda)) === 'cub') {
            foreach (cub::get(['ano', 'mes', 'valor_cub']) as $c) {
                if ((float) $c->valor_cub > 0) {
                    $mapa[$c->ano * 100 + $c->mes] = (float) $c->valor_cub;
                }
            }
        }
        foreach (\App\Models\moeda_ptax::where('moeda_id', $moedaId)->orderBy('data')->get(['ano', 'mes', 'valor']) as $p) {
            if ((float) $p->valor > 0) {
                $mapa[$p->ano * 100 + $p->mes] = (float) $p->valor;   // moeda_ptax prevalece
            }
        }
        ksort($mapa);
        return $mapa;
    }

    /** [valor, estimada]: cotação exata do ano/mês; sem ela, a última anterior (estimada = true). */
    private function cotacaoDoMes(array $mapa, $ano, $mes): array
    {
        $k = $ano * 100 + $mes;
        if (isset($mapa[$k])) {
            return [$mapa[$k], false];
        }
        $ant = null;
        foreach ($mapa as $kk => $v) {
            if ($kk > $k) {
                break;
            }
            $ant = $v;
        }
        return $ant !== null ? [$ant, true] : [null, false];
    }

    /** Dados do contrato (tabela reservas) exibidos no topo da planilha. */
    private function contratoDaUnidade($r, array $cotacoes): array
    {
        $moeda = $r->moeda_id ? \App\Models\moeda::find($r->moeda_id) : null;
        $cotBase = (float) $r->valor_cotacao;
        if ($cotBase <= 0 && $r->data_base) {
            $db = Carbon::parse($r->data_base);
            [$cotBase] = $this->cotacaoDoMes($cotacoes, $db->year, $db->month);
        }
        $cotBase = (float) $cotBase;
        $vl = (float) $r->vl_negociado;
        $qtd = $cotBase > 0 ? $vl / $cotBase : (float) $r->cubs;
        return [
            'status'      => $r->Status,
            'data_venda'  => $r->dt_reserva ? Carbon::parse($r->dt_reserva)->format('d/m/Y') : null,
            'data_base'   => $r->data_base ? Carbon::parse($r->data_base)->format('d/m/Y') : null,
            'valor'       => $vl,
            'permuta'     => (float) $r->vlrPermuta,
            'moeda'       => $moeda ? $moeda->moeda : null,
            'cotacao_base'=> $cotBase > 0 ? $cotBase : null,
            'qtd_moeda'   => $qtd > 0 ? $qtd : null,
            'comissao'    => (float) $r->Vlr_comissao,
            'm2'          => (float) $r->m2,
            'vagas'       => (int) $r->no_vagas_garagem,
            'descricao'   => $r->Desc_apto,
        ];
    }

    private function planilhaUnidade(int $idReserva): ?array
    {
        $reserva = \App\Models\reservas::leftJoin('cli', 'cli.Cod', 'reservas.cod_cli')
            ->leftJoin('ca', 'ca.Cod', 'reservas.centro_custo')
            ->where('reservas.Id', $idReserva)
            ->first(['reservas.*', 'cli.Razao', 'ca.Ca']);
        if (!$reserva) {
            return null;
        }

        $titulos = fluxo::leftJoin('Conta', 'Conta.Cod', 'fluxo.Desp')
            ->where('fluxo.id_reserva', $reserva->Id)
            ->where('conta.Conta', 'like', '%receita%')
            ->whereNotNull('fluxo.DataVenc')
            ->orderBy('fluxo.DataVenc')
            ->get(['fluxo.DataVenc', 'fluxo.Valor', 'fluxo.valor_em_cub', 'fluxo.valor_do_cub', 'fluxo.DataPagto', 'fluxo.ValorPagto']);

        $cotacoes = $this->cotacoesDaMoeda($reserva->moeda_id);
        $celulas = [];   // [ano][mes] => acumulado
        foreach ($titulos as $t) {
            $d   = Carbon::parse($t->DataVenc);
            $pago = $t->DataPagto || (float) $t->ValorPagto != 0.0;
            // valor real: pago = o que foi pago; em aberto = qtd de moeda x cotação do ano/mês
            [$cotT] = $this->cotacaoDoMes($cotacoes, $d->year, $d->month);
            if ($pago && (float) $t->ValorPagto != 0.0) {
                $valorT = (float) $t->ValorPagto;
            } elseif (!$pago && $cotT !== null && (float) $t->valor_em_cub > 0) {
                $valorT = (float) $t->valor_em_cub * $cotT;
            } else {
                $valorT = (float) $t->Valor;
            }
            $c   = &$celulas[$d->year][$d->month];
            $c   = $c ?? ['qtd' => 0.0, 'valor' => 0.0, 'n' => 0, 'pagos' => 0, 'cotacao' => null];
            $c['qtd']   += (float) $t->valor_em_cub;
            $c['valor'] += $valorT;
            $c['n']++;
            if ($pago) {
                $c['pagos']++;
            }
            if ($t->valor_do_cub !== null) {
                $c['cotacao'] = (float) $t->valor_do_cub;
            }
            unset($c);
        }

        $anos = array_keys($celulas);
        sort($anos);
        $totais = [];
        foreach ($anos as $a) {
            $totais[$a] = ['qtd' => 0.0, 'valor' => 0.0];
            foreach ($celulas[$a] as $m => &$c) {
                // cotação vem das tabelas por ano/mês (moeda_ptax; CUB também da tabela cub)
                [$cot, $est] = $this->cotacaoDoMes($cotacoes, $a, $m);
                if ($cot !== null) {
                    $c['cotacao'] = $cot;
                    $c['estimada'] = $est;
                } elseif ($c['qtd'] > 0) {
                    // unidade sem moeda/tabela: valor / quantidade
                    $c['cotacao'] = $c['valor'] / $c['qtd'];
                    $c['estimada'] = true;
                }
                $c['quitado'] = $c['pagos'] === $c['n'];
                $totais[$a]['qtd']   += $c['qtd'];
                $totais[$a]['valor'] += $c['valor'];
            }
            unset($c);
        }

        return [
            'unidade'  => ['id' => $reserva->Id, 'cod_cli' => $reserva->cod_cli, 'ca' => $reserva->centro_custo, 'apto' => (string) $reserva->no_apto, 'cliente' => $reserva->Razao, 'empreendimento' => $reserva->Ca],
            'contrato' => $this->contratoDaUnidade($reserva, $cotacoes),
            'anos'     => $anos,
            'celulas'  => $celulas,
            'totais'   => $totais,
            'geral'    => [
                'qtd'   => array_sum(array_column($totais, 'qtd')),
                'valor' => array_sum(array_column($totais, 'valor')),
            ],
        ];
    }

}

<?php

namespace App\Http\Controllers\pdf;

use Carbon\Carbon;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Models\ca;
use App\Models\cli_complemento;
use App\Models\clientes;
use App\Models\documento_modelo;
use App\Models\empresa;
use App\Models\fluxo;
use App\Models\reservas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use NumberFormatter;
use PhpParser\Node\Stmt\Foreach_;
use Mpdf\Mpdf as PDF;
use Illuminate\Support\Facades\Storage;
use IntlDateFormatter;
use PHPUnit\TextUI\Help;

mb_internal_encoding('UTF-8');

class PdfController extends Controller
{
    public function generate($modelo,$id)
    {
        $documento_id   = $modelo;
        $documento      = documento_modelo::where('id','=',$documento_id)->first();
        $modelo         = $documento->modelo;
        $tamanho        = $documento->tamanho;

        $reserva        = reservas::find($id);
        $cod_cli        = $reserva->cod_cli;
        $empresa        = empresa::first();
        $cliente        = clientes::where('Cod',$cod_cli)->first();
        $cli_complemento=cli_complemento::where('cli_cod',$cliente->Cod)->get();
        $representantes = [];
        foreach ($cli_complemento as $item) {
            $representantes[] = [
                'nome'            => $item->nome ?? '',
                'data_nascimento' => $item->data_nascimento ?? '',
                'naturalidade'    => $item->naturalidade ?? '',
                'profissao'       => $item->profissao ?? '',
                'cpf'             => $item->cpf ?? '',
                'ci'              => $item->ci ?? '',
                'estado_civil'    => $item->estado_civil ?? '',
                'cnh'             => $item->cnh ?? '',
            ];
        }

        $imovel         = ca::where('Cod',$reserva->centro_custo)->first();

        /*****************local e data****************************************************/
            $meses = [
                1=>'janeiro',2=>'fevereiro',3=>'março',4=>'abril',
                5=>'maio',6=>'junho',7=>'julho',8=>'agosto',
                9=>'setembro',10=>'outubro',11=>'novembro',12=>'dezembro'
            ];

            $data = strtotime($imovel->prev_conclusao);

            $local_data = $empresa->cidade . ', ' .
                        date('d', $data) . ' de ' .
                        $meses[date('n', $data)] . ' de ' .
                        date('Y', $data);



        /*****************Unidade criando tabela************************************************/
            $unidade     = self::unidade($id);
            $tabelaUnidade = view('pdf.unidade', compact('unidade'))->render();

        /*****************forma de pagamento criando tabela************************************************/
            $formaPgto      = self::formaPgto($id);
            $linhasPgto = $formaPgto['linhas'];
            $totalPgto  = $formaPgto['total'];
            $totalCub   = $formaPgto['total_cub'];

            // Renderiza a tabela em HTML (string) para inserir no modelo do documento
            $tabelaFormaPgto = view('pdf.forma_pgto', compact(
                'linhasPgto', 'totalPgto', 'totalCub'
            ))->render();

        /*****************forma propomente/comprador*******************************************************/
            $doc = preg_replace('/\D+/', '', (string) $cliente->Cnpj); // remove máscara (., -, /)
            // 11 = CPF | 14 = CNPJ
            $isCnpj = strlen($doc) > 11;
            $isCpf  = strlen($doc) === 11;

            // Renderiza o bloco do comprador conforme tipo


            $comprador = [
                'razao_social' => $cliente->Razao,
                'constituicao' => $cliente->constituicao,
                'cnpj' => $cliente->Cnpj,
                'jucesc' => $cliente->jusesc,
                'atividade' => $cliente->atividade,
                'telefone' => $cliente->Fone,
                'sede' => $cliente->Ender,
                'cidade' => $cliente->Mun,
                'uf' => $cliente->Uf,
                'bairro' => $cliente->Bairro,
                'cep' => $cliente->Cep,
                'email' =>$cliente->Email,
                'representante' => $representantes,
            ];



            $blocoComprador = $isCnpj
                ? view('pdf.comprador_pj', compact('comprador','doc'))->render()
                : view('pdf.comprador_pf', compact('cliente','representantes','doc'))->render();
        /**************************************************************************************************/


        $nr_orcamento = '';
        $documento_nome = '';

        $html       = $modelo;// carregando o modelo do documento
        /******************************** substituindo tags ***********************************************/
        $html = str_replace('#empresa_razao#'               , $empresa->razao, $html ) ;
        $html = str_replace('#empresa_endereco#'            , $empresa->endereco, $html ) ;
        $html = str_replace('#empresa_bairro#'              , $empresa->bairro, $html ) ;
        $html = str_replace('#empresa_cidade#'              , $empresa->cidade, $html ) ;
        $html = str_replace('#empresa_uf#'                  , $empresa->uf, $html ) ;
        $html = str_replace('#empresa_cnpj#'                , $empresa->cnpj, $html ) ;
        $html = str_replace('#empresa_ins_est#'             , $empresa->ins_est, $html ) ;
        $html = str_replace('#empresa_representante_legal#' , $empresa->representante_legal, $html ) ;

        $html = str_replace('#cliente_razao#'               , $cliente->Razao, $html ) ;
        $html = str_replace('#cliente_data_nascimento#'     , $cliente->data_nascimento, $html ) ;
        $html = str_replace('#cliente_nacionalidade#'       , $cliente->nacionalidade, $html ) ;
        $html = str_replace('#cliente_profissao#'           , $cliente->profissao, $html ) ;
        $html = str_replace('#cliente_cpf#'                 , $cliente->Cnpj, $html ) ;
        $html = str_replace('#cliente_cnh#'                 , $cliente->cnh, $html ) ;
        $html = str_replace('#cliente_estado_civil#'        , $cliente->estado_civil, $html ) ;
        $html = str_replace('#cliente_telefone#'            , $cliente->Fone, $html ) ;
        $html = str_replace('#cliente_endereco#'            , $cliente->Ender, $html ) ;
        $html = str_replace('#cliente_bairro#'              , $cliente->Bairro, $html ) ;
        $html = str_replace('#cliente_cep#'                 , $cliente->Cep, $html ) ;
        $html = str_replace('#cliente_cidade#'              , $cliente->Mun, $html ) ;
        $html = str_replace('#cliente_uf#'                  , $cliente->Uf, $html ) ;
        $html = str_replace('#cliente_email#'               , $cliente->Email, $html ) ;

        $html = str_replace('#comprador#'                   , $blocoComprador, $html);

        $html = str_replace('#imovel_empreendimento#'       , $imovel->nome_obra, $html ) ;
        $html = str_replace('#imovel_endereco#'             , $imovel->endereco, $html ) ;
        $html = str_replace('#imovel_cidade#'               , $imovel->cidade, $html ) ;
        $html = str_replace('#imovel_bairro#'               , $imovel->bairro, $html ) ;
        $html = str_replace('#imovel_uf#'                   , $imovel->uf, $html ) ;
        $html = str_replace('#imovel_incorporacao#'         , $imovel->incorporacao, $html ) ;
        $html = str_replace('#imovel_cnpj#'                 , $imovel->cnpj, $html ) ;
        $html = str_replace('#imovel_prev_conclusao#'       , $imovel->prev_conclusao, $html ) ;

        // $html = str_replace('#unidade_especie#'             , 'APARTAMENTO', $html ) ;
        // $html = str_replace('#unidade_numero#'              , $reserva->no_apto, $html ) ;
        // $html = str_replace('#unidade_area_total#'          , $reserva->m2, $html ) ;
        // $html = str_replace('#unidade_area_privada#'        , $reserva->m2, $html ) ;
        // $html = str_replace('#unidade_valor#'               , number_format($reserva->vl_negociado,2,',','.'), $html ) ;
        // $html = str_replace('#unidade_valor_extenso#'       , Helper::extenso($reserva->vl_negociado), $html ) ;
        // $html = str_replace('#unidade_cubs#'                , number_format($reserva->cubs,2,',','.'), $html ) ;
        // $html = str_replace('#unidade_valor_extenso#'       , Helper::extenso($reserva->cubs), $html ) ;
        // $html = str_replace('#unidade_vigencia_cub#'        , Helper::formataData($reserva->data_base), $html ) ;

        $html = str_replace('#unidade#'                     , $tabelaUnidade, $html ) ;
        $html = str_replace('#formaPgto#'                   , $tabelaFormaPgto, $html ) ;
        $html = str_replace('#valor_venda#'                 , number_format($totalPgto,2,',','.'), $html ) ;
        $html = str_replace('#valor_venda_extenso#'         , Helper::extenso($totalPgto), $html );
        $html = str_replace('#valor_moeda#'                 , number_format($totalCub,3,',','.'), $html ) ;
        $html = str_replace('#mes_ano_moeda#'               , date('d/m/Y',strtotime($reserva->data_base)), $html) ;
        $html = str_replace('#previsao_entrega_obra#'       , date('d/m/Y',strtotime($imovel->prev_conclusao)), $html) ;
        $html = str_replace('#local_data#'                  , $local_data, $html) ;

        $html = str_replace('#vendedora_assinatura#'                  , ($empresa->representante_legal), $html) ;
        $html = str_replace('#comprador_assinatura#'                  , $cliente->Razao, $html) ;


        $htmlPDF = $html;

        /******** configurações pdf *************************/

        $cabecalho = '<table width="100%">
                        <tr>
                            <td><img src="'.asset("img/$empresa->logo").'" width="150"></td>
                            <td align="center">
                                '.$empresa->razao.'<br>
                                <span class="font10">
                                    '.$empresa->endereco.(!empty(trim($empresa->endereco)) ? ', ' : '').'
                                    '.$empresa->bairro.(!empty(trim($empresa->bairro)) ? ' - ' : '').'
                                    '.$empresa->cep.(!empty(trim($empresa->cep)) ? ' - ' : '').'
                                    '.$empresa->cidade.(!empty(trim($empresa->cidade)) ? ' - ' : '').'
                                    '.$empresa->uf.'
                                </span><br>
                            </td>
                        </tr>

                    </table><hr>';
        if($documento->tipo== 'Contrato'){
            $rodape = '<hr><table width="100%">';
            $rodape .='<tr>';
            $rodape .='<td width="80%" align="center">Contrato</td>';
            $rodape .= '<td width="20%" align="right"><span style="font-size:10px">Página {PAGENO} de {nb}</span></td>';
            $rodape .='</tr>';
            $rodape .='</table>';
        }else{
            $rodape = '<hr><table width="100%">';
            $rodape .='<tr>';
            $rodape .='<td width="90%" align="center"></td>';
            $rodape .= '<td width="10%" align="rigth"><span style="font-size:10px">'.$nr_orcamento.'| {PAGENO}/{nb}</span></td>';
            $rodape .='</tr>';
            $rodape .='</table>';
        }

        $fileName = $documento_nome.'.pdf';
        // dd($fileName);
        $mpdf = new PDF([
            'format' => $tamanho,
            'default_font'  => 'arial',
            'margin_top'    => intval($documento->margin_top),
            'margin_right'  => intval($documento->margin_rigth),
            'margin_bottom' => intval($documento->margin_bottom),
            'margin_left'   => intval($documento->margin_left),
            'margin_header' => intval(5),
            'margin_footer' => intval(10)
            ]);
        $html = view('pdf.pdf', compact('htmlPDF'));
        $html = $html->render();
        $mpdf->SetHTMLHeader($cabecalho);
        $mpdf->SetHTMLFooter($rodape);
        $mpdf->AddPage('P');
        $mpdf->SetTitle($fileName);
        $mpdf->WriteHTML($html);
        $mpdf->Output($fileName, 'I');

    }

    public static function formaPgto($reserva_id)
    {
        $tipoCase = "CASE
            WHEN Dpl LIKE '%/E%' THEN 'Entrada'
            WHEN Dpl LIKE '%/R%' THEN 'Balão'
            ELSE 'Parcelas'
        END";

        // Para Parcelas: NULL no group para juntar tudo em 1 linha
        // Para Entrada/Balão: agrupa por DataVenc
        $vencGroupCase = "CASE
            WHEN Dpl LIKE '%/E%' OR Dpl LIKE '%/R%' THEN DataVenc
            ELSE NULL
        END";

        $rows = Fluxo::query()
            ->where('id_reserva', $reserva_id)
            ->selectRaw("$tipoCase AS tipo")
            ->selectRaw("$vencGroupCase AS vencimento")                 // Entrada/Balão = DataVenc; Parcelas = NULL
            ->selectRaw("MIN(DataVenc) AS primeiro_vencimento")         // <-- pega o 1º vencimento do grupo
            ->selectRaw("COUNT(DISTINCT Dpl) AS qtde")
            ->selectRaw("SUM(Valor) AS total_valor")
            ->selectRaw("AVG(Valor) AS valor_parcela")
            ->selectRaw("AVG(valor_em_cub) AS valor_cub")               // vem do banco (média pra exibir “unitário”)
            ->groupByRaw("$tipoCase, $vencGroupCase")
            ->orderByRaw("vencimento IS NULL, vencimento")              // Entrada/Balão (com data) primeiro
            ->get();

        // Total R$ geral
        $totalGeral = (float) $rows->sum('total_valor');

        // Total CUB geral: soma direto da base (correto para total)
        $totalCub = (float) Fluxo::where('id_reserva', $reserva_id)->sum('valor_em_cub');

        return [
            'linhas'    => $rows,
            'total'     => $totalGeral,
            'total_cub' => $totalCub,
        ];
    }

    public static function unidade($reserva_id){
        $reserva = reservas::where('grupo_id',$reserva_id)->get();
        if(!$reserva){
            $reserva = reservas::where('Id',$reserva_id)->get();
        }

        return $reserva;
    }

}

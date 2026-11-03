<?php
namespace App\Helpers;

use App\Mail\mailComissao;
use App\Mail\newMail;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Factory;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class Helper {
    public static function arrayPaginator($query, $request, $registrosPorPagina) {
        $paginaAtual = $request->get('page', 1);
        $offset = ($paginaAtual * $registrosPorPagina) - $registrosPorPagina;

        return new LengthAwarePaginator(
            array_slice($query, $offset, $registrosPorPagina, true),
            count($query), $registrosPorPagina, $paginaAtual,
            ['path' => $request->url(), 'query' => $request->query()]
        );
    }

    public static function dataExtenso(){
        $dia = date('d');
        $mes = date('m');
        if($mes==1){$mes = 'Janeiro';}
        elseif($mes==2){$mes = 'Fevereiro';}
        elseif($mes==3){$mes = 'Março';}
        elseif($mes==4){$mes = 'Abril';}
        elseif($mes==5){$mes = 'Maio';}
        elseif($mes==6){$mes = 'Junho';}
        elseif($mes==7){$mes = 'Julho';}
        elseif($mes==8){$mes = 'Agosto';}
        elseif($mes==9){$mes = 'Setembro';}
        elseif($mes==10){$mes = 'Outubro';}
        elseif($mes==11){$mes = 'Novembro';}
        elseif($mes==12){$mes = 'Dezembro';}

        $ano = date('Y');
        $data = $dia.' de '.$mes.' de '.$ano;
        return $data;

    }

    public static function extenso($valor=0, $maiusculas=false) {
        // verifica se tem virgula decimal
        if (strpos($valor, ",") > 0) {
                // retira o ponto de milhar, se tiver
                $valor = str_replace(".", "", $valor);

                // troca a virgula decimal por ponto decimal
                $valor = str_replace(",", ".", $valor);
        }
        $singular = array("centavo", "real", "mil", "milhão", "bilhão", "trilhão", "quatrilhão");
        $plural = array("centavos", "reais", "mil", "milhões", "bilhões", "trilhões","quatrilhões");

        $c = array("", "cem", "duzentos", "trezentos", "quatrocentos",
                "quinhentos", "seiscentos", "setecentos", "oitocentos", "novecentos");
        $d = array("", "dez", "vinte", "trinta", "quarenta", "cinquenta",
                "sessenta", "setenta", "oitenta", "noventa");
        $d10 = array("dez", "onze", "doze", "treze", "quatorze", "quinze",
                "dezesseis", "dezesete", "dezoito", "dezenove");
        $u = array("", "um", "dois", "três", "quatro", "cinco", "seis",
                "sete", "oito", "nove");

        $z = 0;

        $valor = number_format($valor, 2, ".", ".");
        $inteiro = explode(".", $valor);
        $cont = count($inteiro);
        for ($i = 0; $i < $cont; $i++)
                for ($ii = strlen($inteiro[$i]); $ii < 3; $ii++)
                $inteiro[$i] = "0" . $inteiro[$i];

        $fim = $cont - ($inteiro[$cont - 1] > 0 ? 1 : 2);
        $rt = '';
        for ($i = 0; $i < $cont; $i++) {
                $valor = $inteiro[$i];
                $rc = (($valor > 100) && ($valor < 200)) ? "cento" : $c[$valor[0]];
                $rd = ($valor[1] < 2) ? "" : $d[$valor[1]];
                $ru = ($valor > 0) ? (($valor[1] == 1) ? $d10[$valor[2]] : $u[$valor[2]]) : "";

                $r = $rc . (($rc && ($rd || $ru)) ? " e " : "") . $rd . (($rd &&
                        $ru) ? " e " : "") . $ru;
                $t = $cont - 1 - $i;
                $r .= $r ? " " . ($valor > 1 ? $plural[$t] : $singular[$t]) : "";
                if ($valor == "000"

                )$z++; elseif ($z > 0)
                $z--;
                if (($t == 1) && ($z > 0) && ($inteiro[0] > 0))
                $r .= ( ($z > 1) ? " de " : "") . $plural[$t];
                if ($r)
                $rt = $rt . ((($i > 0) && ($i <= $fim) &&
                        ($inteiro[0] > 0) && ($z < 1)) ? ( ($i < $fim) ? ", " : " e ") : " ") . $r;
        }

        if (!$maiusculas) {
                return($rt ? $rt : "zero");
        } elseif ($maiusculas == "2") {
                return (strtoupper($rt) ? strtoupper($rt) : "Zero");
        } else {
                return (ucwords($rt) ? ucwords($rt) : "Zero");
        }
    }
 //fim da função

    public static function setQueryString($request) {
        session([
            'url' => $request->url(),
            'query' => $request->query()
        ]);
    }

    public static function xmlNfe($xml)
    {
        // $xmlDataString = file_get_contents(public_path('\\storage\app\public\xml\\'.$xml));
        // O caminho com '\' funcionava no servidor Windows do escritorio,
        // mas nao no container Linux. '/' funciona nos dois.
        $xmlDataString = file_get_contents(storage_path('app/public/xml/'.$xml));
        $xmlObject = simplexml_load_string($xmlDataString);
        $json = json_encode($xmlObject);
        $data = json_decode($json, true);


        (array_key_exists('NFe',$data))? $data = $data['NFe']['infNFe'] : $data = $data['infNFe'];


        $nf_nr = $data['ide']['nNF'];
        $dt_emissa =  date('Y-m-d',strtotime($data['ide']['dhEmi']));



        $Cnpj       = Str_pad($data['emit']['CNPJ'],14, '0', STR_PAD_LEFT);
        $Cnpj       = substr($Cnpj,-14,-12).'.'.substr($Cnpj,-12,-9).'.'.substr($Cnpj,-9,-6).'/'.substr($Cnpj,-6,-2).'-'.substr($Cnpj,-2);
        $Razao      = $data['emit']['xNome'];
        $Nome       = (array_key_exists('xFant',$data['emit']))?$data['emit']['xFant']: $data['emit']['xNome'];
        $Ender      = $data['emit']['enderEmit']['xLgr'];
        $Bairro     = $data['emit']['enderEmit']['xBairro'];
        $Mun        = $data['emit']['enderEmit']['xMun'];
        $Uf         = $data['emit']['enderEmit']['UF'];
        $Cep        = $data['emit']['enderEmit']['CEP'];
        $Ie         = $data['emit']['IE'];
        $Fone       = $data['emit']['enderEmit']['fone'];
        $Vlr        = 0;
        $Vlr_desconto =0;


        // dd($data['det']['prod']);
        if(array_key_exists('prod',$data['det'])){
            // dd($data['det']['prod']);
            $codigo_fornecedor = $data['det']['prod']['cProd'];
            $pro_cod_xml[]  = $codigo_fornecedor;
            $produto[]  = $data['det']['prod']['xProd'];
            $und[]      = $data['det']['prod']['uCom'];
            $qtd[]      = $data['det']['prod']['qCom'];
            $unt[]      = $data['det']['prod']['vUnCom'];
            $total[]    = $data['det']['prod']['vProd'] - ((array_key_exists('vDesc',$data['det']['prod'])) ? $data['det']['prod']['vDesc'] : 0 ) ;

        }else{
            foreach ($data['det'] as $key=>$item) {
                $vDesc = (array_key_exists('vDesc',$item['prod'])) ?  $item['prod']['vDesc'] : 0;
                $codigo_fornecedor = $item['prod']['cProd'];
                $pro_cod_xml[]  = $codigo_fornecedor;
                $produto[]  = $item['prod']['xProd'];
                $und[]      = $item['prod']['uCom'];
                $qtd[]      = $item['prod']['qCom'];
                $unt[]      = $item['prod']['vUnCom'];
                $total[]    = $item['prod']['vProd'] -  $vDesc ;
            }

        }

        if(array_key_exists('cobr',$data)){
            if((array_key_exists('fat',$data['cobr']))){
                $Vlr = (array_key_exists('vOrig',$data['cobr']['fat'])) ? $data['cobr']['fat']['vOrig'] : 0 ;
                $Vlr_desconto = (array_key_exists('vDesc',$data['cobr']['fat'])) ? $data['cobr']['fat']['vDesc'] : 0 ;
            }

            if(array_key_exists('dup',$data['cobr'])){
                if(array_key_exists('nDup',$data['cobr']['dup'])){
                    $nDup[]  =$data['cobr']['dup']['nDup'];
                    $dVenc[]  = $data['cobr']['dup']['dVenc'];
                    $vDup[]  = $data['cobr']['dup']['vDup'];
                }else{
                    foreach ($data['cobr']['dup'] as $key=>$item){
                        $nDup[]  =$item['nDup'];
                        $dVenc[]  = $item['dVenc'];
                        $vDup[]  = $item['vDup'];
                    }
                }
            }else{
                $nDup[]     = '';
                $dVenc[]    = '';
                $vDup[]     = '';
                $Vlr        = 0;
                $Vlr_desconto = 0;
            }
        }else{
            $nDup[]     = '';
            $dVenc[]    = '';
            $vDup[]     = '';
            $Vlr        = 0;
            $Vlr_desconto = 0;
        }

        return ([
            'nf_nr' => $nf_nr
            ,'dt_emissa' => $dt_emissa
            ,'Vlr' => $Vlr
            ,'Vlr_desconto' => $Vlr_desconto
            ,'Cnpj' => $Cnpj
            ,'Razao' => $Razao
            ,'Nome' => $Nome
            ,'Ender' => $Ender
            ,'Bairro' => $Bairro
            ,'Mun' => $Mun
            ,'Uf' => $Uf
            ,'Cep' => $Cep
            ,'Ie' => $Ie
            ,'Fone' => $Fone
            ,'pro_cod_xml' => $pro_cod_xml
            ,'produto' => $produto
            ,'und' => $und
            ,'qtd' => $qtd
            ,'unt' => $unt
            ,'total' => $total
            ,'nDup' => $nDup
            ,'dVenc' => $dVenc
            ,'vDup' => $vDup
        ]);

    }

    public static function inteiro($valor) {
        $valor = preg_replace("/[^0-9\.|,|]/", "", $valor);
        $valor = intval($valor);
        return $valor;
    }

    public static function formataValor($valor) {
        $valor = preg_replace("/[^0-9-\.|,|]/", "", $valor);
        $valor = str_replace(',','.',str_replace('.','',$valor));
        $valor = floatval($valor);
        return $valor;
    }
    public static function formataData($data) {
        $data = date('d/m/Y', strtotime($data));
        return $data;
    }


    public static function formataCpfCnpj($documento)
    {
        $doc = preg_replace('/\D+/', '', (string) $documento);

        if (strlen($doc) === 11) {
            // CPF: 000.000.000-00
            return preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $doc);
        }

        if (strlen($doc) === 14) {
            // CNPJ: 00.000.000/0001-00
            return preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $doc);
        }

        return $documento; // retorna como veio se não for 11/14
    }


    public static function env_email($data)
    {
        Mail::send(new newMail($data));
    }
    public static function env_email_comissao($data)
    {
        Mail::send(new mailComissao($data));
    }

}

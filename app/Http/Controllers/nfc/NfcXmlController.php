<?php

namespace App\Http\Controllers\nfc;

use App\Http\Controllers\Controller;
use App\Models\clientes;
use App\Models\empresa;
use App\Models\nfc;
use App\Models\produto_fornecedor;
use App\Models\proConversao;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Importacao de XML de NF-e (/nfc e /nfc/novo) em 4 etapas.
 * Nada aqui grava em nfc, nfc_itens ou fluxo: a gravacao continua sendo do formulario /nfc/novo.
 * Cada chamada reabre o XML original arquivado em storage/app/nfe_xml (o cliente nunca envia dados fiscais).
 */
class NfcXmlController extends Controller
{
    private const NS = 'http://www.portalfiscal.inf.br/nfe';
    // 44 posicoes = NF-e; 50 = NFS-e recebida (payload montado por NfseEntradaService)
    private const TOKEN_REGEX = '/^(\d{44}|\d{50})-[a-f0-9]{12}$/';
    private const TOLERANCIA_CENTAVOS = 0;

    /********************************* utilidades *********************************/

    private function con()
    {
        return DB::connection(session('base'));
    }

    private function digitos($valor): string
    {
        return preg_replace('/\D/', '', (string) $valor);
    }

    private function centavos($valor): int
    {
        return (int) round(((float) $valor) * 100);
    }

    private function reais(int $centavos): float
    {
        return round($centavos / 100, 2);
    }

    private function formataDoc(string $doc): string
    {
        if (strlen($doc) === 14) {
            return substr($doc, 0, 2) . '.' . substr($doc, 2, 3) . '.' . substr($doc, 5, 3) . '/' . substr($doc, 8, 4) . '-' . substr($doc, 12, 2);
        }
        if (strlen($doc) === 11) {
            return substr($doc, 0, 3) . '.' . substr($doc, 3, 3) . '.' . substr($doc, 6, 3) . '-' . substr($doc, 9, 2);
        }
        return $doc;
    }

    private function x($no, string $caminho): string
    {
        if (!$no) {
            return '';
        }
        $no->registerXPathNamespace('n', self::NS);
        $r = $no->xpath($caminho);
        return ($r && isset($r[0])) ? trim((string) $r[0]) : '';
    }

    private function garantirTabela(): void
    {
        // a tabela e criada pela migration 2026_10_26_120000_create_nfc_xml_table; nunca durante a requisicao
        if (!Schema::connection(session('base'))->hasTable('nfc_xml')) {
            throw new \RuntimeException('Tabela nfc_xml inexistente nesta base. Execute: php artisan migrate');
        }
    }

    private function caminhoXml(string $token): string
    {
        return storage_path('app/nfe_xml/' . $token . '.xml');
    }

    private function erro(array $erros, int $status = 422)
    {
        return response()->json(['ok' => false, 'erros' => array_values($erros)], $status);
    }

    /********************************* leitura do XML *********************************/

    /** @return array{erros:array,dados:?array} */
    private function lerXml(string $conteudo): array
    {
        $erros = [];
        $bruto = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo);

        if (stripos($bruto, '<!DOCTYPE') !== false || stripos($bruto, '<!ENTITY') !== false) {
            return ['erros' => ['XML recusado: declaracoes DOCTYPE/ENTITY nao sao permitidas.'], 'dados' => null];
        }

        $anterior = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($bruto, 'SimpleXMLElement', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        if (!$xml) {
            return ['erros' => ['O arquivo nao e um XML valido ou esta corrompido.'], 'dados' => null];
        }
        $xml->registerXPathNamespace('n', self::NS);

        $infs = $xml->xpath('//n:infNFe');
        if (!$infs) {
            return ['erros' => ['O arquivo nao e uma NF-e (grupo infNFe nao encontrado no namespace portalfiscal.inf.br/nfe).'], 'dados' => null];
        }
        $inf = $infs[0];

        $chave = preg_replace('/^NFe/', '', (string) $inf['Id']);
        $modelo = $this->x($inf, 'n:ide/n:mod');

        /* protocolo: tem que ser do mesmo documento */
        $prot = null;
        foreach ($xml->xpath('//n:protNFe/n:infProt') ?: [] as $p) {
            if ($this->x($p, 'n:chNFe') === $chave) {
                $prot = $p;
                break;
            }
        }
        if (!$prot) {
            $protAny = $xml->xpath('//n:protNFe/n:infProt');
            $prot = $protAny ? $protAny[0] : null;
        }

        $dhEmi = $this->x($inf, 'n:ide/n:dhEmi') ?: $this->x($inf, 'n:ide/n:dEmi');
        $emitDoc = $this->digitos($this->x($inf, 'n:emit/n:CNPJ') ?: $this->x($inf, 'n:emit/n:CPF'));
        $destDoc = $this->digitos($this->x($inf, 'n:dest/n:CNPJ') ?: $this->x($inf, 'n:dest/n:CPF'));

        $tot = [];
        foreach (['vProd', 'vDesc', 'vFrete', 'vSeg', 'vOutro', 'vST', 'vFCPST', 'vII', 'vIPI', 'vIPIDevol', 'vICMSDeson', 'vNF'] as $campo) {
            $tot[$campo] = $this->centavos($this->x($inf, 'n:total/n:ICMSTot/n:' . $campo));
        }

        $itens = [];
        $usados = [];
        foreach ($inf->xpath('n:det') ?: [] as $pos => $det) {
            $nItem = (int) $det['nItem'];
            if ($nItem <= 0 || isset($usados[$nItem])) { $nItem = $pos + 1; } // XML sem nItem valido: numera pela posicao
            $usados[$nItem] = true;
            $itens[] = [
                'nItem'  => $nItem,
                'cProd'  => $this->x($det, 'n:prod/n:cProd'),
                'cEAN'   => $this->x($det, 'n:prod/n:cEAN'),
                'xProd'  => $this->x($det, 'n:prod/n:xProd'),
                'NCM'    => $this->x($det, 'n:prod/n:NCM'),
                'uCom'   => $this->x($det, 'n:prod/n:uCom'),
                'qCom'   => (float) $this->x($det, 'n:prod/n:qCom'),
                'vUnCom' => (float) $this->x($det, 'n:prod/n:vUnCom'),
                'vProd'  => $this->centavos($this->x($det, 'n:prod/n:vProd')),
                'vDesc'  => $this->centavos($this->x($det, 'n:prod/n:vDesc')),
            ];
        }

        $parcelas = [];
        foreach ($inf->xpath('n:cobr/n:dup') ?: [] as $dup) {
            $parcelas[] = [
                'dpl'        => $this->x($dup, 'n:nDup'),
                'vencimento' => $this->x($dup, 'n:dVenc'),
                'valor'      => $this->centavos($this->x($dup, 'n:vDup')),
            ];
        }

        $dados = [
            'chave'    => $chave,
            'modelo'   => $modelo,
            'numero'   => $this->x($inf, 'n:ide/n:nNF'),
            'serie'    => $this->x($inf, 'n:ide/n:serie'),
            'natOp'    => $this->x($inf, 'n:ide/n:natOp'),
            'tpAmb'    => $prot ? $this->x($prot, 'n:tpAmb') : $this->x($inf, 'n:ide/n:tpAmb'),
            'emissao'  => substr($dhEmi, 0, 10),
            'emit'     => [
                'doc'     => $emitDoc,
                'razao'   => $this->x($inf, 'n:emit/n:xNome'),
                'fantasia' => $this->x($inf, 'n:emit/n:xFant'),
                'ie'      => $this->x($inf, 'n:emit/n:IE'),
                'ender'   => $this->x($inf, 'n:emit/n:enderEmit/n:xLgr'),
                'bairro'  => $this->x($inf, 'n:emit/n:enderEmit/n:xBairro'),
                'mun'     => $this->x($inf, 'n:emit/n:enderEmit/n:xMun'),
                'uf'      => $this->x($inf, 'n:emit/n:enderEmit/n:UF'),
                'cep'     => $this->x($inf, 'n:emit/n:enderEmit/n:CEP'),
                'fone'    => $this->x($inf, 'n:emit/n:enderEmit/n:fone'),
            ],
            'destDoc'  => $destDoc,
            'prot'     => [
                'presente'  => (bool) $prot,
                'nProt'     => $prot ? $this->x($prot, 'n:nProt') : '',
                'cStat'     => $prot ? $this->x($prot, 'n:cStat') : '',
                'xMotivo'   => $prot ? $this->x($prot, 'n:xMotivo') : '',
                'chNFe'     => $prot ? $this->x($prot, 'n:chNFe') : '',
                'dhRecbto'  => $prot ? $this->x($prot, 'n:dhRecbto') : '',
            ],
            'tot'      => $tot,
            'itens'    => $itens,
            'parcelas' => $parcelas,
        ];

        return ['erros' => $erros, 'dados' => $dados];
    }

    private function dvChaveValido(string $chave): bool
    {
        if (!preg_match('/^\d{44}$/', $chave)) {
            return false;
        }
        $soma = 0;
        $peso = 2;
        for ($i = 42; $i >= 0; $i--) {
            $soma += ((int) $chave[$i]) * $peso;
            $peso = $peso >= 9 ? 2 : $peso + 1;
        }
        $resto = $soma % 11;
        $dv = $resto < 2 ? 0 : 11 - $resto;
        return $dv === (int) $chave[43];
    }

    /** Despesas acessorias que compoem o total da NF-e (alem dos itens). */
    private function despesas(array $t): int
    {
        return $t['vFrete'] + $t['vSeg'] + $t['vOutro'] + $t['vST'] + $t['vFCPST'] + $t['vII'] + $t['vIPI'] + $t['vIPIDevol'];
    }

    private function descontos(array $t): int
    {
        return $t['vDesc'] + $t['vICMSDeson'];
    }

    private function destinatarioConfere(array $d): bool
    {
        foreach (empresa::all() as $e) {
            if ($this->digitos($e->cnpj) === $d['destDoc'] && $d['destDoc'] !== '') {
                return true;
            }
        }
        return false;
    }

    /** Regras fiscais do documento. Retorna lista de erros (vazia = valido). */
    private function validarDocumento(array $d): array
    {
        $erros = [];
        $chave = $d['chave'];

        if ($d['modelo'] !== '55') {
            $erros[] = 'Documento nao e NF-e modelo 55 (modelo informado: ' . ($d['modelo'] ?: 'nenhum') . ').';
        }

        if (!preg_match('/^\d{44}$/', $chave)) {
            $erros[] = 'Chave de acesso invalida: deve ter exatamente 44 digitos.';
        } else {
            if (!$this->dvChaveValido($chave)) {
                $erros[] = 'Chave de acesso invalida: digito verificador nao confere.';
            }
            if (substr($chave, 6, 14) !== $d['emit']['doc']) {
                $erros[] = 'A chave de acesso nao pertence ao CNPJ do emitente informado no XML.';
            }
            if ((int) substr($chave, 25, 9) !== (int) $d['numero']) {
                $erros[] = 'O numero da nota na chave de acesso difere do numero informado no XML.';
            }
        }

        $p = $d['prot'];
        if (!$p['presente']) {
            $erros[] = 'XML sem protocolo de autorizacao (protNFe). Importe o XML autorizado (nfeProc), nao a NF-e sem protocolo.';
        } else {
            if (!preg_match('/^\d{15}$/', $p['nProt'])) {
                $erros[] = 'Numero do protocolo de autorizacao ausente ou invalido.';
            }
            if ($p['chNFe'] !== $chave) {
                $erros[] = 'O protocolo pertence a outra chave de acesso (' . $p['chNFe'] . ').';
            }
            if (!in_array($p['cStat'], ['100', '150'], true)) {
                $erros[] = 'NF-e nao autorizada: situacao ' . $p['cStat'] . ' - ' . $p['xMotivo'] . '.';
            }
        }

        /* destinatario: notas vem no CNPJ das obras, entao a divergencia com a empresa e so aviso (ver resumo) */

        if (!$d['itens']) {
            $erros[] = 'A NF-e nao possui itens.';
        }

        /* totais */
        $t = $d['tot'];
        $somaItens = array_sum(array_column($d['itens'], 'vProd'));
        if ($somaItens !== $t['vProd']) {
            $erros[] = 'A soma dos itens (R$ ' . number_format($this->reais($somaItens), 2, ',', '.') . ') nao fecha com o total de produtos da NF-e (R$ ' . number_format($this->reais($t['vProd']), 2, ',', '.') . ').';
        }
        $calculado = $t['vProd'] - $this->descontos($t) + $this->despesas($t);
        if (abs($calculado - $t['vNF']) > self::TOLERANCIA_CENTAVOS) {
            $erros[] = 'Itens + despesas - descontos (R$ ' . number_format($this->reais($calculado), 2, ',', '.') . ') nao fecham com o total da NF-e (R$ ' . number_format($this->reais($t['vNF']), 2, ',', '.') . ').';
        }

        return $erros;
    }

    /** Reabre o XML arquivado a partir do token, validando-o de novo. */
    private function carregar(?string $token): array
    {
        if (!$token || !preg_match(self::TOKEN_REGEX, $token)) {
            return ['erros' => ['Importacao invalida. Selecione o XML novamente.'], 'dados' => null];
        }
        $arq = $this->caminhoXml($token);
        if (!is_file($arq)) {
            return ['erros' => ['XML original nao encontrado no arquivo. Selecione o XML novamente.'], 'dados' => null];
        }
        $r = $this->lerXml(file_get_contents($arq));
        if ($r['dados']) {
            $r['erros'] = $this->validarDocumento($r['dados']);
        }
        return $r;
    }

    /********************************* banco *********************************/

    private function localizaFornecedor(string $doc): array
    {
        $vazio = ['encontrado' => false, 'cod' => null, 'razao' => null, 'eh_fornecedor' => false];
        if ($doc === '') {
            return $vazio;
        }
        $linhas = $this->con()->table('cli')
            ->select('Cod', 'Razao', 'Forn')
            ->whereRaw("REPLACE(REPLACE(REPLACE(Cnpj,'.',''),'/',''),'-','') = ?", [$doc])
            ->orderBy('Forn')
            ->get();
        if ($linhas->isEmpty()) {
            return $vazio;
        }
        $l = $linhas->first();
        return [
            'encontrado'    => true,
            'cod'           => (int) $l->Cod,
            'razao'         => trim($l->Razao),
            'eh_fornecedor' => ((int) $l->Forn) === -1,
        ];
    }

    private function registroImportacao(string $chave): ?object
    {
        $r = $this->con()->table('nfc_xml')->where('chave', $chave)->first();
        if ($r && $r->id_nfc && !nfc::find($r->id_nfc)) {
            /* a nota gravada foi excluida depois: libera nova importacao */
            $this->con()->table('nfc_xml')->where('id', $r->id)->update(['id_nfc' => null, 'status' => 'conferencia']);
            $r->id_nfc = null;
        }
        return $r;
    }

    private function vinculoItens(array $itens, array $forn): array
    {
        $saida = [];
        foreach ($itens as $i) {
            $linha = [
                'nItem' => $i['nItem'], 'cProd' => $i['cProd'], 'cEAN' => $i['cEAN'], 'xProd' => $i['xProd'], 'NCM' => $i['NCM'],
                'uCom' => $i['uCom'], 'qCom' => $i['qCom'], 'vUnCom' => $i['vUnCom'],
                'vProd' => $this->reais($i['vProd']), 'vDesc' => $this->reais($i['vDesc']),
                'produto' => null, 'conversao' => null,
            ];

            if ($forn['encontrado'] && $forn['eh_fornecedor']) {
                $pf = produto_fornecedor::where('fornecedor_id', $forn['cod'])->where('codigo_fornecedor', $i['cProd'])->first();
                if ($pf) {
                    $prod = $this->con()->table('prod')->select('Id', 'descricao', 'und')->where('Id', $pf->produto_id)->first();
                    if ($prod) {
                        $linha['produto'] = ['id' => (int) $prod->Id, 'descricao' => trim($prod->descricao), 'und' => trim($prod->und)];
                        $linha['conversao'] = $this->conversaoDoItem((int) $prod->Id, trim($prod->und), $i['uCom']);
                    }
                }
            }
            $saida[] = $linha;
        }
        return $saida;
    }

    /** Mesma unidade = fator 1; senao procura prod_conversao (id_prod + unidade da nota). */
    private function conversaoDoItem(int $prodId, string $undEstoque, string $undNota): ?array
    {
        if (mb_strtoupper(trim($undEstoque)) === mb_strtoupper(trim($undNota))) {
            return ['fator' => 1, 'operador' => '*', 'origem' => 'mesma_unidade'];
        }
        $c = proConversao::where('id_prod', $prodId)->whereRaw('UPPER(TRIM(und)) = ?', [mb_strtoupper(trim($undNota))])->first();
        if ($c && (float) $c->fator > 0) {
            return ['fator' => (float) $c->fator, 'operador' => $c->operador === '/' ? '/' : '*', 'origem' => 'cadastrada'];
        }
        return null;
    }

    /********************************* resposta de resumo *********************************/

    private function resumo(string $token, array $d, array $avisos = [])
    {
        $forn = $this->localizaFornecedor($d['emit']['doc']);
        $t = $d['tot'];
        $somaParc = array_sum(array_column($d['parcelas'], 'valor'));
        $calculado = $t['vProd'] - $this->descontos($t) + $this->despesas($t);

        if ((int) $d['tpAmb'] === 2) {
            $avisos[] = 'NF-e emitida em ambiente de HOMOLOGACAO (sem valor fiscal).';
        }
        if (!$this->destinatarioConfere($d)) {
            $avisos[] = 'O destinatario (' . ($d['destDoc'] ? $this->formataDoc($d['destDoc']) : 'nao informado') . ') nao e o CNPJ da empresa (nota em nome de obra/projeto). Confira antes de continuar.';
        }
        if (!$d['parcelas']) {
            $avisos[] = 'O XML nao traz duplicatas: foi sugerida uma parcela unica, confira na etapa 4.';
        }

        if ($forn['encontrado']) {
            $existente = $this->con()->table('nfc')->where('id_fornecedor', $forn['cod'])->where('nr_nota', $d['numero'])->first();
            if ($existente) {
                $avisos[] = 'Ja existe a nota ' . $d['numero'] . ' lancada para este fornecedor (ID ' . $existente->Id . '). Confirme que nao e duplicidade.';
            }
        }

        $parcelas = [];
        foreach ($d['parcelas'] as $k => $p) {
            $parcelas[] = ['dpl' => $p['dpl'] !== '' ? $p['dpl'] : $d['numero'] . '/' . ($k + 1), 'vencimento' => $p['vencimento'], 'valor' => $this->reais($p['valor'])];
        }
        if (!$parcelas) {
            $parcelas[] = ['dpl' => $d['numero'] . '/1', 'vencimento' => $d['emissao'], 'valor' => $this->reais($t['vNF'])];
            $somaParc = $t['vNF'];
        }

        /* sugestao de conta: a ultima usada com este fornecedor */
        $sugestao = ['conta' => null, 'ca' => null];
        if ($forn['encontrado']) {
            $ult = $this->con()->table('nfc')->where('id_fornecedor', $forn['cod'])->orderByDesc('Id')->first(['id_conta', 'id_centro_custo']);
            if ($ult) {
                $sugestao = ['conta' => $ult->id_conta, 'ca' => $ult->id_centro_custo];
            }
        }

        return response()->json([
            'ok'     => true,
            'token'  => $token,
            'nota'   => [
                'chave' => $d['chave'], 'numero' => $d['numero'], 'serie' => $d['serie'], 'natOp' => $d['natOp'], 'emissao' => $d['emissao'],
                'protocolo' => $d['prot']['nProt'], 'recebimento' => $d['prot']['dhRecbto'],
                'cstat' => $d['prot']['cStat'], 'situacao' => $d['prot']['xMotivo'], 'ambiente' => (int) $d['tpAmb'],
            ],
            'emitente' => ['doc' => $this->formataDoc($d['emit']['doc']), 'razao' => $d['emit']['razao'], 'fantasia' => $d['emit']['fantasia']],
            'destinatario' => ['doc' => $this->formataDoc($d['destDoc']), 'confere' => $this->destinatarioConfere($d)],
            'fornecedor' => $forn,
            'totais' => [
                'vProd' => $this->reais($t['vProd']), 'descontos' => $this->reais($this->descontos($t)), 'despesas' => $this->reais($this->despesas($t)),
                'vNF' => $this->reais($t['vNF']), 'calculado' => $this->reais($calculado), 'fecha' => $calculado === $t['vNF'],
                'parcelas' => $this->reais($somaParc), 'parcelas_fecham' => $somaParc === $t['vNF'],
            ],
            'itens'    => $this->vinculoItens($d['itens'], $forn),
            'parcelas' => $parcelas,
            'sugestao' => $sugestao,
            'avisos'   => $avisos,
        ]);
    }

    /********************************* etapa 1: validar *********************************/

    public function validar(Request $request)
    {
        $arquivo = $request->file('arquivo');
        if (!$arquivo || !$arquivo->isValid()) {
            return $this->erro(['Selecione um arquivo XML.']);
        }
        if (strtolower($arquivo->getClientOriginalExtension()) !== 'xml') {
            return $this->erro(['O arquivo precisa ter extensao .xml.']);
        }
        if ($arquivo->getSize() > 5 * 1024 * 1024) {
            return $this->erro(['XML maior que 5 MB.']);
        }

        return $this->processarConteudo(file_get_contents($arquivo->getRealPath()));
    }

    /** Mesmas regras do upload, para um XML ja em memoria (upload ou documento recebido da SEFAZ). */
    public function processarConteudo(string $conteudo)
    {
        $r = $this->lerXml($conteudo);
        if (!$r['dados']) {
            return $this->erro($r['erros']);
        }
        $d = $r['dados'];

        $erros = $this->validarDocumento($d);
        if ($erros) {
            return $this->erro($erros);
        }

        try {
            $this->garantirTabela();
        } catch (\Exception $e) {
            return $this->erro(['Nao foi possivel preparar o controle de importacoes (nfc_xml): ' . $e->getMessage()], 500);
        }

        $reg = $this->registroImportacao($d['chave']);
        if ($reg && $reg->id_nfc) {
            return $this->erro(['Esta NF-e ja foi importada e gravada (nota ' . $d['numero'] . ', ID ' . $reg->id_nfc . '). Chave ' . $d['chave'] . '.']);
        }

        /* preserva o XML original, byte a byte, sem nunca sobrescrever */
        $hash = hash('sha256', $conteudo);
        $token = $d['chave'] . '-' . substr($hash, 0, 12);
        $dir = storage_path('app/nfe_xml');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $destino = $this->caminhoXml($token);
        if (!is_file($destino) && file_put_contents($destino, $conteudo) === false) {
            return $this->erro(['Nao foi possivel arquivar o XML original.'], 500);
        }

        if (!$reg) {
            $this->con()->table('nfc_xml')->insert([
                'chave' => $d['chave'], 'hash_sha256' => $hash, 'arquivo' => $token . '.xml', 'protocolo' => $d['prot']['nProt'],
                'cstat' => $d['prot']['cStat'], 'numero_nf' => $d['numero'], 'cnpj_emitente' => $d['emit']['doc'],
                'vl_nf' => $this->reais($d['tot']['vNF']), 'status' => 'conferencia', 'usuario_id' => auth()->id(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $this->resumo($token, $d);
    }

    public function resumoToken(Request $request)
    {
        $r = $this->carregar($request->token);
        if ($r['erros']) {
            return $this->erro($r['erros']);
        }
        return $this->resumo($request->token, $r['dados']);
    }

    /********************************* etapa 2: fornecedor *********************************/

    public function fornecedor(Request $request)
    {
        $r = $this->carregar($request->token);
        if ($r['erros']) {
            return $this->erro($r['erros']);
        }
        $d = $r['dados'];
        $forn = $this->localizaFornecedor($d['emit']['doc']);

        try {
            if ($request->acao === 'cadastrar' && !$forn['encontrado']) {
                $e = $d['emit'];
                $cod = clientes::max('Cod') + 1;
                $cliente = new clientes([
                    'Cod' => $cod, 'Razao' => $e['razao'], 'Nome' => $e['fantasia'] ?: $e['razao'], 'Ender' => $e['ender'],
                    'Bairro' => $e['bairro'], 'Mun' => $e['mun'], 'Uf' => $e['uf'], 'Cep' => $e['cep'],
                    'Cnpj' => $this->formataDoc($e['doc']), 'Ie' => $e['ie'], 'Fone' => $e['fone'], 'Forn' => -1,
                ]);
                $cliente->save();
            } elseif ($request->acao === 'marcar' && $forn['encontrado'] && !$forn['eh_fornecedor']) {
                $this->con()->table('cli')->where('Cod', $forn['cod'])->update(['Forn' => -1]);
            } else {
                return $this->erro(['Acao invalida para a situacao atual do fornecedor.']);
            }
        } catch (\Exception $e) {
            return $this->erro(['Falha ao cadastrar o fornecedor: ' . $e->getMessage()], 500);
        }

        return $this->resumo($request->token, $d);
    }

    /********************************* etapa 3: produtos *********************************/

    public function produtos(Request $request)
    {
        $termo = trim((string) $request->termo);
        if (mb_strlen($termo) < 2 && !ctype_digit($termo)) {
            return response()->json([]);
        }
        $q = $this->con()->table('prod')->select('Id', 'descricao', 'und');
        $q->where(function ($w) use ($termo) {
            $w->where('descricao', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $termo) . '%');
            if (ctype_digit($termo)) {
                $w->orWhere('Id', (int) $termo);
            }
        });
        $lista = $q->orderBy('descricao')->limit(20)->get()->map(function ($p) {
            return ['id' => (int) $p->Id, 'descricao' => trim($p->descricao), 'und' => trim($p->und)];
        });
        return response()->json($lista);
    }

    public function conversao(Request $request)
    {
        $prod = $this->con()->table('prod')->select('Id', 'und')->where('Id', (int) $request->produto)->first();
        if (!$prod) {
            return $this->erro(['Produto nao encontrado.']);
        }
        return response()->json(['ok' => true, 'und' => trim($prod->und), 'conversao' => $this->conversaoDoItem((int) $prod->Id, trim($prod->und), (string) $request->und)]);
    }

    /********************************* etapa 4: concluir *********************************/

    public function concluir(Request $request)
    {
        $r = $this->carregar($request->token);
        if ($r['erros']) {
            return $this->erro($r['erros']);
        }
        $d = $r['dados'];
        $t = $d['tot'];
        $erros = [];

        $reg = $this->registroImportacao($d['chave']);
        if ($reg && $reg->id_nfc) {
            return $this->erro(['Esta NF-e ja foi importada e gravada (ID ' . $reg->id_nfc . ').']);
        }

        $forn = $this->localizaFornecedor($d['emit']['doc']);
        if (!$forn['encontrado'] || !$forn['eh_fornecedor']) {
            $erros[] = 'O fornecedor precisa estar cadastrado (etapa 2) antes de concluir.';
        }

        /* itens: todos vinculados, uma vez cada */
        $enviados = [];
        foreach ((array) $request->itens as $it) {
            $enviados[(int) ($it['nItem'] ?? 0)] = $it;
        }
        $mapa = [];
        foreach ($d['itens'] as $i) {
            $it = $enviados[$i['nItem']] ?? null;
            $prodId = (int) ($it['produto'] ?? 0);
            $prod = $prodId ? $this->con()->table('prod')->select('Id', 'descricao', 'und')->where('Id', $prodId)->first() : null;
            if (!$prod) {
                $erros[] = 'Item ' . $i['nItem'] . ' (' . $i['xProd'] . '): sem produto interno vinculado.';
                continue;
            }
            $fator = (float) ($it['fator'] ?? 0);
            $op = ($it['operador'] ?? '*') === '/' ? '/' : '*';
            $mesma = mb_strtoupper(trim($prod->und)) === mb_strtoupper(trim($i['uCom']));
            if ($mesma) {
                $fator = 1;
                $op = '*';
            } elseif ($fator <= 0) {
                $erros[] = 'Item ' . $i['nItem'] . ' (' . $i['xProd'] . '): informe o fator de conversao de ' . $i['uCom'] . ' para ' . trim($prod->und) . '.';
                continue;
            }
            $mapa[$i['nItem']] = [
                'prod' => $prod, 'fator' => $fator, 'op' => $op, 'mesma' => $mesma,
                'salvarVinculo' => !empty($it['salvar_vinculo']), 'salvarConversao' => !empty($it['salvar_conversao']),
                'pedidoItem' => (int) ($it['pedido_item_id'] ?? 0), 'justificativa' => trim((string) ($it['justificativa'] ?? '')),
            ];
        }

        /* conta e centro de custo: somente no cabecalho */
        $conta = (int) $request->conta;
        $ca = (int) $request->ca;
        if (!$conta || !$this->con()->table('conta')->where('Cod', $conta)->exists()) {
            $erros[] = 'Selecione a Conta do cabecalho.';
        }
        if (!$ca || !$this->con()->table('ca')->where('Cod', $ca)->exists()) {
            $erros[] = 'Selecione o Centro de Custo.';
        }

        /* parcelas */
        $parcelas = [];
        $somaParc = 0;
        foreach ((array) $request->parcelas as $k => $p) {
            $venc = (string) ($p['vencimento'] ?? '');
            $val = $this->centavos($p['valor'] ?? 0);
            $dt = \DateTime::createFromFormat('Y-m-d', $venc);
            if (!$dt || $dt->format('Y-m-d') !== $venc) {
                $erros[] = 'Parcela ' . ($k + 1) . ': vencimento invalido.';
            } elseif ($venc < $d['emissao']) {
                $erros[] = 'Parcela ' . ($k + 1) . ': vencimento anterior a data de emissao.';
            }
            if ($val <= 0) {
                $erros[] = 'Parcela ' . ($k + 1) . ': valor deve ser maior que zero.';
            }
            $parcelas[] = ['dpl' => mb_substr(trim((string) ($p['dpl'] ?? '')), 0, 30) ?: $d['numero'] . '/' . ($k + 1), 'vencimento' => $venc, 'valor' => $this->reais($val)];
            $somaParc += $val;
        }
        if (!$parcelas) {
            $erros[] = 'Informe ao menos uma parcela.';
        } elseif ($somaParc !== $t['vNF']) {
            $erros[] = 'As parcelas (R$ ' . number_format($this->reais($somaParc), 2, ',', '.') . ') nao fecham com o total da NF-e (R$ ' . number_format($this->reais($t['vNF']), 2, ',', '.') . ').';
        }

        if ($erros) {
            return $this->erro($erros);
        }

        /* desconto geral (vDesc total + desoneracao) alem do desconto dos itens e rateado nos itens */
        $liquidos = [];
        foreach ($d['itens'] as $i) {
            $liquidos[$i['nItem']] = $i['vProd'] - $i['vDesc'];
        }
        $residual = $this->descontos($t) - array_sum(array_column($d['itens'], 'vDesc'));
        if ($residual > 0) {
            $base = array_sum($liquidos);
            $restante = $residual;
            $ultimo = array_key_last($liquidos);
            foreach ($liquidos as $n => $v) {
                $parte = $n === $ultimo ? $restante : (int) round($residual * $v / max($base, 1));
                $parte = min($parte, $v);
                $liquidos[$n] = $v - $parte;
                $restante -= $parte;
            }
        }

        /* vinculo item da NF x item do pedido (selecao explicita): mesmas regras da gravacao da nota */
        $reqPedido = ['fornecedor' => $forn['cod'], 'Ca' => $ca, 'Produto' => [], 'qtd' => [], 'qtdXml' => [], 'total' => [], 'pedido_item_id' => [], 'justificativa_excesso' => []];
        foreach ($d['itens'] as $i) {
            $m = $mapa[$i['nItem']];
            $qe = $m['op'] === '*' ? $i['qCom'] * $m['fator'] : $i['qCom'] / $m['fator'];
            $reqPedido['Produto'][] = (int) $m['prod']->Id;
            $reqPedido['qtd'][] = round($qe, 4);
            $reqPedido['qtdXml'][] = $i['qCom'];
            $reqPedido['total'][] = $this->reais($liquidos[$i['nItem']]);
            $reqPedido['pedido_item_id'][] = $m['pedidoItem'] ?: '';
            $reqPedido['justificativa_excesso'][] = $m['justificativa'];
        }
        $vinculoPedido = app(\App\Services\Pedido\PedidoRecebimentoService::class)->validarRequisicao(new Request($reqPedido), null);
        if ($vinculoPedido['erros']) {
            return $this->erro($vinculoPedido['erros']);
        }
        $linkPorPos = [];
        foreach ($vinculoPedido['links'] as $l) { $linkPorPos[$l['pos']] = $l; }

        /* grava vinculos/conversoes escolhidos e monta o payload de /nfc/novo */
        $itensPayload = [];
        try {
            foreach ($d['itens'] as $posItem => $i) {
                $m = $mapa[$i['nItem']];
                $prodId = (int) $m['prod']->Id;

                if ($m['salvarVinculo']) {
                    produto_fornecedor::where('fornecedor_id', $forn['cod'])->where('codigo_fornecedor', $i['cProd'])->delete();
                    $pf = new produto_fornecedor();
                    $pf->fornecedor_id = $forn['cod'];
                    $pf->produto_id = $prodId;
                    $pf->codigo_fornecedor = $i['cProd'];
                    $pf->save();
                }
                if ($m['salvarConversao'] && !$m['mesma']) {
                    proConversao::where('id_prod', $prodId)->whereRaw('UPPER(TRIM(und)) = ?', [mb_strtoupper(trim($i['uCom']))])->delete();
                    $pc = new proConversao(['id_prod' => $prodId, 'und' => $i['uCom'], 'fator' => $m['fator'], 'operador' => $m['op']]);
                    $pc->save();
                }

                $qtdEst = round($m['op'] === '*' ? $i['qCom'] * $m['fator'] : $i['qCom'] / $m['fator'], 4);
                $liq = $this->reais($liquidos[$i['nItem']]);
                $itensPayload[] = [
                    'produto' => $prodId, 'descricao' => trim($m['prod']->descricao), 'cProd' => $i['cProd'],
                    'und_nota' => $i['uCom'], 'qtd_nota' => $i['qCom'], 'fator' => $m['fator'], 'operador' => $m['op'],
                    'und_estoque' => trim($m['prod']->und), 'qtd_estoque' => $qtdEst,
                    'vl_unt' => $qtdEst > 0 ? round($liq / $qtdEst, 6) : 0, 'total' => $liq,
                    'pedido_item_id' => isset($linkPorPos[$posItem]) ? $linkPorPos[$posItem]['pedido_item_id'] : '',
                    'justificativa' => $m['justificativa'],
                    'pedido_tag' => isset($linkPorPos[$posItem]) ? ['id' => $linkPorPos[$posItem]['pedido_item_id'], 'nr' => $linkPorPos[$posItem]['nr_pedido'], 'pedida' => $linkPorPos[$posItem]['qtd_pedida'], 'saldo_anterior' => round($linkPorPos[$posItem]['saldo_anterior'], 3), 'unit' => round($linkPorPos[$posItem]['unit_pedido'], 4)] : null,
                ];
            }
        } catch (\Exception $e) {
            return $this->erro(['Falha ao salvar vinculos/conversoes: ' . $e->getMessage()], 500);
        }

        $totalItens = (int) round(array_sum(array_column($itensPayload, 'total')) * 100); // soma do que vai para a tela, nao do mapa por nItem
        $payload = [
            'token' => $request->token, 'chave' => $d['chave'],
            'fornecedor' => $forn['cod'], 'nrNota' => $d['numero'], 'dtEmissao' => $d['emissao'], 'dtChegada' => date('Y-m-d'),
            'ca' => $ca, 'conta' => $conta,
            'vlrTotalNf' => $this->reais($totalItens), 'vlrDesconto' => 0, 'vlrDespesas' => $this->reais($this->despesas($t)),
            'itens' => $itensPayload, 'parcelas' => $parcelas,
        ];
        session()->put('nfc_xml_payload_' . $request->token, $payload);

        $this->con()->table('nfc_xml')->where('chave', $d['chave'])->update(['fornecedor_id' => $forn['cod'], 'updated_at' => now()]);

        return response()->json(['ok' => true, 'token' => $request->token]);
    }

    /********************************* /nfc/novo *********************************/

    public function payload($token)
    {
        if (!preg_match(self::TOKEN_REGEX, $token) || !session()->has('nfc_xml_payload_' . $token)) {
            return $this->erro(['Os dados da importacao expiraram. Importe o XML novamente.'], 404);
        }
        return response()->json(['ok' => true, 'dados' => session('nfc_xml_payload_' . $token)]);
    }

    /** Chamada depois que /nfc/store gravou: amarra a chave a nota gravada. */
    public function vincularNota(Request $request)
    {
        if (!preg_match(self::TOKEN_REGEX, (string) $request->token)) {
            return response()->json(['ok' => false]);
        }
        $chave = explode('-', (string) $request->token)[0];
        $nota = $this->con()->table('nfc')->where('id_fornecedor', (int) $request->fornecedor)->where('nr_nota', $request->nrNota)->orderByDesc('Id')->first(['Id']);
        if ($nota && strlen($chave) === 50) {
            (new \App\Services\Nfse\NfseEntradaService((string) session('base')))->vincular($chave, (int) $nota->Id);
            session()->forget('nfc_xml_payload_' . $request->token);
        } elseif ($nota) {
            $this->con()->table('nfc_xml')->where('chave', $chave)->whereNull('id_nfc')
                ->update(['id_nfc' => $nota->Id, 'status' => 'gravada', 'updated_at' => now()]);
            session()->forget('nfc_xml_payload_' . $request->token);
        }
        return response()->json(['ok' => (bool) $nota]);
    }
}

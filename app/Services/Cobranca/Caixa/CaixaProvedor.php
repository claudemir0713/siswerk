<?php

namespace App\Services\Cobranca\Caixa;

use App\Models\Cobranca\ConfiguracaoCobranca;
use App\Models\Cobranca\TituloCobranca;
use App\Services\Cobranca\CobrancaException;
use App\Services\Cobranca\ProvedorBase;
use App\Services\Cobranca\RespostaIndefinida;
use Carbon\CarbonInterface;
use DOMDocument;
use DOMXPath;

/**
 * Caixa, webservice SOAP/XML de Cobranca Bancaria (manual 38.239 v010, CONFIDENCIAL: so este resumo no codigo, o PDF nao vai
 * para o repositorio). Registro sincrono (convencional 3.0 ou hibrido com Pix 3.2). Sem OAuth e sem mTLS: a autenticacao e um
 * hash SHA-256/Base64 no campo AUTENTICACAO. O manual nao descreve homologacao, nem webhook, nem listagem de pagos: a baixa e por
 * consulta (que NAO devolve data/valor pagos) e, em segunda etapa, por retorno CNAB (nao implementado aqui).
 * NAO CONFIRMADOS, por isso configuraveis por conta (opcoes): URLs, modo do nosso numero (caixa|cliente), formato do valor no hash,
 * envio de endereco, hibrido, e baixa com o valor do titulo; juros/multa seguem bloqueados (config cobranca.caixa).
 */
class CaixaProvedor extends ProvedorBase
{
    private const SITUACOES_PAGAS = ['LIQUIDADO NO CARTORIO', 'TITULO JA PAGO NO DIA', 'LIQUIDADO'];

    private const SITUACOES_BAIXADAS = ['BAIXA POR DEVOLUCAO', 'BAIXA POR ESTORNO', 'BAIXA POR PROTESTO', 'SUSTADO CARTORIO'];

    public function codigo(): string
    {
        return 'caixa';
    }

    public function rotulo(): string
    {
        return 'Caixa (webservice XML)';
    }

    public function campos(): array
    {
        return [
            ['nome' => 'ambiente', 'rotulo' => 'Ambiente', 'grupo' => 'coluna', 'tipo' => 'select', 'opcoes' => ['sandbox' => 'Homologação (URL informada pela agência)', 'producao' => 'Produção']],
            ['nome' => 'cnpj_beneficiario', 'rotulo' => 'CNPJ do beneficiário', 'grupo' => 'coluna', 'tipo' => 'texto'],
            ['nome' => 'agencia', 'rotulo' => 'Agência de relacionamento (4 dígitos, sem DV)', 'grupo' => 'coluna', 'tipo' => 'texto'],
            ['nome' => 'codigo_beneficiario', 'rotulo' => 'Código do beneficiário (7 dígitos)', 'grupo' => 'coluna', 'tipo' => 'texto'],
            ['nome' => 'especie', 'rotulo' => 'Espécie (02 dupl. mercantil, 04 dupl. serviço, 18 fatura, 23 NF, 99 outros)', 'grupo' => 'coluna', 'tipo' => 'texto'],
            ['nome' => 'url_manutencao', 'rotulo' => 'URL de registrar/alterar/baixar', 'grupo' => 'opcao', 'tipo' => 'texto', 'ajuda' => 'O manual não traz ambiente de testes: informe a URL que a agência passar.'],
            ['nome' => 'url_consulta', 'rotulo' => 'URL da consulta', 'grupo' => 'opcao', 'tipo' => 'texto'],
            ['nome' => 'nosso_numero_modo', 'rotulo' => 'Nosso número', 'grupo' => 'opcao', 'tipo' => 'select', 'opcoes' => ['caixa' => 'Gerado pela Caixa (hash com zeros — a confirmar)', 'cliente' => 'Gerado pelo sistema (17 dígitos iniciando em 14)']],
            ['nome' => 'hibrido', 'rotulo' => 'Boleto híbrido com Pix (versão 3.2)', 'grupo' => 'opcao', 'tipo' => 'bool'],
            ['nome' => 'envia_endereco', 'rotulo' => 'Enviar endereço do pagador (obrigatório só com protesto; nomes dos campos a confirmar)', 'grupo' => 'opcao', 'tipo' => 'bool'],
            ['nome' => 'baixa_com_valor_do_titulo', 'rotulo' => 'Baixar financeiro ao ver LIQUIDADO usando o valor do boleto e a data da consulta', 'grupo' => 'opcao', 'tipo' => 'bool', 'ajuda' => 'A consulta não devolve valor/data do pagamento. Desligado: abre pendência até o retorno CNAB.'],
        ];
    }

    public function faltando(ConfiguracaoCobranca $c): array
    {
        $f = [];
        foreach (['cnpj_beneficiario' => 'CNPJ do beneficiário', 'agencia' => 'agência', 'codigo_beneficiario' => 'código do beneficiário'] as $k => $r) {
            if ($this->n->digitos((string) $c->{$k}) === '') {
                $f[] = $r;
            }
        }
        foreach (['url_manutencao' => 'URL de registro', 'url_consulta' => 'URL de consulta'] as $k => $r) {
            if (! $c->opcao($k)) {
                $f[] = $r;
            }
        }

        return $f;
    }

    public function nossoNumeroLocal(ConfiguracaoCobranca $c, int $sequencia): ?string
    {
        return $c->opcao('nosso_numero_modo') === 'cliente' ? '14'.str_pad((string) $sequencia, 15, '0', STR_PAD_LEFT) : null;
    }

    /* ------------------------------ autenticacao e XML ------------------------------ */

    private function num(string $v, int $tam): string
    {
        return str_pad(substr((string) preg_replace('/\D/', '', $v), -$tam), $tam, '0', STR_PAD_LEFT);
    }

    /** Cadeia do hash: beneficiario(7) + nosso(17) + vencimento DDMMAAAA(8) + valor(15, centavos) + CNPJ(14). Consulta/baixa: venc e valor em zeros. */
    public function textoAutenticacao(string $beneficiario, string $nosso, ?string $vencIso, float|string|null $valor, string $cnpj): string
    {
        $venc = $vencIso ? date('dmY', strtotime($vencIso)) : str_repeat('0', 8);
        $v = $valor === null ? str_repeat('0', 15) : str_pad((string) (int) round(((float) $valor) * 100), 15, '0', STR_PAD_LEFT);

        return $this->num($beneficiario, 7).$this->num($nosso, 17).$venc.$v.$this->num($cnpj, 14);
    }

    public function autenticacao(string $beneficiario, string $nosso, ?string $vencIso, float|string|null $valor, string $cnpj): string
    {
        return base64_encode(hash('sha256', $this->textoAutenticacao($beneficiario, $nosso, $vencIso, $valor, $cnpj), true));
    }

    private function elementos(array $a): string
    {
        $s = '';
        foreach ($a as $k => $v) {
            if ($v === null) {
                continue;
            }
            $tag = preg_replace('/#\d+$/', '', (string) $k);   // 'MENSAGEM#1' => lista: elemento repetido
            $s .= is_array($v) ? '<'.$tag.'>'.$this->elementos($v).'</'.$tag.'>' : '<'.$tag.'>'.htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</'.$tag.'>';
        }

        return $s;
    }

    public function envelope(string $servico, array $header, string $operacao, array $dados): string
    {
        $ns = config('cobranca.caixa.ns');
        $pref = $servico === 'consulta' ? 'consulta' : 'manutencao';
        $nsServico = $servico === 'consulta' ? $ns['consulta'] : $ns['manutencao'];

        return '<?xml version="1.0" encoding="UTF-8"?><soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:'.$pref.'="'.$nsServico.'" xmlns:sib="'.$ns['sibar'].'">'
            .'<soapenv:Body><'.$pref.':SERVICO_ENTRADA><sib:HEADER>'.$this->elementos($header).'</sib:HEADER><DADOS><'.$operacao.'>'.$this->elementos($dados).'</'.$operacao.'></DADOS></'.$pref.':SERVICO_ENTRADA></soapenv:Body></soapenv:Envelope>';
    }

    public function ler(string $xml): ?DOMDocument
    {
        $d = new DOMDocument();
        $ant = libxml_use_internal_errors(true);
        $ok = $xml !== '' && $d->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);   // sem entidades externas
        libxml_clear_errors();
        libxml_use_internal_errors($ant);

        return $ok ? $d : null;
    }

    public function valorXml(DOMDocument $d, string $nome, ?string $dentro = null): ?string
    {
        $xp = new DOMXPath($d);
        $n = $xp->query(($dentro ? '//*[local-name()="'.$dentro.'"]' : '').'//*[local-name()="'.$nome.'"]');
        if (! $n || $n->length === 0) {
            return null;
        }
        $t = trim($n->item(0)->textContent);

        return $t === '' ? null : $t;
    }

    /** Janela: inclusao 24h; alterar/baixar/consultar em dias uteis 8h-22h e sabado 8h-20h (domingo/feriado: nao confirmado, fechado). */
    public function janelaAberta(string $operacao, ?CarbonInterface $quando = null): bool
    {
        if ($operacao === 'INCLUI_BOLETO') {
            return true;
        }
        $q = $quando ?? now();
        $h = $q->hour + $q->minute / 60;
        $dia = $q->dayOfWeekIso;

        return match (true) {
            $dia === 7 => (bool) config('cobranca.caixa.domingo_aberto') && $h >= 8 && $h < 20,
            $dia === 6 => $h >= 8 && $h < 20,
            default => $h >= 8 && $h < 22,
        };
    }

    /**
     * @param  array  $hash  [nosso(17), vencimento Y-m-d|null, valor|null]
     * @return array{ok:bool, controle:?string, codigo:?string, mensagem:string, doc:?DOMDocument, http:int}
     *
     * @throws RespostaIndefinida COD_RETORNO 2 (sistema indisponivel) ou queda
     * @throws CobrancaException janela fechada
     */
    private function chamar(ConfiguracaoCobranca $c, string $operacao, array $hash, array $dados, ?int $tituloId): array
    {
        $this->exigirPronta($c);
        if (! $this->janelaAberta($operacao)) {
            throw new CobrancaException('Fora da janela da Caixa para alterar, baixar e consultar (dias úteis 8h às 22h, sábado 8h às 20h; domingos e feriados fechados). Tente no próximo horário.');
        }
        $consulta = $operacao === 'CONSULTA_BOLETO';
        $versao = config('cobranca.caixa.versao.'.match ($operacao) { 'INCLUI_BOLETO' => 'incluir', 'ALTERA_BOLETO' => 'alterar', 'BAIXA_BOLETO' => 'baixar', default => 'consultar' });
        if ($operacao === 'INCLUI_BOLETO' && $c->opcao('hibrido')) {
            $versao = '3.2';
        }
        $benef = $this->num((string) $c->codigo_beneficiario, 7);
        $header = ['VERSAO' => $versao, 'AUTENTICACAO' => $this->autenticacao($benef, $hash[0], $hash[1], $hash[2], (string) $c->cnpj_beneficiario),
            'USUARIO_SERVICO' => config('cobranca.caixa.usuario_servico'), 'OPERACAO' => $operacao, 'SISTEMA_ORIGEM' => config('cobranca.caixa.sistema_origem'),
            'UNIDADE' => $this->num((string) $c->agencia, 4), 'DATA_HORA' => now()->format('YmdHis')];
        $envelope = $this->envelope($consulta ? 'consulta' : 'manutencao', $header, $operacao, ['CODIGO_BENEFICIARIO' => $benef] + $dados);
        $url = (string) ($consulta ? $c->opcao('url_consulta') : $c->opcao('url_manutencao'));

        // a auditoria guarda so os campos de negocio, sem o hash e sem o envelope bruto
        $r = $this->http($c, 'POST', $url, ['body' => $envelope, 'tipo' => 'text/xml; charset=UTF-8', 'headers' => ['SOAPAction' => $operacao, 'Accept' => 'text/xml'],
            'titulo_id' => $tituloId, 'operacao' => strtolower(str_replace('_BOLETO', '', $operacao)), 'auditoria' => ['operacao' => $operacao, 'dados' => $dados]]);
        $doc = $this->ler($r['texto']);
        $externo = $doc ? $this->valorXml($doc, 'COD_RETORNO') : null;
        $controle = $doc ? $this->valorXml($doc, 'COD_RETORNO', 'CONTROLE_NEGOCIAL') : null;
        $msg = $doc ? ($this->valorXml($doc, 'RETORNO', 'CONTROLE_NEGOCIAL') ?? $this->valorXml($doc, 'MSG_RETORNO') ?? $this->valorXml($doc, 'RETORNO') ?? $this->valorXml($doc, 'faultstring')) : null;
        if ($r['http'] >= 500 || ($controle !== null && (int) $controle === 2)) {
            throw new RespostaIndefinida('A Caixa está indisponível'.($msg ? ' ('.$this->n->seguro($msg, 120).')' : '').'. Consulte antes de reenviar, para não duplicar.');
        }
        $ok = $r['http'] >= 200 && $r['http'] < 300 && $doc && $controle !== null && (int) $controle === 0 && in_array($externo, ['00', '0', null], true);
        $msg = $msg ?: ($doc ? 'Resposta sem mensagem.' : 'Resposta inválida da Caixa (HTTP '.$r['http'].').');
        if (! $ok && (str_contains($msg, 'HASH DIVERGENTE') || str_contains($msg, '(54)'))) {
            $msg .= ' — o cálculo da AUTENTICACAO não confere (nosso número gerado pela Caixa x pelo sistema, formato do valor, agência/código/CNPJ). Confirme com a agência.';
        }

        return ['ok' => $ok, 'controle' => $controle, 'codigo' => $externo, 'mensagem' => $msg, 'doc' => $doc, 'http' => $r['http']];
    }

    /* ------------------------------ operacoes ------------------------------ */

    public function montar(ConfiguracaoCobranca $c, array $t, array $p): array
    {
        $r = $t['regras'] ?? [];
        $doc = $this->n->documento($p['documento'] ?? '');
        $pagador = $doc && $doc[0] === 2 ? ['CNPJ' => $doc[1], 'RAZAO_SOCIAL' => $this->n->texto($p['nome'] ?? '', 40)] : ['CPF' => $doc[1] ?? '', 'NOME' => $this->n->texto($p['nome'] ?? '', 40)];
        if ($c->opcao('envia_endereco')) {
            $pagador['ENDERECO'] = ['LOGRADOURO' => $this->n->texto(trim(($p['logradouro'] ?? '').' '.($p['numero'] ?? '')), 40), 'BAIRRO' => $this->n->texto($p['bairro'] ?? '', 15),
                'CIDADE' => $this->n->texto($p['municipio'] ?? '', 15), 'UF' => strtoupper(substr($this->n->texto($p['uf'] ?? ''), 0, 2)), 'CEP' => $this->n->digitos($p['cep'] ?? '')];
        }
        $titulo = [
            'NOSSO_NUMERO' => ctype_digit((string) ($t['nosso_numero'] ?? '')) ? (string) $t['nosso_numero'] : '0',
            'NUMERO_DOCUMENTO' => $this->n->texto($t['seu_numero'] ?? '', 11),
            'DATA_VENCIMENTO' => $t['vencimento'],
            'VALOR' => $this->n->truncar($t['valor']),
            'TIPO_ESPECIE' => str_pad((string) ((int) ($c->especie ?: config('cobranca.caixa.especie_padrao'))), 2, '0', STR_PAD_LEFT),
            'FLAG_ACEITE' => 'N',
            'DATA_EMISSAO' => $t['emissao'],
            'JUROS_MORA' => ['TIPO' => 'ISENTO', 'VALOR' => '0.00'],
            'POS_VENCIMENTO' => ['ACAO' => 'DEVOLVER', 'NUMERO_DIAS' => (int) config('cobranca.caixa.dias_devolucao')],
            'CODIGO_MOEDA' => '09',
            'PAGADOR' => $pagador,
        ];
        if ($c->opcao('hibrido')) {
            $titulo = ['TIPO' => 'HIBRIDO'] + $titulo;   // no hibrido nao se envia PAGAMENTO
        }
        if (($m = $this->n->texto($r['mensagem'] ?? '', 40)) !== '') {
            $titulo['FICHA_COMPENSACAO'] = ['MENSAGENS' => ['MENSAGEM' => $m]];
        }

        return ['payload' => ['TITULO' => $titulo], 'erros' => $this->conferir($titulo, $t)];
    }

    private function conferir(array $tit, array $t): array
    {
        $e = [];
        if ((float) $tit['VALOR'] <= 0) {
            $e[] = 'O valor do boleto precisa ser maior que zero.';
        }
        if ($t['vencimento'] < now()->toDateString()) {
            $e[] = 'O vencimento já passou: corrija a data antes de registrar.';
        }
        if ($tit['NUMERO_DOCUMENTO'] === '') {
            $e[] = 'Informe o número do documento (seu número).';
        }
        $p = $tit['PAGADOR'];
        if (empty($p['CPF'] ?? $p['CNPJ'] ?? '')) {
            $e[] = 'CPF/CNPJ do pagador inválido ou ausente no cadastro do cliente.';
        }
        if (($p['NOME'] ?? $p['RAZAO_SOCIAL'] ?? '') === '') {
            $e[] = 'Nome do pagador ausente.';
        }
        if (! config('cobranca.caixa.juros_multa_confirmados') && ((float) ($t['regras']['juros']['percentual'] ?? 0) > 0 || (float) ($t['regras']['multa']['percentual'] ?? 0) > 0)) {
            $e[] = 'Juros e multa: os nomes dos elementos do XSD da Caixa não estão confirmados. Zere o percentual de juros e multa para emitir.';
        }
        if ((float) ($t['regras']['abatimento'] ?? 0) > 0 || (float) ($t['regras']['desconto']['valor'] ?? 0) > 0) {
            $e[] = 'Desconto e abatimento não foram implementados para a Caixa nesta entrega: deixe em branco.';
        }

        return $e;
    }

    public function emitir(ConfiguracaoCobranca $c, TituloCobranca $t): array
    {
        $dados = (array) (($t->regras ?? [])['payload'] ?? []);
        $nosso = (string) ($dados['TITULO']['NOSSO_NUMERO'] ?? '0');
        $r = $this->chamar($c, 'INCLUI_BOLETO', [$nosso === '0' ? str_repeat('0', 17) : $nosso, $t->data_vencimento->toDateString(), (float) $t->valor], $dados, $t->id);
        if (! $r['ok']) {
            return ['estado' => 'recusado', 'mensagem' => 'A Caixa recusou o registro: '.$r['mensagem']];
        }
        $d = $r['doc'];
        $nossoResp = $this->valorXml($d, 'NOSSO_NUMERO');
        $nossoFinal = ($nossoResp && $nossoResp !== '0' && (int) $nossoResp !== 0) ? $this->num($nossoResp, 17) : ($nosso !== '0' ? $nosso : null);

        return ['estado' => 'registrado', 'mensagem' => 'Boleto registrado na Caixa.', 'dados' => array_filter([
            'nosso_numero' => $nossoFinal, 'codigo_externo' => $nossoFinal, 'linha_digitavel' => $this->valorXml($d, 'LINHA_DIGITAVEL'),
            'codigo_barras' => $this->valorXml($d, 'CODIGO_BARRAS'), 'pix_copia_cola' => $this->valorXml($d, 'QRCODE'),
        ])];
    }

    public function localizar(ConfiguracaoCobranca $c, TituloCobranca $t): ?array
    {
        if (! $t->nosso_numero) {
            throw new CobrancaException('Com o nosso número gerado pela Caixa não há como conferir sozinho se o registro anterior chegou: confira no Internet Banking da Caixa e, se o boleto existir, cancele este lançamento e emita de novo.');
        }

        return $this->consultar($c, $t)['existe'] ? ['codigo_externo' => $t->nosso_numero, 'nosso_numero' => $t->nosso_numero] : null;
    }

    public function consultar(ConfiguracaoCobranca $c, TituloCobranca $t): array
    {
        if (! $t->nosso_numero) {
            return $this->situacao('desconhecida', 'A cobrança não tem nosso número (registro não concluído).', [], null, false);
        }
        $r = $this->chamar($c, 'CONSULTA_BOLETO', [$t->nosso_numero, null, null], ['NOSSO_NUMERO' => $t->nosso_numero], $t->id);
        if (! $r['ok']) {
            return $this->situacao('desconhecida', 'A Caixa não localizou o título ou recusou a consulta: '.$r['mensagem'], [], null, false);
        }

        return $this->interpretar($r['doc']);
    }

    public function interpretar(DOMDocument $d): array
    {
        $plano = strtoupper(trim((string) preg_replace('/\s+/', ' ', $d->documentElement->textContent)));
        $dados = array_filter(['linha_digitavel' => $this->valorXml($d, 'LINHA_DIGITAVEL'), 'codigo_barras' => $this->valorXml($d, 'CODIGO_BARRAS'), 'pix_copia_cola' => $this->valorXml($d, 'QRCODE')]);
        foreach (self::SITUACOES_PAGAS as $s) {
            if (str_contains($plano, $s)) {
                return $this->situacao('pago', 'A Caixa informa título '.$s.' (a consulta não traz valor e data do pagamento).', $dados + ['status_banco' => $s], null);
            }
        }
        foreach (self::SITUACOES_BAIXADAS as $s) {
            if (str_contains($plano, $s)) {
                return $this->situacao('baixado', 'Na Caixa o título está: '.$s.'.', $dados + ['status_banco' => $s]);
            }
        }
        if (str_contains($plano, 'EM ABERTO')) {
            return $this->situacao('aberto', 'Título em aberto na Caixa.', $dados + ['status_banco' => 'EM ABERTO']);
        }

        return $this->situacao('desconhecida', 'Situação da Caixa não reconhecida.', $dados);
    }

    public function cancelar(ConfiguracaoCobranca $c, TituloCobranca $t): array
    {
        if (! $t->nosso_numero) {
            return ['ok' => false, 'mensagem' => 'A cobrança não tem nosso número.'];
        }
        $r = $this->chamar($c, 'BAIXA_BOLETO', [$t->nosso_numero, null, null], ['NOSSO_NUMERO' => $t->nosso_numero], $t->id);

        return $r['ok'] ? ['ok' => true, 'mensagem' => 'Boleto baixado (cancelado) na Caixa.'] : ['ok' => false, 'mensagem' => 'A Caixa não aceitou a baixa: '.$r['mensagem']];
    }

    public function testar(ConfiguracaoCobranca $c): array
    {
        if ($f = $this->faltando($c)) {
            return ['ok' => false, 'mensagem' => 'Falta: '.implode('; ', $f).'.'];
        }

        return ['ok' => true, 'mensagem' => 'Configuração completa. O webservice da Caixa não tem autenticação separada nem ambiente de testes descrito: o teste real é registrar um boleto na URL de homologação que a agência informar.'];
    }
}

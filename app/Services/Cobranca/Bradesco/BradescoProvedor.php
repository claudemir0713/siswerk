<?php

namespace App\Services\Cobranca\Bradesco;

use App\Models\Cobranca\ConfiguracaoCobranca;
use App\Models\Cobranca\TituloCobranca;
use App\Services\Cobranca\CobrancaException;
use App\Services\Cobranca\ProvedorBase;
use App\Services\Cobranca\RespostaIndefinida;
use App\Support\BaseEmpresa;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Bradesco, API Cobranca v1.6.4 (manual em PDF). Registro online, consulta e baixa; webhook de pagamento (tipoEvento P) que so
 * serve para identificar o boleto a CONSULTAR. O manual NAO descreve a autenticacao (OAuth/JWT/certificado): o fluxo OAuth2
 * client_credentials generico abaixo so roda com BRADESCO_AUTENTICACAO_LIBERADA=true e a URL do token na conta (dado do Portal
 * Bradesco Developers). Indisponivel entre 00h00 e 03h00. Nosso numero de 11 digitos gerado pelo sistema (sequencia da conta).
 */
class BradescoProvedor extends ProvedorBase
{
    /** codStatus que significam PAGO (13 pago no dia, 61 pago, 62 pago em cartorio, 68/69 baixa manual cobrada). */
    public const PAGOS = [13, 61, 62, 68, 69];

    /** codStatus de titulo encerrado sem pagamento (baixa, devolucao, protesto...). */
    public const BAIXADOS = [51, 52, 53, 54, 55, 56, 57, 58, 59, 60, 63, 64, 98];

    public function codigo(): string
    {
        return 'bradesco';
    }

    public function rotulo(): string
    {
        return 'Bradesco (API Cobrança)';
    }

    public function campos(): array
    {
        return [
            ['nome' => 'ambiente', 'rotulo' => 'Ambiente', 'grupo' => 'coluna', 'tipo' => 'select', 'opcoes' => ['sandbox' => 'Homologação (sandbox)', 'producao' => 'Produção']],
            ['nome' => 'cnpj_beneficiario', 'rotulo' => 'CNPJ do beneficiário', 'grupo' => 'coluna', 'tipo' => 'texto'],
            ['nome' => 'agencia', 'rotulo' => 'Agência (4 dígitos, sem DV)', 'grupo' => 'coluna', 'tipo' => 'texto'],
            ['nome' => 'conta', 'rotulo' => 'Conta (7 dígitos, sem DV)', 'grupo' => 'coluna', 'tipo' => 'texto'],
            ['nome' => 'carteira', 'rotulo' => 'Carteira / idProduto (ex.: 9, 26)', 'grupo' => 'coluna', 'tipo' => 'texto'],
            ['nome' => 'especie', 'rotulo' => 'Espécie do título (2 = duplicata mercantil)', 'grupo' => 'coluna', 'tipo' => 'texto'],
            ['nome' => 'url_token', 'rotulo' => 'URL do token OAuth', 'grupo' => 'opcao', 'tipo' => 'texto', 'ajuda' => 'O manual não descreve a autenticação: use o dado do Portal Bradesco Developers.'],
            ['nome' => 'client_id', 'rotulo' => 'client_id', 'grupo' => 'cred', 'tipo' => 'texto'],
            ['nome' => 'client_secret', 'rotulo' => 'client_secret', 'grupo' => 'cred', 'tipo' => 'secreto'],
            ['nome' => 'certificado_pem', 'rotulo' => 'Certificado de cliente (PEM, se exigido)', 'grupo' => 'cred', 'tipo' => 'arquivo'],
            ['nome' => 'chave_pem', 'rotulo' => 'Chave privada (PEM, se exigido)', 'grupo' => 'cred', 'tipo' => 'arquivo'],
            ['nome' => 'senha_chave', 'rotulo' => 'Senha da chave (se houver)', 'grupo' => 'cred', 'tipo' => 'secreto'],
        ];
    }

    public function faltando(ConfiguracaoCobranca $c): array
    {
        $f = [];
        foreach (['cnpj_beneficiario' => 'CNPJ do beneficiário', 'agencia' => 'agência', 'conta' => 'conta', 'carteira' => 'carteira (idProduto)'] as $k => $r) {
            if ($this->n->digitos((string) $c->{$k}) === '') {
                $f[] = $r;
            }
        }
        foreach (['client_id', 'client_secret'] as $k) {
            if (! $c->cred($k)) {
                $f[] = $k;
            }
        }
        if (! $c->opcao('url_token')) {
            $f[] = 'URL do token';
        }

        return $f;
    }

    public static function foraDoHorario(?\DateTimeInterface $agora = null): bool
    {
        $h = ($agora ?? now())->format('H:i');

        return $h >= config('cobranca.bradesco.indisponivel_de') && $h < config('cobranca.bradesco.indisponivel_ate');
    }

    private function neg11(ConfiguracaoCobranca $c): string
    {
        return str_pad(substr($this->n->digitos($c->agencia), -4), 4, '0', STR_PAD_LEFT).str_pad(substr($this->n->digitos($c->conta), -7), 7, '0', STR_PAD_LEFT);
    }

    private function neg18(ConfiguracaoCobranca $c): string
    {
        return substr($this->neg11($c), 0, 4).'0000000'.substr($this->neg11($c), 4);
    }

    public function nossoNumeroLocal(ConfiguracaoCobranca $c, int $sequencia): ?string
    {
        return str_pad((string) $sequencia, 11, '0', STR_PAD_LEFT);
    }

    /** DV do nosso numero (modulo 11, pesos 2-7 sobre carteira(2)+nosso(11); resto 1 = "P"). */
    public function digitoNossoNumero(string $carteira, string $nosso): string
    {
        $base = str_pad(substr($carteira, -2), 2, '0', STR_PAD_LEFT).str_pad($nosso, 11, '0', STR_PAD_LEFT);
        $soma = 0;
        $peso = 2;
        for ($i = strlen($base) - 1; $i >= 0; $i--) {
            $soma += ((int) $base[$i]) * $peso;
            $peso = $peso === 7 ? 2 : $peso + 1;
        }
        $resto = $soma % 11;

        return match (true) { $resto === 0 => '0', $resto === 1 => 'P', default => (string) (11 - $resto) };
    }

    private function url(ConfiguracaoCobranca $c, string $operacao): array
    {
        [$metodo, $caminho] = config('cobranca.bradesco.operacoes.'.$operacao);

        return [$metodo, rtrim((string) config('cobranca.bradesco.ambientes.'.$this->ambiente($c)), '/').$caminho];
    }

    private function token(ConfiguracaoCobranca $c): string
    {
        if (! config('cobranca.bradesco.autenticacao_liberada')) {
            throw new CobrancaException('A autenticação com o Bradesco (OAuth/JWT e certificado) não está liberada neste servidor: ela vem do Portal Bradesco Developers e não consta no manual. Nenhuma chamada real foi feita.');
        }
        $chave = 'cobranca_bradesco_token_'.md5(BaseEmpresa::nome().'|'.$c->id.'|'.$c->cred('client_id'));

        return Cache::remember($chave, 3000, function () use ($c) {
            try {
                $r = Http::asForm()->withOptions($this->tls->opcoes($c))->timeout((int) config('cobranca.timeout'))
                    ->post((string) $c->opcao('url_token'), ['grant_type' => 'client_credentials', 'client_id' => $c->cred('client_id'), 'client_secret' => $c->cred('client_secret')]);
            } catch (ConnectionException $e) {
                throw new CobrancaException('Não foi possível obter o token do Bradesco: '.$this->explicarConexao($e).'.');
            } finally {
                $this->tls->limpar();
            }
            $t = $r->json('access_token');
            $this->eventos->registrar(['config_id' => $c->id, 'provedor' => 'bradesco', 'operacao' => 'token', 'origem' => $this->origem, 'http_status' => $r->status(), 'resultado' => $t ? 'sucesso' : 'erro', 'mensagem' => $t ? 'Token obtido.' : 'O Bradesco recusou a autenticação.']);
            if (! $r->successful() || ! $t) {
                throw new CobrancaException('O Bradesco recusou a autenticação (HTTP '.$r->status().'). Confira as credenciais e o certificado.');
            }

            return (string) $t;
        });
    }

    /** @return array{http:int, corpo:array}|null null = fora do horario (nada enviado) */
    private function api(ConfiguracaoCobranca $c, string $operacao, array $payload, ?int $tituloId): ?array
    {
        $this->exigirPronta($c);
        if (self::foraDoHorario()) {
            $this->eventos->registrar(['config_id' => $c->id, 'titulo_id' => $tituloId, 'provedor' => 'bradesco', 'operacao' => $operacao, 'origem' => $this->origem, 'resultado' => 'pendente',
                'mensagem' => 'Bradesco indisponível entre 00h00 e 03h00; nada foi enviado.', 'requisicao' => $payload]);

            return null;
        }
        [$metodo, $url] = $this->url($c, $operacao);

        return $this->http($c, $metodo, $url, ['token' => $this->token($c), 'tls' => (bool) $c->cred('certificado_pem'), 'json' => $payload, 'titulo_id' => $tituloId, 'operacao' => $operacao]);
    }

    public function montar(ConfiguracaoCobranca $c, array $t, array $p): array
    {
        $r = $t['regras'] ?? [];
        [$raiz, $filial, $ctrl] = $this->n->partesDocumento($this->n->digitos($c->cnpj_beneficiario));
        $doc = $this->n->documento($p['documento'] ?? '');
        $cep = $this->n->digitos($p['cep'] ?? '');
        $multa = (float) ($r['multa']['percentual'] ?? 0);
        $juros = (float) ($r['juros']['percentual'] ?? 0);
        $msg = $this->n->texto($r['mensagem'] ?? '', 80);

        $payload = [
            'debitoAutomatico' => 'N', 'nuCPFCNPJ' => $raiz, 'filialCPFCNPJ' => $filial, 'ctrlCPFCNPJ' => $ctrl,
            'idProduto' => (int) $c->carteira, 'nuNegociacao' => $this->neg18($c), 'nuTitulo' => (int) ($t['nosso_numero'] ?? 0),
            'nuCliente' => $this->n->texto($t['seu_numero'] ?? '', 25) ?: (string) ($t['nosso_numero'] ?? ''),
            'dtEmissaoTitulo' => $this->n->dataPonto($t['emissao']), 'dtVencimentoTitulo' => $this->n->dataPonto($t['vencimento']),
            'indicadorMoeda' => 1, 'vlNominalTitulo' => (float) $this->n->truncar($t['valor']), 'cdEspecieTitulo' => (int) ($c->especie ?: 2),
            'tpProtestoAutomaticoNegativacao' => 0, 'prazoProtestoAutomaticoNegativacao' => 0, 'controleParticipante' => '',
            'cdPagamentoParcial' => 'N', 'qtdePagamentoParcial' => 0, 'tipoPrazoDecursoTres' => 0,
            // qtdeDias = dias + 1 (a API subtrai 1); juros/multa por percentual OU valor, nunca os dois
            'percentualJuros' => (float) $this->n->truncar($juros, 5), 'vlJuros' => 0, 'qtdeDiasJuros' => $juros > 0 ? 2 : 0,
            'percentualMulta' => (float) $this->n->truncar($multa, 5), 'vlMulta' => 0, 'qtdeDiasMulta' => $multa > 0 ? 2 : 0,
            'percentualDesconto1' => 0, 'vlDesconto1' => 0, 'dataLimiteDesconto1' => '',
            'percentualDesconto2' => 0, 'vlDesconto2' => 0, 'dataLimiteDesconto2' => '',
            'percentualDesconto3' => 0, 'vlDesconto3' => 0, 'dataLimiteDesconto3' => '',
            'prazoBonificacao' => 0, 'percentualBonificacao' => 0, 'vlBonificacao' => 0, 'dtLimiteBonificacao' => '',
            'vlAbatimento' => 0, 'vlIOF' => 0,
            'nomePagador' => $this->n->texto($p['nome'] ?? '', 70), 'logradouroPagador' => $this->n->texto($p['logradouro'] ?? '', 100),
            'nuLogradouroPagador' => $this->n->texto($p['numero'] ?? '', 10), 'complementoLogradouroPagador' => $this->n->texto($p['complemento'] ?? '', 30),
            'cepPagador' => (int) substr($cep, 0, 5), 'complementoCepPagador' => (int) substr($cep, 5, 3),
            'bairroPagador' => $this->n->texto($p['bairro'] ?? '', 50), 'municipioPagador' => $this->n->texto($p['municipio'] ?? '', 50),
            'ufPagador' => strtoupper(substr($this->n->texto($p['uf'] ?? ''), 0, 2)),
            'cdIndCpfcnpjPagador' => $doc[0] ?? 0, 'nuCpfcnpjPagador' => (int) ($doc[1] ?? 0),
            'endEletronicoPagador' => substr(trim((string) ($p['email'] ?? '')), 0, 100),
            'dddFoneSacado' => 0, 'foneSacado' => 0, 'bancoDoDebAutomatico' => 0, 'agenciaDoDebAutomatico' => 0, 'digitoAgenciaDoDebAutomat' => 0,
            'contaDoDebAutomatico' => 0, 'razaoDoDebAutomatico' => 0, 'codBancoDoProtesto' => 0, 'agenciaDoProtesto' => 0,
            'listaMsgs' => $msg !== '' ? [['mensagem' => $msg]] : [],
        ];

        return ['payload' => $payload, 'erros' => $this->conferir($payload, $t)];
    }

    private function conferir(array $p, array $t): array
    {
        $e = [];
        if ($p['vlNominalTitulo'] <= 0) {
            $e[] = 'O valor do boleto precisa ser maior que zero.';
        }
        if ($t['vencimento'] < $t['emissao']) {
            $e[] = 'O vencimento não pode ser anterior à emissão.';
        }
        if ($t['vencimento'] < now()->toDateString()) {
            $e[] = 'O vencimento já passou: corrija a data antes de registrar.';
        }
        if ($t['vencimento'] > now()->addYears(10)->toDateString()) {
            $e[] = 'O vencimento não pode ser posterior a 10 anos.';
        }
        if (! $p['cdIndCpfcnpjPagador']) {
            $e[] = 'CPF/CNPJ do pagador inválido ou ausente no cadastro do cliente.';
        }
        foreach (['nomePagador' => 'nome', 'logradouroPagador' => 'endereço', 'nuLogradouroPagador' => 'número do endereço', 'bairroPagador' => 'bairro', 'municipioPagador' => 'município'] as $k => $r) {
            if ($p[$k] === '') {
                $e[] = "Informe o {$r} do pagador (vale só para este boleto; o cadastro do cliente não muda).";
            }
        }
        if (strlen($p['ufPagador']) !== 2) {
            $e[] = 'UF do pagador inválida.';
        }
        if ($p['cepPagador'] === 0) {
            $e[] = 'CEP do pagador inválido ou ausente.';
        }
        if ((float) ($t['regras']['abatimento'] ?? 0) > 0 || (float) ($t['regras']['desconto']['valor'] ?? 0) > 0) {
            $e[] = 'Desconto e abatimento não foram implementados para o Bradesco nesta entrega: deixe em branco.';
        }

        return $e;
    }

    private function chave(ConfiguracaoCobranca $c, TituloCobranca $t): array
    {
        [$raiz, $filial, $ctrl] = $this->n->partesDocumento($this->n->digitos($c->cnpj_beneficiario));

        return ['cpfCnpj' => ['cpfCnpj' => $raiz, 'filial' => $filial, 'controle' => $ctrl], 'produto' => (int) $c->carteira, 'negociacao' => (int) $this->neg11($c),
            'nossoNumero' => (int) $t->nosso_numero, 'sequencia' => 0];
    }

    public function emitir(ConfiguracaoCobranca $c, TituloCobranca $t): array
    {
        $r = $this->api($c, 'registro', (array) (($t->regras ?? [])['payload'] ?? []), $t->id);
        if ($r === null) {
            return ['estado' => 'adiado', 'mensagem' => 'O Bradesco fica indisponível entre 00h00 e 03h00. Nada foi enviado; será tentado depois das 03h00.'];
        }
        $b = $r['corpo'];
        $status = isset($b['status']) && is_numeric($b['status']) ? (int) $b['status'] : null;
        $ok = $r['http'] >= 200 && $r['http'] < 300 && (isset($b['linhaDigitavel']) || isset($b['nuTituloGerado'])) && ($status === null || in_array($status, [0, 5, 200], true));
        if ($ok) {
            $t2 = is_array($b['titulo'] ?? null) ? $b['titulo'] : $b;

            return ['estado' => 'registrado', 'mensagem' => 'Boleto registrado no Bradesco.', 'dados' => array_filter([
                'codigo_externo' => (string) $t->nosso_numero, 'linha_digitavel' => $t2['linhaDigitavel'] ?? null, 'codigo_barras' => $t2['cdBarras'] ?? $t2['codBarras'] ?? null,
            ])];
        }
        $sh = (int) ($b['codStatus10'] ?? $b['statusHeader'] ?? $status ?? 0);
        if ($sh === 69) {   // titulo ja cadastrado: provavelmente um envio anterior chegou; a consulta confirma
            return ['estado' => 'processando', 'mensagem' => 'O Bradesco informa título já cadastrado: confirmando por consulta.', 'dados' => ['codigo_externo' => (string) $t->nosso_numero]];
        }
        if ($r['http'] >= 500 || in_array($sh, [2, -99], true)) {
            throw new RespostaIndefinida('O Bradesco está com instabilidade (HTTP '.$r['http'].').');
        }

        return ['estado' => 'recusado', 'mensagem' => 'O Bradesco recusou o registro: '.$this->mensagemErro($b, $r['http'])];
    }

    public function localizar(ConfiguracaoCobranca $c, TituloCobranca $t): ?array
    {
        $s = $this->consultar($c, $t);

        return $s['existe'] ? ['codigo_externo' => (string) $t->nosso_numero, 'nosso_numero' => (string) $t->nosso_numero] : null;
    }

    public function consultar(ConfiguracaoCobranca $c, TituloCobranca $t): array
    {
        $r = $this->api($c, 'consulta', $this->chave($c, $t) + ['status' => 0], $t->id);
        if ($r === null) {
            throw new RespostaIndefinida('O Bradesco fica indisponível entre 00h00 e 03h00.');
        }
        $b = $r['corpo'];
        $texto = (string) ($b['causa'] ?? $b['mensagem'] ?? '');
        if (str_contains($texto, 'CBTT0552')) {
            return $this->situacao('desconhecida', 'O Bradesco não tem este boleto.', [], null, false);
        }
        if ($r['http'] >= 500) {
            throw new RespostaIndefinida('O Bradesco está com instabilidade (HTTP '.$r['http'].').');
        }
        if ($r['http'] < 200 || $r['http'] >= 300) {
            throw new CobrancaException('Consulta recusada: '.$this->mensagemErro($b, $r['http']));
        }

        return $this->interpretar($b);
    }

    /** Resposta da consulta => situacao normalizada (codStatus da tabela do manual). */
    public function interpretar(array $b): array
    {
        $tit = (array) ($b['titulo'] ?? $b);
        $cod = isset($tit['codStatus']) ? (int) $tit['codStatus'] : (isset($tit['codStatus10']) ? (int) $tit['codStatus10'] : null);
        $dados = array_filter(['linha_digitavel' => $tit['linhaDigitavel'] ?? $tit['linhaDig'] ?? null, 'codigo_barras' => $tit['cdBarras'] ?? $tit['codBarras'] ?? null,
            'status_banco' => $cod !== null ? 'codStatus '.$cod : null], fn ($v) => $v !== null && $v !== '');
        if ($cod !== null && in_array($cod, self::PAGOS, true)) {
            return $this->situacao('pago', 'O Bradesco informa título PAGO (codStatus '.$cod.').', $dados,
                ['valor' => $this->n->valorRetorno($tit['vlrPagto'] ?? 0), 'data' => $this->n->dataIso($tit['dtPagto'] ?? null)]);
        }
        if ($cod !== null && in_array($cod, self::BAIXADOS, true)) {
            return $this->situacao('baixado', 'No Bradesco o boleto está encerrado (codStatus '.$cod.').', $dados);
        }
        if ($cod === null) {
            return $this->situacao('desconhecida', 'O Bradesco não informou o status do título.', $dados);
        }

        return $this->situacao('aberto', 'Boleto registrado no Bradesco (codStatus '.$cod.').', $dados);
    }

    public function cancelar(ConfiguracaoCobranca $c, TituloCobranca $t): array
    {
        $r = $this->api($c, 'baixa', $this->chave($c, $t) + ['codigoBaixa' => 57], $t->id);   // 57 = conforme seu pedido
        if ($r === null) {
            return ['ok' => false, 'mensagem' => 'O Bradesco fica indisponível entre 00h00 e 03h00; o cancelamento não foi enviado e o boleto continua válido.'];
        }
        $st = isset($r['corpo']['status']) && is_numeric($r['corpo']['status']) ? (int) $r['corpo']['status'] : null;
        if ($r['http'] >= 200 && $r['http'] < 300 && ($st === null || $st === 200)) {
            return ['ok' => true, 'mensagem' => 'Boleto cancelado no Bradesco (baixa código 57).'];
        }

        return ['ok' => false, 'mensagem' => 'O Bradesco não aceitou o cancelamento: '.$this->mensagemErro($r['corpo'], $r['http'])];
    }

    public function testar(ConfiguracaoCobranca $c): array
    {
        try {
            $this->exigirPronta($c);
            Cache::forget('cobranca_bradesco_token_'.md5(BaseEmpresa::nome().'|'.$c->id.'|'.$c->cred('client_id')));
            $this->token($c);
        } catch (CobrancaException $e) {
            return ['ok' => false, 'mensagem' => $e->getMessage()];
        }

        return ['ok' => true, 'mensagem' => 'O Bradesco aceitou a autenticação.'];
    }

    /** Corpo do webhook (tipoEvento P, nossoNumero, negociacao): so identifica o boleto; a baixa depende da CONSULTA. */
    public function identificarNotificacao(array $corpo): array
    {
        if (($corpo['tipoEvento'] ?? 'P') !== 'P') {
            return [];
        }
        $nosso = $this->n->digitos((string) ($corpo['nossoNumero'] ?? ''));

        return $nosso === '' ? [] : [['nosso_numero' => str_pad($nosso, 11, '0', STR_PAD_LEFT)]];
    }
}

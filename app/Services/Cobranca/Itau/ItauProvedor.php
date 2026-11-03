<?php

namespace App\Services\Cobranca\Itau;

use App\Models\Cobranca\ConfiguracaoCobranca;
use App\Models\Cobranca\TituloCobranca;
use App\Services\Cobranca\CobrancaException;
use App\Services\Cobranca\ProvedorBase;
use App\Services\Cobranca\RespostaIndefinida;
use App\Support\BaseEmpresa;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Itau, API Boletos - Emissao e Instrucao v2.75.150 (resumo docs/itau/api-boletos-emissao-instrucao.md). PJ correntista.
 * Auth: OAuth client_credentials com private_key_jwt + mTLS. NAO CONFIRMADOS na documentacao e por isso configuraveis por conta:
 * URLs (emissao, consulta, STS), escopo, formato do JWT (RFC 7523 assumido; so ativo com ITAU_AUTENTICACAO_CONFIRMADA),
 * nomes dos campos de juros/multa (config/cobranca.php) e a carteira contratada.
 * Emissao: etapa "validacao" = simulacao (padrao). "efetivacao" so com ITAU_EFETIVACAO_LIBERADA.
 * 202/5xx => "processando"/"indefinido": consulta antes de reenviar. Sem webhook e sem PDF: baixa por consulta agendada.
 */
class ItauProvedor extends ProvedorBase
{
    public function codigo(): string
    {
        return 'itau';
    }

    public function rotulo(): string
    {
        return 'Itaú (API Boletos)';
    }

    public function campos(): array
    {
        return [
            ['nome' => 'ambiente', 'rotulo' => 'Ambiente', 'grupo' => 'coluna', 'tipo' => 'select', 'opcoes' => ['sandbox' => 'Sandbox (testes)', 'producao' => 'Produção']],
            ['nome' => 'cnpj_beneficiario', 'rotulo' => 'CNPJ do beneficiário', 'grupo' => 'coluna', 'tipo' => 'texto'],
            ['nome' => 'agencia', 'rotulo' => 'Agência (4 dígitos)', 'grupo' => 'coluna', 'tipo' => 'texto'],
            ['nome' => 'conta', 'rotulo' => 'Conta com DAC (8 dígitos)', 'grupo' => 'coluna', 'tipo' => 'texto', 'ajuda' => '7 dígitos da conta + 1 de DAC. id_beneficiario = agência + conta.'],
            ['nome' => 'carteira', 'rotulo' => 'Carteira', 'grupo' => 'coluna', 'tipo' => 'select', 'opcoes' => array_map(fn ($c) => $c[0], config('cobranca.itau.carteiras')), 'ajuda' => 'Qual carteira a empresa contratou NÃO está confirmado: pergunte ao gerente.'],
            ['nome' => 'especie', 'rotulo' => 'Espécie (01 duplicata mercantil, 17 fatura de serviço)', 'grupo' => 'coluna', 'tipo' => 'texto'],
            ['nome' => 'etapa', 'rotulo' => 'Etapa da emissão', 'grupo' => 'opcao', 'tipo' => 'select', 'opcoes' => ['validacao' => 'Validação (simulação, não registra)', 'efetivacao' => 'Efetivação (emissão real)']],
            ['nome' => 'url_api', 'rotulo' => 'URL base da emissão', 'grupo' => 'opcao', 'tipo' => 'texto', 'ajuda' => 'As abas do portal divergem (sandbox). Informe a que o banco passar.'],
            ['nome' => 'url_consulta', 'rotulo' => 'URL base da consulta (GET /boletos)', 'grupo' => 'opcao', 'tipo' => 'texto', 'ajuda' => 'Se vazia, usa a URL da emissão.'],
            ['nome' => 'url_sts', 'rotulo' => 'URL do STS (token)', 'grupo' => 'opcao', 'tipo' => 'texto'],
            ['nome' => 'escopo', 'rotulo' => 'Escopo do token', 'grupo' => 'opcao', 'tipo' => 'texto', 'ajuda' => 'O escopo da emissão não está documentado.'],
            ['nome' => 'envia_endereco', 'rotulo' => 'Enviar endereço do pagador (obrigatório com protesto/negativação)', 'grupo' => 'opcao', 'tipo' => 'bool'],
            ['nome' => 'client_id', 'rotulo' => 'client_id (x-itau-apikey)', 'grupo' => 'cred', 'tipo' => 'texto'],
            ['nome' => 'certificado_pem', 'rotulo' => 'Certificado de cliente (CRT, PEM)', 'grupo' => 'cred', 'tipo' => 'arquivo'],
            ['nome' => 'chave_pem', 'rotulo' => 'Chave privada do certificado (PEM)', 'grupo' => 'cred', 'tipo' => 'arquivo'],
            ['nome' => 'chave_jwt_pem', 'rotulo' => 'Chave privada do JWT (private_key_jwt, PEM)', 'grupo' => 'cred', 'tipo' => 'arquivo'],
            ['nome' => 'senha_chave', 'rotulo' => 'Senha das chaves (se houver)', 'grupo' => 'cred', 'tipo' => 'secreto'],
            ['nome' => 'kid', 'rotulo' => 'kid do JWT (opcional)', 'grupo' => 'cred', 'tipo' => 'texto'],
            ['nome' => 'cadeia_pem', 'rotulo' => 'Cadeia de certificados do Itaú (Root CA + intermediário, PEM)', 'grupo' => 'cred', 'tipo' => 'arquivo', 'ajuda' => 'O portal avisa de troca da cadeia em 2026: mantenha atualizada.'],
        ];
    }

    public function faltando(ConfiguracaoCobranca $c): array
    {
        $f = [];
        if (strlen($this->n->digitos($c->agencia)) < 1 || strlen($this->n->digitos($c->conta)) < 1) {
            $f[] = 'agência e conta';
        }
        if (! isset(config('cobranca.itau.carteiras')[(string) $c->carteira])) {
            $f[] = 'carteira (109, 175, 198, 148, 153 ou 176)';
        }
        foreach (['url_api' => 'URL da emissão', 'url_sts' => 'URL do STS'] as $k => $r) {
            if (! $c->opcao($k)) {
                $f[] = $r;
            }
        }
        foreach (['client_id' => 'client_id', 'certificado_pem' => 'certificado de cliente', 'chave_pem' => 'chave do certificado', 'chave_jwt_pem' => 'chave privada do JWT'] as $k => $r) {
            if (! $c->cred($k)) {
                $f[] = $r;
            }
        }

        return $f;
    }

    public function idBeneficiario(ConfiguracaoCobranca $c): string
    {
        return str_pad(substr($this->n->digitos($c->agencia), -4), 4, '0', STR_PAD_LEFT).str_pad(substr($this->n->digitos($c->conta), -8), 8, '0', STR_PAD_LEFT);
    }

    /** id_boleto: id_beneficiario + carteira (3) + nosso numero (8 ou 16), sem separadores. */
    public function idBoleto(ConfiguracaoCobranca $c, string $nosso): string
    {
        return $this->idBeneficiario($c).str_pad($this->n->digitos((string) $c->carteira), 3, '0', STR_PAD_LEFT).$nosso;
    }

    public function nossoNumeroLocal(ConfiguracaoCobranca $c, int $sequencia): ?string
    {
        $tam = (int) (config('cobranca.itau.carteiras')[(string) $c->carteira][1] ?? 8);

        return str_pad((string) $sequencia, $tam, '0', STR_PAD_LEFT);
    }

    private function url(ConfiguracaoCobranca $c, string $tipo): string
    {
        $u = $tipo === 'consulta' ? ($c->opcao('url_consulta') ?: $c->opcao('url_api')) : $c->opcao('url_api');

        return rtrim((string) $u, '/');
    }

    private function etapa(ConfiguracaoCobranca $c): string
    {
        return $c->opcao('etapa') === 'efetivacao' ? 'efetivacao' : 'validacao';
    }

    private function chaveToken(ConfiguracaoCobranca $c): string
    {
        return 'cobranca_itau_token_'.md5(BaseEmpresa::nome().'|'.$c->id.'|'.$c->cred('client_id'));
    }

    private function b64u(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    /** client_assertion: JWT RS256 (RFC 7523) assinado com a chave privada do cliente. Formato a confirmar com o Itau. */
    public function assertion(ConfiguracaoCobranca $c): string
    {
        $chave = @openssl_pkey_get_private((string) $c->cred('chave_jwt_pem'), (string) $c->cred('senha_chave', ''));
        if (! $chave) {
            throw new CobrancaException('Não foi possível ler a chave privada do JWT (formato inválido ou senha incorreta).');
        }
        $agora = now()->getTimestamp();
        $cab = ['alg' => 'RS256', 'typ' => 'JWT'] + ($c->cred('kid') ? ['kid' => $c->cred('kid')] : []);
        $cli = (string) $c->cred('client_id');
        $corpo = ['iss' => $cli, 'sub' => $cli, 'aud' => (string) $c->opcao('url_sts'), 'jti' => (string) Str::uuid(), 'iat' => $agora, 'exp' => $agora + 60];
        $assinar = $this->b64u(json_encode($cab)).'.'.$this->b64u(json_encode($corpo));
        if (! openssl_sign($assinar, $assinatura, $chave, OPENSSL_ALGO_SHA256)) {
            throw new CobrancaException('Falha ao assinar o JWT com a chave privada.');
        }

        return $assinar.'.'.$this->b64u($assinatura);
    }

    public function token(ConfiguracaoCobranca $c): string
    {
        $chave = $this->chaveToken($c);
        if ($t = Cache::get($chave)) {
            return (string) $t;
        }
        $this->exigirPronta($c);
        if (! config('cobranca.itau.autenticacao_confirmada')) {
            throw new CobrancaException('A autenticação do Itaú (formato do JWT private_key_jwt) não está confirmada neste servidor (ITAU_AUTENTICACAO_CONFIRMADA). Nenhuma chamada foi feita.');
        }

        return Cache::lock($chave.'_lock', 20)->block(15, function () use ($c, $chave) {
            if ($t = Cache::get($chave)) {
                return (string) $t;
            }
            $limite = 'cobranca-itau-token:'.BaseEmpresa::nome().':'.$c->id;
            if (RateLimiter::tooManyAttempts($limite, 5)) {
                throw new CobrancaException('Muitos pedidos de token em um minuto. Aguarde um instante.');
            }
            RateLimiter::hit($limite, 60);
            try {
                $r = Http::asForm()->withOptions($this->tls->opcoes($c))->timeout((int) config('cobranca.timeout'))->post((string) $c->opcao('url_sts'), [
                    'grant_type' => 'client_credentials', 'client_id' => $c->cred('client_id'),
                    'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer', 'client_assertion' => $this->assertion($c),
                    'scope' => $c->opcao('escopo') ?: config('cobranca.itau.escopo_padrao'),
                ]);
            } catch (ConnectionException $e) {
                $this->eventos->registrar(['config_id' => $c->id, 'provedor' => 'itau', 'operacao' => 'token', 'origem' => $this->origem, 'resultado' => 'erro', 'mensagem' => 'Falha de conexão ao pedir o token: '.$this->explicarConexao($e)]);
                throw new CobrancaException('Não foi possível obter o token do Itaú: '.$this->explicarConexao($e).'.');
            } finally {
                $this->tls->limpar();
            }
            $token = $r->json('access_token');
            $this->eventos->registrar(['config_id' => $c->id, 'provedor' => 'itau', 'operacao' => 'token', 'origem' => $this->origem, 'http_status' => $r->status(), 'resultado' => $token ? 'sucesso' : 'erro', 'mensagem' => $token ? 'Token obtido.' : 'O Itaú recusou a autenticação.']);
            if (! $r->successful() || ! $token) {
                throw new CobrancaException('O Itaú recusou a autenticação (HTTP '.$r->status().'). Confira client_id, chave do JWT, certificado, escopo e URL do STS.');
            }
            Cache::put($chave, (string) $token, max(30, (int) ($r->json('expires_in') ?: config('cobranca.itau.token_validade_padrao')) - (int) config('cobranca.itau.token_folga_segundos')));

            return (string) $token;
        });
    }

    private function api(ConfiguracaoCobranca $c, string $metodo, string $tipoUrl, string $caminho, array $o = []): array
    {
        $this->exigirPronta($c);
        $o['token'] = $this->token($c);
        $o['tls'] = true;
        $o['headers'] = ['x-itau-apikey' => (string) $c->cred('client_id'), 'x-itau-correlationID' => (string) Str::uuid(), 'x-itau-flowID' => $this->flowId()];

        return $this->http($c, $metodo, $this->url($c, $tipoUrl).$caminho, $o);
    }

    /** UUID estavel por rotina (x-itau-flowID identifica a funcionalidade, pode ser fixo). */
    private function flowId(): string
    {
        $h = md5('schmitt-cobranca-itau');

        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12);
    }

    public function montar(ConfiguracaoCobranca $c, array $t, array $p): array
    {
        $doc = $this->n->documento($p['documento'] ?? '');
        $juridica = ($doc[0] ?? 0) === 2;
        $pagador = ['pessoa' => ['nome_pessoa' => $this->n->texto($p['nome'] ?? '', 50), 'tipo_pessoa' => ['codigo_tipo_pessoa' => $juridica ? 'J' : 'F']
            + ($juridica ? ['numero_cadastro_nacional_pessoa_juridica' => $doc[1] ?? ''] : ['numero_cadastro_pessoa_fisica' => $doc[1] ?? ''])]];
        if ($c->opcao('envia_endereco')) {
            $pagador['endereco'] = [
                'nome_logradouro' => $this->n->texto($p['logradouro'] ?? '', 45), 'nome_bairro' => $this->n->texto($p['bairro'] ?? '', 15),
                'nome_cidade' => $this->n->texto($p['municipio'] ?? '', 20), 'sigla_UF' => strtoupper(substr($this->n->texto($p['uf'] ?? ''), 0, 2)),
                'numero_CEP' => substr($this->n->digitos($p['cep'] ?? ''), 0, 8),
            ];
        }
        $dado = [
            'descricao_instrumento_cobranca' => 'boleto', 'tipo_boleto' => 'a vista',
            'codigo_carteira' => $this->n->digitos((string) $c->carteira),
            'codigo_especie' => str_pad((string) ((int) ($c->especie ?: 1)), 2, '0', STR_PAD_LEFT),
            'data_emissao' => $t['emissao'], 'pagamento_parcial' => false, 'forma_envio' => 'impressao',
            'pagador' => $pagador,
            'dados_individuais_boleto' => [[
                'numero_nosso_numero' => $t['nosso_numero'] ?? '', 'data_vencimento' => $t['vencimento'],
                'valor_titulo' => $this->n->valor15x2((float) $this->n->truncar($t['valor'])), 'texto_seu_numero' => $this->n->texto($t['seu_numero'] ?? '', 10),
            ]],
            'desconto_expresso' => false,
        ];
        $r = $t['regras'] ?? [];
        foreach (['juros' => ['90', 'codigo_tipo_juros'], 'multa' => ['02', 'codigo_tipo_multa']] as $k => [$codigo, $campoCodigo]) {
            $m = config('cobranca.itau.campos.'.$k);
            if ((float) ($r[$k]['percentual'] ?? 0) > 0 && $m['bloco'] !== '' && $m['valor'] !== '') {
                $dado[$m['bloco']] = [$campoCodigo => $codigo, $m['valor'] => $this->n->percentual7x5((float) $r[$k]['percentual'])];
            }
        }
        $corpo = ['data' => ['etapa_processo_boleto' => $this->etapa($c), 'codigo_canal_operacao' => 'API', 'beneficiario' => ['id_beneficiario' => $this->idBeneficiario($c)], 'dado_boleto' => $dado]];

        return ['payload' => $corpo, 'erros' => $this->conferir($c, $corpo, $t)];
    }

    private function conferir(ConfiguracaoCobranca $c, array $corpo, array $t): array
    {
        $e = [];
        $d = $corpo['data']['dado_boleto'];
        $cart = config('cobranca.itau.carteiras')[$d['codigo_carteira']] ?? null;
        if ((float) $t['valor'] <= 0) {
            $e[] = 'O valor da cobrança precisa ser maior que zero.';
        }
        if (! $cart) {
            $e[] = 'Carteira não configurada ou desconhecida.';
        } else {
            $dias = (int) floor((strtotime($t['vencimento']) - strtotime(now()->toDateString())) / 86400);
            if ($dias < $cart[2] || $dias > $cart[3]) {
                $e[] = "Na carteira {$d['codigo_carteira']} o vencimento precisa estar entre {$cart[2]} e +{$cart[3]} dias de hoje.";
            }
        }
        if ($t['emissao'] > $t['vencimento']) {
            $e[] = 'A emissão não pode ser posterior ao vencimento.';
        }
        $tp = $d['pagador']['pessoa']['tipo_pessoa'];
        if ($d['pagador']['pessoa']['nome_pessoa'] === '') {
            $e[] = 'Nome do pagador ausente.';
        }
        if (empty($tp['numero_cadastro_nacional_pessoa_juridica'] ?? $tp['numero_cadastro_pessoa_fisica'] ?? '')) {
            $e[] = 'CPF/CNPJ do pagador inválido ou ausente no cadastro do cliente.';
        }
        if ($d['dados_individuais_boleto'][0]['texto_seu_numero'] === '') {
            $e[] = 'Informe o seu número (até 10 caracteres).';
        }
        if (! empty($d['pagador']['endereco'])) {
            foreach (['nome_logradouro' => 'logradouro', 'nome_bairro' => 'bairro', 'nome_cidade' => 'cidade'] as $k => $r) {
                if ($d['pagador']['endereco'][$k] === '') {
                    $e[] = "Informe o {$r} do pagador.";
                }
            }
            if (strlen($d['pagador']['endereco']['numero_CEP']) !== 8) {
                $e[] = 'O CEP do pagador precisa ter 8 dígitos.';
            }
        }
        $r = $t['regras'] ?? [];
        foreach (['juros', 'multa'] as $k) {
            $m = config('cobranca.itau.campos.'.$k);
            if ((float) ($r[$k]['percentual'] ?? 0) > 0 && ($m['bloco'] === '' || $m['valor'] === '')) {
                $e[] = "O nome dos campos de {$k} da API do Itaú não está confirmado (config/cobranca.php). Para emitir agora, zere o percentual de {$k}.";
            }
        }
        if (! empty($r['desconto']['valor']) || (float) ($r['abatimento'] ?? 0) > 0 || trim((string) ($r['mensagem'] ?? '')) !== '') {
            $e[] = 'Desconto, abatimento e mensagens: nomes de campo do Itaú não confirmados; deixe em branco.';
        }

        return $e;
    }

    public function emitir(ConfiguracaoCobranca $c, TituloCobranca $t): array
    {
        if ($this->etapa($c) === 'efetivacao' && ! config('cobranca.itau.efetivacao_liberada')) {
            throw new CobrancaException('A emissão REAL (efetivação) no Itaú não está liberada neste servidor (ITAU_EFETIVACAO_LIBERADA). Use a etapa de validação (simulação).');
        }
        $corpo = (array) (($t->regras ?? [])['payload'] ?? []);
        $r = $this->api($c, 'POST', 'api', '/boletos', ['json' => $corpo, 'titulo_id' => $t->id, 'operacao' => 'emissao']);
        $ind = (array) (($r['corpo']['data']['dado_boleto']['dados_individuais_boleto'][0] ?? $r['corpo']['dado_boleto']['dados_individuais_boleto'][0] ?? []));
        $dados = array_filter([
            'codigo_externo' => $t->nosso_numero ? $this->idBoleto($c, $t->nosso_numero) : null,
            'linha_digitavel' => $ind['numero_linha_digitavel'] ?? $r['corpo']['numero_linha_digitavel'] ?? null,
            'codigo_barras' => $ind['codigo_barras'] ?? $r['corpo']['codigo_barras'] ?? null,
        ]);
        if ($this->etapa($c) === 'validacao' && $r['http'] === 200) {
            return ['estado' => 'simulado', 'mensagem' => 'Simulação (etapa validação) aceita pelo Itaú: nada foi registrado.', 'dados' => $dados];
        }
        if ($r['http'] === 200 || $r['http'] === 204) {
            return ['estado' => isset($dados['linha_digitavel']) ? 'registrado' : 'processando', 'mensagem' => 'Boleto aceito pelo Itaú.', 'dados' => $dados];
        }
        if ($r['http'] === 202) {
            return ['estado' => 'processando', 'mensagem' => 'Itaú: operação em andamento, o boleto será consultado em instantes.', 'dados' => $dados];
        }
        if ($r['http'] >= 500 || $r['http'] === 429) {
            throw new RespostaIndefinida('O Itaú está com instabilidade (HTTP '.$r['http'].').');
        }

        return ['estado' => 'recusado', 'mensagem' => 'O Itaú recusou a emissão: '.$this->mensagemErro($r['corpo'], $r['http'])];
    }

    private function buscar(ConfiguracaoCobranca $c, TituloCobranca $t): ?array
    {
        $r = $this->api($c, 'GET', 'consulta', '/boletos', ['query' => [
            'id_beneficiario' => $this->idBeneficiario($c), 'codigo_carteira' => $this->n->digitos((string) $c->carteira), 'nosso_numero' => $t->nosso_numero, 'view' => 'specific',
        ], 'titulo_id' => $t->id, 'operacao' => 'consulta']);
        if ($r['http'] === 404) {
            return null;
        }
        if ($r['http'] >= 500) {
            throw new RespostaIndefinida('O Itaú está com instabilidade (HTTP '.$r['http'].').');
        }
        if ($r['http'] < 200 || $r['http'] >= 300) {
            throw new CobrancaException('Consulta recusada: '.$this->mensagemErro($r['corpo'], $r['http']));
        }

        return empty($r['corpo']['data']) ? null : (array) $r['corpo']['data'][0];
    }

    public function localizar(ConfiguracaoCobranca $c, TituloCobranca $t): ?array
    {
        return $t->nosso_numero && $this->buscar($c, $t) ? ['codigo_externo' => $this->idBoleto($c, $t->nosso_numero), 'nosso_numero' => $t->nosso_numero] : null;
    }

    public static function achar(array $a, string $chave): mixed
    {
        foreach ($a as $k => $v) {
            if ($k === $chave) {
                return $v;
            }
            if (is_array($v) && ($x = self::achar($v, $chave)) !== null) {
                return $x;
            }
        }

        return null;
    }

    public function consultar(ConfiguracaoCobranca $c, TituloCobranca $t): array
    {
        if (! $t->nosso_numero) {
            return $this->situacao('desconhecida', 'A cobrança não tem nosso número.', [], null, false);
        }
        $b = $this->buscar($c, $t);
        if ($b === null) {
            return $this->situacao('desconhecida', 'O Itaú não encontrou este título (ainda em processamento ou nunca foi aceito).', [], null, false);
        }

        return $this->interpretar($b);
    }

    /** Item de data[] do GET /boletos => situacao normalizada. Pix aparece como "Baixada" com motivo de liquidacao. */
    public function interpretar(array $b): array
    {
        $sit = mb_strtolower(trim((string) (self::achar($b, 'situacao_geral_boleto') ?? '')));
        $dados = array_filter([
            'linha_digitavel' => self::achar($b, 'numero_linha_digitavel'), 'codigo_barras' => self::achar($b, 'codigo_barras'),
            'status_banco' => $sit !== '' ? $sit : null,
        ], fn ($v) => $v !== null && $v !== '');
        $pag = (array) (self::achar($b, 'pagamentos_cobranca') ?? []);
        $pag = isset($pag[0]) ? (array) $pag[0] : $pag;
        $motivo = mb_strtolower((string) (self::achar($b, 'motivo_baixa') ?? ''));
        $pagaPix = str_contains($sit, 'baixad') && str_contains($motivo, 'liquidad');

        if (str_contains($sit, 'aberto') || str_contains($sit, 'aguardando')) {
            return $this->situacao('aberto', 'Cobrança registrada no Itaú ('.$sit.').', $dados);
        }
        if (str_starts_with($sit, 'paga') || $pagaPix) {
            $valor = $this->n->valorRetorno($pag['valor_pago_total_cobranca'] ?? 0);
            $data = $this->n->dataIso(substr((string) ($pag['data_inclusao_pagamento'] ?? ''), 0, 10));

            return $this->situacao('pago', 'O Itaú informa título PAGO'.($pagaPix ? ' (Pix)' : '').'.', $dados, ['valor' => $valor, 'data' => $data]);
        }
        if (str_contains($sit, 'baixad')) {
            return $this->situacao('baixado', 'No Itaú o título está baixado ('.(self::achar($b, 'motivo_baixa') ?: 'sem motivo').').', $dados);
        }

        return $this->situacao('desconhecida', 'Situação do Itaú não reconhecida: '.($sit ?: 'vazia').'.', $dados);
    }

    public function cancelar(ConfiguracaoCobranca $c, TituloCobranca $t): array
    {
        if (! $t->nosso_numero) {
            return ['ok' => false, 'mensagem' => 'A cobrança não tem nosso número.'];
        }
        $r = $this->api($c, 'PATCH', 'api', '/boletos/'.$this->idBoleto($c, $t->nosso_numero).'/baixa', ['json' => (object) [], 'titulo_id' => $t->id, 'operacao' => 'cancelamento']);
        if ($r['http'] >= 200 && $r['http'] < 300) {
            return ['ok' => true, 'mensagem' => 'Boleto baixado (cancelado) no Itaú.'];
        }

        return ['ok' => false, 'mensagem' => 'O Itaú não aceitou a baixa: '.$this->mensagemErro($r['corpo'], $r['http'])];
    }

    public function testar(ConfiguracaoCobranca $c): array
    {
        try {
            $this->exigirPronta($c);
            Cache::forget($this->chaveToken($c));
            $this->token($c);
        } catch (CobrancaException $e) {
            return ['ok' => false, 'mensagem' => $e->getMessage()];
        }

        return ['ok' => true, 'mensagem' => 'O Itaú aceitou a autenticação.'];
    }
}

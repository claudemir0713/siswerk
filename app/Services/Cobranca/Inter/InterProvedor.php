<?php

namespace App\Services\Cobranca\Inter;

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

/**
 * Banco Inter, API Cobranca V3 (Boleto com Pix). Fonte: resumo docs/inter/api-cobranca-v3.md do financeiro_planner.
 * Emissao ASSINCRONA: o POST devolve so o codigoSolicitacao; o boleto fica "processando" ate a consulta (ou o callback).
 * Auth: OAuth client_credentials (token de 60 min em cache por conta). mTLS e opcional por conta porque o resumo diz
 * "nao confirmado" se o certificado entra na chamada. O callback nao traz assinatura: sempre confirmado por consulta.
 */
class InterProvedor extends ProvedorBase
{
    public function codigo(): string
    {
        return 'inter';
    }

    public function rotulo(): string
    {
        return 'Inter (Boleto com Pix)';
    }

    public function campos(): array
    {
        return [
            ['nome' => 'ambiente', 'rotulo' => 'Ambiente', 'grupo' => 'coluna', 'tipo' => 'select', 'opcoes' => ['sandbox' => 'Sandbox (testes)', 'producao' => 'Produção']],
            ['nome' => 'cnpj_beneficiario', 'rotulo' => 'CNPJ da empresa', 'grupo' => 'coluna', 'tipo' => 'texto'],
            ['nome' => 'conta', 'rotulo' => 'Conta corrente (só números, com dígito)', 'grupo' => 'coluna', 'tipo' => 'texto', 'ajuda' => 'Vai no cabeçalho x-conta-corrente. Deixe em branco se a integração tem uma só conta.'],
            ['nome' => 'client_id', 'rotulo' => 'Client ID', 'grupo' => 'cred', 'tipo' => 'texto'],
            ['nome' => 'client_secret', 'rotulo' => 'Client Secret', 'grupo' => 'cred', 'tipo' => 'secreto'],
            ['nome' => 'usa_mtls', 'rotulo' => 'Enviar certificado e chave nas chamadas (mTLS)', 'grupo' => 'opcao', 'tipo' => 'bool', 'ajuda' => 'O resumo da API não confirma se o certificado entra na chamada. Ligue se o Inter exigir.'],
            ['nome' => 'certificado_pem', 'rotulo' => 'Certificado (.crt, texto PEM)', 'grupo' => 'cred', 'tipo' => 'arquivo'],
            ['nome' => 'chave_pem', 'rotulo' => 'Chave privada (.key, texto PEM)', 'grupo' => 'cred', 'tipo' => 'arquivo'],
            ['nome' => 'senha_chave', 'rotulo' => 'Senha da chave (se houver)', 'grupo' => 'cred', 'tipo' => 'secreto'],
        ];
    }

    public function faltando(ConfiguracaoCobranca $c): array
    {
        $f = [];
        foreach (['client_id' => 'Client ID', 'client_secret' => 'Client Secret'] as $k => $r) {
            if (! $c->cred($k)) {
                $f[] = $r;
            }
        }
        if ($c->opcao('usa_mtls') && (! $c->cred('certificado_pem') || ! $c->cred('chave_pem'))) {
            $f[] = 'certificado e chave (mTLS ligado)';
        }

        return $f;
    }

    public function janelaReenvio(): int
    {
        return (int) config('cobranca.inter.idempotencia_minutos');
    }

    private function base(ConfiguracaoCobranca $c): string
    {
        return rtrim((string) config('cobranca.inter.ambientes.'.$this->ambiente($c)), '/');
    }

    private function cobranca(ConfiguracaoCobranca $c, string $caminho = ''): string
    {
        return $this->base($c).config('cobranca.inter.cobranca_caminho').$caminho;
    }

    private function chaveToken(ConfiguracaoCobranca $c): string
    {
        return 'cobranca_inter_token_'.md5(BaseEmpresa::nome().'|'.$c->id.'|'.$c->cred('client_id'));
    }

    public function esquecerToken(ConfiguracaoCobranca $c): void
    {
        Cache::forget($this->chaveToken($c));
    }

    /** Token em cache ate perto de expirar; uma renovacao por vez; respeita 5 pedidos/min do endpoint de token. */
    public function token(ConfiguracaoCobranca $c): string
    {
        $chave = $this->chaveToken($c);
        if ($t = Cache::get($chave)) {
            return (string) $t;
        }
        $this->exigirPronta($c);

        return Cache::lock($chave.'_lock', 20)->block(15, function () use ($c, $chave) {
            if ($t = Cache::get($chave)) {
                return (string) $t;
            }
            $limite = 'cobranca-inter-token:'.BaseEmpresa::nome().':'.$c->id;
            if (RateLimiter::tooManyAttempts($limite, (int) config('cobranca.inter.limite_token_por_minuto'))) {
                throw new CobrancaException('O Inter limita a 5 pedidos de token por minuto. Aguarde cerca de 1 minuto e tente de novo.');
            }
            RateLimiter::hit($limite, 60);
            $form = ['client_id' => $c->cred('client_id'), 'client_secret' => $c->cred('client_secret'), 'grant_type' => 'client_credentials', 'scope' => config('cobranca.inter.escopos')];
            $opcoes = $c->opcao('usa_mtls') ? $this->tls->opcoes($c) : [];
            try {
                $r = Http::asForm()->withOptions($opcoes)->timeout((int) config('cobranca.timeout'))->post($this->base($c).config('cobranca.inter.token_caminho'), $form);
            } catch (ConnectionException $e) {
                $this->eventos->registrar(['config_id' => $c->id, 'provedor' => 'inter', 'operacao' => 'token', 'origem' => $this->origem, 'resultado' => 'erro', 'mensagem' => 'Falha de conexão ao pedir o token: '.$this->explicarConexao($e)]);
                throw new CobrancaException('Não foi possível obter o token do Inter: '.$this->explicarConexao($e).'.');
            } finally {
                $this->tls->limpar();
            }
            $token = $r->json('access_token');
            $this->eventos->registrar(['config_id' => $c->id, 'provedor' => 'inter', 'operacao' => 'token', 'origem' => $this->origem, 'http_status' => $r->status(),
                'resultado' => $token ? 'sucesso' : 'erro', 'mensagem' => $token ? 'Token obtido ('.$c->ambiente.').' : 'O Inter recusou a autenticação.']);
            if (! $r->successful() || ! $token) {
                throw new CobrancaException('O Inter recusou a autenticação (HTTP '.$r->status().'). Confira Client ID, Client Secret, escopos, ambiente e certificado.');
            }
            Cache::put($chave, (string) $token, max(60, (int) ($r->json('expires_in') ?: 3600) - (int) config('cobranca.inter.token_folga_segundos')));

            return (string) $token;
        });
    }

    /** Chamada autenticada; renova o token uma vez em caso de 401. */
    private function api(ConfiguracaoCobranca $c, string $metodo, string $caminho, array $o = []): array
    {
        $this->exigirPronta($c);
        for ($i = 1; $i <= 2; $i++) {
            $o['token'] = $this->token($c);
            $o['tls'] = (bool) $c->opcao('usa_mtls');
            $conta = ltrim($this->n->digitos($c->conta), '0');
            if ($conta !== '') {
                $o['headers'] = ['x-conta-corrente' => $conta];
            }
            $r = $this->http($c, $metodo, $this->cobranca($c, $caminho), $o);
            if ($r['http'] === 401 && $i === 1) {
                $this->esquecerToken($c);

                continue;
            }

            return $r;
        }

        return $r;
    }

    public function montar(ConfiguracaoCobranca $c, array $t, array $p): array
    {
        $r = $t['regras'] ?? [];
        $doc = $this->n->documento($p['documento'] ?? '');
        $fone = $this->n->digitos($p['fone'] ?? '');
        $fone = strlen($fone) > 11 ? substr($fone, -11) : $fone;
        $pagador = array_filter([
            'email' => trim((string) ($p['email'] ?? '')) ?: null,
            'ddd' => strlen($fone) >= 10 ? substr($fone, 0, 2) : null,
            'telefone' => strlen($fone) >= 10 ? substr($fone, 2) : null,
            'numero' => trim((string) ($p['numero'] ?? '')) ?: null,
            'complemento' => trim((string) ($p['complemento'] ?? '')) ?: null,
            'cpfCnpj' => $doc[1] ?? '',
            'tipoPessoa' => ($doc[0] ?? 0) === 2 ? 'JURIDICA' : 'FISICA',
            'nome' => trim((string) ($p['nome'] ?? '')),
            'endereco' => trim((string) ($p['logradouro'] ?? '')),
            'bairro' => trim((string) ($p['bairro'] ?? '')),
            'cidade' => trim((string) ($p['municipio'] ?? '')),
            'uf' => strtoupper(trim((string) ($p['uf'] ?? ''))),
            'cep' => $this->n->digitos($p['cep'] ?? ''),
        ], fn ($v) => $v !== null);

        $corpo = [
            'seuNumero' => substr(trim((string) $t['seu_numero']), 0, (int) config('cobranca.inter.seu_numero_max')),
            'valorNominal' => (float) $this->n->truncar($t['valor']),
            'dataVencimento' => $t['vencimento'],
            'numDiasAgenda' => (int) ($r['dias_agenda'] ?? config('cobranca.inter.num_dias_agenda')),
            'pagador' => $pagador,
            'formasRecebimento' => ['BOLETO', 'PIX'],
        ];
        if (($multa = (float) ($r['multa']['percentual'] ?? 0)) > 0) {
            $corpo['multa'] = ['taxa' => $multa, 'codigo' => 'PERCENTUAL'];
        }
        if (($mora = (float) ($r['juros']['percentual'] ?? 0)) > 0) {
            $corpo['mora'] = ['taxa' => $mora, 'codigo' => 'TAXAMENSAL'];
        }
        if (($m = trim((string) ($r['mensagem'] ?? ''))) !== '') {
            $corpo['mensagem'] = ['linha1' => substr($m, 0, 78)];
        }

        return ['payload' => $corpo, 'erros' => $this->conferir($corpo, $t)];
    }

    private function conferir(array $corpo, array $t): array
    {
        $e = [];
        $min = (float) config('cobranca.inter.valor_minimo');
        if ($corpo['valorNominal'] < $min) {
            $e[] = 'O valor mínimo da cobrança no Inter é R$ '.number_format($min, 2, ',', '.').'.';
        }
        if (trim((string) $t['seu_numero']) === '') {
            $e[] = 'Informe o seu número (até '.config('cobranca.inter.seu_numero_max').' caracteres).';
        }
        $hoje = now()->toDateString();
        if ($corpo['dataVencimento'] < $hoje) {
            $e[] = 'O vencimento já passou: corrija a data antes de emitir.';
        } elseif ($corpo['dataVencimento'] === $hoje && now()->format('H:i') > config('cobranca.inter.hora_limite_mesmo_dia')) {
            $e[] = 'Vencimento no mesmo dia só é aceito até '.config('cobranca.inter.hora_limite_mesmo_dia').'.';
        }
        $p = $corpo['pagador'];
        if (empty($p['cpfCnpj'])) {
            $e[] = 'CPF/CNPJ do pagador inválido ou ausente no cadastro do cliente.';
        }
        foreach (['nome' => 'nome', 'endereco' => 'endereço', 'numero' => 'número do endereço', 'bairro' => 'bairro', 'cidade' => 'cidade'] as $k => $r) {
            if (empty($p[$k])) {
                $e[] = "Informe o {$r} do pagador (vale só para este boleto; o cadastro do cliente não é alterado).";
            }
        }
        if (strlen($p['uf'] ?? '') !== 2) {
            $e[] = 'UF do pagador inválida.';
        }
        if (strlen($p['cep'] ?? '') !== 8) {
            $e[] = 'O CEP do pagador precisa ter 8 dígitos.';
        }
        if ((float) ($t['regras']['abatimento'] ?? 0) > 0 || (float) ($t['regras']['desconto']['valor'] ?? 0) > 0) {
            $e[] = 'Desconto e abatimento não foram implementados para o Inter nesta entrega: deixe em branco.';
        }

        return $e;
    }

    public function emitir(ConfiguracaoCobranca $c, TituloCobranca $t): array
    {
        $corpo = (array) (($t->regras ?? [])['payload'] ?? []);
        $r = $this->api($c, 'POST', '', ['json' => $corpo, 'titulo_id' => $t->id, 'operacao' => 'emissao']);
        if ($r['http'] >= 200 && $r['http'] < 300 && ! empty($r['corpo']['codigoSolicitacao'])) {
            return ['estado' => 'processando', 'mensagem' => 'Cobrança enviada ao Inter (processando).', 'dados' => ['codigo_externo' => (string) $r['corpo']['codigoSolicitacao']]];
        }
        if ($r['http'] >= 500 || $r['http'] === 429) {
            throw new RespostaIndefinida('O Inter está com instabilidade (HTTP '.$r['http'].').');
        }

        return ['estado' => 'recusado', 'mensagem' => 'O Inter recusou a emissão: '.$this->mensagemErro($r['corpo'], $r['http'])];
    }

    public function localizar(ConfiguracaoCobranca $c, TituloCobranca $t): ?array
    {
        $r = $this->api($c, 'GET', '', ['query' => [
            'dataInicial' => $t->created_at->copy()->subDay()->toDateString(), 'dataFinal' => $t->data_vencimento->copy()->addDay()->toDateString(),
            'filtrarDataPor' => 'VENCIMENTO', 'seuNumero' => $t->seu_numero, 'paginacao.itensPorPagina' => 50,
        ], 'titulo_id' => $t->id, 'operacao' => 'localizar']);
        if ($r['http'] < 200 || $r['http'] >= 300) {
            throw new RespostaIndefinida('Não foi possível conferir no Inter se a cobrança já existe (HTTP '.$r['http'].').');
        }
        foreach ((array) ($r['corpo']['cobrancas'] ?? []) as $item) {
            $cb = (array) ($item['cobranca'] ?? $item);
            if (($cb['seuNumero'] ?? null) === $t->seu_numero && round((float) ($cb['valorNominal'] ?? 0), 2) === round((float) $t->valor, 2)
                && ! in_array($cb['situacao'] ?? '', ['CANCELADO', 'FALHA_EMISSAO'], true) && ! empty($cb['codigoSolicitacao'])
                && ! TituloCobranca::where('codigo_externo', $cb['codigoSolicitacao'])->where('id', '<>', $t->id)->exists()) {
                return ['codigo_externo' => (string) $cb['codigoSolicitacao']];
            }
        }

        return null;
    }

    public function consultar(ConfiguracaoCobranca $c, TituloCobranca $t): array
    {
        if (! $t->codigo_externo) {
            return $this->situacao('desconhecida', 'A cobrança ainda não tem o código do Inter (codigoSolicitacao).', [], null, false);
        }
        $r = $this->api($c, 'GET', '/'.rawurlencode($t->codigo_externo), ['titulo_id' => $t->id, 'operacao' => 'consulta']);
        if ($r['http'] === 404) {
            return $this->situacao('desconhecida', 'O Inter não encontrou esta cobrança.', [], null, false);
        }
        if ($r['http'] >= 500) {
            throw new RespostaIndefinida('O Inter está com instabilidade (HTTP '.$r['http'].').');
        }
        if ($r['http'] < 200 || $r['http'] >= 300) {
            throw new CobrancaException('Consulta recusada: '.$this->mensagemErro($r['corpo'], $r['http']));
        }

        return $this->interpretar($r['corpo']);
    }

    /** Resposta do GET /cobrancas/{codigo} => situacao normalizada. */
    public function interpretar(array $j): array
    {
        $cb = (array) ($j['cobranca'] ?? []);
        $sit = strtoupper((string) ($cb['situacao'] ?? ''));
        $dados = array_filter([
            'nosso_numero' => $j['boleto']['nossoNumero'] ?? null, 'linha_digitavel' => $j['boleto']['linhaDigitavel'] ?? null, 'codigo_barras' => $j['boleto']['codigoBarras'] ?? null,
            'pix_copia_cola' => $j['pix']['pixCopiaECola'] ?? null, 'status_banco' => $sit ?: null,
        ], fn ($v) => $v !== null && $v !== '');
        $pag = null;
        if (in_array($sit, ['RECEBIDO', 'MARCADO_RECEBIDO'], true)) {
            $pag = ['valor' => $this->n->valorRetorno($cb['valorTotalRecebido'] ?? 0), 'data' => $this->n->dataIso($cb['dataSituacao'] ?? null)];
        }

        return match (true) {
            $sit === 'EM_PROCESSAMENTO' => $this->situacao('processando', 'O Inter ainda está processando a cobrança.', $dados),
            in_array($sit, ['A_RECEBER', 'ATRASADO', 'PROTESTO'], true) => $this->situacao('aberto', 'Cobrança emitida no Inter ('.$sit.').', $dados),
            in_array($sit, ['RECEBIDO', 'MARCADO_RECEBIDO'], true) => $this->situacao('pago', 'O Inter informa a cobrança como '.$sit.'.', $dados, $pag),
            in_array($sit, ['CANCELADO', 'EXPIRADO'], true) => $this->situacao('baixado', 'No Inter a cobrança está '.$sit.'.', $dados),
            $sit === 'FALHA_EMISSAO' => $this->situacao('falha', 'O Inter informou FALHA_EMISSAO.', $dados),
            default => $this->situacao('desconhecida', 'Situação do Inter não reconhecida: '.($sit ?: 'vazia').'.', $dados),
        };
    }

    public function cancelar(ConfiguracaoCobranca $c, TituloCobranca $t): array
    {
        if (! $t->codigo_externo) {
            return ['ok' => false, 'mensagem' => 'A cobrança não tem o código do Inter.'];
        }
        $r = $this->api($c, 'POST', '/'.rawurlencode($t->codigo_externo).'/cancelar', ['json' => ['motivoCancelamento' => 'CANCELADO PELO CEDENTE'], 'titulo_id' => $t->id, 'operacao' => 'cancelamento']);
        if ($r['http'] >= 200 && $r['http'] < 300) {
            return ['ok' => true, 'mensagem' => 'Cobrança cancelada no Inter (resposta '.$r['http'].').'];
        }

        return ['ok' => false, 'mensagem' => 'O Inter não aceitou o cancelamento: '.$this->mensagemErro($r['corpo'], $r['http'])];
    }

    public function pdf(ConfiguracaoCobranca $c, TituloCobranca $t): ?string
    {
        if (! $t->codigo_externo) {
            return null;
        }
        $r = $this->api($c, 'GET', '/'.rawurlencode($t->codigo_externo).'/pdf', ['titulo_id' => $t->id, 'operacao' => 'pdf']);

        return $r['http'] === 200 ? ($r['corpo']['pdf'] ?? null) : null;
    }

    public function testar(ConfiguracaoCobranca $c): array
    {
        try {
            $this->exigirPronta($c);
            $this->esquecerToken($c);
            $this->token($c);
        } catch (CobrancaException $e) {
            return ['ok' => false, 'mensagem' => $e->getMessage()];
        }

        return ['ok' => true, 'mensagem' => 'O Inter aceitou a autenticação no ambiente '.($c->ambiente === 'producao' ? 'de PRODUÇÃO' : 'sandbox').'.'];
    }

    /** O callback e uma lista de objetos com codigoSolicitacao: so serve para saber QUAIS cobrancas consultar. */
    public function identificarNotificacao(array $corpo): array
    {
        $itens = isset($corpo[0]) ? $corpo : [$corpo];
        $r = [];
        foreach ($itens as $i) {
            if (is_array($i) && ! empty($i['codigoSolicitacao']) && is_string($i['codigoSolicitacao'])) {
                $r[] = ['codigo_externo' => $i['codigoSolicitacao']];
            }
        }

        return $r;
    }
}

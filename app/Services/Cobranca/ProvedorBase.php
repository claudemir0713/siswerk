<?php

namespace App\Services\Cobranca;

use App\Models\Cobranca\ConfiguracaoCobranca;
use App\Models\Cobranca\TituloCobranca;
use App\Services\Cobranca\Contracts\ProvedorCobranca;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Comportamento comum dos adaptadores: trava de producao, HTTP com auditoria e tratamento de queda. */
abstract class ProvedorBase implements ProvedorCobranca
{
    /** usuario | job | webhook: vai para a trilha de auditoria. */
    public string $origem = 'usuario';

    public function __construct(protected Normalizador $n, protected EventoService $eventos, protected ArquivosTls $tls)
    {
    }

    public function nossoNumeroLocal(ConfiguracaoCobranca $c, int $sequencia): ?string
    {
        return null;
    }

    public function janelaReenvio(): int
    {
        return 0;
    }

    public function pdf(ConfiguracaoCobranca $c, TituloCobranca $t): ?string
    {
        return null;
    }

    public function identificarNotificacao(array $corpo): array
    {
        return [];
    }

    /** Falta de configuracao OU producao nao liberada => CobrancaException (nenhuma chamada sai). */
    protected function exigirPronta(ConfiguracaoCobranca $c): void
    {
        if ($f = $this->faltando($c)) {
            throw new CobrancaException('Configuração incompleta. Falta: '.implode('; ', $f).'.');
        }
        if ($c->ambiente === 'producao' && ! config('cobranca.producao_liberada')) {
            throw new CobrancaException('Chamadas ao ambiente de PRODUÇÃO do banco estão bloqueadas neste servidor (COBRANCA_PRODUCAO_LIBERADA). Use o sandbox/homologação.');
        }
    }

    /**
     * HTTP unico do adaptador. Registra o evento (sanitizado) e converte queda em RespostaIndefinida.
     *
     * @param  array  $o  json|form|body+tipo|query|headers|token|tls(bool)|titulo_id|operacao
     * @return array{http:int, corpo:array, texto:string, ident:string, url:string}
     */
    protected function http(ConfiguracaoCobranca $c, string $metodo, string $url, array $o = []): array
    {
        $ident = (string) Str::uuid();
        $req = Http::timeout((int) config('cobranca.timeout'))->acceptJson();
        if (! empty($o['token'])) {
            $req = $req->withToken($o['token']);
        }
        if (! empty($o['headers'])) {
            $req = $req->withHeaders($o['headers']);
        }
        if (! empty($o['tls'])) {
            $req = $req->withOptions($this->tls->opcoes($c));
        }
        $enviado = $o['json'] ?? $o['form'] ?? $o['query'] ?? ($o['auditoria'] ?? null);
        $base = ['config_id' => $c->id, 'titulo_id' => $o['titulo_id'] ?? null, 'provedor' => $this->codigo(), 'operacao' => $o['operacao'] ?? 'consulta',
            'origem' => $this->origem, 'metodo' => $metodo, 'endpoint' => $url, 'identificador' => $ident, 'requisicao' => $enviado];

        try {
            if (isset($o['body'])) {
                $resp = $req->withBody($o['body'], $o['tipo'] ?? 'text/plain')->send($metodo, $url);
            } elseif (isset($o['form'])) {
                $resp = $req->asForm()->send($metodo, $url, ['form_params' => $o['form']]);
            } elseif (isset($o['json'])) {
                $resp = $req->asJson()->send($metodo, $url, ['json' => $o['json']]);
            } else {
                $resp = $req->send($metodo, $url, ['query' => $o['query'] ?? []]);
            }
        } catch (ConnectionException $e) {
            $this->eventos->registrar($base + ['resultado' => 'pendente', 'mensagem' => 'Sem resposta do banco: '.$this->explicarConexao($e)]);
            if ($this->falhaDeCertificado($e)) {
                throw new CobrancaException('O banco recusou a conexão: '.$this->explicarConexao($e));   // nada chegou ao banco
            }
            throw new RespostaIndefinida('O banco não respondeu a tempo. O resultado é desconhecido: consulte antes de tentar de novo.');
        } finally {
            $this->tls->limpar();
        }

        $json = $resp->json();
        $corpo = is_array($json) ? $json : [];
        $texto = $resp->body();
        $this->eventos->registrar($base + ['http_status' => $resp->status(), 'resultado' => $resp->successful() ? 'sucesso' : 'erro',
            'mensagem' => $resp->successful() ? 'HTTP '.$resp->status() : $this->mensagemErro($corpo, $resp->status()), 'resposta' => $corpo ?: ['texto' => Str::limit($texto, 300)]]);

        return ['http' => $resp->status(), 'corpo' => $corpo, 'texto' => $texto, 'ident' => $ident, 'url' => $url];
    }

    protected function falhaDeCertificado(ConnectionException $e): bool
    {
        return (bool) preg_match('/cURL error (35|58|60|64|77|80|82|83|90|91)\b|alert unknown ca|certificate|private key/i', $e->getMessage());
    }

    protected function explicarConexao(ConnectionException $e): string
    {
        $m = $e->getMessage();
        $m = match (true) {
            (bool) preg_match('/unknown ca/i', $m) => 'o servidor do banco não reconheceu a autoridade do certificado enviado (ambiente trocado? certificado expirado?)',
            (bool) preg_match('/private key|key values mismatch/i', $m) => 'a chave privada não confere com o certificado',
            (bool) preg_match('/cURL error 60|issuer|self.signed|SSL certificate problem/i', $m) => 'este servidor não confia na cadeia de certificados do banco (atualize a cadeia/cacert)',
            (bool) preg_match('/resolve host|cURL error 6\b/i', $m) => 'não foi possível resolver o endereço do banco (DNS/internet)',
            (bool) preg_match('/timed? ?out|cURL error 28/i', $m) => 'tempo esgotado',
            default => 'falha de conexão',
        };

        return $m;
    }

    /** Erro do banco em frase. Cada adaptador pode refinar. */
    protected function mensagemErro(array $c, int $http): string
    {
        $p = [];
        foreach (['title', 'detail', 'message', 'mensagem', 'causa', 'codigo'] as $k) {
            if (! empty($c[$k]) && is_string($c[$k])) {
                $p[] = $c[$k];
            }
        }
        foreach ((array) ($c['violacoes'] ?? $c['campos'] ?? $c['listaErros'] ?? []) as $v) {
            $p[] = is_array($v) ? implode(' ', array_filter(array_map(fn ($x) => is_scalar($x) ? (string) $x : null, $v))) : (string) $v;
        }

        return $this->n->seguro(implode(' — ', array_filter($p)) ?: 'O banco recusou a operação (HTTP '.$http.').');
    }

    protected function ambiente(ConfiguracaoCobranca $c): string
    {
        return $c->ambiente === 'producao' ? 'producao' : 'sandbox';
    }

    /** Resultado padrao de consultar(). */
    protected function situacao(string $situacao, string $mensagem, array $dados = [], ?array $pagamento = null, bool $existe = true): array
    {
        return ['existe' => $existe, 'situacao' => $situacao, 'mensagem' => $mensagem, 'dados' => $dados, 'pagamento' => $pagamento];
    }
}

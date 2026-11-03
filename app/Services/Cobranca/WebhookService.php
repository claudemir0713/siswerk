<?php

namespace App\Services\Cobranca;

use App\Models\Cobranca\ConfiguracaoCobranca;
use App\Models\Cobranca\TituloCobranca;
use App\Support\BaseEmpresa;

/**
 * Entrada do webhook de pagamento (Inter e Bradesco). A empresa e a conta vem do proprio token da URL
 * ({base}.{id}.{segredo}, segredo guardado so como hash). O corpo recebido NUNCA baixa nada: ele apenas identifica quais boletos
 * consultar, e a baixa so acontece depois da CONSULTA ao banco (o Inter nao assina o callback; o Bradesco nao documenta assinatura).
 * Resposta igual (404) para token invalido, conta inexistente e webhook desligado: nao revela o que existe.
 */
class WebhookService
{
    public function __construct(private FabricaProvedores $fabrica, private ConfiguracaoService $cfg, private CobrancaService $cobranca, private EventoService $eventos)
    {
    }

    /** @return array{http:int, corpo:array} */
    public function receber(string $provedor, string $token, array $corpo): array
    {
        $negado = ['http' => 404, 'corpo' => ['mensagem' => 'Não encontrado.']];
        $partes = explode('.', $token, 3);
        if (count($partes) !== 3 || ! in_array($provedor, ['inter', 'bradesco'], true) || ! BaseEmpresa::valida($partes[0]) || ! ctype_digit($partes[1])) {
            return $negado;
        }
        if ($provedor === 'bradesco' && ! config('cobranca.bradesco.webhook_liberado')) {
            return $negado;
        }
        $anterior = BaseEmpresa::forcada();
        BaseEmpresa::usar($partes[0]);
        try {
            $c = ConfiguracaoCobranca::find((int) $partes[1]);
            if (! $c || $c->provedor !== $provedor || ! $c->ativo || ! $this->cfg->segredoConfere($c, $partes[2])) {
                return $negado;
            }
            $p = $this->fabrica->daConfig($c, 'webhook');
            $alvos = array_slice($p->identificarNotificacao($corpo), 0, 50);
            if (! $alvos) {
                $this->eventos->registrar(['config_id' => $c->id, 'provedor' => $provedor, 'operacao' => 'webhook', 'origem' => 'webhook', 'http_status' => 422, 'resultado' => 'erro', 'mensagem' => 'Corpo sem identificação de boleto.', 'requisicao' => $corpo]);

                return ['http' => 422, 'corpo' => ['mensagem' => 'Corpo inválido.']];
            }
            foreach ($alvos as $a) {
                $q = TituloCobranca::where('config_id', $c->id);
                if (! empty($a['codigo_externo'])) {
                    $q->where('codigo_externo', $a['codigo_externo']);
                } else {
                    $q->where('nosso_numero', $a['nosso_numero']);
                }
                $t = $q->first();
                $this->eventos->registrar(['config_id' => $c->id, 'titulo_id' => $t?->id, 'provedor' => $provedor, 'operacao' => 'webhook', 'origem' => 'webhook', 'http_status' => 200,
                    'resultado' => $t ? 'sucesso' : 'pendente', 'mensagem' => $t ? 'Aviso recebido: o boleto será consultado no banco antes de qualquer baixa.' : 'Aviso de um boleto que não existe nesta conta.', 'requisicao' => $a]);
                if ($t) {
                    $this->cobranca->agendarConsulta($t, 0, 'webhook');
                }
            }
        } catch (\Throwable $e) {
            report($e);

            // 500 faz o banco tentar de novo; a chave unica do pagamento garante que a repeticao nao baixa em dobro
            return ['http' => 500, 'corpo' => ['mensagem' => 'Erro ao processar.']];
        } finally {
            $anterior ? BaseEmpresa::usar($anterior) : BaseEmpresa::limpar();
        }

        // 200 tambem para boleto desconhecido: o aviso foi RECEBIDO
        return ['http' => 200, 'corpo' => ['recebido' => true]];
    }
}

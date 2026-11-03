<?php

namespace App\Services\Cobranca;

use App\Models\Cobranca\ConfiguracaoCobranca;
use App\Models\Cobranca\PendenciaCobranca;
use App\Models\Cobranca\RetornoCobranca;
use App\Models\Cobranca\TituloCobranca;
use App\Support\BaseEmpresa;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Liquidacao: um pagamento visto no banco (consulta confirmando um webhook, consulta agendada ou, no futuro, retorno CNAB) so
 * vira baixa financeira se estiver tudo certo; qualquer inconsistencia abre PENDENCIA e nada e baixado.
 *
 * Idempotencia em tres camadas: (1) a chave do pagamento e unica em cobranca_retornos; (2) o boleto so passa a "liquidando" por
 * UPDATE condicional; (3) a baixa do fluxo exige ValorPagto nulo no proprio UPDATE. Webhook repetido, job repetido ou consulta
 * repetida nunca baixam duas vezes. A baixa e a mesma do financeiro (DataPagto, ValorPagto, CodBancoMov); a conciliacao
 * (DataConc) NAO e feita aqui: segue o processo normal de Saldo Bancos.
 */
class LiquidacaoService
{
    public function __construct(private EventoService $eventos, private OrigemFinanceira $origem, private Normalizador $n)
    {
    }

    /**
     * @param  array  $ev  valor (float|null), data (Y-m-d|null), origem (consulta|webhook|cnab), payload (array)
     * @return array{ok:bool, estado:string, mensagem:string} estado: baixado | pendente | duplicado
     */
    public function processar(TituloCobranca $t, ConfiguracaoCobranca $c, array $ev): array
    {
        $valor = (float) ($ev['valor'] ?? 0);
        $data = $ev['data'] ?? null;
        if ($valor <= 0 || ! $data) {
            if ($c->opcao('baixa_com_valor_do_titulo')) {   // decisao explicita da empresa (banco nao informa valor/data)
                $valor = (float) $t->valor;
                $data = now()->toDateString();
            } else {
                return $this->pendenciaSemRetorno($t, 'dados_incompletos', 'O banco informa o título como pago, mas não informou o valor e a data do pagamento. Confira no banco e trate a pendência (ou ative a baixa com o valor do boleto na configuração).');
            }
        }
        $ev = ['valor' => round($valor, 2), 'data' => $data, 'origem' => $ev['origem'] ?? 'consulta', 'payload' => $ev['payload'] ?? []];
        $chave = sha1(implode('|', [$t->provedor, $c->id, $t->codigo_externo ?: $t->nosso_numero ?: $t->id, $data, number_format($ev['valor'], 2, '.', '')]));
        $r = $this->reservar($t, $c, $ev, $chave);
        if (! $r) {
            return ['ok' => true, 'estado' => 'duplicado', 'mensagem' => 'Pagamento já recebido antes: ignorado (sem baixa duplicada).'];
        }

        return $this->aplicar($t, $c, $ev, $r);
    }

    private function reservar(TituloCobranca $t, ConfiguracaoCobranca $c, array $ev, string $chave): ?RetornoCobranca
    {
        try {
            return RetornoCobranca::create(['chave' => $chave, 'provedor' => $t->provedor, 'origem' => $ev['origem'], 'config_id' => $c->id, 'titulo_id' => $t->id,
                'codigo_externo' => $t->codigo_externo, 'valor_pago' => $ev['valor'], 'data_pagamento' => $ev['data'], 'payload' => $this->eventos->json($ev['payload']),
                'status' => 'processando', 'tentativas' => 1, 'recebido_em' => now()]);
        } catch (QueryException $e) {
            if (! in_array($e->errorInfo[0] ?? '', ['23000', '23505'], true) && ! str_contains($e->getMessage(), 'UNIQUE')) {
                throw $e;
            }
            $w = RetornoCobranca::where('chave', $chave)->first();
            // so retoma o que falhou ou ficou preso; processado/pendente/em andamento e repeticao
            $pegou = $w ? RetornoCobranca::where('id', $w->id)->where(function ($q) {
                $q->where('status', 'erro')->orWhere(fn ($x) => $x->where('status', 'processando')->where('recebido_em', '<', now()->subMinutes(10)));
            })->update(['status' => 'processando', 'tentativas' => $w->tentativas + 1]) : 0;

            return $pegou ? $w->fresh() : null;
        }
    }

    private function aplicar(TituloCobranca $t, ConfiguracaoCobranca $c, array $ev, RetornoCobranca $ret): array
    {
        $pend = fn (string $tipo, string $motivo, ?float $vf = null) => $this->pendente($t, $ret, $ev, $tipo, $motivo, $vf);
        $moeda = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
        $cent = fn (float $v) => (int) round($v * 100);

        if ($t->status === 'liquidado') {
            if ($cent((float) $t->valor_pago) === $cent($ev['valor']) && $t->data_pagamento?->toDateString() === $ev['data']) {
                $ret->update(['status' => 'processado', 'mensagem' => 'Boleto já liquidado: repetição ignorada.', 'processado_em' => now()]);

                return ['ok' => true, 'estado' => 'duplicado', 'mensagem' => 'Boleto já liquidado: repetição ignorada.'];
            }

            return $pend('titulo_baixado', 'O boleto já estava liquidado e chegou outro pagamento ('.$moeda($ev['valor']).' em '.$ev['data'].').');
        }
        if (in_array($t->status, ['cancelado', 'erro', 'simulado'], true)) {
            return $pend('cancelado_pago', 'O boleto estava '.$t->status.' no sistema e consta pago no banco. Decida o que fazer com o dinheiro e o título.');
        }
        $fluxo = $this->origem->bruto((int) $t->fluxo_n);
        if (! $fluxo) {
            return $pend('vinculo_ausente', 'O título financeiro '.$t->fluxo_n.' não existe mais.');
        }
        $vFin = round(abs((float) ($fluxo->ValorVenc ?? $fluxo->Valor)), 2);
        if ($fluxo->ValorPagto !== null) {
            return $pend('titulo_baixado', 'O título financeiro '.$t->fluxo_n.' já está baixado.', $vFin);
        }
        if ($cent($ev['valor']) !== $cent((float) $t->valor)) {
            return $pend($cent($ev['valor']) < $cent((float) $t->valor) ? 'pagamento_parcial' : 'valor_divergente',
                'Pago '.$moeda($ev['valor']).' para um boleto de '.$moeda((float) $t->valor).'.', $vFin);
        }
        if ($cent((float) $t->valor) !== $cent($vFin)) {
            return $pend('valor_divergente', 'O valor do título no financeiro ('.$moeda($vFin).') mudou desde a emissão do boleto ('.$moeda((float) $t->valor).').', $vFin);
        }
        if (! $c->baixa_automatica) {
            return $pend('baixa_manual', 'A baixa automática está desligada na configuração: trate a pendência para baixar.', $vFin);
        }
        if (! $c->banco_cod) {
            return $pend('baixa_falhou', 'A configuração não tem o banco do cadastro onde a baixa é lançada.', $vFin);
        }

        $r = $this->baixar($t, $ev['data'], (int) $c->banco_cod, $ev['valor']);
        if ($r['estado'] === 'duplicado') {
            $ret->update(['status' => 'processado', 'mensagem' => $r['mensagem'], 'processado_em' => now()]);

            return $r;
        }
        if ($r['estado'] === 'falhou') {
            return $pend('baixa_falhou', $r['mensagem'], $vFin);
        }
        $ret->update(['status' => 'processado', 'mensagem' => 'Baixado.', 'processado_em' => now()]);
        $this->eventos->registrar(['config_id' => $c->id, 'titulo_id' => $t->id, 'provedor' => $t->provedor, 'operacao' => 'liquidacao', 'origem' => $ev['origem'] === 'webhook' ? 'webhook' : 'job',
            'mensagem' => 'Título '.$t->fluxo_n.' baixado em '.$ev['data'].' ('.$moeda($ev['valor']).'). Conciliação pendente, no processo normal de Saldo Bancos.', 'requisicao' => $ev['payload']]);

        return ['ok' => true, 'estado' => 'baixado', 'mensagem' => 'Baixado no financeiro. A conciliação segue pelo processo normal de Saldo Bancos.'];
    }

    /**
     * A baixa em si (mesmos campos da tela Financeiro > Baixa). Tambem usada ao tratar uma pendencia manualmente.
     *
     * @return array{ok:bool, estado:string, mensagem:string} estado: baixado | duplicado | falhou
     */
    public function baixar(TituloCobranca $t, string $data, int $bancoCod, float $valorPago): array
    {
        $statusAntes = $t->status;
        $pegou = TituloCobranca::where('id', $t->id)->whereIn('status', ['rascunho', 'enviando', 'processando', 'indefinido', 'registrado', 'cancelado', 'erro', 'simulado'])->update(['status' => 'liquidando']);
        if (! $pegou) {
            return ['ok' => true, 'estado' => 'duplicado', 'mensagem' => 'Este boleto já está sendo (ou foi) liquidado.'];
        }
        try {
            $n = DB::connection(BaseEmpresa::nome())->table('fluxo')->where('N', $t->fluxo_n)->whereNull('ValorPagto')
                ->update(['DataPagto' => $data, 'ValorPagto' => round($valorPago, 2), 'CodBancoMov' => $bancoCod]);
            if ($n !== 1) {
                throw new CobrancaException('O título financeiro já estava baixado ou não existe.');
            }
        } catch (\Throwable $e) {
            TituloCobranca::where('id', $t->id)->where('status', 'liquidando')->update(['status' => $statusAntes]);

            return ['ok' => false, 'estado' => 'falhou', 'mensagem' => $e instanceof CobrancaException ? $e->getMessage() : 'Erro ao baixar: '.$this->n->seguro($e->getMessage(), 150)];
        }
        $t->update(['status' => 'liquidado', 'valor_pago' => $valorPago, 'data_pagamento' => $data, 'status_banco' => $this->n->seguro('LIQUIDADO', 60)]);

        return ['ok' => true, 'estado' => 'baixado', 'mensagem' => 'Baixado.'];
    }

    private function pendente(TituloCobranca $t, RetornoCobranca $ret, array $ev, string $tipo, string $motivo, ?float $vf): array
    {
        $this->abrir($t, $tipo, $motivo, $ret->id, $ev['valor'], $ev['data'], $vf, $ev['payload']);
        $ret->update(['status' => 'pendente', 'mensagem' => $this->n->seguro($motivo), 'processado_em' => now()]);
        $this->eventos->registrar(['config_id' => $t->config_id, 'titulo_id' => $t->id, 'provedor' => $t->provedor, 'operacao' => 'liquidacao', 'origem' => $ev['origem'] === 'webhook' ? 'webhook' : 'job',
            'resultado' => 'pendente', 'mensagem' => $tipo.': '.$motivo]);

        return ['ok' => false, 'estado' => 'pendente', 'mensagem' => 'Pagamento não baixado automaticamente: '.$motivo];
    }

    private function pendenciaSemRetorno(TituloCobranca $t, string $tipo, string $motivo): array
    {
        $this->abrir($t, $tipo, $motivo, null, null, null, (float) $t->valor, []);
        $this->eventos->registrar(['config_id' => $t->config_id, 'titulo_id' => $t->id, 'provedor' => $t->provedor, 'operacao' => 'liquidacao', 'resultado' => 'pendente', 'mensagem' => $tipo.': '.$motivo]);

        return ['ok' => false, 'estado' => 'pendente', 'mensagem' => 'Pagamento não baixado automaticamente: '.$motivo];
    }

    /** Uma pendencia por ocorrencia (chave unica): repetir a consulta nao multiplica pendencias. */
    private function abrir(TituloCobranca $t, string $tipo, string $motivo, ?int $retornoId, ?float $vBanco, ?string $data, ?float $vFin, array $dados): PendenciaCobranca
    {
        $chave = sha1($tipo.'|'.$t->id.'|'.($data ?? '').'|'.number_format((float) $vBanco, 2, '.', ''));

        return PendenciaCobranca::firstOrCreate(['chave' => $chave], ['provedor' => $t->provedor, 'titulo_id' => $t->id, 'retorno_id' => $retornoId, 'tipo' => $tipo,
            'motivo' => $this->n->seguro($motivo), 'valor_banco' => $vBanco, 'valor_financeiro' => $vFin, 'data_pagamento' => $data, 'dados' => $this->eventos->json($dados), 'status' => 'aberta']);
    }

    public function descartar(int $pendenciaId): void
    {
        PendenciaCobranca::where('id', $pendenciaId)->where('status', 'aberta')->update(['status' => 'descartada', 'resolvida_por' => auth()->id(), 'resolvida_em' => now()]);
        $this->eventos->registrar(['operacao' => 'pendencia', 'mensagem' => 'Pendência '.$pendenciaId.' descartada pelo usuário.']);
    }

    /** Baixa manual de uma pendencia pelo valor/data que o USUARIO confirmou; a baixa segue a mesma rotina e trava. */
    public function baixarPendencia(int $pendenciaId, string $data, float $valor): array
    {
        $p = PendenciaCobranca::where('id', $pendenciaId)->where('status', 'aberta')->firstOrFail();
        $t = TituloCobranca::findOrFail($p->titulo_id);
        $c = ConfiguracaoCobranca::findOrFail($t->config_id);
        if (! $c->banco_cod) {
            throw new CobrancaException('A configuração não tem o banco do cadastro onde a baixa é lançada.');
        }
        $r = $this->baixar($t, $data, (int) $c->banco_cod, $valor);
        if ($r['estado'] === 'baixado') {
            $p->update(['status' => 'resolvida', 'resolvida_por' => auth()->id(), 'resolvida_em' => now()]);
            $this->eventos->registrar(['config_id' => $c->id, 'titulo_id' => $t->id, 'provedor' => $t->provedor, 'operacao' => 'pendencia', 'mensagem' => 'Pendência '.$p->id.' resolvida com baixa manual ('.$data.', R$ '.number_format($valor, 2, ',', '.').').']);
        }

        return $r;
    }
}

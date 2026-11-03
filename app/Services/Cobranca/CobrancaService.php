<?php

namespace App\Services\Cobranca;

use App\Jobs\Cobranca\ConsultarBoleto;
use App\Jobs\Cobranca\EmitirBoleto;
use App\Models\Cobranca\ConfiguracaoCobranca;
use App\Models\Cobranca\TituloCobranca;
use App\Support\BaseEmpresa;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Orquestra a emissao, consulta, cancelamento e a consulta agendada, igual para todos os bancos (o adaptador cuida do resto).
 *
 * Emissao ASSINCRONA e idempotente:
 *  - 1 boleto ativo por titulo financeiro (cobranca_titulos.fluxo_ativo UNIQUE);
 *  - o envio so comeca se o status mudar atomicamente para "enviando";
 *  - apos timeout/5xx o boleto fica "indefinido" e NUNCA e reenviado as cegas: antes, o banco e consultado (localizar). Reenvia
 *    somente se nada for encontrado e passada a janela de duplicidade do banco;
 *  - "processando" = aceito e aguardando o banco concluir: a consulta (job com atraso, webhook ou agendada) conclui.
 */
class CobrancaService
{
    /** Estados em que o boleto ainda nao tem situacao final no banco. */
    private const TRANSITORIOS = ['rascunho', 'enviando', 'processando', 'indefinido'];

    public function __construct(
        private FabricaProvedores $fabrica, private OrigemFinanceira $origem, private LiquidacaoService $liquidacao, private EventoService $eventos, private Normalizador $n,
    ) {
    }

    private function conexao(): string
    {
        return BaseEmpresa::nome();
    }

    /* ------------------------------ previa e emissao ------------------------------ */

    /** Previa sem gravar nem enviar: payload, erros que o banco recusaria e pagador usado. */
    public function preparar(ConfiguracaoCobranca $c, int $fluxoN, array $in, ?string $nossoNumero = null): array
    {
        $p = $this->fabrica->daConfig($c);
        $l = $this->origem->titulo($fluxoN);
        $pag = $this->origem->pagador($l, (array) ($in['pagador'] ?? []));
        $t = [
            'seu_numero' => $this->n->seguro($in['seu_numero'] ?? trim((string) ($l->Dpl ?: $l->NF)), 25),
            'emissao' => now()->toDateString(),
            'vencimento' => $in['vencimento'] ?? substr((string) $l->venc, 0, 10),
            'valor' => round((float) $l->valor, 2),
            'nosso_numero' => $nossoNumero ?? $p->nossoNumeroLocal($c, (int) $c->nosso_numero_proximo),
            'regras' => [
                'multa' => ['percentual' => (float) ($in['multa_percentual'] ?? $c->multa_percentual)],
                'juros' => ['percentual' => (float) ($in['juros_percentual'] ?? $c->juros_percentual)],
                'mensagem' => $in['mensagem'] ?? null,
                'abatimento' => (float) ($in['abatimento'] ?? 0),
                'desconto' => ! empty($in['desconto_valor']) ? ['valor' => (float) $in['desconto_valor']] : null,
            ],
        ];
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $t['vencimento'])) {
            throw new CobrancaException('Vencimento inválido.');
        }
        $m = $p->montar($c, $t, $pag);

        return $m + ['regras' => $t['regras'], 'titulo' => $t + ['n' => $fluxoN, 'cliente' => $pag['nome'], 'cliente_cod' => (int) $l->Fornecedor], 'pagador' => $pag, 'configuracao_pendente' => $p->faltando($c)];
    }

    /** Cria o boleto (rascunho) e enfileira o envio. Devolve o titulo; o resultado final vem pelo job. */
    public function emitir(ConfiguracaoCobranca $c, int $fluxoN, array $in): TituloCobranca
    {
        $p = $this->fabrica->daConfig($c);
        if (! $c->ativo) {
            throw new CobrancaException('Esta conta de cobrança está inativa.');
        }
        if ($f = $p->faltando($c)) {
            throw new CobrancaException('Configuração incompleta. Falta: '.implode('; ', $f).'.');
        }
        if ($ja = TituloCobranca::where('fluxo_ativo', $fluxoN)->first()) {
            throw new CobrancaException($this->jaExiste($ja));
        }
        $c->refresh();
        $nosso = null;
        if ($p->nossoNumeroLocal($c, 1) !== null) {   // este banco usa nosso numero do sistema: reserva a sequencia atomicamente
            $nosso = DB::connection($this->conexao())->transaction(function () use ($c, $p) {
                $cfg = ConfiguracaoCobranca::lockForUpdate()->findOrFail($c->id);
                $seq = (int) $cfg->nosso_numero_proximo;
                $cfg->nosso_numero_proximo = $seq + 1;
                $cfg->save();

                return $p->nossoNumeroLocal($cfg, $seq);
            });
        }
        $prep = $this->preparar($c, $fluxoN, $in, $nosso);
        if ($prep['erros']) {
            throw new CobrancaException("Corrija antes de emitir:\n- ".implode("\n- ", $prep['erros']));
        }
        $u = auth()->user();
        try {
            $t = TituloCobranca::create([
                'config_id' => $c->id, 'provedor' => $c->provedor, 'fluxo_n' => $fluxoN, 'fluxo_ativo' => $fluxoN,
                'cliente_cod' => $prep['titulo']['cliente_cod'], 'cliente_nome' => mb_substr((string) $prep['titulo']['cliente'], 0, 70),
                'documento_pagador' => $this->n->digitos($prep['pagador']['documento']), 'seu_numero' => $prep['titulo']['seu_numero'], 'nosso_numero' => $nosso,
                'data_emissao' => $prep['titulo']['emissao'], 'data_vencimento' => $prep['titulo']['vencimento'], 'valor' => $prep['titulo']['valor'], 'status' => 'rascunho',
                'regras' => $prep['titulo']['regras'] + ['pagador' => $prep['pagador'], 'payload' => $prep['payload']],
                'user_id' => $u?->id, 'user_nome' => $u ? mb_substr((string) $u->name, 0, 100) : null,
            ]);
        } catch (QueryException $e) {
            if (in_array($e->errorInfo[0] ?? '', ['23000', '23505'], true) || str_contains($e->getMessage(), 'UNIQUE')) {
                throw new CobrancaException('Já existe um boleto para este título (outro clique ou outra aba acabou de criá-lo).');
            }
            throw $e;
        }
        $this->eventos->registrar(['config_id' => $c->id, 'titulo_id' => $t->id, 'provedor' => $c->provedor, 'operacao' => 'emissao', 'mensagem' => 'Boleto criado para o título '.$fluxoN.' e enviado à fila.']);
        EmitirBoleto::dispatch(BaseEmpresa::nome(), $t->id)->onQueue(config('cobranca.fila'));

        return $t->fresh();
    }

    private function jaExiste(TituloCobranca $t): string
    {
        return match ($t->status) {
            'rascunho', 'enviando', 'processando', 'indefinido' => 'Este título já tem um boleto aguardando envio/confirmação do banco. Use Consultar.',
            'registrado' => 'Este título já tem o boleto registrado. Para gerar outro, cancele este antes.',
            'liquidado' => 'Este título já foi liquidado por um boleto.',
            default => 'Já existe um boleto ativo para este título.',
        };
    }

    /* ------------------------------ envio (job) ------------------------------ */

    /**
     * @return array{ok:bool, estado:string, mensagem:string, aviso?:bool, retentar_em?:int} retentar_em = segundos ate consultar/tentar de novo
     */
    public function transmitir(int $tituloId, string $origem = 'job'): array
    {
        $t = TituloCobranca::findOrFail($tituloId);
        $c = ConfiguracaoCobranca::findOrFail($t->config_id);
        $p = $this->fabrica->doTitulo($t, $origem);
        if (! in_array($t->status, ['rascunho', 'indefinido'], true)) {
            return ['ok' => true, 'estado' => $t->status, 'mensagem' => 'Nada a enviar: o boleto está "'.$t->status.'".'];
        }

        // idempotencia: se ja houve tentativa, o banco pode ter aceito. Procura antes de qualquer reenvio.
        if ($t->status === 'indefinido' || $t->tentativas > 0) {
            try {
                $achou = $p->localizar($c, $t);
            } catch (RespostaIndefinida $e) {
                return ['ok' => false, 'aviso' => true, 'estado' => 'indefinido', 'mensagem' => 'Não foi possível conferir no banco se o envio anterior chegou. '.$e->getMessage(), 'retentar_em' => 300];
            } catch (CobrancaException $e) {
                return ['ok' => false, 'aviso' => true, 'estado' => $t->status, 'mensagem' => $e->getMessage()];
            }
            if ($achou) {
                $this->aplicar($t, $achou);
                $t->update(['status' => 'processando']);

                return ['id' => $t->id] + $this->consultar($t->fresh(), $origem) + ['retentar_em' => 20];
            }
            $janela = $p->janelaReenvio();
            if ($janela > 0 && $t->ultima_tentativa_em && $t->ultima_tentativa_em->gt(now()->subMinutes($janela + 5))) {
                return ['ok' => false, 'aviso' => true, 'estado' => $t->status, 'mensagem' => 'Para não duplicar, aguarde até '.$t->ultima_tentativa_em->copy()->addMinutes($janela + 5)->format('H:i').' (o banco ainda pode estar processando o envio anterior).',
                    'retentar_em' => max(60, $t->ultima_tentativa_em->copy()->addMinutes($janela + 5)->diffInSeconds(now(), true))];
            }
        }

        $pegou = TituloCobranca::where('id', $t->id)->whereIn('status', ['rascunho', 'indefinido'])->update(['status' => 'enviando', 'tentativas' => $t->tentativas + 1, 'ultima_tentativa_em' => now()]);
        if (! $pegou) {
            return ['ok' => true, 'estado' => 'enviando', 'mensagem' => 'Este boleto já está sendo enviado por outro processo.'];
        }
        $t->refresh();

        try {
            $r = $p->emitir($c, $t);
        } catch (RespostaIndefinida $e) {
            $t->update(['status' => 'indefinido', 'mensagem' => $this->n->seguro($e->getMessage())]);

            return ['ok' => false, 'aviso' => true, 'estado' => 'indefinido', 'mensagem' => $e->getMessage().' O sistema consulta o banco antes de reenviar.', 'retentar_em' => 120];
        } catch (CobrancaException $e) {   // configuracao/autenticacao/janela: nada saiu daqui
            $t->update(['status' => 'rascunho', 'tentativas' => max(0, $t->tentativas - 1), 'mensagem' => $this->n->seguro($e->getMessage())]);   // nada saiu: nao conta como tentativa

            return ['ok' => false, 'aviso' => true, 'estado' => 'rascunho', 'mensagem' => $e->getMessage()];
        }

        $this->aplicar($t, $r['dados'] ?? []);
        switch ($r['estado']) {
            case 'registrado':
                $t->update(['status' => 'registrado', 'registrado_em' => now(), 'mensagem' => $this->n->seguro($r['mensagem'])]);

                return ['ok' => true, 'estado' => 'registrado', 'mensagem' => $r['mensagem']];
            case 'processando':
                $t->update(['status' => 'processando', 'mensagem' => $this->n->seguro($r['mensagem'])]);

                return ['ok' => true, 'aviso' => true, 'estado' => 'processando', 'mensagem' => $r['mensagem'], 'retentar_em' => 20];
            case 'simulado':
                $t->update(['status' => 'simulado', 'fluxo_ativo' => null, 'mensagem' => $this->n->seguro($r['mensagem'])]);

                return ['ok' => true, 'aviso' => true, 'estado' => 'simulado', 'mensagem' => $r['mensagem']];
            case 'adiado':
                $t->update(['status' => 'rascunho', 'tentativas' => max(0, $t->tentativas - 1), 'mensagem' => $this->n->seguro($r['mensagem'])]);   // nada foi enviado

                return ['ok' => false, 'aviso' => true, 'estado' => 'rascunho', 'mensagem' => $r['mensagem'], 'retentar_em' => 900];
            default:   // recusado: libera o titulo para um novo boleto; o historico fica
                $t->update(['status' => 'erro', 'fluxo_ativo' => null, 'mensagem' => $this->n->seguro($r['mensagem'])]);
                $this->eventos->registrar(['config_id' => $c->id, 'titulo_id' => $t->id, 'provedor' => $t->provedor, 'operacao' => 'emissao', 'origem' => $origem, 'resultado' => 'erro', 'mensagem' => $r['mensagem']]);

                return ['ok' => false, 'estado' => 'erro', 'mensagem' => $r['mensagem']];
        }
    }

    /** Copia para o titulo os dados devolvidos pelo banco (so o que veio). */
    private function aplicar(TituloCobranca $t, array $d): void
    {
        $campos = array_intersect_key($d, array_flip(['nosso_numero', 'codigo_externo', 'linha_digitavel', 'codigo_barras', 'pix_copia_cola', 'status_banco']));
        if (isset($campos['status_banco'])) {
            $campos['status_banco'] = $this->n->seguro((string) $campos['status_banco'], 60);
        }
        if ($campos) {
            $t->update($campos);
        }
    }

    /* ------------------------------ consulta ------------------------------ */

    /** @return array{ok:bool, aviso?:bool, mensagem:string, status?:string} */
    public function consultar(TituloCobranca $t, string $origem = 'usuario'): array
    {
        if (in_array($t->status, ['cancelado', 'erro', 'simulado'], true)) {
            return ['ok' => true, 'aviso' => true, 'mensagem' => 'Este boleto está "'.$t->status.'": não há o que consultar no banco.', 'status' => $t->status];
        }
        if (in_array($t->status, ['rascunho', 'enviando'], true)) {
            return ['ok' => true, 'aviso' => true, 'mensagem' => 'O boleto ainda não foi enviado ao banco.', 'status' => $t->status];
        }
        $c = ConfiguracaoCobranca::findOrFail($t->config_id);
        $p = $this->fabrica->doTitulo($t, $origem);
        try {
            $s = $p->consultar($c, $t);
        } catch (RespostaIndefinida $e) {
            return ['ok' => false, 'aviso' => true, 'mensagem' => $e->getMessage(), 'status' => $t->status];
        } catch (CobrancaException $e) {
            return ['ok' => false, 'aviso' => true, 'mensagem' => $e->getMessage(), 'status' => $t->status];
        }
        $t->update(['ultima_tentativa_em' => now()]);
        if (! $s['existe']) {
            return ['ok' => false, 'aviso' => true, 'mensagem' => $s['mensagem'], 'status' => $t->status];
        }
        $this->aplicar($t, $s['dados']);
        $t->refresh();
        $transitorio = in_array($t->status, self::TRANSITORIOS, true);

        switch ($s['situacao']) {
            case 'processando':
                if ($transitorio) {
                    $t->update(['status' => 'processando']);
                }

                return ['ok' => true, 'aviso' => true, 'mensagem' => $s['mensagem'], 'status' => 'processando'];
            case 'aberto':
                if ($transitorio) {
                    $t->update(['status' => 'registrado', 'registrado_em' => $t->registrado_em ?? now()]);
                }

                return ['ok' => true, 'mensagem' => $s['mensagem'].' Linha digitável e código de barras atualizados.', 'status' => $t->fresh()->status];
            case 'pago':
                if ($transitorio) {
                    $t->update(['status' => 'registrado', 'registrado_em' => $t->registrado_em ?? now()]);
                }
                $r = $this->liquidacao->processar($t->fresh(), $c, ['valor' => $s['pagamento']['valor'] ?? null, 'data' => $s['pagamento']['data'] ?? null,
                    'origem' => $origem === 'webhook' ? 'webhook' : 'consulta', 'payload' => ['situacao' => $s['situacao'], 'mensagem' => $s['mensagem'], 'pagamento' => $s['pagamento']]]);

                return ['ok' => true, 'aviso' => $r['estado'] === 'pendente', 'mensagem' => $s['mensagem'].' '.$r['mensagem'], 'status' => $t->fresh()->status];
            case 'baixado':
                if ($t->status !== 'liquidado') {
                    $t->update(['status' => 'cancelado', 'fluxo_ativo' => null, 'cancelado_em' => $t->cancelado_em ?? now()]);
                }

                return ['ok' => true, 'mensagem' => $s['mensagem'].' O título segue em aberto no financeiro; gere outro boleto se precisar.', 'status' => 'cancelado'];
            case 'falha':
                $t->update(['status' => 'erro', 'fluxo_ativo' => null, 'mensagem' => $this->n->seguro($s['mensagem'])]);

                return ['ok' => false, 'mensagem' => $s['mensagem'], 'status' => 'erro'];
            default:
                return ['ok' => true, 'aviso' => true, 'mensagem' => $s['mensagem'], 'status' => $t->status];
        }
    }

    /** Consulta agendada: boletos sem situacao final de cada conta ativa com consulta_agendada. Contingencia do webhook, unico caminho do Itau/Caixa. */
    public function consultarAbertos(?int $limite = null, string $origem = 'job'): array
    {
        $limite ??= (int) config('cobranca.consulta_lote');
        $res = ['consultados' => 0, 'baixados' => 0, 'pendencias' => 0, 'avisos' => 0];
        $contas = ConfiguracaoCobranca::where('ativo', true)->where('consulta_agendada', true)->get();
        foreach ($contas as $c) {
            $titulos = TituloCobranca::where('config_id', $c->id)->whereIn('status', ['registrado', 'processando', 'indefinido'])->orderBy('ultima_tentativa_em')->limit($limite)->get();
            foreach ($titulos as $t) {
                $antes = $t->status;
                $r = $this->consultar($t, $origem);
                $res['consultados']++;
                $depois = $t->fresh()->status;
                if ($depois === 'liquidado' && $antes !== 'liquidado') {
                    $res['baixados']++;
                }
                if (! empty($r['aviso'])) {
                    $res['avisos']++;
                }
            }
        }
        $res['pendencias'] = \App\Models\Cobranca\PendenciaCobranca::where('status', 'aberta')->count();

        return $res;
    }

    /* ------------------------------ cancelamento e reenvio ------------------------------ */

    /** CANCELAMENTO NO BANCO: o boleto deixa de poder ser pago. Nao e baixa financeira: o titulo continua em aberto. */
    public function cancelar(int $id): array
    {
        $t = TituloCobranca::findOrFail($id);
        $c = ConfiguracaoCobranca::findOrFail($t->config_id);
        $msg = match ($t->status) {
            'cancelado', 'erro', 'simulado' => 'Este boleto já está encerrado.',
            'liquidado' => 'Este boleto já foi pago e liquidado: não pode ser cancelado.',
            'enviando' => 'O boleto está sendo enviado ao banco. Aguarde e tente de novo.',
            'indefinido' => 'Não se sabe se o banco registrou este boleto. Use Consultar primeiro; depois cancele.',
            default => null,
        };
        if ($msg) {
            throw new CobrancaException($msg);
        }
        if ($t->status === 'rascunho') {   // nunca chegou ao banco
            $t->update(['status' => 'cancelado', 'fluxo_ativo' => null, 'cancelado_em' => now()]);
            $this->eventos->registrar(['config_id' => $c->id, 'titulo_id' => $t->id, 'provedor' => $t->provedor, 'operacao' => 'cancelamento', 'mensagem' => 'Boleto cancelado antes de ser enviado ao banco.']);

            return ['ok' => true, 'mensagem' => 'Boleto cancelado. Ele ainda não tinha sido enviado ao banco. O título financeiro continua em aberto.'];
        }
        $p = $this->fabrica->doTitulo($t);
        try {
            $r = $p->cancelar($c, $t);
        } catch (RespostaIndefinida $e) {
            return ['ok' => false, 'aviso' => true, 'mensagem' => $e->getMessage().' O cancelamento não foi confirmado: o boleto continua válido no banco.'];
        } catch (CobrancaException $e) {
            return ['ok' => false, 'aviso' => true, 'mensagem' => $e->getMessage()];
        }
        if (! $r['ok']) {
            // ja pago/baixado la: sincroniza em vez de deixar a tela desatualizada
            $s = $this->consultar($t->fresh());

            return ['ok' => false, 'aviso' => true, 'mensagem' => $r['mensagem'].' '.$s['mensagem']];
        }
        $t->update(['status' => 'cancelado', 'fluxo_ativo' => null, 'cancelado_em' => now()]);
        $this->eventos->registrar(['config_id' => $c->id, 'titulo_id' => $t->id, 'provedor' => $t->provedor, 'operacao' => 'cancelamento', 'mensagem' => $r['mensagem']]);

        return ['ok' => true, 'mensagem' => $r['mensagem'].' O título continua em aberto no financeiro: nenhuma baixa financeira foi feita.'];
    }

    /** Apaga o registro de um boleto que o banco nunca recebeu (o titulo do financeiro nao e tocado e volta para a lista de "sem boleto"). */
    public function excluir(int $id): array
    {
        $t = TituloCobranca::findOrFail($id);
        if (! $t->excluivel()) {
            throw new CobrancaException('Este boleto já foi enviado ao banco (ou pode ter sido): use Cancelar, não Excluir.');
        }
        $this->eventos->registrar(['config_id' => $t->config_id, 'titulo_id' => $t->id, 'provedor' => $t->provedor, 'operacao' => 'exclusao',
            'mensagem' => 'Boleto #'.$t->id.' do título '.$t->fluxo_n.' (situação '.$t->status.') excluído: nunca foi enviado ao banco.']);
        $t->delete();

        return ['ok' => true, 'mensagem' => 'Boleto excluído. O título '.$t->fluxo_n.' continua em aberto e pode gerar outro boleto.'];
    }

    /** Nova tentativa segura do que nao chegou a ser aceito (consulta antes de enviar). */
    public function reenviar(int $id): array
    {
        $t = TituloCobranca::findOrFail($id);
        if (! in_array($t->status, ['rascunho', 'indefinido'], true)) {
            throw new CobrancaException('Este boleto está "'.$t->status.'": só se reenvia o que não chegou a ser aceito pelo banco.');
        }

        return $this->transmitir($t->id, 'usuario');
    }

    /** Dispara a consulta de confirmacao em segundo plano (webhook, boleto processando). */
    public function agendarConsulta(TituloCobranca $t, int $segundos = 0, string $origem = 'job'): void
    {
        $j = ConsultarBoleto::dispatch(BaseEmpresa::nome(), $t->id, $origem)->onQueue(config('cobranca.fila'));
        if ($segundos > 0) {
            $j->delay(now()->addSeconds($segundos));
        }
    }
}

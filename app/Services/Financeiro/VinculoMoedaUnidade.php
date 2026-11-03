<?php

namespace App\Services\Financeiro;

use App\Models\clientes;
use App\Models\cub;
use App\Models\fluxo;
use App\Models\moeda;
use App\Models\moeda_ptax;
use App\Models\reservas;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * "Financeiro da unidade": vincula a moeda/indice da unidade aos titulos do fluxo (fluxo.id_reserva)
 * e completa o CUB (valor_do_cub / valor_em_cub) somente onde esta vazio.
 *
 * Regras:
 *  - So toca titulos da unidade informada.
 *  - Titulo com baixa (ValorPagto) ou conciliado (DataConc) nunca e alterado: entra na previa como ignorado.
 *  - Titulo com moeda diferente da unidade nunca e alterado.
 *  - Nenhum valor original (Valor, ValorVenc, vencimentos, documentos, bancos) e escrito.
 *  - Idempotente: o plano e recalculado a cada chamada e os UPDATEs tem guarda (IS NULL / moeda vazia).
 *  - Cada aplicacao grava auditoria (fluxo_vinculo_moeda_auditorias) com valores anteriores e novos.
 */
class VinculoMoedaUnidade
{
    const TABELA_AUDITORIA = 'fluxo_vinculo_moeda_auditorias';
    const LIMITE_LISTA = 25;

    /** Contadores do bloco "Financeiro da unidade" (mesma composicao do Werk). */
    public function resumo($idReserva): array
    {
        $reserva = reservas::find($idReserva);
        // Titulos aplicaveis = sem baixa e sem conciliacao. Os demais sao preservados e informados a parte.
        $r = fluxo::where('id_reserva', $idReserva)->selectRaw("
            count(*) as total
            , coalesce(sum(coalesce(ValorPagto,0) <> 0 or DataConc is not null),0) as preservados
            , coalesce(sum((coalesce(ValorPagto,0) <> 0 or DataConc is not null) and coalesce(moeda_id,0) = 0),0) as preservados_sem_moeda
            , coalesce(sum(coalesce(moeda_id,0) = 0),0) as sem_moeda
            , coalesce(sum(coalesce(ValorPagto,0) = 0 and DataConc is null and (valor_do_cub is null or valor_em_cub is null)),0) as cub_pendentes
        ")->first();

        $moeda   = ($reserva && $reserva->moeda_id) ? moeda::find($reserva->moeda_id) : null;
        $cliente = $reserva ? clientes::where('Cod', $reserva->cod_cli)->first() : null;
        $plano   = ($reserva && !$this->bloqueio($reserva)) ? $this->plano($reserva) : null;

        return [
            'total'                 => (int) $r->total,
            'sem_moeda'             => (int) $r->sem_moeda,
            'cub_pendentes'         => (int) $r->cub_pendentes,
            'preservados'           => (int) $r->preservados,
            'preservados_sem_moeda' => (int) $r->preservados_sem_moeda,
            // titulos que a rotina realmente consegue atualizar agora (define se o botao aparece)
            'pendentes'             => $plano ? count($plano['atualizar']) : (int) $r->sem_moeda + (int) $r->cub_pendentes,
            'unidade'               => $reserva ? $reserva->no_apto : '',
            'cliente'               => $cliente ? ($cliente->Razao ?? '') : '',
            'moeda_id'              => $reserva ? (int) $reserva->moeda_id : 0,
            'moeda'                 => $moeda ? $moeda->moeda : '',
            'simbolo'               => $moeda ? $moeda->simbolo : '',
        ];
    }

    /** Previa (nada e gravado). */
    public function previa($idReserva): array
    {
        $reserva = reservas::find($idReserva);
        if (!$reserva) {
            return ['bloqueio' => ['campo' => 'unidade', 'mensagem' => 'Unidade não encontrada.']];
        }
        $bloqueio = $this->bloqueio($reserva);
        $moeda    = $reserva->moeda_id ? moeda::find($reserva->moeda_id) : null;
        $cliente  = clientes::where('Cod', $reserva->cod_cli)->first();
        $entrega  = $reserva->entrega_moeda_id ? moeda::find($reserva->entrega_moeda_id) : null;
        $db       = $this->dataBase($reserva);

        $saida = [
            'bloqueio'      => $bloqueio,
            'unidade'       => $reserva->no_apto,
            'cliente'       => $cliente ? ($cliente->Razao ?? '') : '',
            'moeda'         => $moeda ? $moeda->moeda : '',
            'simbolo'       => $moeda ? $moeda->simbolo : '',
            'cotacao_base'  => (float) $reserva->valor_cotacao,
            'data_base'     => $db['data'],
            'data_base_origem' => $db['origem'],
            'vl_negociado'  => (float) $reserva->vl_negociado,
            'vlr_permuta'   => (float) $reserva->vlrPermuta,
            'cubs'          => (float) $reserva->cubs,
            'entrega'       => [
                'indice'    => $entrega ? $entrega->moeda : '',
                'data'      => $reserva->entrega_data,
                'acrescimo' => (float) $reserva->entrega_acrescimo,
            ],
        ];
        if ($bloqueio) {
            return $saida;
        }

        $plano = $this->plano($reserva);
        return $saida + [
            'encontrados'   => $plano['encontrados'],
            'atualizar'     => count($plano['atualizar']),
            'preservados'   => $plano['qtd_preservados'],
            'preservados_moeda' => $plano['qtd_pres_atualizar'],
            'ignorados'     => $plano['encontrados'] - count($plano['atualizar']) - ($plano['qtd_preservados'] - $plano['qtd_pres_atualizar']),
            'motivos'       => $plano['motivos'],
            'cub_sem_cotacao' => $plano['cub_sem_cotacao'],
            'amostra'       => array_slice(array_map(function ($p) {
                return ['titulo' => $p['N'], 'dpl' => $p['dpl'], 'campos' => array_keys($p['novo'])];
            }, $plano['atualizar']), 0, self::LIMITE_LISTA),
        ];
    }

    /** Aplica o vinculo (recalcula o plano; nada vem do cliente alem do id da unidade). */
    public function aplicar($idReserva): array
    {
        $reserva = reservas::find($idReserva);
        if (!$reserva) {
            return ['ok' => false, 'campo' => 'unidade', 'mensagem' => 'Unidade não encontrada.'];
        }
        if ($b = $this->bloqueio($reserva)) {
            return ['ok' => false] + $b;
        }

        $plano = $this->plano($reserva);
        if (!$plano['atualizar']) {
            return ['ok' => true, 'atualizados' => 0, 'auditoria' => null, 'plano' => $plano];
        }

        $conn = (new fluxo())->getConnectionName();
        $this->garanteTabelaAuditoria($conn);
        $db = \Illuminate\Support\Facades\DB::connection($conn);
        $moeda = moeda::find($reserva->moeda_id);
        $dataBase = $this->dataBase($reserva);
        $user = Auth::user();

        // Auditoria ANTES de gravar (fluxo e MyISAM: sem rollback).
        $auditId = $db->table(self::TABELA_AUDITORIA)->insertGetId([
            'id_reserva'    => $reserva->Id,
            'unidade'       => $reserva->no_apto,
            'moeda_id'      => $reserva->moeda_id,
            'moeda'         => $moeda ? $moeda->moeda : null,
            'data_base'     => $dataBase['data'],
            'cotacao_base'  => (float) $reserva->valor_cotacao,
            'usuario_id'    => $user ? $user->id : null,
            'usuario'       => $user ? ($user->usuario ?? ($user->name ?? null)) : null,
            'ip'            => request()->ip(),
            'status'        => 'INICIADO',
            'qtd_planejada' => count($plano['atualizar']),
            'qtd_alterada'  => 0,
            'detalhes'      => json_encode($plano['atualizar'], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        $alterados = 0;
        try {
            foreach ($plano['atualizar'] as $p) {
                $q = fluxo::where('N', $p['N'])->where('id_reserva', $reserva->Id);
                if (empty($p['so_moeda'])) {
                    $q->where(function ($w) { $w->whereNull('ValorPagto')->orWhere('ValorPagto', 0); })->whereNull('DataConc');
                }
                $novo = $p['novo'];
                // guarda de idempotencia: so grava campo ainda vazio
                if (array_key_exists('moeda_id', $novo)) {
                    $q->where(function ($w) use ($reserva) { $w->whereNull('moeda_id')->orWhere('moeda_id', 0)->orWhere('moeda_id', $reserva->moeda_id); });
                }
                foreach (['valor_do_cub', 'valor_em_cub'] as $c) {
                    if (array_key_exists($c, $novo)) $q->whereNull($c);
                }
                $alterados += $q->update($novo);
            }
            $db->table(self::TABELA_AUDITORIA)->where('id', $auditId)->update(['status' => 'CONCLUIDO', 'qtd_alterada' => $alterados, 'updated_at' => now()]);
        } catch (\Throwable $e) {
            $db->table(self::TABELA_AUDITORIA)->where('id', $auditId)->update(['status' => 'ERRO', 'qtd_alterada' => $alterados, 'erro' => mb_substr($e->getMessage(), 0, 1000), 'updated_at' => now()]);
            throw $e;
        }

        return ['ok' => true, 'atualizados' => $alterados, 'auditoria' => $auditId, 'plano' => $plano];
    }


    /**
     * Data-base sugerida (padrao do Werk): 1) data real da venda; 2) data-base ja salva, desde que nao seja a data
     * de hoje; nunca usa a data atual. Retorna ['data','origem','texto','salva','alterada'].
     */
    public function dataBaseUnidade($reserva): array
    {
        $salva = $this->dataValida($reserva->data_base);
        $venda = ['data' => null, 'origem' => null, 'texto' => ''];
        if (strtolower(trim((string) $reserva->Status)) === 'vendido') {
            if ($d = $this->dataValida($reserva->dt_reserva)) {
                $venda = ['data' => $d, 'origem' => 'dt_reserva', 'texto' => 'Data da venda registrada no cadastro da unidade (campo Data da reserva, status Vendido).'];
            } else {
                $m = \Illuminate\Support\Facades\DB::connection((new fluxo())->getConnectionName())->table('reservas_movimentacao')
                    ->where('id_reserva', $reserva->Id)->where('status', 'Vendido')->whereNotNull('dt_reserva')->orderBy('Id', 'desc')->value('dt_reserva');
                if ($d = $this->dataValida($m)) {
                    $venda = ['data' => $d, 'origem' => 'movimentacao_dt_reserva', 'texto' => 'Data da venda registrada na movimentação Vendido da unidade (campo dt_reserva).'];
                }
            }
        }
        if ($venda['data']) {
            return $venda + ['salva' => $salva, 'alterada' => $salva !== $venda['data']];
        }
        if ($salva && $salva !== date('Y-m-d')) {
            return ['data' => $salva, 'origem' => 'cadastro', 'texto' => 'Data-base já salva no cadastro da unidade (campo data_base).', 'salva' => $salva, 'alterada' => false];
        }
        return ['data' => null, 'origem' => null, 'texto' => 'Nenhuma data de venda foi encontrada no cadastro da unidade.', 'salva' => $salva, 'alterada' => (bool) $salva];
    }

    /** Cotacao historica da competencia (mes/ano) da data-base: busca exata em moeda_ptax e, para CUB, na tabela cub. */
    public function cotacaoPorCompetencia($moedaId, $dataBase): array
    {
        $d = $this->dataValida($dataBase);
        $moeda = $moedaId ? moeda::find($moedaId) : null;
        $r = ['status' => 'invalid', 'moeda' => $moeda ? $moeda->moeda : '', 'competencia' => '', 'valor' => null];
        if (!$d || !$moeda) return $r;
        $ano = (int) substr($d, 0, 4);
        $mes = (int) substr($d, 5, 2);
        $r['competencia'] = sprintf('%02d/%04d', $mes, $ano);
        $v = null;
        $p = moeda_ptax::where('moeda_id', $moedaId)->where('ano', $ano)->where('mes', $mes)->orderBy('data', 'desc')->first();
        if ($p && (float) $p->valor > 0) $v = (float) $p->valor;
        if ($v === null && strtolower(trim($moeda->moeda)) === 'cub') {
            $c = cub::where('ano', $ano)->where('mes', $mes)->first();
            if ($c && (float) $c->valor_cub > 0) $v = (float) $c->valor_cub;
        }
        if ($v === null) { $r['status'] = 'not_found'; return $r; }
        return ['status' => 'success', 'valor' => $v] + $r;
    }

    /**
     * Recalculo apos alterar o indice/cotacao da unidade ("Alteração do índice da unidade"):
     * 'tudo' e 'abertos' atuam nos titulos sem baixa/conciliacao.
     * Titulos com baixa/conciliacao: so moeda_id vazio e preenchido. CUB ja preenchido nunca e sobrescrito.
     * Grava auditoria com valores anteriores e novos.
     */
    public function recalcular($reserva, string $modo): array
    {
        if (!in_array($modo, ['tudo', 'abertos']) || !$reserva->moeda_id || $this->bloqueio($reserva)) {
            return ['atualizados' => 0, 'auditoria' => null];
        }
        $usaCub = $this->usaCub($reserva);
        $baseCot = (float) $reserva->valor_cotacao;
        $hoje = date('Y-m-d');
        $mudancas = [];
        foreach (fluxo::where('id_reserva', $reserva->Id)->orderBy('N')->get() as $t) {
            $preservado = (float) $t->ValorPagto != 0 || $t->DataConc;
            $antes = [];
            $novo = [];
            if ($preservado) {
                if (!(int) $t->moeda_id) { $antes['moeda_id'] = $t->moeda_id; $novo['moeda_id'] = (int) $reserva->moeda_id; }
            } else {
                if ((int) $t->moeda_id != (int) $reserva->moeda_id) { $antes['moeda_id'] = $t->moeda_id; $novo['moeda_id'] = (int) $reserva->moeda_id; }
                if (!$usaCub && $baseCot > 0) {
                    $ref = ($t->DataVenc && $t->DataVenc < $hoje) ? $t->DataVenc : $hoje;
                    if (($vig = $this->cotacaoVigente($reserva->moeda_id, $ref)) !== null) {
                        $conv = (abs((float) $t->Valor) / $baseCot) * $vig;
                        if (abs((float) $t->valor_cotacao - $vig) > 0.000001 || abs((float) $t->valor_convertido - $conv) > 0.005) {
                            $antes['valor_cotacao'] = $t->valor_cotacao;
                            $antes['valor_convertido'] = $t->valor_convertido;
                            $novo['valor_cotacao'] = $vig;
                            $novo['valor_convertido'] = $conv;
                        }
                    }
                }
                if ($t->valor_do_cub === null && ($cot = $this->cubDaEmissao($t->DataCom)) !== null) {
                    $antes['valor_do_cub'] = null;
                    $novo['valor_do_cub'] = $cot;
                    if ($t->valor_em_cub === null) { $antes['valor_em_cub'] = null; $novo['valor_em_cub'] = abs((float) $t->Valor) / $cot; }
                }
            }
            if ($novo) $mudancas[] = ['N' => $t->N, 'dpl' => $t->Dpl, 'so_moeda' => $preservado, 'antes' => $antes, 'novo' => $novo];
        }
        if (!$mudancas) return ['atualizados' => 0, 'auditoria' => null];

        $conn = (new fluxo())->getConnectionName();
        $this->garanteTabelaAuditoria($conn);
        $db = \Illuminate\Support\Facades\DB::connection($conn);
        $moeda = moeda::find($reserva->moeda_id);
        $user = Auth::user();
        $auditId = $db->table(self::TABELA_AUDITORIA)->insertGetId([
            'id_reserva' => $reserva->Id, 'unidade' => $reserva->no_apto, 'moeda_id' => $reserva->moeda_id, 'moeda' => $moeda ? $moeda->moeda : null,
            'data_base' => $this->dataBase($reserva)['data'], 'cotacao_base' => $baseCot,
            'usuario_id' => $user ? $user->id : null, 'usuario' => $user ? ($user->usuario ?? ($user->name ?? null)) : null, 'ip' => request()->ip(),
            'status' => 'INICIADO', 'qtd_planejada' => count($mudancas), 'qtd_alterada' => 0,
            'detalhes' => json_encode(['modo' => $modo, 'titulos' => $mudancas], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $n = 0;
        try {
            foreach ($mudancas as $m) {
                $q = fluxo::where('N', $m['N'])->where('id_reserva', $reserva->Id);
                foreach (['valor_do_cub', 'valor_em_cub'] as $c) {
                    if (array_key_exists($c, $m['novo'])) $q->whereNull($c);
                }
                $n += $q->update($m['novo']);
            }
            $db->table(self::TABELA_AUDITORIA)->where('id', $auditId)->update(['status' => 'CONCLUIDO', 'qtd_alterada' => $n, 'updated_at' => now()]);
        } catch (\Throwable $e) {
            $db->table(self::TABELA_AUDITORIA)->where('id', $auditId)->update(['status' => 'ERRO', 'qtd_alterada' => $n, 'erro' => mb_substr($e->getMessage(), 0, 1000), 'updated_at' => now()]);
            throw $e;
        }
        return ['atualizados' => $n, 'auditoria' => $auditId];
    }

    /* ------------------------------------------------------------------ */

    private function bloqueio($reserva): ?array
    {
        if (!$reserva->moeda_id || !moeda::find($reserva->moeda_id)) {
            return ['campo' => 'moeda_id', 'mensagem' => 'Preencha o campo "Índice" (Índice de correção do contrato) da unidade e salve antes de vincular o financeiro.'];
        }
        if ((float) $reserva->valor_cotacao <= 0) {
            return ['campo' => 'valor_cotacao', 'mensagem' => 'Preencha o campo "Cotação" (Índice de correção do contrato) da unidade e salve antes de vincular o financeiro.'];
        }
        if (!$this->dataBase($reserva)['data']) {
            return ['campo' => 'data_base', 'mensagem' => 'Preencha o campo "Data-base" da unidade e salve antes de vincular o financeiro.'];
        }
        return null;
    }

    /** Data-base: a salva na unidade; sem ela, a data da venda (dt_reserva, status Vendido). */
    private function dataBase($reserva): array
    {
        $salva = $this->dataValida($reserva->data_base);
        if ($salva) return ['data' => $salva, 'origem' => 'Data-base da unidade'];
        if (strtolower(trim((string) $reserva->Status)) === 'vendido' && ($d = $this->dataValida($reserva->dt_reserva))) {
            return ['data' => $d, 'origem' => 'Data da venda (dt_reserva)'];
        }
        return ['data' => null, 'origem' => null];
    }

    private function dataValida($d): ?string
    {
        $d = substr((string) $d, 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || $d < '1990-01-01' || strtotime($d) === false) return null;
        return $d;
    }

    private function usaCub($reserva): bool
    {
        $m = $reserva->moeda_id ? moeda::find($reserva->moeda_id) : null;
        return $m && strtolower(trim($m->moeda)) === 'cub';
    }

    private function cubDaEmissao($dataCom): ?float
    {
        if (!$dataCom) return null;
        $d = Carbon::parse($dataCom);
        $c = cub::where(function ($q) use ($d) {
            $q->where('ano', '<', $d->year)->orWhere(function ($x) use ($d) { $x->where('ano', $d->year)->where('mes', '<=', $d->month); });
        })->orderBy('ano', 'desc')->orderBy('mes', 'desc')->first();
        return ($c && (float) $c->valor_cub > 0) ? (float) $c->valor_cub : null;
    }

    private function cotacaoVigente($moedaId, $dataRef): ?float
    {
        $d = Carbon::parse($dataRef);
        $c = moeda_ptax::where('moeda_id', $moedaId)->where(function ($q) use ($d) {
            $q->where('ano', '<', $d->year)->orWhere(function ($x) use ($d) { $x->where('ano', $d->year)->where('mes', '<=', $d->month); });
        })->orderBy('ano', 'desc')->orderBy('mes', 'desc')->first();
        return ($c && (float) $c->valor > 0) ? (float) $c->valor : null;
    }

    /**
     * Plano de atualizacao dos titulos da unidade: ['atualizar' => [ {N,dpl,antes,novo} ], 'motivos' => [...], ...].
     */
    private function plano($reserva): array
    {
        $usaCub = $this->usaCub($reserva);
        $baseCot = (float) $reserva->valor_cotacao;
        $hoje = date('Y-m-d');
        $titulos = fluxo::where('id_reserva', $reserva->Id)->orderBy('N')->get();

        $plano = ['encontrados' => $titulos->count(), 'atualizar' => [], 'motivos' => [], 'cub_sem_cotacao' => [], 'qtd_preservados' => 0, 'qtd_pres_atualizar' => 0];
        $ignora = function ($chave, $texto, $n) use (&$plano) {
            if (!isset($plano['motivos'][$chave])) $plano['motivos'][$chave] = ['motivo' => $texto, 'qtd' => 0, 'titulos' => []];
            $plano['motivos'][$chave]['qtd']++;
            if (count($plano['motivos'][$chave]['titulos']) < self::LIMITE_LISTA) $plano['motivos'][$chave]['titulos'][] = $n;
        };

        foreach ($titulos as $t) {
            $N = $t->N;
            if ((float) $t->ValorPagto != 0 || $t->DataConc) {
                // Baixa/conciliacao: nada e recalculado. Somente o campo vazio moeda_id e preenchido
                // (valor, cotacao, CUB, datas e dados bancarios permanecem exatamente como estao).
                $plano['qtd_preservados']++;
                if (!(int) $t->moeda_id) {
                    $plano['qtd_pres_atualizar']++;
                    $plano['atualizar'][] = ['N' => $N, 'dpl' => $t->Dpl, 'so_moeda' => true, 'antes' => ['moeda_id' => $t->moeda_id], 'novo' => ['moeda_id' => (int) $reserva->moeda_id]];
                } else {
                    $ignora(((float) $t->ValorPagto != 0) ? 'baixado' : 'conciliado', ((float) $t->ValorPagto != 0) ? 'Título com baixa: dados preservados.' : 'Título conciliado: dados preservados.', $N);
                }
                continue;
            }
            $moedaTitulo = (int) $t->moeda_id;
            if ($moedaTitulo && $moedaTitulo != (int) $reserva->moeda_id) {
                $ignora('outra_moeda', 'Título já vinculado a outra moeda: preservado.', $N);
                continue;
            }

            $antes = [];
            $novo = [];
            $semCot = false;

            // Moeda contratual
            $moedaPendente = !$moedaTitulo;
            $cotacaoPendente = !$usaCub && ((float) $t->valor_cotacao <= 0 || (float) $t->valor_convertido <= 0);
            if ($moedaPendente || $cotacaoPendente) {
                if ($moedaPendente) {
                    $antes['moeda_id'] = $t->moeda_id;
                    $novo['moeda_id'] = (int) $reserva->moeda_id;
                }
                if ($cotacaoPendente) {
                    $ref = ($t->DataVenc && $t->DataVenc < $hoje) ? $t->DataVenc : $hoje;
                    $vigente = $this->cotacaoVigente($reserva->moeda_id, $ref);
                    if ($vigente !== null && $baseCot > 0) {
                        $antes['valor_cotacao'] = $t->valor_cotacao;
                        $antes['valor_convertido'] = $t->valor_convertido;
                        $novo['valor_cotacao'] = $vigente;
                        $novo['valor_convertido'] = (abs((float) $t->Valor) / $baseCot) * $vigente;
                    } else {
                        $semCot = true;
                        $ignora('sem_cotacao', 'Cotação da moeda não encontrada para a competência: cotação não preenchida.', $N);
                    }
                }
            }

            // CUB: so completa o que esta NULL
            $doCub = $t->valor_do_cub;
            if ($doCub === null) {
                $cot = $this->cubDaEmissao($t->DataCom);
                if ($cot !== null) {
                    $antes['valor_do_cub'] = null;
                    $novo['valor_do_cub'] = $cot;
                    $doCub = $cot;
                } else {
                    $plano['cub_sem_cotacao'][] = ['titulo' => $N, 'emissao' => $t->DataCom ? Carbon::parse($t->DataCom)->format('d/m/Y') : ''];
                }
            }
            if ($t->valor_em_cub === null && $doCub !== null && (float) $doCub > 0) {
                $antes['valor_em_cub'] = null;
                $novo['valor_em_cub'] = abs((float) $t->Valor) / (float) $doCub;
            }

            if ($novo) {
                $plano['atualizar'][] = ['N' => $N, 'dpl' => $t->Dpl, 'antes' => $antes, 'novo' => $novo];
            } elseif (!$semCot) {
                $ignora('ja_vinculado', 'Título já vinculado corretamente: preservado.', $N);
            }
        }
        $plano['motivos'] = array_values($plano['motivos']);
        return $plano;
    }

    private function garanteTabelaAuditoria($conn): void
    {
        $schema = Schema::connection($conn);
        if ($schema->hasTable(self::TABELA_AUDITORIA)) return;
        $schema->create(self::TABELA_AUDITORIA, function ($t) {
            $t->bigIncrements('id');
            $t->integer('id_reserva')->index();
            $t->string('unidade', 100)->nullable();
            $t->integer('moeda_id')->nullable();
            $t->string('moeda', 100)->nullable();
            $t->date('data_base')->nullable();
            $t->double('cotacao_base')->nullable();
            $t->integer('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('status', 20);
            $t->integer('qtd_planejada')->default(0);
            $t->integer('qtd_alterada')->default(0);
            $t->longText('detalhes')->nullable();   // por titulo: valores anteriores e novos
            $t->text('erro')->nullable();
            $t->timestamps();
        });
    }
}

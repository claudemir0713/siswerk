<?php

namespace App\Services\Financeiro;

use App\Services\Comercial\ComBase;
use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Auth;

/**
 * Financeiro, Fase 1: Contas a Receber (fin_receber e fin_receber_parcelas).
 *
 * É um ENVELOPE financeiro sobre o Comercial V2: um cabeçalho por contrato (fin_receber) e uma parcela financeira por
 * recebível (fin_receber_parcelas.recebivel_id, único). Não duplica obrigação: o dono do valor continua sendo com_recebiveis;
 * reajuste continua em com_reajuste_calculos e renegociação em com_renegociacoes/com_recebiveis.reneg_id. Aqui só se espelha,
 * com valor_original congelado na criação, o que a baixa futura (fin_baixas / fin_baixas_vinculos) vai precisar.
 *
 * Não escreve no fluxo, não altera com_* e não migra a carteira histórica: só cria/atualiza o envelope dos contratos que o
 * Comercial já ativou, sob demanda, de forma idempotente (chamar de novo não grava nada nem duplica).
 *
 * Permissão por ação (fin_receber_ver / fin_receber_sync) e por empreendimento, as mesmas do Comercial; auditoria em
 * com_historicos (entidade FIN_RECEBER); CentroCustoGuarda antes de qualquer escrita; tudo em uma transação InnoDB.
 */
class FinReceberService extends ComBase
{
    /** Cria ou atualiza o cabeçalho e as parcelas financeiras do contrato (ação própria, com permissão). Idempotente. */
    public function sincronizarContrato(int $empId, int $cid): array
    {
        $this->exigir('fin_receber_sync');
        return $this->tx(function () use ($empId, $cid) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            return $this->espelhar($e, $empId, $cid, 'FinReceberService::sincronizarContrato', 'FIN_RECEBER:sincronizar');
        });
    }

    /**
     * Chamado pela ativação do contrato (ComContratoService::ativar), DEPOIS de gerar os com_recebiveis e dentro da mesma
     * transação InnoDB: a permissão já foi dada por quem ativa (ativar_contrato) e quem chama já travou o empreendimento.
     * Falha em qualquer ponto (guarda, título duplicado, divergência na conferência) lança e desfaz a ativação inteira,
     * inclusive as compensações do legado MyISAM registradas por quem ativa. Fora de transação recusa, para nunca gravar solto.
     */
    public function espelharNaAtivacao($e, int $cid): array
    {
        return $this->espelharEmTransacao($e, $cid, 'ComContratoService::ativar', 'ativacao');
    }

    /**
     * Ponto de entrada dos serviços do Comercial que mudam com_recebiveis DEPOIS da ativação (renegociação, permuta, baixa):
     * roda na transação do serviço de origem, sem permissão própria (vale a da operação) e recusa fora de transação.
     * Cria o espelho sob demanda (contrato ativo sem envelope ganha cabeçalho e parcelas, sem duplicar) e confere o resultado:
     * divergência de gravidade ERRO lança e bloqueia a operação (AVISO, como acréscimo pago, só informa).
     * $soRecebivel restringe a escrita e a conferência a UMA parcela (baixa em lote), mas o cabeçalho ausente é sempre criado inteiro.
     */
    public function espelharEmTransacao($e, int $cid, string $origem, string $evento, ?int $soRecebivel = null): array
    {
        $db = $this->db();
        if ($db->transactionLevel() < 1) { throw new \LogicException('FinReceberService::espelharEmTransacao exige a transação do serviço de origem (' . $origem . ').'); }
        $r = $this->espelhar($e, (int) $e->id, $cid, $origem, 'FIN_RECEBER:' . $evento, $soRecebivel);
        $erros = array_values(array_filter($this->conferencia($db, $cid, $soRecebivel)['divergencias'], function ($d) { return $d['gravidade'] === 'ERRO'; }));
        if ($erros) { throw new TerrenoException(array_merge(['O financeiro do contrato diverge dos recebíveis (' . $origem . '):'], array_map(function ($d) { return $d['detalhe']; }, $erros))); }
        return $r;
    }

    /** Corpo comum: roda dentro de uma transação já aberta, com a permissão e o empreendimento (travado) resolvidos por quem chama. */
    private function espelhar($e, int $empId, int $cid, string $origem, string $origemHist, ?int $soRecebivel = null): array
    {
        $db = $this->db();
        CentroCustoGuarda::exigir($db, $e, $origem);
        $c = $db->table('com_contratos')->where('id', $cid)->where('emp_id', $empId)->lockForUpdate()->first();
        if (!$c) { throw new TerrenoException('Contrato não encontrado neste empreendimento.', 404); }
        $chave = 'RC:COM_CONTRATO:' . $cid;
        $h = $db->table('fin_receber')->where('chave', $chave)->lockForUpdate()->first();
        if (!in_array($c->situacao, ['ATIVO', 'CANCELADO'], true)) {
            throw new TerrenoException('O contrato ' . $c->numero . ' ainda não foi ativado: não há recebíveis para espelhar no financeiro.');
        }
        if ($c->situacao === 'CANCELADO' && !$h) {
            return ['receber_id' => null, 'criadas' => 0, 'atualizadas' => 0, 'inalteradas' => 0, 'message' => 'Contrato cancelado e sem cabeçalho financeiro: nada a espelhar.'];
        }
        $recs = $db->table('com_recebiveis')->where('contrato_id', $cid)->where('situacao', '<>', 'NAO_FINANCEIRA')->orderBy('ordem')->orderBy('id')->lockForUpdate()->get();
        $esp = []; $vig = $this->calculosVigentes($db, $cid); $com = $this->comReajuste($db);
        foreach ($recs as $r) { $esp[$r->id] = $this->espelho($r, $vig->get($r->id), $com); }

        // cabeçalho
        $cli = $recs->pluck('cli_cod')->filter()->first();
        $sitH = $this->situacaoCabecalho($c->situacao, $esp);
        $dadosH = ['emp_id' => $empId, 'contrato_id' => $cid, 'unidade_id' => (int) $c->unidade_id, 'cli_cod' => $cli ? (int) $cli : null, 'situacao' => $sitH];
        $antesH = null;
        if (!$h) {
            $hid = (int) $db->table('fin_receber')->insertGetId($dadosH + ['origem_tipo' => 'COM_CONTRATO', 'origem_id' => $cid, 'chave' => $chave, 'versao' => 1, 'usuario_id' => \Auth::id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $cabecalho = 'criado';
        } else {
            $hid = (int) $h->id;
            [$a, $n] = $this->mudancas($h, $dadosH);
            if ($n) {
                $db->table('fin_receber')->where('id', $hid)->update($n + ['versao' => (int) $h->versao + 1, 'usuario_id' => \Auth::id(), 'usuario' => $this->usuario(), 'updated_at' => now()]);
                $antesH = $a; $cabecalho = 'atualizado';
            } else { $cabecalho = 'inalterado'; }
        }

        // parcelas: 1a passagem cria/atualiza; 2a liga substituida_por (a substituta pode vir depois na ordem)
        $criadas = 0; $atualizadas = 0; $inalteradas = 0; $ids = [];
        $existentes = $db->table('fin_receber_parcelas')->where('receber_id', $hid)->lockForUpdate()->get()->keyBy('recebivel_id');
        // por título (baixa em lote): só a parcela pedida, se o cabeçalho já existia; cabeçalho novo sempre espelha o contrato inteiro
        $alvos = $soRecebivel && $cabecalho !== 'criado' ? $recs->filter(function ($r) use ($soRecebivel) { return (int) $r->id === $soRecebivel; })->values() : $recs;
        foreach ($alvos as $r) {
            $x = $esp[$r->id]; $p = $existentes->get($r->id);
            if (!$p) {
                $this->exigirFluxoLivre($db, $x['fluxo_n'], null);
                $ids[$r->id] = (int) $db->table('fin_receber_parcelas')->insertGetId($x + [
                    'receber_id' => $hid, 'origem_tipo' => 'COM_RECEBIVEL', 'origem_id' => (int) $r->id, 'chave' => 'RP:COM_RECEBIVEL:' . $r->id, 'recebivel_id' => (int) $r->id,
                    'valor_original' => $this->dec($r->valor_original), 'versao' => 1, 'usuario_id' => \Auth::id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $criadas++;
                continue;
            }
            $ids[$r->id] = (int) $p->id;
            [$a, $n] = $this->mudancas($p, $x);
            if ($n) {
                if (array_key_exists('fluxo_n', $n)) { $this->exigirFluxoLivre($db, $n['fluxo_n'], (int) $p->id); }
                $db->table('fin_receber_parcelas')->where('id', $p->id)->update($n + ['versao' => (int) $p->versao + 1, 'usuario_id' => \Auth::id(), 'usuario' => $this->usuario(), 'updated_at' => now()]);
                $atualizadas++;
            } else { $inalteradas++; }
        }
        foreach ($alvos as $r) {
            if (!$r->substituido_por) { continue; }
            // com_recebiveis.substituido_por guarda o id da RENEGOCIACAO (nao de um recebivel): a substituta e a 1a parcela criada por ela
            $rid = (int) ($db->table('com_recebiveis')->where('contrato_id', $cid)->where('reneg_id', $r->substituido_por)->orderBy('ordem')->orderBy('id')->value('id') ?: 0);
            $alvo = $rid ? (int) ($ids[$rid] ?? $db->table('fin_receber_parcelas')->where('recebivel_id', $rid)->value('id') ?: 0) : 0;
            $p = $db->table('fin_receber_parcelas')->where('id', $ids[$r->id])->first();
            if ($alvo && (int) $p->substituida_por !== $alvo) {
                $db->table('fin_receber_parcelas')->where('id', $p->id)->update(['substituida_por' => $alvo, 'versao' => (int) $p->versao + 1, 'updated_at' => now()]);
                $atualizadas++;
            }
        }

        $mudou = $cabecalho !== 'inalterado' || $criadas || $atualizadas;
        if ($mudou) {
            $this->registrar($empId, 'FIN: RECEBER SINCRONIZADO', $antesH, ['contrato' => $c->numero, 'cabecalho' => $cabecalho, 'criadas' => $criadas, 'atualizadas' => $atualizadas, 'inalteradas' => $inalteradas], null, null, null, 'FIN_RECEBER', $hid, $origemHist);
        }
        return ['receber_id' => $hid, 'cabecalho' => $cabecalho, 'criadas' => $criadas, 'atualizadas' => $atualizadas, 'inalteradas' => $inalteradas,
            'message' => $mudou ? 'Financeiro do contrato ' . $c->numero . ' sincronizado: ' . $criadas . ' parcela(s) criada(s) e ' . $atualizadas . ' atualizada(s).' : 'Nada a alterar: o financeiro do contrato ' . $c->numero . ' já está sincronizado.'];
    }

    /** Confere o envelope contra com_recebiveis. Só leitura. */
    public function conferirContrato(int $empId, int $cid): array
    {
        $this->exigir('fin_receber_ver');
        $this->empAcesso($empId);
        $db = $this->db();
        $c = $db->table('com_contratos')->where('id', $cid)->where('emp_id', $empId)->first();
        if (!$c) { throw new TerrenoException('Contrato não encontrado neste empreendimento.', 404); }
        return $this->conferencia($db, $cid);
    }

    /** Comparação do envelope com com_recebiveis (sem permissão: quem chama já resolveu). */
    private function conferencia($db, int $cid, ?int $soRecebivel = null): array
    {
        $r = $this->conferenciaBruta($db, $cid, $soRecebivel);
        // gravidade: AVISO = fato legítimo que não impede a operação (acréscimo pago acima do devido; quitada com saldo); ERRO = o espelho não bate
        $aviso = ['QUITADA_COM_SALDO', 'SALDO_NEGATIVO'];
        $r['divergencias'] = array_map(function ($d) use ($aviso) { return $d + ['gravidade' => in_array($d['tipo'], $aviso, true) ? 'AVISO' : 'ERRO']; }, $r['divergencias']);
        $r['ok'] = !array_filter($r['divergencias'], function ($d) { return $d['gravidade'] === 'ERRO'; });
        return $r;
    }

    private function conferenciaBruta($db, int $cid, ?int $soRecebivel = null): array
    {
        $h = $db->table('fin_receber')->where('chave', 'RC:COM_CONTRATO:' . $cid)->first();
        $todos = $db->table('com_recebiveis')->where('contrato_id', $cid)->where('situacao', '<>', 'NAO_FINANCEIRA')->orderBy('ordem')->orderBy('id')->get();
        $recs = $soRecebivel ? $todos->filter(function ($r) use ($soRecebivel) { return (int) $r->id === $soRecebivel; })->values() : $todos;
        $div = [];
        if (!$h) {
            if ($todos->isNotEmpty()) { $div[] = ['tipo' => 'SEM_CABECALHO', 'detalhe' => $todos->count() . ' recebível(is) sem cabeçalho financeiro. Sincronize o contrato.']; }
            return ['ok' => !$div, 'receber_id' => null, 'parcelas' => 0, 'divergencias' => $div];
        }
        $ps = $db->table('fin_receber_parcelas')->where('receber_id', $h->id)->get()->keyBy('recebivel_id');
        $vig = $this->calculosVigentes($db, $cid); $com = $this->comReajuste($db);
        foreach ($recs as $r) {
            $p = $ps->get($r->id);
            if (!$p) { $div[] = ['tipo' => 'SEM_PARCELA', 'recebivel_id' => (int) $r->id, 'ordem' => (int) $r->ordem, 'detalhe' => 'Recebível sem parcela financeira.']; continue; }
            if (bccomp($this->dec($r->valor_original), $this->dec($p->valor_original), 2) !== 0) {
                $div[] = ['tipo' => 'VALOR_ORIGINAL_ALTERADO', 'recebivel_id' => (int) $r->id, 'ordem' => (int) $r->ordem, 'detalhe' => 'valor_original do recebível (' . $this->dec($r->valor_original) . ') difere do congelado na parcela financeira (' . $this->dec($p->valor_original) . ').'];
            }
            [$a, $n] = $this->mudancas($p, $this->espelho($r, $vig->get($r->id), $com));
            foreach ($n as $campo => $novo) { $div[] = ['tipo' => 'DESATUALIZADO', 'recebivel_id' => (int) $r->id, 'ordem' => (int) $r->ordem, 'campo' => $campo, 'detalhe' => $campo . ': financeiro=' . var_export($a[$campo], true) . ' recebível=' . var_export($novo, true) . '.']; }
            if ($p->situacao === 'QUITADA' && bccomp($this->dec($p->saldo), '0.00', 2) !== 0) {
                $div[] = ['tipo' => 'QUITADA_COM_SALDO', 'recebivel_id' => (int) $r->id, 'ordem' => (int) $r->ordem, 'detalhe' => 'Parcela quitada com saldo de ' . $this->dec($p->saldo) . ' (baixa integral do Comercial com valor diferente do devido).'];
            }
            if (bccomp($this->dec($p->saldo), '0.00', 2) < 0) {
                $div[] = ['tipo' => 'SALDO_NEGATIVO', 'recebivel_id' => (int) $r->id, 'ordem' => (int) $r->ordem, 'detalhe' => 'Recebido maior que o devido.'];
            }
        }
        if (!$soRecebivel) {
            $div = array_merge($div, array_map(function ($p) { return ['tipo' => 'PARCELA_ORFA', 'recebivel_id' => (int) $p->recebivel_id, 'detalhe' => 'Parcela financeira de recebível que não é mais financeiro.']; },
                $ps->reject(function ($p, $rid) use ($recs) { return $recs->contains('id', $rid); })->values()->all()));
        }
        return ['ok' => !$div, 'receber_id' => (int) $h->id, 'parcelas' => $ps->count(), 'divergencias' => $div];
    }

    /** Cabeçalho, parcelas e totais do contrato. Só leitura. */
    public function contrato(int $empId, int $cid): array
    {
        $this->exigir('fin_receber_ver');
        $this->empAcesso($empId);
        $db = $this->db();
        $h = $db->table('fin_receber')->where('chave', 'RC:COM_CONTRATO:' . $cid)->where('emp_id', $empId)->first();
        if (!$h) { throw new TerrenoException('Este contrato ainda não foi sincronizado no financeiro.', 404); }
        $ps = $db->table('fin_receber_parcelas')->where('receber_id', $h->id)->orderBy('ordem')->orderBy('id')->get();
        $vivas = $ps->whereNotIn('situacao', ['SUBSTITUIDA', 'CANCELADA']);
        return ['cabecalho' => $h, 'parcelas' => $ps->values()->all(), 'totais' => [
            'devido' => $this->dec($vivas->sum(function ($p) { return (float) $p->valor_devido; })),
            'quitado' => $this->dec($vivas->sum(function ($p) { return (float) $p->valor_quitado; })),
            'saldo' => $this->dec($vivas->sum(function ($p) { return (float) $p->saldo; })),
        ]];
    }

    /** O que a parcela financeira espelha de um recebível (sem o que é congelado ou de controle). */
    private function espelho($r, $calc = null, bool $comReajuste = false): array
    {
        $mapa = config('fin.mapa_situacao_recebivel');
        if (!isset($mapa[$r->situacao])) { throw new TerrenoException('Recebível ' . $r->id . ' com situação desconhecida (' . $r->situacao . '): o financeiro não sabe espelhá-lo.'); }
        $devido = $this->dec($r->valor_original); $quitado = $this->dec($r->valor_recebido ?? 0);
        $sit = $mapa[$r->situacao];
        if ($sit === 'ABERTA' && bccomp($quitado, '0.00', 2) > 0 && bccomp($quitado, $devido, 2) < 0) { $sit = 'PARCIAL'; }
        $x = [
            'ordem' => (int) $r->ordem, 'tipo' => (string) $r->tipo, 'vencimento' => $r->vencimento ?: null,
            'valor_devido' => $devido, 'valor_quitado' => $quitado, 'saldo' => bcsub($devido, $quitado, 2),
            'fluxo_n' => $sit === 'SUBSTITUIDA' || !$r->fluxo_n ? null : (int) $r->fluxo_n,
            'situacao' => $sit, 'reneg_id' => $r->reneg_id ? (int) $r->reneg_id : ($r->substituido_por ? (int) $r->substituido_por : null),
        ];
        if ($comReajuste) {
            // Fase 3.2: o reajuste definitivo VIGENTE fica ao lado; valor_original/valor_devido/saldo nao mudam. So parcela aberta ou parcial ainda tem saldo atualizado.
            $at = $calc ? $this->dec($calc->valor_atualizado) : null;
            $saldoAt = null;
            if ($at !== null) { // valor_atualizado do calculo ja e liquido dos abatimentos que existiam na data do calculo: o saldo atualizado e o valor bruto menos o quitado de hoje
            $saldoAt = in_array($sit, ['ABERTA', 'PARCIAL'], true) ? bcsub(bcadd($at, $this->dec($calc->abatimentos), 2), $quitado, 2) : '0.00'; if (bccomp($saldoAt, '0.00', 2) < 0) { $saldoAt = '0.00'; } }
            $x += [
                'reajuste_calculo_id' => $calc ? (int) $calc->id : null, 'reajuste_ref' => $calc ? (string) $calc->data_referencia : null, 'valor_atualizado' => $at,
                'correcao' => $calc ? $this->dec($calc->correcao) : null, 'juros' => $calc ? $this->dec($calc->juros) : null, 'multa' => $calc ? $this->dec($calc->multa) : null,
                'mora' => $calc ? $this->dec($calc->mora) : null, 'abatimentos' => $calc ? $this->dec($calc->abatimentos) : null, 'saldo_atualizado' => $saldoAt,
            ];
        }
        return $x;
    }

    /** @var array<string,bool> cache por conexao (por instancia do servico) */
    private $reajusteCache = [];

    /** A migration da Fase 3.2 ja foi aplicada nesta base? (colunas de reajuste e tabela de calculos). Sem ela o espelho segue como antes. */
    private function comReajuste($db): bool
    {
        $k = $db->getName();
        if (!array_key_exists($k, $this->reajusteCache)) { $sb = $db->getSchemaBuilder(); $this->reajusteCache[$k] = $sb->hasTable('com_reajuste_calculos') && $sb->hasColumn('fin_receber_parcelas', 'reajuste_calculo_id'); }
        return $this->reajusteCache[$k];
    }

    /** Calculo definitivo VIGENTE de cada recebivel do contrato (vazio se a base ainda nao tem a Fase 3.2). */
    private function calculosVigentes($db, int $cid)
    {
        if (!$this->comReajuste($db)) { return collect(); }
        return $db->table('com_reajuste_calculos')->where('contrato_id', $cid)->where('vigente', 1)->get()->keyBy('recebivel_id');
    }

    private function situacaoCabecalho(string $contrato, array $esp): string
    {
        if ($contrato === 'CANCELADO') { return 'CANCELADA'; }
        $abertas = array_filter($esp, function ($x) { return in_array($x['situacao'], ['ABERTA', 'PARCIAL'], true); });
        return $esp && !$abertas ? 'ENCERRADA' : 'ATIVA';
    }

    /** Um título do fluxo pertence a uma só parcela: recusa com mensagem clara em vez de estourar a chave única. */
    private function exigirFluxoLivre($db, $fluxoN, ?int $propria): void
    {
        if (!$fluxoN) { return; }
        $q = $db->table('fin_receber_parcelas')->where('fluxo_n', $fluxoN);
        if ($propria) { $q->where('id', '<>', $propria); }
        if ($q->exists()) { throw new TerrenoException('O título ' . $fluxoN . ' do financeiro já pertence a outra parcela financeira: sincronização recusada para não duplicar.'); }
    }

    /** Diferença campo a campo (só o que mudou), comparando por tipo: decimais com 2 casas, ids como inteiros, o resto como texto. */
    private function mudancas($antes, array $novo): array
    {
        $norm = function ($k, $v) {
            if ($v === null || $v === "") { return null; }
            if (in_array($k, ["valor_devido", "valor_quitado", "saldo", "valor_original", "valor_atualizado", "correcao", "juros", "multa", "mora", "abatimentos", "saldo_atualizado"], true)) { return $this->dec($v); }
            if (in_array($k, ["ordem", "fluxo_n", "cli_cod", "reneg_id"], true) || substr($k, -3) === "_id") { return (int) $v; }
            return (string) $v;
        };
        $a = []; $n = [];
        foreach ($novo as $k => $v) {
            $o = $antes->$k ?? null;
            if ($norm($k, $o) !== $norm($k, $v)) { $a[$k] = $o; $n[$k] = $v; }
        }
        return [$a, $n];
    }

    private function dec($v): string
    {
        return number_format(round((float) $v, 2), 2, '.', '');
    }
}

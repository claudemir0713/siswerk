<?php

namespace App\Services\Financeiro;

use App\Services\Comercial\ComBase;
use App\Services\Comercial\ComPermissao;
use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Auth;

/**
 * Financeiro, Fase 5: Contas a Pagar (fin_pagar e fin_pagar_parcelas).
 *
 * É um ENVELOPE financeiro sobre as obrigações que os módulos de origem já geram: contrato de suprimentos (parcela liberada e
 * retenção liberada), nota de compra (parcelas) e contrato de projeto (etapa lançada). Cada parcela financeira tem a chave do fato
 * gerador (única) e o título do fluxo (fluxo_n, único): não duplica obrigação nem título. Quem decide o valor continua sendo o módulo
 * de origem; aqui se congela o valor_original e se guarda o que as baixas produzem (valor_quitado, total_pago, saldo, situação).
 *
 * O espelho nasce DENTRO da transação do módulo de origem (espelharEmTransacao), depois de o título ser lançado no fluxo: se o espelho
 * falhar, a operação de origem inteira é desfeita, inclusive a compensação do fluxo MyISAM que o módulo já registrou. Onde as tabelas
 * ainda não existem (base não migrada) ou com FIN_PAGAR_ESPELHO=false, não faz nada. As baixas ficam em FinPagarBaixaService.
 *
 * Permissão por ação (fin_pagar_ver, fin_pagar_sync) e por empreendimento; CentroCustoGuarda antes de qualquer escrita; auditoria em
 * com_historicos (entidade FIN_PAGAR).
 */
class FinPagarService extends ComBase
{
    private static $instalada = [];

    /** Contas a Pagar tem permissão própria (menu da tela + ação em com_permissoes); o Comercial não precisa estar liberado. */
    protected function exigir(string $acao): void
    {
        FinPagarPermissao::exigir($acao);
    }


    /** O espelho só roda onde a migration de Contas a Pagar foi aplicada (cache por conexão e banco). */
    public static function instalada($db): bool
    {
        $k = $db->getName() . '|' . $db->getDatabaseName();
        if (!array_key_exists($k, self::$instalada)) {
            self::$instalada[$k] = $db->getSchemaBuilder()->hasTable('fin_pagar_parcelas');
        }
        return self::$instalada[$k];
    }

    public static function esquecerInstalacao(): void
    {
        self::$instalada = [];
    }

    // ------------------------------------------------------------------ espelho (transação do módulo de origem)

    /**
     * Cria ou confere a obrigação e a parcela financeira de um título que o módulo de origem acabou de lançar no fluxo.
     * $ob: origem_tipo, origem_id, fornecedor_cli, descricao. $pa: origem_tipo, origem_chave, ordem, tipo, descricao, vencimento,
     * valor_original, valor_bruto, retencao, fluxo_n, fornecedor_cli, conta_id. Idempotente. Devolve null se não se aplica.
     * Recusa fora de transação, para nunca gravar solto.
     */
    public function espelharEmTransacao($e, array $ob, array $pa, string $origem): ?array
    {
        $db = $this->db();
        if (!config('financeiro.pagar_espelho', true) || !self::instalada($db)) {
            return null;
        }
        if ($db->transactionLevel() < 1) {
            throw new \LogicException('FinPagarService::espelharEmTransacao exige a transação do módulo de origem (' . $origem . ').');
        }
        return $this->espelhar($e, $ob, $pa, $origem);
    }

    /** Cancela a parcela financeira quando o módulo de origem cancela o título (nota cancelada). Não cancela parcela com baixa. */
    public function cancelarEmTransacao($e, string $origemTipo, string $origemChave, string $motivo, string $origem): ?array
    {
        $db = $this->db();
        if (!config('financeiro.pagar_espelho', true) || !self::instalada($db)) {
            return null;
        }
        if ($db->transactionLevel() < 1) {
            throw new \LogicException('FinPagarService::cancelarEmTransacao exige a transação do módulo de origem (' . $origem . ').');
        }
        $p = $db->table('fin_pagar_parcelas')->where('chave', $this->chaveParcela($origemTipo, $origemChave))->lockForUpdate()->first();
        if (!$p || $p->situacao === 'CANCELADA') {
            return ['cancelada' => false];
        }
        if (bccomp($this->dec($p->valor_quitado), '0.00', 2) > 0 || $db->table('fin_baixas_vinculos')->where('parcela_pagar_id', $p->id)->exists()) {
            throw new TerrenoException('A parcela ' . $origemChave . ' já tem baixa registrada no financeiro: estorne a baixa antes de cancelar a origem.');
        }
        $db->table('fin_pagar_parcelas')->where('id', $p->id)->update(['situacao' => 'CANCELADA', 'saldo' => '0.00', 'fluxo_n' => null, 'versao' => (int) $p->versao + 1, 'updated_at' => now()]);
        $this->recalcularObrigacao((int) $p->pagar_id);
        $this->registrar((int) $e->id, 'FIN: PAGAR PARCELA CANCELADA', ['situacao' => $p->situacao, 'fluxo_n' => $p->fluxo_n], ['origem' => $origemChave], $motivo, null, null, 'FIN_PAGAR', (int) $p->pagar_id, 'FIN_PAGAR:' . $origem);
        return ['cancelada' => true, 'parcela_id' => (int) $p->id];
    }

    private function espelhar($e, array $ob, array $pa, string $origem): array
    {
        $db = $this->db();
        $empId = (int) $e->id;
        CentroCustoGuarda::exigir($db, $e, $origem);
        foreach (['origem_tipo', 'origem_id'] as $c) {
            if (empty($ob[$c])) { throw new TerrenoException('Obrigação a pagar sem ' . $c . '.'); }
        }
        foreach (['origem_tipo', 'origem_chave', 'valor_original', 'fluxo_n'] as $c) {
            if (!isset($pa[$c]) || $pa[$c] === '') { throw new TerrenoException('Parcela a pagar sem ' . $c . '.'); }
        }
        $valor = $this->dec($pa['valor_original']);
        if (bccomp($valor, '0.00', 2) <= 0) { throw new TerrenoException('A parcela a pagar ' . $pa['origem_chave'] . ' precisa de valor maior que zero.'); }
        $chaveOb = 'PG:' . $ob['origem_tipo'] . ':' . (int) $ob['origem_id'];
        $h = $db->table('fin_pagar')->where('chave', $chaveOb)->lockForUpdate()->first();
        if ($h && (int) $h->emp_id !== $empId) { throw new TerrenoException('A obrigação ' . $chaveOb . ' pertence a outro empreendimento.'); }
        $criouObrigacao = false;
        if (!$h) {
            $hid = (int) $db->table('fin_pagar')->insertGetId(['emp_id' => $empId, 'origem_tipo' => $ob['origem_tipo'], 'origem_id' => (int) $ob['origem_id'], 'chave' => $chaveOb,
                'fornecedor_cli' => !empty($ob['fornecedor_cli']) ? (int) $ob['fornecedor_cli'] : null, 'descricao' => isset($ob['descricao']) ? mb_substr((string) $ob['descricao'], 0, 200) : null,
                'situacao' => 'ABERTA', 'versao' => 1, 'usuario_id' => Auth::id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $criouObrigacao = true;
        } else {
            $hid = (int) $h->id;
        }
        $chave = $this->chaveParcela($pa['origem_tipo'], (string) $pa['origem_chave']);
        $p = $db->table('fin_pagar_parcelas')->where('chave', $chave)->lockForUpdate()->first();
        $fluxoN = (int) $pa['fluxo_n'];
        if ($p) {
            if ((int) $p->pagar_id !== $hid) { throw new TerrenoException('A parcela ' . $chave . ' já pertence a outra obrigação.'); }
            if (bccomp($this->dec($p->valor_original), $valor, 2) !== 0) {
                throw new TerrenoException('A parcela financeira ' . $chave . ' já existe com valor ' . $this->dec($p->valor_original) . ' e a origem agora informa ' . $valor . '. O valor original é imutável: ajuste pela origem.');
            }
            return ['pagar_id' => $hid, 'parcela_id' => (int) $p->id, 'criada' => false, 'obrigacao_criada' => $criouObrigacao];
        }
        $outra = $db->table('fin_pagar_parcelas')->where('fluxo_n', $fluxoN)->first();
        if ($outra) { throw new TerrenoException('O título ' . $fluxoN . ' do financeiro já está ligado à parcela ' . $outra->chave . ': não pode ser ligado de novo.'); }
        if ($db->getSchemaBuilder()->hasTable('fin_receber_parcelas') && $db->table('fin_receber_parcelas')->where('fluxo_n', $fluxoN)->exists()) {
            throw new TerrenoException('O título ' . $fluxoN . ' do financeiro já é uma parcela a RECEBER: não pode ser também a pagar.');
        }
        $pid = (int) $db->table('fin_pagar_parcelas')->insertGetId(['pagar_id' => $hid, 'origem_tipo' => $pa['origem_tipo'], 'origem_chave' => mb_substr((string) $pa['origem_chave'], 0, 70), 'chave' => $chave,
            'ordem' => (int) ($pa['ordem'] ?? 1), 'tipo' => (string) ($pa['tipo'] ?? 'PARCELA'), 'descricao' => isset($pa['descricao']) ? mb_substr((string) $pa['descricao'], 0, 200) : null,
            'vencimento' => $pa['vencimento'] ?? null, 'valor_original' => $valor, 'valor_devido' => $valor,
            'valor_bruto' => isset($pa['valor_bruto']) ? $this->dec($pa['valor_bruto']) : null, 'retencao' => isset($pa['retencao']) ? $this->dec($pa['retencao']) : null,
            'valor_quitado' => '0.00', 'total_pago' => '0.00', 'saldo' => $valor, 'fluxo_n' => $fluxoN, 'fluxo_n_origem' => $fluxoN,
            'fornecedor_cli' => !empty($pa['fornecedor_cli']) ? (int) $pa['fornecedor_cli'] : null, 'conta_id' => !empty($pa['conta_id']) ? (int) $pa['conta_id'] : null,
            'situacao' => 'ABERTA', 'versao' => 1, 'usuario_id' => Auth::id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
        $this->recalcularObrigacao($hid);
        $this->registrar($empId, 'FIN: PAGAR ESPELHADO', null, ['chave' => $chave, 'valor' => $valor, 'fluxo_n' => $fluxoN, 'obrigacao' => $chaveOb], null, null, null, 'FIN_PAGAR', $hid, 'FIN_PAGAR:' . $origem);
        return ['pagar_id' => $hid, 'parcela_id' => $pid, 'criada' => true, 'obrigacao_criada' => $criouObrigacao];
    }

    // ------------------------------------------------------------------ sincronização do que já existe (sob demanda)

    /**
     * Cria o envelope das obrigações que os módulos de origem JÁ lançaram no fluxo antes desta fase (títulos com fluxo_n). Idempotente:
     * rodar de novo não duplica nada. O que falhar (título já ligado a outra parcela, valor divergente) entra em `falhas`.
     * Não escreve no fluxo nem nas tabelas de origem.
     */
    public function sincronizarEmpreendimento(int $empId): array
    {
        $this->exigir('fin_pagar_sync');
        return $this->tx(function () use ($empId) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            $db = $this->db();
            if (!self::instalada($db)) { throw new TerrenoException('O Contas a Pagar ainda não foi instalado nesta base (migration pendente).'); }
            $itens = $this->origensExistentes($db, $empId);
            $criadas = 0; $existentes = 0; $falhas = [];
            foreach ($itens as $it) {
                try {
                    $r = $this->espelhar($e, $it['ob'], $it['pa'], 'FinPagarService::sincronizarEmpreendimento');
                    $r['criada'] ? $criadas++ : $existentes++;
                } catch (TerrenoException $ex) {
                    $falhas[] = ['chave' => $it['pa']['origem_tipo'] . ':' . $it['pa']['origem_chave'], 'motivo' => implode(' ', $ex->erros())];
                }
            }
            return ['criadas' => $criadas, 'existentes' => $existentes, 'falhas' => $falhas, 'lidas' => count($itens),
                'message' => $criadas . ' parcela(s) a pagar criada(s), ' . $existentes . ' já existiam' . ($falhas ? ', ' . count($falhas) . ' com falha (veja o detalhe)' : '') . '.'];
        });
    }

    /** Lê dos módulos de origem os títulos já lançados. Só leitura. */
    private function origensExistentes($db, int $empId): array
    {
        $out = []; $sb = $db->getSchemaBuilder();
        if ($sb->hasTable('sup_contrato_parcelas')) {
            foreach ($db->table('sup_contrato_parcelas as p')->join('sup_contratos as c', 'c.id', '=', 'p.contrato_id')->where('c.emp_id', $empId)->whereNotNull('p.fluxo_n')->where('p.situacao', '<>', 'CANCELADA')->orderBy('p.id')
                ->get(['p.*', 'c.numero as c_numero', 'c.fornecedor_cli as c_forn', 'c.conta_id as c_conta']) as $p) {
                $out[] = ['ob' => ['origem_tipo' => 'SUP_CONTRATO', 'origem_id' => (int) $p->contrato_id, 'fornecedor_cli' => $p->c_forn, 'descricao' => 'Contrato ' . $p->c_numero],
                    'pa' => ['origem_tipo' => 'SUP_PARCELA', 'origem_chave' => (string) ($p->chave ?: 'SC' . $p->contrato_id . '-' . $p->ordem), 'ordem' => (int) $p->ordem, 'tipo' => 'PARCELA', 'descricao' => $p->descricao, 'vencimento' => $p->vencimento,
                        'valor_original' => $p->valor_liquido !== null ? $p->valor_liquido : $p->valor, 'valor_bruto' => $p->valor, 'retencao' => $p->retencao_valor, 'fluxo_n' => $p->fluxo_n, 'fornecedor_cli' => $p->c_forn, 'conta_id' => $p->c_conta]];
            }
        }
        if ($sb->hasTable('sup_retencoes')) {
            foreach ($db->table('sup_retencoes as r')->join('sup_contratos as c', 'c.id', '=', 'r.contrato_id')->where('r.emp_id', $empId)->where('r.tipo', 'LIBERACAO')->whereNotNull('r.fluxo_n')->orderBy('r.id')
                ->get(['r.*', 'c.numero as c_numero', 'c.fornecedor_cli as c_forn', 'c.conta_id as c_conta']) as $r) {
                $out[] = ['ob' => ['origem_tipo' => 'SUP_CONTRATO', 'origem_id' => (int) $r->contrato_id, 'fornecedor_cli' => $r->c_forn, 'descricao' => 'Contrato ' . $r->c_numero],
                    'pa' => ['origem_tipo' => 'SUP_RETENCAO', 'origem_chave' => (string) $r->chave, 'ordem' => 0, 'tipo' => 'RETENCAO', 'descricao' => 'Liberação de retenção', 'vencimento' => $r->vencimento, 'valor_original' => $r->valor, 'fluxo_n' => $r->fluxo_n,
                        'fornecedor_cli' => $r->c_forn, 'conta_id' => $r->c_conta]];
            }
        }
        if ($sb->hasTable('sup_nota_parcelas')) {
            foreach ($db->table('sup_nota_parcelas as p')->join('sup_notas as n', 'n.id', '=', 'p.nota_id')->where('n.emp_id', $empId)->whereNotNull('p.fluxo_n')->where('p.situacao', '<>', 'CANCELADA')->orderBy('p.id')
                ->get(['p.*', 'n.numero as n_numero', 'n.fornecedor_cli as n_forn', 'n.conta_id as n_conta']) as $p) {
                $out[] = ['ob' => ['origem_tipo' => 'SUP_NOTA', 'origem_id' => (int) $p->nota_id, 'fornecedor_cli' => $p->n_forn, 'descricao' => 'Nota ' . $p->n_numero],
                    'pa' => ['origem_tipo' => 'SUP_NOTA', 'origem_chave' => (string) $p->chave, 'ordem' => (int) $p->ordem, 'tipo' => 'NOTA', 'descricao' => 'Parcela ' . $p->ordem . ' da nota ' . $p->n_numero, 'vencimento' => $p->vencimento, 'valor_original' => $p->valor,
                        'fluxo_n' => $p->fluxo_n, 'fornecedor_cli' => $p->n_forn, 'conta_id' => $p->n_conta]];
            }
        }
        if ($sb->hasTable('prj_contrato_etapas')) {
            foreach ($db->table('prj_contrato_etapas as x')->join('prj_contratos as c', 'c.id', '=', 'x.contrato_id')->where('x.emp_id', $empId)->whereNotNull('x.fluxo_id')->orderBy('x.id')
                ->get(['x.*', 'c.numero as c_numero', 'c.fornecedor_cli as c_forn', 'c.conta_id as c_conta']) as $x) {
                $out[] = ['ob' => ['origem_tipo' => 'PRJ_CONTRATO', 'origem_id' => (int) $x->contrato_id, 'fornecedor_cli' => $c_forn = $x->c_forn, 'descricao' => 'Contrato de projeto ' . $x->c_numero],
                    'pa' => ['origem_tipo' => 'PRJ_ETAPA', 'origem_chave' => 'E' . $x->id, 'ordem' => (int) $x->id, 'tipo' => 'ETAPA', 'descricao' => $x->descricao, 'vencimento' => $x->vencimento, 'valor_original' => $x->valor, 'fluxo_n' => $x->fluxo_id,
                        'fornecedor_cli' => $c_forn, 'conta_id' => $x->c_conta]];
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ consulta

    /** Empreendimentos que o usuário pode consultar, com o total de parcelas a pagar de cada um. */
    public function empreendimentos(): array
    {
        $this->exigir('fin_pagar_ver');
        $db = $this->db();
        $q = $db->table('emp_empreendimentos')->orderBy('id');
        $permitidos = ComPermissao::empreendimentos();
        if ($permitidos !== null) { $q->whereIn('id', $permitidos ?: [0]); }
        $nomes = $q->get(['id', 'codigo', 'nome'])->all();
        $qtd = self::instalada($db) ? $db->table('fin_pagar')->groupBy('emp_id')->pluck(\Illuminate\Support\Facades\DB::raw('count(*)'), 'emp_id')->all() : [];
        return array_map(function ($e) use ($qtd) { return ['id' => (int) $e->id, 'codigo' => $e->codigo, 'nome' => $e->nome, 'obrigacoes' => (int) ($qtd[$e->id] ?? 0)]; }, $nomes);
    }

    /** Contas bancárias para a baixa (cadastro de bancos do financeiro). Só leitura. */
    public function bancos(): array
    {
        $this->exigir('fin_pagar_ver');
        $db = $this->db();
        if (!$db->getSchemaBuilder()->hasTable('bancos')) { return []; }
        return $db->table('bancos')->orderBy('Banco')->get(['Cod', 'Banco'])->map(function ($b) { return ['cod' => (int) $b->Cod, 'nome' => $b->Banco]; })->all();
    }

    /** Lista de parcelas a pagar do empreendimento, com filtros e totais. Só leitura. */
    public function lista(int $empId, array $f = []): array
    {
        $this->exigir('fin_pagar_ver');
        $this->empAcesso($empId);
        $db = $this->db();
        if (!self::instalada($db)) { return ['instalada' => false, 'itens' => [], 'totais' => $this->totaisVazios(), 'message' => 'O Contas a Pagar ainda não foi instalado nesta base.']; }
        $q = $db->table('fin_pagar_parcelas as p')->join('fin_pagar as o', 'o.id', '=', 'p.pagar_id')->where('o.emp_id', $empId);
        if (!empty($f['situacao'])) { $q->where('p.situacao', (string) $f['situacao']); }
        if (!empty($f['origem'])) { $q->where('o.origem_tipo', (string) $f['origem']); }
        if (!empty($f['de'])) { $q->where('p.vencimento', '>=', (string) $f['de']); }
        if (!empty($f['ate'])) { $q->where('p.vencimento', '<=', (string) $f['ate']); }
        if (!empty($f['q'])) { $t = '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $f['q'])) . '%'; $q->where(function ($w) use ($t) { $w->where('p.origem_chave', 'like', $t)->orWhere('o.descricao', 'like', $t)->orWhere('p.descricao', 'like', $t); }); }
        $rows = $q->orderBy('p.vencimento')->orderBy('p.id')->limit(500)->get(['p.*', 'o.origem_tipo as o_tipo', 'o.descricao as o_desc']);
        $forn = [];
        if ($db->getSchemaBuilder()->hasTable('cli')) {
            $forn = $db->table('cli')->whereIn('Cod', $rows->pluck('fornecedor_cli')->filter()->unique()->all() ?: [0])->pluck('Razao', 'Cod')->all();
        }
        $hoje = date('Y-m-d'); $t = $this->totaisVazios();
        $itens = [];
        foreach ($rows as $p) {
            $ativa = !in_array($p->situacao, ['CANCELADA', 'QUITADA'], true);
            $t['parcelas']++;
            $t['devido'] = bcadd($t['devido'], $this->dec($p->valor_devido), 2);
            $t['pago'] = bcadd($t['pago'], $this->dec($p->total_pago), 2);
            if ($ativa) {
                $t['saldo'] = bcadd($t['saldo'], $this->dec($p->saldo), 2);
                if ($p->vencimento && $p->vencimento < $hoje) { $t['vencido'] = bcadd($t['vencido'], $this->dec($p->saldo), 2); }
            }
            $itens[] = ['id' => (int) $p->id, 'pagar_id' => (int) $p->pagar_id, 'origem' => $p->o_tipo, 'obrigacao' => $p->o_desc, 'origem_chave' => $p->origem_chave, 'tipo' => $p->tipo, 'ordem' => (int) $p->ordem, 'descricao' => $p->descricao,
                'vencimento' => $p->vencimento, 'valor_original' => $this->dec($p->valor_original), 'valor_devido' => $this->dec($p->valor_devido), 'valor_quitado' => $this->dec($p->valor_quitado), 'total_pago' => $this->dec($p->total_pago),
                'saldo' => $this->dec($p->saldo), 'situacao' => $p->situacao, 'fluxo_n' => $p->fluxo_n ? (int) $p->fluxo_n : null, 'fornecedor' => $forn[$p->fornecedor_cli] ?? null, 'vencida' => $ativa && $p->vencimento && $p->vencimento < $hoje];
        }
        return ['instalada' => true, 'itens' => $itens, 'totais' => $t, 'limite' => $rows->count() >= 500, 'baixa_efetiva' => (bool) config('financeiro.baixa_efetiva')];
    }

    /** Parcela, baixas (com o título do fluxo de cada uma) e estado atual do título. Só leitura. */
    public function detalhe(int $empId, int $parcelaId): array
    {
        $this->exigir('fin_pagar_ver');
        $this->empAcesso($empId);
        $db = $this->db();
        $p = $db->table('fin_pagar_parcelas as p')->join('fin_pagar as o', 'o.id', '=', 'p.pagar_id')->where('p.id', $parcelaId)->where('o.emp_id', $empId)->first(['p.*', 'o.origem_tipo as o_tipo', 'o.origem_id as o_id', 'o.descricao as o_desc']);
        if (!$p) { throw new TerrenoException('Parcela a pagar não encontrada neste empreendimento.', 404); }
        $vs = $db->table('fin_baixas_vinculos as v')->join('fin_baixas as b', 'b.id', '=', 'v.baixa_id')->where('v.parcela_pagar_id', $parcelaId)->orderBy('v.id')
            ->get(['v.*', 'b.chave', 'b.data_pagamento', 'b.situacao as baixa_situacao', 'b.origem_tipo as baixa_origem', 'b.modo', 'b.conta_banco', 'b.justificativa', 'b.usuario']);
        $ns = array_filter(array_merge([$p->fluxo_n, $p->fluxo_n_origem], $vs->pluck('fluxo_n_pago')->all(), $vs->pluck('fluxo_n_residual')->all()));
        $fl = $db->getSchemaBuilder()->hasTable('fluxo') ? FluxoPonte::de($db)->titulos($ns, ['N', 'Valor', 'ValorPagto', 'DataVenc', 'DataPagto', 'DataConc', 'CodBancoMov', 'Doc'])->all() : [];
        return ['parcela' => $p, 'baixas' => $vs->all(), 'fluxo' => $fl, 'saldo_calculado' => bcsub($this->dec($p->valor_devido), $this->principalAtivo($db, $parcelaId), 2), 'baixa_efetiva' => (bool) config('financeiro.baixa_efetiva')];
    }

    /**
     * Confere as parcelas a pagar contra o fluxo e as baixas. Só leitura. Gravidade ERRO = dado que não fecha; AVISO = diferença esperada
     * enquanto o legado é quem baixa (pago no legado ainda não capturado, conciliação pendente).
     */
    public function conferir(int $empId): array
    {
        $this->exigir('fin_pagar_ver');
        $this->empAcesso($empId);
        $db = $this->db(); $div = [];
        if (!self::instalada($db)) { return ['ok' => true, 'parcelas' => 0, 'divergencias' => [], 'conciliacao' => ['conciliadas' => 0, 'a_conciliar' => 0]]; }
        $ps = $db->table('fin_pagar_parcelas as p')->join('fin_pagar as o', 'o.id', '=', 'p.pagar_id')->where('o.emp_id', $empId)->where('p.situacao', '<>', 'CANCELADA')->orderBy('p.id')->get(['p.*']);
        $ponte = $db->getSchemaBuilder()->hasTable('fluxo') ? FluxoPonte::de($db) : null;
        $fluxos = $ponte ? $ponte->titulos($ps->pluck('fluxo_n')->filter()->all(), ['N', 'Valor', 'ValorPagto', 'DataPagto', 'DataConc', 'Tipo']) : collect();
        foreach ($ps as $p) {
            $pid = (int) $p->id; $ativo = $this->principalAtivo($db, $pid); $tot = $this->totalAtivo($db, $pid);
            if (bccomp($this->dec($p->valor_quitado), $ativo, 2) !== 0 || bccomp($this->dec($p->saldo), bcsub($this->dec($p->valor_devido), $ativo, 2), 2) !== 0) {
                $div[] = ['gravidade' => 'ERRO', 'tipo' => 'SALDO_DIVERGE_BAIXAS', 'parcela_id' => $pid, 'detalhe' => 'Parcela ' . $p->origem_chave . ': quitado ' . $this->dec($p->valor_quitado) . ' e saldo ' . $this->dec($p->saldo) . ' não conferem com as baixas ativas (principal ' . $ativo . ').'];
            }
            if (bccomp($this->dec($p->total_pago), $tot, 2) !== 0) {
                $div[] = ['gravidade' => 'ERRO', 'tipo' => 'TOTAL_PAGO_DIVERGE_BAIXAS', 'parcela_id' => $pid, 'detalhe' => 'Parcela ' . $p->origem_chave . ': total pago ' . $this->dec($p->total_pago) . ' e baixas ativas somam ' . $tot . '.'];
            }
            if (!$ponte || !$p->fluxo_n) { continue; }
            $f = $fluxos->get($p->fluxo_n);
            if (!$f) { $div[] = ['gravidade' => 'ERRO', 'tipo' => 'TITULO_AUSENTE', 'parcela_id' => $pid, 'detalhe' => 'Parcela ' . $p->origem_chave . ': o título ' . $p->fluxo_n . ' não existe mais no financeiro.']; continue; }
            if (in_array($p->situacao, ['ABERTA', 'PARCIAL'], true)) {
                if ($f->DataPagto) { $div[] = ['gravidade' => 'AVISO', 'tipo' => 'PAGO_NO_LEGADO', 'parcela_id' => $pid, 'detalhe' => 'Parcela ' . $p->origem_chave . ': o título ' . $p->fluxo_n . ' foi baixado no financeiro legado e a parcela está em aberto. Rode a captura do legado.']; }
                elseif (abs(abs((float) $f->Valor) - (float) $this->dec($p->saldo)) > 0.011) { $div[] = ['gravidade' => 'ERRO', 'tipo' => 'VALOR_DIVERGE_FLUXO', 'parcela_id' => $pid, 'detalhe' => 'Parcela ' . $p->origem_chave . ': o título ' . $p->fluxo_n . ' vale ' . abs((float) $f->Valor) . ' e o saldo da parcela é ' . $this->dec($p->saldo) . '.']; }
            }
        }
        $concil = ['conciliadas' => 0, 'a_conciliar' => 0];
        foreach ($db->table('fin_baixas_vinculos as v')->join('fin_baixas as b', 'b.id', '=', 'v.baixa_id')->join('fin_pagar_parcelas as p', 'p.id', '=', 'v.parcela_pagar_id')->join('fin_pagar as o', 'o.id', '=', 'p.pagar_id')
            ->where('o.emp_id', $empId)->where('v.ativo', 1)->get(['v.*', 'b.data_pagamento', 'p.origem_chave']) as $v) {
            $f = $ponte && $v->fluxo_n_pago ? $ponte->titulo((int) $v->fluxo_n_pago, ['N', 'ValorPagto', 'DataPagto', 'DataConc']) : null;
            if (!$f) { $div[] = ['gravidade' => 'ERRO', 'tipo' => 'TITULO_PAGO_AUSENTE', 'baixa_id' => (int) $v->baixa_id, 'detalhe' => 'Baixa ' . $v->baixa_id . ' (' . $v->origem_chave . '): o título pago ' . $v->fluxo_n_pago . ' não existe no financeiro.']; continue; }
            if (!$f->DataPagto) { $div[] = ['gravidade' => 'ERRO', 'tipo' => 'BAIXA_SEM_PAGTO_NO_FLUXO', 'baixa_id' => (int) $v->baixa_id, 'detalhe' => 'Baixa ' . $v->baixa_id . ': o título ' . $v->fluxo_n_pago . ' está sem data de pagamento no financeiro (o saldo bancário e a conciliação não veem esta baixa).']; continue; }
            if (abs(abs((float) $f->ValorPagto) - (float) $this->dec($v->valor_total)) > 0.011) { $div[] = ['gravidade' => 'ERRO', 'tipo' => 'VALOR_PAGO_DIVERGE', 'baixa_id' => (int) $v->baixa_id, 'detalhe' => 'Baixa ' . $v->baixa_id . ': o título ' . $v->fluxo_n_pago . ' registra pagamento de ' . abs((float) $f->ValorPagto) . ' e a baixa tem ' . $this->dec($v->valor_total) . '.']; }
            if (substr((string) $f->DataPagto, 0, 10) !== substr((string) $v->data_pagamento, 0, 10)) { $div[] = ['gravidade' => 'AVISO', 'tipo' => 'DATA_PAGTO_DIVERGE', 'baixa_id' => (int) $v->baixa_id, 'detalhe' => 'Baixa ' . $v->baixa_id . ': data da baixa ' . substr((string) $v->data_pagamento, 0, 10) . ' e do financeiro ' . substr((string) $f->DataPagto, 0, 10) . '.']; }
            $f->DataConc ? $concil['conciliadas']++ : $concil['a_conciliar']++;
        }
        $lim = date('Y-m-d H:i:s', time() - 60 * (int) config('financeiro.pendente_minutos', 5));
        foreach ($db->table('fin_baixas')->where('natureza', 'PAGAR')->where('emp_id', $empId)->where('situacao', 'PENDENTE')->get(['id', 'chave', 'created_at']) as $b) {
            $velha = $b->created_at <= $lim;
            $div[] = ['gravidade' => $velha ? 'ERRO' : 'AVISO', 'tipo' => $velha ? 'BAIXA_INTERROMPIDA' : 'BAIXA_EM_ANDAMENTO', 'baixa_id' => (int) $b->id, 'detalhe' => 'Baixa ' . $b->id . ' (' . $b->chave . ') ' . ($velha ? 'ficou PENDENTE: o processo foi interrompido. Rode a recuperação antes de qualquer outra baixa.' : 'está em andamento.')];
        }
        return ['ok' => !array_filter($div, function ($d) { return $d['gravidade'] === 'ERRO'; }), 'parcelas' => $ps->count(), 'divergencias' => $div, 'conciliacao' => $concil];
    }

    // ------------------------------------------------------------------ apoio

    public function recalcularObrigacao(int $pagarId): void
    {
        $db = $this->db();
        $ps = $db->table('fin_pagar_parcelas')->where('pagar_id', $pagarId)->get(['situacao']);
        $vivas = $ps->where('situacao', '<>', 'CANCELADA');
        $sit = $ps->isEmpty() || $vivas->isEmpty() ? ($ps->isEmpty() ? 'ABERTA' : 'CANCELADA') : ($vivas->where('situacao', '<>', 'QUITADA')->isEmpty() ? 'QUITADA' : 'ABERTA');
        $h = $db->table('fin_pagar')->where('id', $pagarId)->first();
        if ($h && $h->situacao !== $sit) {
            $db->table('fin_pagar')->where('id', $pagarId)->update(['situacao' => $sit, 'versao' => (int) $h->versao + 1, 'updated_at' => now()]);
        }
    }

    private function totaisVazios(): array
    {
        return ['parcelas' => 0, 'devido' => '0.00', 'pago' => '0.00', 'saldo' => '0.00', 'vencido' => '0.00'];
    }

    private function chaveParcela(string $tipo, string $chave): string
    {
        $k = 'PP:' . $tipo . ':' . $chave;
        if (strlen($k) > 90) { throw new TerrenoException('Chave da parcela a pagar longa demais (' . $k . ').'); }
        return $k;
    }

    private function principalAtivo($db, int $parcelaId): string
    {
        return $this->dec($db->table('fin_baixas_vinculos')->where('parcela_pagar_id', $parcelaId)->where('ativo', 1)->sum('principal'));
    }

    private function totalAtivo($db, int $parcelaId): string
    {
        return $this->dec($db->table('fin_baixas_vinculos')->where('parcela_pagar_id', $parcelaId)->where('ativo', 1)->sum('valor_total'));
    }

    private function dec($v): string
    {
        return number_format(round((float) $v, 2), 2, '.', '');
    }
}

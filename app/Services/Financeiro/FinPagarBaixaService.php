<?php

namespace App\Services\Financeiro;

use App\Services\Comercial\ComBase;
use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Auth;

/**
 * Financeiro, Fase 5: baixas de CONTAS A PAGAR (fin_baixas e fin_baixas_vinculos, natureza PAGAR).
 *
 * Duas fontes, o mesmo livro:
 *  - captura do legado (modo SOMBRA): traz para o livro o que o financeiro legado já baixou; não escreve no fluxo. Sempre disponível.
 *  - baixa EFETIVA (modo EFETIVA): a baixa total, parcial ou em várias parcelas é gravada no fluxo, no padrão da baixa legada
 *    (DataPagto, ValorPagto, ValorVenc, CodBancoMov; divisão do saldo em nova linha). DESLIGADA por padrão (FIN_BAIXA_EFETIVA).
 *
 * Como o fluxo é MyISAM (sem rollback), a baixa efetiva roda em duas fases:
 *   A) INTENÇÃO, em transação própria e já confirmada: valida tudo e grava a baixa como PENDENTE com o PLANO (imagem anterior de cada
 *      linha do fluxo). Se o processo cair depois, o plano sobrevive.
 *   B) EXECUÇÃO, em uma transação InnoDB: escreve o fluxo (com compensação registrada), os vínculos, as parcelas e confirma a baixa.
 *      Erro: desfaz o InnoDB e o fluxo, e marca FALHOU. Queda do processo: a baixa fica PENDENTE e recuperar() restaura o fluxo pelo plano.
 * Estorno é uma NOVA baixa (tipo ESTORNO) que aponta para a original e segue as mesmas duas fases. Nada é apagado do livro.
 *
 * Regras: idempotente por chave (mesma chave com conteúdo diferente é recusada); principal acumulado nunca passa do devido; uma linha
 * paga do fluxo pertence a um só vínculo ativo; o título precisa estar em aberto e valer o saldo da parcela; respeita a data de
 * fechamento do financeiro (num.DataFechamento); não estorna título já conciliado com o banco nem baixa que o legado fez.
 * Reajuste não validado continua bloqueado: este serviço só trata contas a PAGAR.
 */
class FinPagarBaixaService extends ComBase
{
    /** Gancho de falha para teste e smoke: callable(string $ponto). Só vale em ambiente local ou de teste. */
    public static $falha = null;

    private const COMPONENTES = ['principal', 'correcao', 'juros', 'multa', 'desconto'];

    /** Contas a Pagar tem permissão própria (menu da tela + ação em com_permissoes); o Comercial não precisa estar liberado. */
    protected function exigir(string $acao): void
    {
        FinPagarPermissao::exigir($acao);
    }


    private static function ponto(string $nome): void
    {
        if (self::$falha && app()->environment('local', 'testing')) {
            (self::$falha)($nome);
        }
    }

    // ================================================================== baixa efetiva

    /**
     * Baixa (total, parcial ou em várias parcelas) EFETIVA. $d: chave, data_pagamento (AAAA-MM-DD), conta_banco (bancos.Cod), observacao e
     * itens [{parcela_id, principal, correcao, juros, multa, desconto}].
     */
    public function registrarBaixa(int $empId, array $d): array
    {
        $this->exigir('fin_pagar_baixar');
        $this->exigirEfetiva();
        $chave = $this->chave($d['chave'] ?? '');
        [$data, $conta, $itens] = $this->normalizar($d);
        $obs = $this->txt($d['observacao'] ?? '', 500);
        $hash = hash('sha256', json_encode(['natureza' => 'PAGAR', 'emp' => $empId, 'data' => $data, 'conta' => $conta, 'itens' => array_values($itens)]));

        $a = $this->tx(function () use ($empId, $chave, $hash, $data, $conta, $itens, $obs) { return $this->abrirBaixa($empId, $chave, $hash, $data, $conta, $itens, $obs); });
        if ($a['repetida']) {
            return ['baixa_id' => $a['baixa_id'], 'repetida' => true, 'valor_total' => $a['valor_total'], 'message' => 'Baixa já registrada (' . $a['baixa_id'] . '): nada a alterar.'];
        }
        return $this->executar($empId, (int) $a['baixa_id'], 'registro', function ($desfazer, $e, $b, $plano) use ($empId) { return $this->aplicarBaixa($desfazer, $e, $empId, $b, $plano); });
    }

    /** Fase A da baixa: valida e grava a intenção (PENDENTE + plano) numa transação própria. */
    private function abrirBaixa(int $empId, string $chave, string $hash, string $data, int $conta, array $itens, ?string $obs): array
    {
        $db = $this->db();
        $e = $this->empAcesso($empId, true);
        $this->exigirOperavel($e);
        CentroCustoGuarda::exigir($db, $e, 'FinPagarBaixaService::registrar');
        $this->exigirSemInterrompida($empId);
        $ex = $db->table('fin_baixas')->where('chave', $chave)->lockForUpdate()->first();
        if ($ex) {
            if ($ex->hash !== $hash) { throw new TerrenoException('A chave "' . $chave . '" já foi usada para uma baixa com conteúdo diferente (baixa ' . $ex->id . '). Use outra chave para outra baixa.'); }
            if ($ex->situacao === 'CONFIRMADA') { return ['repetida' => true, 'baixa_id' => (int) $ex->id, 'valor_total' => $this->dec($ex->valor_total)]; }
            if ($ex->situacao === 'PENDENTE') { throw new TerrenoException('A baixa ' . $ex->id . ' está PENDENTE (em andamento ou interrompida): confira e rode a recuperação antes de repetir.', 409); }
            if ($ex->situacao === 'ESTORNADA') { throw new TerrenoException('A chave "' . $chave . '" já foi usada por uma baixa estornada (' . $ex->id . '). Use outra chave para lançar de novo.'); }
        }
        $this->exigirPeriodoAberto($db, $data, 'registrar a baixa');
        $this->exigirBanco($db, $conta);
        [$plano, $soma] = $this->montarPlano($db, $empId, $data, $conta, $itens);
        $linha = $this->linhaBaixa($chave, $hash, 'BAIXA', null, 'MANUAL', 'EFETIVA', $empId, $data, $soma, $obs, 'PENDENTE') + ['plano' => json_encode($plano, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), 'conta_banco' => $conta];
        if ($ex) {   // FALHOU: a mesma chave e o mesmo conteúdo podem ser tentados de novo, na mesma linha
            $db->table('fin_baixas')->where('id', $ex->id)->update(['situacao' => 'PENDENTE', 'plano' => $linha['plano'], 'erro' => null, 'versao' => (int) $ex->versao + 1, 'updated_at' => now(), 'created_at' => now()]);
            return ['repetida' => false, 'baixa_id' => (int) $ex->id];
        }
        return ['repetida' => false, 'baixa_id' => (int) $db->table('fin_baixas')->insertGetId($linha)];
    }

    /** Valida cada parcela contra o fluxo e monta o plano: imagem anterior, colunas a escrever e linha de saldo. Só leitura. */
    private function montarPlano($db, int $empId, string $data, int $conta, array $itens): array
    {
        $ponte = FluxoPonte::de($db);
        $cols = $this->colunasBaixa($db);
        $ps = $db->table('fin_pagar_parcelas')->whereIn('id', array_keys($itens))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $plano = ['itens' => []]; $soma = $this->somaVazia();
        foreach ($itens as $pid => $x) {
            $p = $ps->get($pid);
            $o = $p ? $db->table('fin_pagar')->where('id', $p->pagar_id)->first() : null;
            if (!$p || !$o || (int) $o->emp_id !== $empId) { throw new TerrenoException('Parcela ' . $pid . ' não encontrada neste empreendimento.', 404); }
            if (!in_array($p->situacao, ['ABERTA', 'PARCIAL'], true)) { throw new TerrenoException('A parcela ' . $p->origem_chave . ' está ' . strtolower($p->situacao) . ' e não recebe baixa.'); }
            if (!$p->fluxo_n) { throw new TerrenoException('A parcela ' . $p->origem_chave . ' não tem título no financeiro.'); }
            $ativo = $this->principalAtivo($db, (int) $pid);
            $saldo = bcsub($this->dec($p->valor_devido), $ativo, 2);
            if (bccomp($x['principal'], '0.00', 2) <= 0) { throw new TerrenoException('Parcela ' . $p->origem_chave . ': informe o principal a baixar (maior que zero).'); }
            if (bccomp($x['principal'], $saldo, 2) > 0) { throw new TerrenoException('Parcela ' . $p->origem_chave . ': principal de ' . $x['principal'] . ' maior que o saldo em aberto de ' . $saldo . '.'); }
            if ($db->table('fin_baixas_vinculos')->where('fluxo_n_pago', $p->fluxo_n)->where('ativo', 1)->exists()) { throw new TerrenoException('O título ' . $p->fluxo_n . ' já pertence a outra baixa ativa.'); }
            $f = $ponte->titulo((int) $p->fluxo_n);
            if (!$f) { throw new TerrenoException('O título ' . $p->fluxo_n . ' da parcela ' . $p->origem_chave . ' não existe no financeiro.'); }
            if ($f->DataPagto || ($f->ValorPagto !== null && (float) $f->ValorPagto != 0.0)) { throw new TerrenoException('O título ' . $p->fluxo_n . ' já está baixado no financeiro: rode a captura do legado em vez de baixar de novo.'); }
            if (mb_strtoupper((string) $f->Tipo) !== 'DÉBITO') { throw new TerrenoException('O título ' . $p->fluxo_n . ' não é um débito: a baixa a pagar não se aplica.'); }
            if (abs(abs((float) $f->Valor) - (float) $saldo) > 0.011) { throw new TerrenoException('O título ' . $p->fluxo_n . ' vale ' . abs((float) $f->Valor) . ' no financeiro e o saldo da parcela ' . $p->origem_chave . ' é ' . $saldo . ': confira antes de baixar.'); }
            $total = $this->total($x);
            if (bccomp($total, '0.00', 2) <= 0) { throw new TerrenoException('Parcela ' . $p->origem_chave . ': o valor pago (principal + correção + juros + multa - desconto) precisa ser maior que zero.'); }
            $split = bccomp($x['principal'], $saldo, 2) < 0;
            $campos = ['DataPagto' => $data, 'ValorPagto' => -(float) $total, 'ValorVenc' => -(float) $total, 'DataVencBaixa' => $data, 'CodBancoMov' => $conta];
            if (in_array('valor_correcao', $cols, true)) { $campos['valor_correcao'] = (float) $x['correcao'] > 0 ? (float) $x['correcao'] : null; }
            if (in_array('valor_juros', $cols, true)) { $campos['valor_juros'] = (float) $x['juros'] > 0 ? (float) $x['juros'] : null; }
            if ($split) { $campos['Valor'] = -(float) $x['principal']; }
            $depois = bcsub($saldo, $x['principal'], 2);
            $plano['itens'][] = ['parcela_id' => (int) $pid, 'pagar_id' => (int) $p->pagar_id, 'fluxo_n' => (int) $p->fluxo_n, 'antes' => $this->imagem($f, $cols), 'campos' => $campos,
                'residual' => $split ? -(float) $depois : null, 'tag' => null, 'componentes' => $x, 'total' => $total, 'saldo_antes' => $saldo, 'saldo_depois' => $depois];
            foreach (array_merge(self::COMPONENTES, ['nao_decomposto', 'valor_total']) as $k) { $soma[$k] = bcadd($soma[$k], $k === 'valor_total' ? $total : ($x[$k] ?? '0.00'), 2); }
        }
        return [$plano, $soma];
    }

    /** Fase B da baixa: escreve o fluxo (com compensação), os vínculos e as parcelas. Roda dentro de executar(), em transação. */
    private function aplicarBaixa(callable $desfazer, $e, int $empId, $b, array $plano): array
    {
        $db = $this->db();
        $ponte = FluxoPonte::de($db);
        $cols = $this->colunasBaixa($db);
        $ids = array_column($plano['itens'], 'parcela_id'); sort($ids);
        $ps = $db->table('fin_pagar_parcelas')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $vs = [];
        foreach ($plano['itens'] as $it) {
            $p = $ps->get($it['parcela_id']);
            $f = $ponte->titulo((int) $it['fluxo_n']);
            // entre a intenção e a execução o título não pode ter mudado (alguém baixou ou editou no financeiro legado)
            if (!$p || !$f || (int) $p->fluxo_n !== (int) $it['fluxo_n'] || !$this->imagemIgual($this->imagem($f, $cols), $it['antes'])) {
                throw new TerrenoException('O título ' . $it['fluxo_n'] . ' mudou no financeiro depois que a baixa foi preparada: nada foi gravado. Confira e tente de novo.');
            }
            $tag = $it['residual'] !== null ? 'Saldo da baixa FIN#' . $b->id : null;
            $r = $ponte->baixar('FIN_PAGAR', 'BX:' . $b->id . ':' . $it['fluxo_n'], (int) $it['fluxo_n'], $it['campos'], $it['residual'], $desfazer, $empId, $tag);
            $vs[] = $it + ['residual_n' => $r['residual_n']];
        }
        self::ponto('apos_fluxo');
        foreach ($vs as $it) {
            $p = $ps->get($it['parcela_id']); $c = $it['componentes'];
            $quitado = bcadd($this->dec($p->valor_quitado), $c['principal'], 2);
            $saldo = bcsub($this->dec($p->valor_devido), $quitado, 2);
            $db->table('fin_baixas_vinculos')->insert(['baixa_id' => $b->id, 'parcela_id' => null, 'parcela_pagar_id' => $it['parcela_id'], 'tipo' => 'BAIXA', 'ativo' => 1, 'vinculo_origem_id' => null,
                'principal' => $c['principal'], 'correcao' => $c['correcao'], 'juros' => $c['juros'], 'multa' => $c['multa'], 'desconto' => $c['desconto'], 'nao_decomposto' => '0.00', 'valor_total' => $it['total'],
                'saldo_antes' => $it['saldo_antes'], 'saldo_depois' => $it['saldo_depois'], 'fluxo_n_original' => $it['fluxo_n'], 'fluxo_n_pago' => $it['fluxo_n'], 'fluxo_n_residual' => $it['residual_n'], 'created_at' => now(), 'updated_at' => now()]);
            $db->table('fin_pagar_parcelas')->where('id', $p->id)->update(['valor_quitado' => $quitado, 'total_pago' => bcadd($this->dec($p->total_pago), $it['total'], 2), 'saldo' => $saldo,
                'situacao' => bccomp($saldo, '0.00', 2) === 0 ? 'QUITADA' : 'PARCIAL', 'fluxo_n' => $it['residual_n'] ?: $it['fluxo_n'], 'versao' => (int) $p->versao + 1, 'updated_at' => now()]);
        }
        self::ponto('antes_commit');
        $this->confirmar($db, $b, $plano);
        foreach (array_unique(array_column($plano['itens'], 'pagar_id')) as $pg) { app(FinPagarService::class)->recalcularObrigacao((int) $pg); }
        $parciais = array_values(array_map(function ($i) { return $i['parcela_id']; }, array_filter($plano['itens'], function ($i) { return $i['residual'] !== null; })));
        $this->registrar($empId, 'FIN: BAIXA A PAGAR EFETIVADA', null, ['baixa' => (int) $b->id, 'chave' => $b->chave, 'valor_total' => $this->dec($b->valor_total), 'parcelas' => $ids, 'parciais' => $parciais, 'conta_banco' => (int) $b->conta_banco], $b->justificativa, null, null, 'FIN_BAIXA', (int) $b->id, 'FIN_BAIXA:pagar');
        return ['baixa_id' => (int) $b->id, 'repetida' => false, 'valor_total' => $this->dec($b->valor_total), 'parciais' => $parciais,
            'message' => 'Baixa ' . $b->id . ' efetivada: R$ ' . $this->dec($b->valor_total) . ' em ' . count($ids) . ' parcela(s)' . ($parciais ? ', ' . count($parciais) . ' com saldo em nova linha do financeiro' : '') . '.'];
    }

    // ================================================================== estorno

    /** Estorna uma baixa EFETIVA inteira: devolve o título (e apaga a linha de saldo) e cria uma baixa de ESTORNO. Idempotente. */
    public function estornar(int $empId, int $baixaId, string $justificativa): array
    {
        $this->exigir('fin_pagar_estornar');
        $this->exigirEfetiva();
        $just = $this->txt($justificativa, 500);
        if ($just === null || mb_strlen($just) < 5) { throw new TerrenoException('Informe a justificativa do estorno (mínimo de 5 caracteres).'); }

        $a = $this->tx(function () use ($empId, $baixaId, $just) { return $this->abrirEstorno($empId, $baixaId, $just); });
        if ($a['repetida']) {
            return ['baixa_id' => $baixaId, 'estorno_id' => $a['estorno_id'], 'repetida' => true, 'message' => 'A baixa ' . $baixaId . ' já foi estornada (estorno ' . $a['estorno_id'] . '): nada a alterar.'];
        }
        return $this->executar($empId, (int) $a['estorno_id'], 'estorno', function ($desfazer, $e, $est, $plano) use ($empId) { return $this->aplicarEstorno($desfazer, $e, $empId, $est, $plano); });
    }

    private function abrirEstorno(int $empId, int $baixaId, string $just): array
    {
        $db = $this->db();
        $e = $this->empAcesso($empId, true);
        $this->exigirOperavel($e);
        CentroCustoGuarda::exigir($db, $e, 'FinPagarBaixaService::estornar');
        $this->exigirSemInterrompida($empId);
        $b = $db->table('fin_baixas')->where('id', $baixaId)->where('emp_id', $empId)->where('natureza', 'PAGAR')->lockForUpdate()->first();
        if (!$b) { throw new TerrenoException('Baixa a pagar não encontrada neste empreendimento.', 404); }
        if ($b->tipo !== 'BAIXA') { throw new TerrenoException('Só uma baixa pode ser estornada: este registro já é um estorno.'); }
        $ex = $db->table('fin_baixas')->where('baixa_origem_id', $b->id)->lockForUpdate()->first();
        if ($ex && $ex->situacao === 'CONFIRMADA') { return ['repetida' => true, 'estorno_id' => (int) $ex->id]; }
        if ($ex && $ex->situacao === 'PENDENTE') { throw new TerrenoException('O estorno ' . $ex->id . ' está PENDENTE (em andamento ou interrompido): rode a recuperação antes de repetir.', 409); }
        if ($b->origem_tipo !== 'MANUAL' || $b->modo !== 'EFETIVA') { throw new TerrenoException('A baixa ' . $b->id . ' veio do financeiro legado (captura): estorne-a no financeiro legado, e a captura acompanha.'); }
        if ($b->situacao !== 'CONFIRMADA') { throw new TerrenoException('A baixa ' . $b->id . ' está ' . strtolower($b->situacao) . ' e não pode ser estornada.'); }
        $vs = $db->table('fin_baixas_vinculos')->where('baixa_id', $b->id)->where('ativo', 1)->orderBy('parcela_pagar_id')->lockForUpdate()->get();
        if ($vs->isEmpty()) { throw new TerrenoException('A baixa ' . $b->id . ' não tem vínculo ativo para estornar.'); }
        $orig = json_decode((string) $b->plano, true) ?: ['itens' => []];
        $ponte = FluxoPonte::de($db); $cols = $this->colunasBaixa($db); $itens = []; $soma = $this->somaVazia();
        $fech = $this->fechamento($db);
        foreach ($vs as $v) {
            $ant = null;
            foreach ($orig['itens'] as $i) { if ((int) $i['parcela_id'] === (int) $v->parcela_pagar_id) { $ant = $i; } }
            if (!$ant) { throw new TerrenoException('A baixa ' . $b->id . ' não guarda a imagem anterior do título da parcela ' . $v->parcela_pagar_id . ': o estorno automático não é seguro.'); }
            $f = $ponte->titulo((int) $v->fluxo_n_pago);
            if (!$f || !$f->DataPagto) { throw new TerrenoException('O título ' . $v->fluxo_n_pago . ' não está baixado no financeiro: o estorno automático não se aplica (confira a conferência).'); }
            if ($f->DataConc) { throw new TerrenoException('O título ' . $v->fluxo_n_pago . ' já foi conciliado com o banco em ' . substr((string) $f->DataConc, 0, 10) . ': desfaça a conciliação no financeiro antes de estornar.'); }
            if ($fech && substr((string) $f->DataPagto, 0, 10) <= $fech) { throw new TerrenoException('O período até ' . $this->br($fech) . ' está encerrado no financeiro: reabra o período antes de estornar.'); }
            $res = null;
            if ($v->fluxo_n_residual) {
                $r = $ponte->titulo((int) $v->fluxo_n_residual);
                if (!$r) { throw new TerrenoException('A linha de saldo ' . $v->fluxo_n_residual . ' não existe mais no financeiro: o estorno não pode devolver o saldo ao título.'); }
                if ($r->DataPagto || ($r->ValorPagto !== null && (float) $r->ValorPagto != 0.0) || $r->DataConc) { throw new TerrenoException('A linha de saldo ' . $v->fluxo_n_residual . ' já foi baixada ou conciliada: estorne antes a baixa seguinte.'); }
                if (abs((float) $r->Valor + (float) $this->dec($v->saldo_depois)) > 0.011) { throw new TerrenoException('A linha de saldo ' . $v->fluxo_n_residual . ' foi alterada no financeiro (vale ' . $r->Valor . ', o esperado era -' . $this->dec($v->saldo_depois) . '): confira antes de estornar.'); }
                $res = (array) $r;
            }
            $itens[] = ['parcela_id' => (int) $v->parcela_pagar_id, 'pagar_id' => (int) ($ant['pagar_id'] ?? 0), 'vinculo_id' => (int) $v->id, 'fluxo_n' => (int) $v->fluxo_n_pago, 'baixado' => $this->imagem($f, $cols), 'restaurar' => $ant['antes'],
                'residual_n' => $v->fluxo_n_residual ? (int) $v->fluxo_n_residual : null, 'residual_linha' => $res, 'saldo_residual' => $v->fluxo_n_residual ? -(float) $this->dec($v->saldo_depois) : null,
                'original_n' => (int) $v->fluxo_n_original, 'componentes' => ['principal' => $this->dec($v->principal), 'correcao' => $this->dec($v->correcao), 'juros' => $this->dec($v->juros), 'multa' => $this->dec($v->multa), 'desconto' => $this->dec($v->desconto), 'nao_decomposto' => $this->dec($v->nao_decomposto)], 'total' => $this->dec($v->valor_total)];
            foreach (array_merge(self::COMPONENTES, ['nao_decomposto', 'valor_total']) as $k) { $soma[$k] = bcadd($soma[$k], $this->dec($k === 'valor_total' ? $v->valor_total : $v->$k), 2); }
        }
        $linha = $this->linhaBaixa('ES:' . $b->id, hash('sha256', 'ESTORNO|' . $b->id . '|' . $just), 'ESTORNO', (int) $b->id, $b->origem_tipo, 'EFETIVA', $empId, (string) $b->data_pagamento, $soma, $just, 'PENDENTE')
            + ['plano' => json_encode(['itens' => $itens], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), 'conta_banco' => $b->conta_banco];
        if ($ex) {   // FALHOU: retoma na mesma linha (baixa_origem_id é único)
            $db->table('fin_baixas')->where('id', $ex->id)->update(['situacao' => 'PENDENTE', 'plano' => $linha['plano'], 'erro' => null, 'justificativa' => $just, 'versao' => (int) $ex->versao + 1, 'updated_at' => now(), 'created_at' => now()]);
            return ['repetida' => false, 'estorno_id' => (int) $ex->id];
        }
        return ['repetida' => false, 'estorno_id' => (int) $db->table('fin_baixas')->insertGetId($linha)];
    }

    private function aplicarEstorno(callable $desfazer, $e, int $empId, $est, array $plano): array
    {
        $db = $this->db();
        $ponte = FluxoPonte::de($db);
        $b = $db->table('fin_baixas')->where('id', $est->baixa_origem_id)->lockForUpdate()->first();
        if (!$b || $b->situacao !== 'CONFIRMADA') { throw new TerrenoException('A baixa original deixou de estar confirmada: nada foi estornado.'); }
        $ids = array_column($plano['itens'], 'parcela_id'); sort($ids);
        $ps = $db->table('fin_pagar_parcelas')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $cols = $this->colunasBaixa($db);
        foreach ($plano['itens'] as $it) {
            $f = $ponte->titulo((int) $it['fluxo_n']);
            if (!$f || !$this->imagemIgual($this->imagem($f, $cols), $it['baixado'])) { throw new TerrenoException('O título ' . $it['fluxo_n'] . ' mudou no financeiro depois que o estorno foi preparado: nada foi estornado. Confira e tente de novo.'); }
            $ponte->desbaixar('FIN_PAGAR', 'ES:' . $est->id . ':' . $it['fluxo_n'], (int) $it['fluxo_n'], $it['restaurar'], $it['residual_n'], $it['saldo_residual'], $desfazer, $empId);
        }
        self::ponto('apos_fluxo');
        foreach ($plano['itens'] as $it) {
            $p = $ps->get($it['parcela_id']); $c = $it['componentes'];
            $quitado = bcsub($this->dec($p->valor_quitado), $c['principal'], 2);
            $saldo = bcsub($this->dec($p->valor_devido), $quitado, 2);
            $v = $db->table('fin_baixas_vinculos')->where('id', $it['vinculo_id'])->first();
            $db->table('fin_baixas_vinculos')->insert(['baixa_id' => $est->id, 'parcela_id' => null, 'parcela_pagar_id' => $it['parcela_id'], 'tipo' => 'ESTORNO', 'ativo' => null, 'vinculo_origem_id' => $it['vinculo_id'],
                'principal' => $c['principal'], 'correcao' => $c['correcao'], 'juros' => $c['juros'], 'multa' => $c['multa'], 'desconto' => $c['desconto'], 'nao_decomposto' => $c['nao_decomposto'], 'valor_total' => $it['total'],
                'saldo_antes' => $this->dec($p->saldo), 'saldo_depois' => $saldo, 'fluxo_n_original' => $v->fluxo_n_original, 'fluxo_n_pago' => $v->fluxo_n_pago, 'fluxo_n_residual' => $v->fluxo_n_residual, 'created_at' => now(), 'updated_at' => now()]);
            $db->table('fin_baixas_vinculos')->where('id', $it['vinculo_id'])->update(['ativo' => null, 'updated_at' => now()]);
            $db->table('fin_pagar_parcelas')->where('id', $p->id)->update(['valor_quitado' => $quitado, 'total_pago' => bcsub($this->dec($p->total_pago), $it['total'], 2), 'saldo' => $saldo,
                'situacao' => bccomp($quitado, '0.00', 2) === 0 ? 'ABERTA' : 'PARCIAL', 'fluxo_n' => $it['original_n'], 'versao' => (int) $p->versao + 1, 'updated_at' => now()]);
        }
        self::ponto('antes_commit');
        $db->table('fin_baixas')->where('id', $b->id)->update(['situacao' => 'ESTORNADA', 'versao' => (int) $b->versao + 1, 'updated_at' => now()]);
        $this->confirmar($db, $est, $plano);
        foreach (array_unique(array_column($plano['itens'], 'pagar_id')) as $pg) { if ($pg) { app(FinPagarService::class)->recalcularObrigacao((int) $pg); } }
        $this->registrar($empId, 'FIN: BAIXA A PAGAR ESTORNADA', ['baixa' => (int) $b->id, 'situacao' => 'CONFIRMADA'], ['estorno' => (int) $est->id, 'valor_total' => $this->dec($est->valor_total), 'parcelas' => $ids], $est->justificativa, null, null, 'FIN_BAIXA', (int) $b->id, 'FIN_BAIXA:estorno');
        return ['baixa_id' => (int) $b->id, 'estorno_id' => (int) $est->id, 'repetida' => false,
            'message' => 'Baixa ' . $b->id . ' estornada (estorno ' . $est->id . '): R$ ' . $this->dec($est->valor_total) . ' devolvidos ao saldo das parcelas e o financeiro voltou ao estado anterior.'];
    }

    // ================================================================== execução em duas fases e recuperação

    /**
     * Fase B (transação InnoDB com compensação do fluxo). Erro comum: desfaz tudo e marca a baixa FALHOU. Queda simulada: não faz nada
     * (como um processo que morreu). Compensação que falha: a baixa fica PENDENTE e exige recuperação.
     */
    private function executar(int $empId, int $baixaId, string $quem, callable $aplicar): array
    {
        $db = $this->db();
        $desfazer = []; $aberta = false;
        try {
            $db->beginTransaction(); $aberta = true;
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            CentroCustoGuarda::exigir($db, $e, 'FinPagarBaixaService::' . $quem);
            $b = $db->table('fin_baixas')->where('id', $baixaId)->lockForUpdate()->first();
            if (!$b || $b->situacao !== 'PENDENTE') { throw new TerrenoException('A baixa ' . $baixaId . ' deixou de estar pendente: nada foi gravado.'); }
            $plano = json_decode((string) $b->plano, true);
            $r = $aplicar(function (callable $d) use (&$desfazer) { $desfazer[] = $d; }, $e, $b, $plano);
            $db->commit(); $aberta = false;
            return $r;
        } catch (FinCrashSimulado $c) {
            throw $c;
        } catch (\Throwable $ex) {
            if ($aberta) { try { $db->rollBack(); } catch (\Throwable $i) {} }
            $falhas = [];
            foreach (array_reverse($desfazer) as $d) { try { $d(); } catch (\Throwable $i) { $falhas[] = $i->getMessage(); } }
            $msg = $ex instanceof TerrenoException ? implode(' ', $ex->erros()) : 'Erro inesperado: ' . mb_substr($ex->getMessage(), 0, 200);
            if (!$ex instanceof TerrenoException) { report($ex); }
            if ($falhas) {
                // o fluxo pode ter ficado pela metade: a baixa continua PENDENTE (com o plano) e a recuperação conclui o desfazer
                report(new \RuntimeException('Compensação incompleta da baixa ' . $baixaId . ': ' . implode(' | ', $falhas)));
                $db->table('fin_baixas')->where('id', $baixaId)->update(['erro' => mb_substr('Compensação do fluxo incompleta: ' . implode(' | ', $falhas), 0, 500), 'updated_at' => now()]);
                throw new FinCompensacaoIncompleta('A baixa ' . $baixaId . ' não foi concluída e o desfazer no financeiro ficou incompleto. Ela está PENDENTE: rode a recuperação antes de qualquer outra baixa.', 500);
            }
            $db->table('fin_baixas')->where('id', $baixaId)->where('situacao', 'PENDENTE')->update(['situacao' => 'FALHOU', 'erro' => mb_substr($msg, 0, 500), 'updated_at' => now()]);
            if ($ex instanceof TerrenoException) { throw $ex; }
            throw new TerrenoException('Não foi possível concluir a baixa; nada foi gravado no financeiro. Tente novamente.', 500);
        }
    }

    private function confirmar($db, $b, array $plano): void
    {
        $db->table('fin_baixas')->where('id', $b->id)->update(['situacao' => 'CONFIRMADA', 'confirmada_em' => now(), 'erro' => null, 'versao' => (int) $b->versao + 1, 'updated_at' => now()]);
    }

    /**
     * Recupera baixas (e estornos) PENDENTES interrompidos: compara cada linha do fluxo com a imagem anterior e a posterior do plano e
     * devolve o fluxo ao estado de antes (baixa) ou de depois (estorno). O InnoDB já foi desfeito pelo banco. Linha que não bate com
     * nenhuma das duas imagens não é tocada: vai para `manuais`. $minutos=0 recupera qualquer PENDENTE (uso em teste).
     */
    public function recuperar(int $empId, ?int $minutos = null): array
    {
        $this->exigir('fin_pagar_recuperar');
        $minutos = $minutos ?? (int) config('financeiro.pendente_minutos', 5);
        $lim = date('Y-m-d H:i:s', time() - 60 * $minutos);
        $db = $this->db();
        $pend = $db->table('fin_baixas')->where('natureza', 'PAGAR')->where('emp_id', $empId)->where('situacao', 'PENDENTE')->where('created_at', '<=', $lim)->orderBy('id')->get(['id']);
        $out = ['recuperadas' => 0, 'manuais' => [], 'baixas' => []];
        foreach ($pend as $x) {
            $r = $this->tx(function () use ($empId, $x) { return $this->recuperarUma($empId, (int) $x->id); });
            if ($r['manual']) { $out['manuais'][] = ['baixa_id' => (int) $x->id, 'motivo' => $r['manual']]; continue; }
            $out['recuperadas']++; $out['baixas'][] = (int) $x->id;
        }
        $out['message'] = $out['recuperadas'] . ' baixa(s) pendente(s) recuperada(s)' . ($out['manuais'] ? '; ' . count($out['manuais']) . ' exigem conferência manual (veja o detalhe)' : '') . '.';
        return $out;
    }

    private function recuperarUma(int $empId, int $baixaId): array
    {
        $db = $this->db();
        $e = $this->empAcesso($empId, true);
        CentroCustoGuarda::exigir($db, $e, 'FinPagarBaixaService::recuperar');
        $b = $db->table('fin_baixas')->where('id', $baixaId)->lockForUpdate()->first();
        if (!$b || $b->situacao !== 'PENDENTE') { return ['manual' => null]; }
        $plano = json_decode((string) $b->plano, true) ?: ['itens' => []];
        $cols = $this->colunasBaixa($db);
        $estorno = $b->tipo === 'ESTORNO';
        $acoes = [];
        foreach ($plano['itens'] as $it) {
            $n = (int) $it['fluxo_n'];
            $linha = $db->table('fluxo')->where('N', $n)->lockForUpdate()->first();
            if (!$linha) { return ['manual' => 'o título ' . $n . ' não existe mais no financeiro: confira manualmente.']; }
            $img = $this->imagem($linha, $cols);
            if (!$estorno) {
                // baixa interrompida: o alvo é a imagem anterior; a linha de saldo (se criada) é achada pela marca na Obs
                $antes = $it['antes']; $aplicada = $this->imagemAplicada($img, $it['campos']);
                $tag = 'Saldo da baixa FIN#' . $b->id;
                $res = $it['residual'] !== null ? $db->table('fluxo')->where('Obs', 'like', '%' . $tag)->lockForUpdate()->get() : collect();
                foreach ($res as $r) {
                    if ($r->DataPagto || ($r->ValorPagto !== null && (float) $r->ValorPagto != 0.0) || $r->DataConc) { return ['manual' => 'a linha de saldo ' . $r->N . ' já foi baixada ou conciliada: confira manualmente.']; }
                }
                if (!$this->imagemIgual($img, $antes) && !$aplicada) { return ['manual' => 'o título ' . $n . ' não está nem como antes nem como depois da baixa: confira manualmente.']; }
                $acoes[] = ['restaurar' => $this->imagemIgual($img, $antes) ? null : [$n, $antes], 'apagar' => $res->pluck('N')->all()];
            } else {
                $restaurada = $this->imagemIgual($img, $it['restaurar']); $baixada = $this->imagemIgual($img, $it['baixado']);
                if (!$restaurada && !$baixada) { return ['manual' => 'o título ' . $n . ' não está nem baixado nem restaurado como o plano previa: confira manualmente.']; }
                if (!empty($it['residual_n']) && !empty($it['residual_linha'])) {   // a linha de saldo, se existe, precisa ser a do plano (e nao outra no mesmo N)
                    $rl = $db->table('fluxo')->where('N', (int) $it['residual_n'])->lockForUpdate()->first();
                    if ($rl && abs((float) $rl->Valor - (float) ($it['residual_linha']['Valor'] ?? 0)) > 0.011) { return ['manual' => 'a linha de saldo ' . $it['residual_n'] . ' existe no financeiro com valor diferente do plano: confira manualmente.']; }
                }
                $acoes[] = ['restaurar' => $restaurada ? [$n, $it['baixado']] : null, 'reinserir' => $it['residual_linha'] && !$db->table('fluxo')->where('N', (int) $it['residual_n'])->exists() ? $it['residual_linha'] : null];
            }
        }
        foreach ($acoes as $a) {
            if (!empty($a['restaurar'])) { $db->table('fluxo')->where('N', $a['restaurar'][0])->update($a['restaurar'][1]); }
            foreach ($a['apagar'] ?? [] as $rn) { $db->table('fluxo')->where('N', $rn)->delete(); }
            if (!empty($a['reinserir'])) { $db->table('fluxo')->insert($a['reinserir']); }
        }
        $db->table('fin_baixas')->where('id', $baixaId)->update(['situacao' => 'FALHOU', 'erro' => 'Interrompida; fluxo recuperado pelo plano em ' . date('d/m/Y H:i') . '.', 'versao' => (int) $b->versao + 1, 'updated_at' => now()]);
        $this->registrar($empId, 'FIN: BAIXA A PAGAR RECUPERADA', ['baixa' => $baixaId, 'situacao' => 'PENDENTE'], ['situacao' => 'FALHOU', 'tipo' => $b->tipo], 'Recuperação de baixa interrompida', null, null, 'FIN_BAIXA', $baixaId, 'FIN_BAIXA:recuperacao');
        return ['manual' => null];
    }

    // ================================================================== captura do legado (modo sombra)

    /**
     * Traz para o livro o que o financeiro legado já baixou nas parcelas a pagar (título com DataPagto). Cada parcela roda na SUA transação.
     * Não escreve no fluxo. Linha paga que vale MENOS que o saldo (possível divisão do legado, sem origem comprovada da linha de saldo) e
     * pagamento a menor sem saldo ficam em `divergentes`: não são capturados.
     */
    public function capturarDoLegado(int $empId): array
    {
        $this->exigir('fin_pagar_sync');
        $this->empAcesso($empId);
        $db = $this->db();
        if (!FinPagarService::instalada($db) || !$db->getSchemaBuilder()->hasTable('fluxo')) { throw new TerrenoException('O Contas a Pagar ainda não foi instalado nesta base (migration pendente).'); }
        $ids = $db->table('fin_pagar_parcelas as p')->join('fin_pagar as o', 'o.id', '=', 'p.pagar_id')->where('o.emp_id', $empId)->whereIn('p.situacao', ['ABERTA', 'PARCIAL'])->whereNotNull('p.fluxo_n')->orderBy('p.id')->pluck('p.id')->all();
        $criadas = 0; $divergentes = []; $falhas = []; $baixas = [];
        foreach ($ids as $pid) {
            try {
                $r = $this->tx(function () use ($empId, $pid) { return $this->capturarParcela($empId, (int) $pid); });
            } catch (TerrenoException $ex) {
                $falhas[] = ['parcela_id' => (int) $pid, 'motivo' => implode(' ', $ex->erros())];
                continue;
            }
            if ($r['tipo'] === 'criada') { $criadas++; $baixas[] = $r['baixa_id']; } elseif ($r['tipo'] === 'divergente') { $divergentes[] = $r; }
        }
        return ['criadas' => $criadas, 'divergentes' => $divergentes, 'falhas' => $falhas, 'baixas' => $baixas, 'lidas' => count($ids),
            'message' => $criadas . ' baixa(s) do legado capturada(s) em sombra; ' . count($divergentes) . ' divergente(s); ' . count($falhas) . ' falha(s).'];
    }

    private function capturarParcela(int $empId, int $pid): array
    {
        $db = $this->db();
        $e = $this->empAcesso($empId, true);
        CentroCustoGuarda::exigir($db, $e, 'FinPagarBaixaService::capturarDoLegado');
        $p = $db->table('fin_pagar_parcelas')->where('id', $pid)->lockForUpdate()->first();
        $o = $p ? $db->table('fin_pagar')->where('id', $p->pagar_id)->first() : null;
        if (!$p || !$o || (int) $o->emp_id !== $empId) { throw new TerrenoException('Parcela ' . $pid . ' não pertence ao empreendimento.'); }
        if (!in_array($p->situacao, ['ABERTA', 'PARCIAL'], true) || !$p->fluxo_n) { return ['tipo' => 'ignorada', 'parcela_id' => $pid]; }
        $f = FluxoPonte::de($db)->titulo((int) $p->fluxo_n);
        if (!$f || !$f->DataPagto) { return ['tipo' => 'ignorada', 'parcela_id' => $pid]; }
        $chave = 'BX:LEGADO:PP' . $pid;
        if ($db->table('fin_baixas')->where('chave', $chave)->exists()) { return ['tipo' => 'ignorada', 'parcela_id' => $pid]; }
        $ativo = $this->principalAtivo($db, $pid);
        $saldo = bcsub($this->dec($p->valor_devido), $ativo, 2);
        $valor = $this->dec(abs((float) $f->Valor)); $pago = $this->dec(abs((float) $f->ValorPagto));
        if (bccomp($valor, $saldo, 2) < 0) {
            return ['tipo' => 'divergente', 'parcela_id' => $pid, 'fluxo_n' => (int) $p->fluxo_n, 'motivo' => 'O título ' . $p->fluxo_n . ' baixado vale ' . $valor . ' e o saldo da parcela é ' . $saldo . ': pode ser divisão do legado e a linha de saldo não tem origem comprovada. Não foi capturado.'];
        }
        if (bccomp($pago, $saldo, 2) < 0) {
            return ['tipo' => 'divergente', 'parcela_id' => $pid, 'fluxo_n' => (int) $p->fluxo_n, 'motivo' => 'O título ' . $p->fluxo_n . ' foi pago por ' . $pago . ', menos que o saldo ' . $saldo . ', sem linha de saldo: o legado encerrou o título. Não foi capturado.'];
        }
        $extra = bcsub($pago, $saldo, 2); $sb = $db->getSchemaBuilder();
        $corr = $sb->hasColumn('fluxo', 'valor_correcao') && (float) ($f->valor_correcao ?? 0) > 0 ? $this->dec($f->valor_correcao) : '0.00';
        $jur = $sb->hasColumn('fluxo', 'valor_juros') && (float) ($f->valor_juros ?? 0) > 0 ? $this->dec($f->valor_juros) : '0.00';
        if (bccomp(bcadd($corr, $jur, 2), $extra, 2) > 0) { $corr = '0.00'; $jur = '0.00'; }
        $x = ['principal' => $saldo, 'correcao' => $corr, 'juros' => $jur, 'multa' => '0.00', 'desconto' => '0.00', 'nao_decomposto' => bcsub(bcsub($extra, $corr, 2), $jur, 2)];
        $soma = $this->somaVazia(); foreach (array_merge(self::COMPONENTES, ['nao_decomposto']) as $k) { $soma[$k] = $x[$k]; } $soma['valor_total'] = $pago;
        $bid = (int) $db->table('fin_baixas')->insertGetId($this->linhaBaixa($chave, hash('sha256', $chave . '|' . $pid . '|' . $pago . '|' . substr((string) $f->DataPagto, 0, 10)), 'BAIXA', null, 'LEGADO_FLUXO', 'SOMBRA', $empId, substr((string) $f->DataPagto, 0, 10), $soma, 'Captura da baixa já feita no legado (modo sombra).', 'CONFIRMADA') + ['conta_banco' => $f->CodBancoMov ?: null, 'confirmada_em' => now()]);
        $db->table('fin_baixas_vinculos')->insert(['baixa_id' => $bid, 'parcela_id' => null, 'parcela_pagar_id' => $pid, 'tipo' => 'BAIXA', 'ativo' => 1, 'vinculo_origem_id' => null, 'principal' => $x['principal'], 'correcao' => $corr, 'juros' => $jur, 'multa' => '0.00',
            'desconto' => '0.00', 'nao_decomposto' => $x['nao_decomposto'], 'valor_total' => $pago, 'saldo_antes' => $saldo, 'saldo_depois' => '0.00', 'fluxo_n_original' => (int) $p->fluxo_n, 'fluxo_n_pago' => (int) $p->fluxo_n, 'fluxo_n_residual' => null, 'created_at' => now(), 'updated_at' => now()]);
        $db->table('fin_pagar_parcelas')->where('id', $pid)->update(['valor_quitado' => bcadd($this->dec($p->valor_quitado), $saldo, 2), 'total_pago' => bcadd($this->dec($p->total_pago), $pago, 2), 'saldo' => '0.00', 'situacao' => 'QUITADA', 'versao' => (int) $p->versao + 1, 'updated_at' => now()]);
        app(FinPagarService::class)->recalcularObrigacao((int) $p->pagar_id);
        $this->registrar($empId, 'FIN: BAIXA A PAGAR CAPTURADA (SOMBRA)', null, ['baixa' => $bid, 'parcela' => $p->origem_chave, 'fluxo_n' => (int) $p->fluxo_n, 'valor_total' => $pago], 'Captura da baixa já feita no legado', null, null, 'FIN_BAIXA', $bid, 'FIN_BAIXA:captura');
        return ['tipo' => 'criada', 'parcela_id' => $pid, 'baixa_id' => $bid];
    }

    // ================================================================== apoio

    private function exigirEfetiva(): void
    {
        if (!config('financeiro.baixa_efetiva')) {
            throw new TerrenoException('A baixa efetiva de contas a pagar está desligada (FIN_BAIXA_EFETIVA). Enquanto isso, baixe no financeiro legado e use a captura para acompanhar.');
        }
    }

    private function exigirSemInterrompida(int $empId): void
    {
        $db = $this->db();
        $lim = date('Y-m-d H:i:s', time() - 60 * (int) config('financeiro.pendente_minutos', 5));
        $n = (int) $db->table('fin_baixas')->where('natureza', 'PAGAR')->where('emp_id', $empId)->where('situacao', 'PENDENTE')->where('created_at', '<=', $lim)->count();
        if ($n > 0) { throw new TerrenoException('Há ' . $n . ' baixa(s) PENDENTE(S) interrompida(s) neste empreendimento. Rode a recuperação antes de uma nova baixa ou estorno.', 409); }
    }

    private function exigirPeriodoAberto($db, string $data, string $acao): void
    {
        $f = $this->fechamento($db);
        if ($f && $data <= $f) { throw new TerrenoException('O período até ' . $this->br($f) . ' está encerrado no financeiro: não é permitido ' . $acao . ' em ' . $this->br($data) . '. Reabra o período primeiro.'); }
    }

    private function fechamento($db): ?string
    {
        if (!$db->getSchemaBuilder()->hasTable('num')) { return null; }
        $v = $db->table('num')->value('DataFechamento');
        return $v ? substr((string) $v, 0, 10) : null;
    }

    private function exigirBanco($db, int $conta): void
    {
        if ($conta <= 0) { throw new TerrenoException('Informe a conta bancária da baixa.'); }
        if ($db->getSchemaBuilder()->hasTable('bancos') && !$db->table('bancos')->where('Cod', $conta)->exists()) { throw new TerrenoException('A conta bancária ' . $conta . ' não existe no cadastro de bancos.'); }
    }

    /** @return array{0:string,1:int,2:array} data, conta, itens normalizados por parcela_id */
    private function normalizar(array $d): array
    {
        $data = (string) ($d['data_pagamento'] ?? '');
        if (!$this->dataValida($data)) { throw new TerrenoException('Informe a data do pagamento (AAAA-MM-DD).'); }
        $conta = (int) ($d['conta_banco'] ?? 0);
        $itens = (array) ($d['itens'] ?? []);
        if (!$itens) { throw new TerrenoException('Informe ao menos uma parcela na baixa.'); }
        $norm = [];
        foreach ($itens as $i => $it) {
            $pid = (int) ($it['parcela_id'] ?? 0);
            if ($pid <= 0) { throw new TerrenoException('Item ' . ($i + 1) . ': informe a parcela.'); }
            if (isset($norm[$pid])) { throw new TerrenoException('A parcela ' . $pid . ' aparece mais de uma vez na mesma baixa: some os valores em um só item.'); }
            $x = ['parcela_id' => $pid, 'nao_decomposto' => '0.00'];
            foreach (self::COMPONENTES as $c) {
                $v = $it[$c] ?? 0;
                if (!is_numeric($v) || (float) $v < 0) { throw new TerrenoException('Parcela ' . $pid . ': ' . $c . ' deve ser um valor numérico maior ou igual a zero.'); }
                $x[$c] = $this->dec($v);
            }
            $norm[$pid] = $x;
        }
        ksort($norm);
        return [$data, $conta, $norm];
    }

    private function total(array $x): string
    {
        return bcsub(bcadd(bcadd(bcadd($x['principal'], $x['correcao'], 2), $x['juros'], 2), $x['multa'], 2), $x['desconto'], 2);
    }

    private function somaVazia(): array
    {
        return ['principal' => '0.00', 'correcao' => '0.00', 'juros' => '0.00', 'multa' => '0.00', 'desconto' => '0.00', 'nao_decomposto' => '0.00', 'valor_total' => '0.00'];
    }

    private function colunasBaixa($db): array
    {
        $sb = $db->getSchemaBuilder();
        return array_values(array_filter(FluxoPonte::BAIXA_COLS, function ($c) use ($sb) { return !in_array($c, ['valor_correcao', 'valor_juros'], true) || $sb->hasColumn('fluxo', $c); }));
    }

    /** Colunas de baixa de uma linha do fluxo, normalizadas para comparar (datas AAAA-MM-DD, valores com 2 casas, vazio = null). */
    private function imagem($linha, array $cols): array
    {
        $o = [];
        foreach ($cols as $c) {
            $v = $linha->$c ?? null;
            if ($v === null || $v === '') { $o[$c] = null; continue; }
            $o[$c] = in_array($c, ['DataPagto', 'DataVencBaixa'], true) ? substr((string) $v, 0, 10) : ($c === 'CodBancoMov' ? (int) $v : round((float) $v, 2));
        }
        return $o;
    }

    private function imagemIgual(array $a, array $b): bool
    {
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $c) {
            $x = $a[$c] ?? null; $y = $b[$c] ?? null;
            if ($x === null || $y === null) { if ($x !== $y && !($x === null && $y === null)) { return false; } continue; }
            if (is_numeric($x) && is_numeric($y)) { if (abs((float) $x - (float) $y) > 0.005) { return false; } continue; }
            if ((string) $x !== (string) substr((string) $y, 0, strlen((string) $x))) { return false; }
        }
        return true;
    }

    /** A linha já está com as colunas que a baixa escreveria (baixa aplicada, ainda não confirmada). */
    private function imagemAplicada(array $img, array $campos): bool
    {
        foreach ($campos as $c => $v) {
            $x = $img[$c] ?? null;
            if ($v === null || $x === null) { if ($v !== $x) { return false; } continue; }
            if (is_numeric($v)) { if (abs((float) $x - (float) $v) > 0.005) { return false; } continue; }
            if (substr((string) $x, 0, 10) !== substr((string) $v, 0, 10)) { return false; }
        }
        return true;
    }

    private function linhaBaixa(string $chave, string $hash, string $tipo, ?int $origemId, string $origemTipo, string $modo, int $empId, string $data, array $s, ?string $obs, string $situacao): array
    {
        return ['chave' => $chave, 'hash' => $hash, 'tipo' => $tipo, 'natureza' => 'PAGAR', 'baixa_origem_id' => $origemId, 'modo' => $modo, 'origem_tipo' => $origemTipo, 'emp_id' => $empId, 'data_pagamento' => $data,
            'principal' => $s['principal'], 'correcao' => $s['correcao'], 'juros' => $s['juros'], 'multa' => $s['multa'], 'desconto' => $s['desconto'], 'nao_decomposto' => $s['nao_decomposto'], 'valor_total' => $s['valor_total'],
            'situacao' => $situacao, 'justificativa' => $obs, 'versao' => 1, 'usuario_id' => Auth::id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()];
    }

    private function principalAtivo($db, int $parcelaId): string
    {
        return $this->dec($db->table('fin_baixas_vinculos')->where('parcela_pagar_id', $parcelaId)->where('ativo', 1)->sum('principal'));
    }

    private function chave($c): string
    {
        $c = trim((string) $c);
        if (!preg_match('/^[A-Za-z0-9:._-]{6,70}$/', $c)) { throw new TerrenoException('Informe a chave da operação (6 a 70 caracteres: letras, números e : . _ -). Ela impede gravar a mesma baixa duas vezes.'); }
        return 'BX:' . $c;
    }

    private function br(string $d): string
    {
        return date('d/m/Y', strtotime($d));
    }

    private function dec($v): string
    {
        return number_format(round((float) $v, 2), 2, '.', '');
    }
}

<?php

namespace App\Services\Projetos;

use App\Services\Financeiro\FinPagarService;
use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;

/**
 * Contratacao de projetistas: escolha da proposta, contrato (aprovacao por alcada, assinatura, conclusao, cancelamento),
 * aditivos e etapas de pagamento. A etapa lancada gera a conta a pagar em fluxo (fornecedor em cli, conta, centro de custo do
 * empreendimento), com desfazer em caso de falha, seguindo as convencoes do financeiro.
 */
class PrjContratoService extends PrjBase
{
    private function alcada(float $valor): void
    {
        $lim = PrjPermissao::limite('aprovar');
        if ($lim !== null && $valor > $lim) {
            throw new TerrenoException('O valor (' . $this->brl($valor) . ') excede a sua alçada (' . $this->brl($lim) . ').');
        }
    }

    /** Escolhe a proposta vencedora: cria o contrato em rascunho e descarta as demais da disciplina. */
    public function escolherProposta(int $id, int $propId): int
    {
        $this->exigir('contratar');
        return $this->tx(function () use ($id, $propId) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            $pr = $db->table('prj_propostas')->where('id', $propId)->where('emp_id', $id)->lockForUpdate()->first();
            if (!$pr) {
                throw new TerrenoException('Proposta não encontrada.', 404);
            }
            if (!in_array($pr->situacao, ['Recebida', 'Recomendada'], true)) {
                throw new TerrenoException('Esta proposta já foi ' . mb_strtolower($pr->situacao) . '.');
            }
            if ($db->table('prj_contratos')->where('emp_id', $id)->where('projeto_id', $pr->projeto_id)->whereIn('situacao', ['Rascunho', 'Aprovado', 'Em execução'])->exists()) {
                throw new TerrenoException('Esta disciplina já possui um contrato em andamento.');
            }
            $n = (int) $db->table('prj_contratos')->where('emp_id', $id)->count() + 1;
            $cid = (int) $db->table('prj_contratos')->insertGetId([
                'emp_id' => $id, 'projeto_id' => $pr->projeto_id, 'proposta_id' => $pr->id, 'numero' => 'PJ-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT), 'fornecedor_cli' => $pr->fornecedor_cli, 'valor' => $pr->valor,
                'prazo' => $pr->prazo_dias ? date('Y-m-d', strtotime('+' . (int) $pr->prazo_dias . ' days')) : null, 'situacao' => 'Rascunho', 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $db->table('prj_propostas')->where('id', $pr->id)->update(['situacao' => 'Escolhida', 'updated_at' => now()]);
            $db->table('prj_propostas')->where('projeto_id', $pr->projeto_id)->where('id', '<>', $pr->id)->whereIn('situacao', ['Recebida', 'Recomendada'])->update(['situacao' => 'Descartada', 'updated_at' => now()]);
            $db->table('emp_projetos')->where('id', $pr->projeto_id)->whereIn('fase', ['PLANEJADA'])->update(['fase' => 'A_CONTRATAR', 'updated_at' => now()]);
            $this->registrar($id, 'PROPOSTA ESCOLHIDA', null, ['proposta_id' => $pr->id, 'contrato_id' => $cid, 'valor' => $pr->valor]);
            return $cid;
        });
    }

    public function acaoContrato(int $id, int $cid, string $acao, array $in): void
    {
        $this->exigir($acao === 'aprovar' ? 'aprovar' : 'contratar');
        $just = trim((string) ($in['justificativa'] ?? ''));
        $this->tx(function () use ($id, $cid, $acao, $in, $just) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            $c = $db->table('prj_contratos')->where('id', $cid)->where('emp_id', $id)->lockForUpdate()->first();
            if (!$c) {
                throw new TerrenoException('Contrato não encontrado.', 404);
            }
            $p = $db->table('emp_projetos')->where('id', $c->projeto_id)->first();
            $etapas = $db->table('prj_contrato_etapas')->where('contrato_id', $cid)->get();
            if ($acao === 'aprovar') {
                if ($c->situacao !== 'Rascunho') {
                    throw new TerrenoException('Só um contrato em rascunho pode ser aprovado.');
                }
                $erros = [];
                if (!$db->table('cli')->where('Cod', $c->fornecedor_cli)->exists()) {
                    $erros[] = 'O fornecedor do contrato não existe no cadastro.';
                }
                if (!$c->conta_id || !$db->table('conta')->where('Cod', $c->conta_id)->exists()) {
                    $erros[] = 'Informe a conta do plano de contas dos pagamentos.';
                }
                if (!$etapas->count()) {
                    $erros[] = 'Cadastre as etapas de pagamento do contrato.';
                } else {
                    if (abs((float) $etapas->sum('percentual') - 100) > 0.01) {
                        $erros[] = 'Os percentuais das etapas somam ' . number_format($etapas->sum('percentual'), 2, ',', '.') . '% (devem somar 100%).';
                    }
                    if ($this->centavos($etapas->sum('valor')) !== $this->centavos($c->valor)) {
                        $erros[] = 'As etapas somam ' . $this->brl($etapas->sum('valor')) . ', diferente do valor do contrato (' . $this->brl($c->valor) . ').';
                    }
                }
                if ($erros) {
                    throw new TerrenoException(array_merge(['Não é possível aprovar o contrato:'], $erros));
                }
                $this->alcada((float) $c->valor);
                $db->table('prj_contratos')->where('id', $cid)->update(['situacao' => 'Aprovado', 'aprovado_por' => $this->usuario(), 'aprovado_em' => now(), 'updated_at' => now()]);
                $forn = $db->table('cli')->where('Cod', $c->fornecedor_cli)->value('Razao');
                $db->table('emp_projetos')->where('id', $c->projeto_id)->update(['contrato_id' => $cid, 'cli_cod' => $c->fornecedor_cli, 'responsavel' => $p->responsavel ?: $this->txt($forn, 120),
                    'fase' => in_array($p->fase, ['PLANEJADA', 'A_CONTRATAR'], true) ? 'CONTRATADA' : $p->fase, 'updated_at' => now()]);
                $this->registrar($id, 'CONTRATO APROVADO', ['numero' => $c->numero, 'situacao' => 'Rascunho'], ['situacao' => 'Aprovado', 'valor' => $c->valor], $just ?: null);
                return;
            }
            if ($acao === 'assinar') {
                if ($c->situacao !== 'Aprovado') {
                    throw new TerrenoException('Aprove o contrato antes de registrar a assinatura.');
                }
                $data = $in['data_assinatura'] ?? date('Y-m-d');
                if (!$this->dataValida($data) || $data > date('Y-m-d')) {
                    throw new TerrenoException('Informe a data da assinatura (não pode ser futura).');
                }
                $db->table('prj_contratos')->where('id', $cid)->update(['situacao' => 'Em execução', 'data_assinatura' => $data, 'updated_at' => now()]);
                $db->table('emp_projetos')->where('id', $c->projeto_id)->where('fase', 'CONTRATADA')->update(['fase' => 'EM_EXECUCAO', 'updated_at' => now()]);
                $this->registrar($id, 'CONTRATO ASSINADO', ['situacao' => 'Aprovado'], ['situacao' => 'Em execução', 'data_assinatura' => $data]);
                return;
            }
            if ($acao === 'concluir') {
                if ($c->situacao !== 'Em execução') {
                    throw new TerrenoException('Só um contrato em execução pode ser concluído.');
                }
                $abertas = $etapas->filter(function ($e) { return in_array($e->situacao, ['Prevista', 'Liberada'], true); })->count();
                if ($abertas) {
                    throw new TerrenoException($abertas . ' etapa(s) de pagamento ainda não foram lançadas ou canceladas.');
                }
                $db->table('prj_contratos')->where('id', $cid)->update(['situacao' => 'Concluído', 'updated_at' => now()]);
                $this->registrar($id, 'CONTRATO CONCLUÍDO', ['situacao' => 'Em execução'], ['situacao' => 'Concluído']);
                return;
            }
            if ($acao === 'cancelar') {
                if (mb_strlen($just) < 10) {
                    throw new TerrenoException('Informe a justificativa do cancelamento (mínimo de 10 caracteres).');
                }
                if (in_array($c->situacao, ['Concluído', 'Cancelado'], true)) {
                    throw new TerrenoException('Este contrato já está ' . mb_strtolower($c->situacao) . '.');
                }
                $db->table('prj_contratos')->where('id', $cid)->update(['situacao' => 'Cancelado', 'updated_at' => now()]);
                $db->table('prj_contrato_etapas')->where('contrato_id', $cid)->whereIn('situacao', ['Prevista', 'Liberada'])->update(['situacao' => 'Cancelada', 'updated_at' => now()]);
                $db->table('emp_projetos')->where('id', $c->projeto_id)->where('contrato_id', $cid)->update(['contrato_id' => null, 'updated_at' => now()]);
                $this->registrar($id, 'CONTRATO CANCELADO', ['situacao' => $c->situacao], ['situacao' => 'Cancelado'], $just);
                return;
            }
            throw new TerrenoException('Ação inválida.');
        });
    }

    public function decidirAditivo(int $id, int $aid, string $decisao, ?string $just): void
    {
        $this->exigir('aprovar');
        if (!in_array($decisao, ['aprovar', 'recusar'], true)) {
            throw new TerrenoException('Decisão inválida.');
        }
        if ($decisao === 'recusar' && mb_strlen(trim((string) $just)) < 10) {
            throw new TerrenoException('Informe o motivo da recusa (mínimo de 10 caracteres).');
        }
        $this->tx(function () use ($id, $aid, $decisao, $just) {
            $db = $this->db();
            $e = $this->empAcesso($id, true);
            $this->exigirNaoCancelado($e);
            $a = $db->table('prj_aditivos')->where('id', $aid)->where('emp_id', $id)->lockForUpdate()->first();
            if (!$a) {
                throw new TerrenoException('Aditivo não encontrado.', 404);
            }
            if ($a->situacao !== 'Proposto') {
                throw new TerrenoException('Este aditivo já foi decidido.');
            }
            $c = $db->table('prj_contratos')->where('id', $a->contrato_id)->first();
            if ($decisao === 'recusar') {
                $db->table('prj_aditivos')->where('id', $aid)->update(['situacao' => 'Recusado', 'aprovado_por' => $this->usuario(), 'aprovado_em' => now(), 'updated_at' => now()]);
                $this->registrar($id, 'ADITIVO RECUSADO', ['contrato' => $c->numero, 'valor' => $a->valor], null, trim($just));
                return;
            }
            if (!in_array($c->situacao, ['Aprovado', 'Em execução'], true)) {
                throw new TerrenoException('O aditivo só vale para contrato aprovado ou em execução.');
            }
            if ((float) $a->valor > 0) { // o acréscimo vira uma etapa de pagamento: exige centro de custo válido antes de gerá-la
                CentroCustoGuarda::exigir($db, $e, 'PrjContratoService::decidirAditivo(aprovar)');
            }
            $this->alcada(abs((float) $a->valor));
            $db->table('prj_aditivos')->where('id', $aid)->update(['situacao' => 'Aprovado', 'aprovado_por' => $this->usuario(), 'aprovado_em' => now(), 'updated_at' => now()]);
            if ((int) $a->prazo_dias !== 0 && $c->prazo) {
                $db->table('prj_contratos')->where('id', $c->id)->update(['prazo' => date('Y-m-d', strtotime($c->prazo . ' ' . ((int) $a->prazo_dias >= 0 ? '+' : '') . (int) $a->prazo_dias . ' days')), 'updated_at' => now()]);
            }
            if ((float) $a->valor > 0) { // o acrescimo vira uma etapa de pagamento propria
                $db->table('prj_contrato_etapas')->insert(['emp_id' => $id, 'contrato_id' => $c->id, 'descricao' => mb_substr('Aditivo: ' . $a->descricao, 0, 120), 'percentual' => 0, 'valor' => $a->valor, 'situacao' => 'Prevista', 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->registrar($id, 'ADITIVO APROVADO', ['contrato' => $c->numero], ['valor' => $a->valor, 'prazo_dias' => $a->prazo_dias], $just ? trim($just) : null);
        });
    }

    public function acaoEtapa(int $id, int $eid, string $acao, array $in): void
    {
        $this->exigir('contratar');
        $this->tx(function ($desfazer) use ($id, $eid, $acao, $in) {
            $db = $this->db();
            $e = $this->empAcesso($id, true);
            $this->exigirNaoCancelado($e);
            $x = $db->table('prj_contrato_etapas')->where('id', $eid)->where('emp_id', $id)->lockForUpdate()->first();
            if (!$x) {
                throw new TerrenoException('Etapa não encontrada.', 404);
            }
            $c = $db->table('prj_contratos')->where('id', $x->contrato_id)->first();
            if ($acao === 'liberar') {
                if ($x->situacao !== 'Prevista') {
                    throw new TerrenoException('Só uma etapa prevista pode ser liberada.');
                }
                if (!in_array($c->situacao, ['Aprovado', 'Em execução'], true)) {
                    throw new TerrenoException('Aprove o contrato antes de liberar pagamentos.');
                }
                if ($x->versao_id && $db->table('emp_projeto_versoes')->where('id', $x->versao_id)->value('status') !== 'Aprovada') {
                    throw new TerrenoException('A entrega vinculada a esta etapa ainda não foi aprovada.');
                }
                $db->table('prj_contrato_etapas')->where('id', $eid)->update(['situacao' => 'Liberada', 'updated_at' => now()]);
                $this->registrar($id, 'ETAPA DE PAGAMENTO LIBERADA', null, ['contrato' => $c->numero, 'etapa' => $x->descricao, 'valor' => $x->valor]);
                return;
            }
            if ($acao === 'lancar') {
                if ($x->situacao !== 'Liberada') {
                    throw new TerrenoException('Libere a etapa antes de lançá-la no financeiro.');
                }
                CentroCustoGuarda::exigir($db, $e, 'PrjContratoService::acaoEtapa(lancar)');
                if (!$c->conta_id) {
                    throw new TerrenoException('O contrato não tem conta do plano de contas definida.');
                }
                $venc = $in['vencimento'] ?? $x->vencimento;
                if (!$venc || !$this->dataValida($venc)) {
                    throw new TerrenoException('Informe o vencimento do pagamento.');
                }
                $seq = (int) $db->table('prj_contrato_etapas')->where('contrato_id', $c->id)->whereNotNull('fluxo_id')->count() + 1;
                $p = $db->table('emp_projetos')->where('id', $c->projeto_id)->first();
                $fid = FluxoPonte::de($db)->lancar('PRJ_ETAPA', 'E' . $eid, [
                    'Dpl' => 'PJ' . str_pad((string) $c->id, 5, '0', STR_PAD_LEFT) . '/' . str_pad((string) $seq, 2, '0', STR_PAD_LEFT),
                    'Fornecedor' => (int) $c->fornecedor_cli, 'Desp' => (int) $c->conta_id, 'Valor' => -$x->valor, 'DataCom' => date('Y-m-d'), 'DataVenc' => $venc, 'DataVencBaixa' => $venc, 'ValorVenc' => -$x->valor,
                    'CodCa' => (int) $e->ca_cod, 'Obs' => mb_substr('Projeto ' . $p->disciplina . ' ' . $c->numero . ' - ' . $x->descricao, 0, 199), 'Lanc' => 'CONTA', 'Tipo' => 'DÉBITO', 'Doc' => 'Em Aberto', 'NF' => (int) $c->id,
                ], $desfazer, (int) $id);
                $db->table('prj_contrato_etapas')->where('id', $eid)->update(['situacao' => 'Lançada', 'fluxo_id' => $fid, 'vencimento' => $venc, 'updated_at' => now()]);
                // Contas a Pagar: espelha a etapa lançada na mesma transação (falha do espelho desfaz o lançamento, inclusive o título do fluxo)
                app(FinPagarService::class)->espelharEmTransacao($e, ['origem_tipo' => 'PRJ_CONTRATO', 'origem_id' => (int) $c->id, 'fornecedor_cli' => (int) $c->fornecedor_cli, 'descricao' => 'Contrato de projeto ' . $c->numero],
                    ['origem_tipo' => 'PRJ_ETAPA', 'origem_chave' => 'E' . $eid, 'ordem' => $seq, 'tipo' => 'ETAPA', 'descricao' => $x->descricao, 'vencimento' => $venc, 'valor_original' => $x->valor, 'fluxo_n' => $fid,
                        'fornecedor_cli' => (int) $c->fornecedor_cli, 'conta_id' => (int) $c->conta_id], 'PrjContratoService::acaoEtapa(lancar)');
                $this->registrar($id, 'ETAPA LANÇADA NO FINANCEIRO', null, ['contrato' => $c->numero, 'etapa' => $x->descricao, 'fluxo_id' => $fid, 'valor' => $x->valor, 'vencimento' => $venc]);
                return;
            }
            if ($acao === 'cancelar') {
                if ($x->situacao === 'Lançada') {
                    throw new TerrenoException('Esta etapa já foi lançada no financeiro; cancele o lançamento por lá.');
                }
                $db->table('prj_contrato_etapas')->where('id', $eid)->update(['situacao' => 'Cancelada', 'updated_at' => now()]);
                $this->registrar($id, 'ETAPA DE PAGAMENTO CANCELADA', ['situacao' => $x->situacao], ['situacao' => 'Cancelada']);
                return;
            }
            throw new TerrenoException('Ação inválida.');
        });
    }
}

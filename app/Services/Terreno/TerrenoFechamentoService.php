<?php

namespace App\Services\Terreno;

use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Integracao\FluxoPonte;
use Illuminate\Support\Facades\Schema;

/**
 * Contrato, assinatura, cronograma de pagamentos, escritura/registro/imissao, conclusao (ativo Terreno + contas a
 * pagar em fluxo) e conversao em empreendimento (ca).
 *
 * fluxo e ca sao MyISAM (sem rollback): o que vai para elas e desfeito por compensacao, na ordem inversa.
 */
class TerrenoFechamentoService extends TerrenoBase
{
    const MAX_PAGAMENTOS = 99;

    /* ------------------------------------------------------------ contrato */

    private function contrato(int $id, bool $lock = false)
    {
        $q = $this->db()->table('terreno_contratos')->where('oportunidade_id', $id);
        $c = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$c) {
            throw new TerrenoException('O contrato é criado ao avançar da Negociação para o Contrato.');
        }
        return $c;
    }

    public function salvarContrato(int $id, array $in): void
    {
        $this->exigir('contratar');
        $this->tx(function () use ($id, $in) {
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['CONTRATO']);
            $c = $this->contrato($id, true);
            if ($c->status === 'ASSINADO') {
                throw new TerrenoException('O contrato assinado não pode ser alterado.');
            }
            $dados = ['condicoes_suspensivas' => $this->txt($in['condicoes_suspensivas'] ?? null, 5000), 'clausulas_revisadas' => $this->txt($in['clausulas_revisadas'] ?? null, 5000)];
            [$ant, $novo] = $this->diff($c, $dados);
            if (!$novo) {
                return;
            }
            $this->db()->table('terreno_contratos')->where('id', $c->id)->update($dados + ['usuario' => $this->usuario(), 'updated_at' => now()]);
            $this->registrar($id, 'CONTRATO ALTERADO', $ant, $novo);
        });
    }

    public function enviarAssinatura(int $id): void
    {
        $this->exigir('contratar');
        $this->tx(function () use ($id) {
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['CONTRATO']);
            $c = $this->contrato($id, true);
            if ($c->status !== 'MINUTA') {
                throw new TerrenoException('O contrato já foi enviado para assinatura.');
            }
            if (!$c->clausulas_revisadas || mb_strlen(trim($c->clausulas_revisadas)) < 10) {
                throw new TerrenoException('Registre a revisão jurídica das cláusulas (imissão na posse, tributos, condições suspensivas) antes de enviar para assinatura.');
            }
            $this->db()->table('terreno_contratos')->where('id', $c->id)->update(['status' => 'EM_ASSINATURA', 'enviado_assinatura_em' => now(), 'updated_at' => now()]);
            $this->registrar($id, 'CONTRATO ENVIADO PARA ASSINATURA', ['status' => 'MINUTA'], ['status' => 'EM_ASSINATURA']);
        });
    }

    /** Marca (ou desfaz) a assinatura do contrato; vale a partir de qualquer situacao e tambem na etapa de Fechamento (kanban). */
    public function registrarAssinatura(int $id, string $data, bool $desfazer = false): void
    {
        $this->exigir('contratar');
        if (!$desfazer && (!$this->dataValida($data) || $data > date('Y-m-d'))) {
            throw new TerrenoException('Informe a data da assinatura (não pode ser futura).');
        }
        $this->tx(function () use ($id, $data, $desfazer) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['CONTRATO', 'FECHAMENTO']);
            $c = $db->table('terreno_contratos')->where('oportunidade_id', $id)->lockForUpdate()->first();
            if ($desfazer) {
                if (!$c || $c->status !== 'ASSINADO') {
                    return;
                }
                $db->table('terreno_contratos')->where('id', $c->id)->update(['status' => 'EM_ASSINATURA', 'data_assinatura' => null, 'updated_at' => now()]);
                $this->registrar($id, 'ASSINATURA DO CONTRATO DESFEITA', ['status' => 'ASSINADO'], ['status' => 'EM_ASSINATURA']);
                return;
            }
            if (!$c) { // avanco sem proposta aceita: cria o registro do contrato com o valor pedido
                $db->table('terreno_contratos')->insert(['oportunidade_id' => $id, 'valor' => (float) $o->valor_pedido, 'status' => 'ASSINADO', 'data_assinatura' => $data, 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
                $this->registrar($id, 'CONTRATO ASSINADO', null, ['status' => 'ASSINADO', 'data_assinatura' => $data]);
                return;
            }
            if ($c->status === 'ASSINADO') {
                return;
            }
            $db->table('terreno_contratos')->where('id', $c->id)->update(['status' => 'ASSINADO', 'data_assinatura' => $data, 'updated_at' => now()]);
            $this->registrar($id, 'CONTRATO ASSINADO', ['status' => $c->status], ['status' => 'ASSINADO', 'data_assinatura' => $data]);
        });
    }

    /* ------------------------------------------------------------ pagamentos */

    private function somaPreco(int $id, int $exceto = 0): int
    {
        return $this->centavos($this->db()->table('terreno_pagamentos')->where('oportunidade_id', $id)->whereIn('tipo', config('terreno.tipos_preco'))
            ->where('status', '<>', 'CANCELADO')->when($exceto, function ($q) use ($exceto) { $q->where('id', '<>', $exceto); })->sum('valor'));
    }

    public function salvarPagamento(int $id, array $in): void
    {
        $this->exigir('contratar');
        $this->tx(function () use ($id, $in) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['CONTRATO', 'FECHAMENTO']);
            $c = $this->contrato($id);
            $pid = !empty($in['id']) ? (int) $in['id'] : null;
            if ($pid) {
                $p = $db->table('terreno_pagamentos')->where('id', $pid)->where('oportunidade_id', $id)->first();
                if (!$p) {
                    throw new TerrenoException('Pagamento não encontrado.', 404);
                }
                if ($p->status !== 'PLANEJADO') {
                    throw new TerrenoException('Pagamento já gerado no financeiro não pode ser alterado aqui.');
                }
            } elseif ($db->table('terreno_pagamentos')->where('oportunidade_id', $id)->count() >= self::MAX_PAGAMENTOS) {
                throw new TerrenoException('Limite de ' . self::MAX_PAGAMENTOS . ' lançamentos por oportunidade.');
            }
            $tipo = (string) ($in['tipo'] ?? '');
            $valor = round($this->num($in['valor'] ?? 0), 2);
            $venc = (string) ($in['vencimento'] ?? '');
            $erros = [];
            if (!in_array($tipo, config('terreno.tipos_pagamento'), true)) {
                $erros[] = 'Selecione o tipo do pagamento.';
            }
            if ($valor <= 0) {
                $erros[] = 'Informe um valor maior que zero.';
            }
            if (!$this->dataValida($venc)) {
                $erros[] = 'Informe o vencimento.';
            }
            if (!$erros && in_array($tipo, config('terreno.tipos_preco'), true) && $this->somaPreco($id, (int) $pid) + $this->centavos($valor) > $this->centavos($c->valor - $c->permuta)) {
                $erros[] = 'Sinal + parcelas não podem ultrapassar a parte em dinheiro do contrato (' . $this->brl($c->valor - $c->permuta) . ').';
            }
            if ($erros) {
                throw new TerrenoException($erros);
            }
            $dados = ['tipo' => $tipo, 'descricao' => $this->txt($in['descricao'] ?? null, 160), 'valor' => $valor, 'vencimento' => $venc];
            if ($pid) {
                $db->table('terreno_pagamentos')->where('id', $pid)->update($dados + ['updated_at' => now()]);
                $this->registrar($id, 'PAGAMENTO ALTERADO', (array) $p, $dados);
            } else {
                $novo = $db->table('terreno_pagamentos')->insertGetId($dados + ['oportunidade_id' => $id, 'status' => 'PLANEJADO', 'created_at' => now(), 'updated_at' => now()]);
                $this->registrar($id, 'PAGAMENTO PLANEJADO', null, $dados + ['id' => $novo]);
            }
        });
    }

    public function removerPagamento(int $id, int $pid): void
    {
        $this->exigir('contratar');
        $this->tx(function () use ($id, $pid) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['CONTRATO', 'FECHAMENTO']);
            $p = $db->table('terreno_pagamentos')->where('id', $pid)->where('oportunidade_id', $id)->first();
            if (!$p) {
                throw new TerrenoException('Pagamento não encontrado.', 404);
            }
            if ($p->status !== 'PLANEJADO') {
                throw new TerrenoException('Pagamento já gerado no financeiro não pode ser removido aqui.');
            }
            $db->table('terreno_pagamentos')->where('id', $pid)->delete();
            $this->registrar($id, 'PAGAMENTO REMOVIDO', (array) $p);
        });
    }

    /** Monta sinal + parcelas a partir do contrato (substitui apenas o que ainda esta PLANEJADO). */
    public function gerarCronograma(int $id, string $primeiroVencimento): void
    {
        $this->exigir('contratar');
        if (!$this->dataValida($primeiroVencimento)) {
            throw new TerrenoException('Informe o vencimento do sinal/primeira parcela.');
        }
        $this->tx(function () use ($id, $primeiroVencimento) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['CONTRATO']);
            $c = $this->contrato($id);
            $db->table('terreno_pagamentos')->where('oportunidade_id', $id)->where('status', 'PLANEJADO')->whereIn('tipo', config('terreno.tipos_preco'))->delete();
            $total = $this->centavos($c->valor - $c->permuta);   // a permuta e paga em apartamentos, sem lancamento
            $ent = $this->centavos($c->entrada);
            $saldo = $total - $ent;
            $criados = [];
            $ins = function ($tipo, $desc, $cent, $venc) use ($db, $id, &$criados) {
                $criados[] = ['tipo' => $tipo, 'valor' => $cent / 100, 'vencimento' => $venc];
                $db->table('terreno_pagamentos')->insert(['oportunidade_id' => $id, 'tipo' => $tipo, 'descricao' => $desc, 'valor' => $cent / 100, 'vencimento' => $venc, 'status' => 'PLANEJADO', 'created_at' => now(), 'updated_at' => now()]);
            };
            if ($ent > 0) {
                $ins('SINAL', 'Sinal/entrada', $ent, $primeiroVencimento);
            }
            if ($saldo > 0) {
                $n = max(1, (int) $c->parcelas);
                $base = intdiv($saldo, $n);
                for ($i = 1; $i <= $n; $i++) {
                    $cent = $i === $n ? $saldo - $base * ($n - 1) : $base;
                    $ins('PARCELA', 'Parcela ' . $i . '/' . $n, $cent, date('Y-m-d', strtotime($primeiroVencimento . ' +' . ($ent > 0 ? $i : $i - 1) . ' month')));
                }
            }
            $this->registrar($id, 'CRONOGRAMA GERADO', null, ['itens' => $criados]);
        });
    }

    /* ------------------------------------------------------------ fechamento */

    public function salvarFechamento(int $id, array $in): void
    {
        $this->exigir('fechar');
        $this->tx(function () use ($id, $in) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['FECHAMENTO']);
            $f = $db->table('terreno_fechamento')->where('oportunidade_id', $id)->first();
            $dados = [];
            foreach (['escritura_data', 'registro_data', 'imissao_data'] as $k) {
                $v = $in[$k] ?? null;
                if ($v && !$this->dataValida($v)) {
                    throw new TerrenoException('Data inválida em ' . str_replace('_', ' ', $k) . '.');
                }
                $dados[$k] = $v ?: null;
            }
            if (($dados['registro_data'] && !$dados['escritura_data']) || ($dados['imissao_data'] && !$dados['registro_data'])) {
                throw new TerrenoException('Respeite a ordem: escritura → registro → imissão na posse.');
            }
            if (($dados['escritura_data'] && $dados['registro_data'] && $dados['registro_data'] < $dados['escritura_data'])
                || ($dados['registro_data'] && $dados['imissao_data'] && $dados['imissao_data'] < $dados['registro_data'])) {
                throw new TerrenoException('As datas devem seguir a ordem: escritura ≤ registro ≤ imissão na posse.');
            }
            $dados += [
                'escritura_tabelionato' => $this->txt($in['escritura_tabelionato'] ?? null, 120), 'escritura_livro_folha' => $this->txt($in['escritura_livro_folha'] ?? null, 60),
                'registro_matricula' => $this->txt($in['registro_matricula'] ?? null, 60), 'registro_protocolo' => $this->txt($in['registro_protocolo'] ?? null, 60),
                'observacao' => $this->txt($in['observacao'] ?? null, 255),
            ];
            [$ant, $novo] = $this->diff($f, $dados);
            if (!$novo) {
                return;
            }
            $db->table('terreno_fechamento')->where('oportunidade_id', $id)->update($dados + ['usuario' => $this->usuario(), 'updated_at' => now()]);
            $this->registrar($id, 'FECHAMENTO ATUALIZADO', $ant, $novo);
        });
    }

    /** Lançamentos de aquisição que o centro de custo JÁ tem no financeiro (somente leitura): quantidade e valor. */
    public function lancamentosAquisicao(int $caCod): array
    {
        if ($caCod <= 0) {
            return ['n' => 0, 'v' => 0.0];
        }
        $r = $this->db()->table('fluxo')->where('CodCa', $caCod)->whereIn('Desp', array_map('intval', (array) config('terreno.regularizacao.contas_aquisicao')))
            ->selectRaw('count(*) as n, coalesce(sum(abs(Valor)), 0) as v')->first();
        return ['n' => (int) ($r->n ?? 0), 'v' => round((float) ($r->v ?? 0), 2)];
    }

    /**
     * Terreno ligado a um centro de custo que já tem os lançamentos da aquisição no financeiro: a conclusão NÃO pode gerar outros (duplicaria o custo).
     * Antes de concluir: o centro já tem lançamentos de aquisição. Depois de concluída: nenhum pagamento foi gerado no fluxo.
     */
    public function semGeracaoNoFluxo($o): bool
    {
        if (empty($o->ca_cod) || (($o->modalidade ?? 'NOVA') === 'EXISTENTE')) {
            return false;
        }
        if ($o->status === 'CONCLUIDA') {
            return !$this->db()->table('terreno_pagamentos')->where('oportunidade_id', $o->id)->whereNotNull('fluxo_id')->exists();
        }
        return $this->lancamentosAquisicao((int) $o->ca_cod)['n'] > 0;
    }

    public function pendenciasConclusao(int $id, $o = null): array
    {
        $db = $this->db();
        $o = $o ?: $this->opp($id);
        $p = [];
        $sem = $this->semGeracaoNoFluxo($o);   // vinculado ao legado: não gera contas a pagar, então não exige pagamentos planejados nem proprietário no cadastro de fornecedores
        $f = $db->table('terreno_fechamento')->where('oportunidade_id', $id)->first();
        foreach (['escritura_data' => 'Informe a data da escritura.', 'registro_data' => 'Informe a data do registro em cartório.', 'imissao_data' => 'Informe a data da imissão na posse.'] as $k => $msg) {
            if (!$f || !$f->$k) {
                $p[] = $msg;
            }
        }
        if ($f && !$f->registro_matricula) {
            $p[] = 'Informe a matrícula resultante do registro.';
        }
        foreach ($db->table('terreno_documentos')->where('oportunidade_id', $id)->where('bloqueador', 1)->get() as $d) {
            if (!in_array($d->situacao, ['Recebido', 'Válido', 'Dispensado'], true) || (in_array($d->situacao, ['Recebido', 'Válido'], true) && $d->validade && $d->validade < date('Y-m-d'))) {
                $p[] = 'Documento obrigatório pendente: ' . $d->tipo . '.';
            }
        }
        $c = $db->table('terreno_contratos')->where('oportunidade_id', $id)->first();
        $pag = $db->table('terreno_pagamentos')->where('oportunidade_id', $id)->where('status', 'PLANEJADO')->get();
        if (!$pag->count() && !$sem && (!$c || $this->centavos($c->valor - $c->permuta) > 0)) {
            $p[] = 'Não há pagamentos planejados para gerar no financeiro.';
        }
        if ($c && $this->somaPreco($id) !== $this->centavos($c->valor - $c->permuta)) {
            $p[] = 'Sinal + parcelas devem fechar com a parte em dinheiro do contrato (' . $this->brl($c->valor - $c->permuta) . ').';
        }
        $princ = $db->table('terreno_proprietarios')->where('oportunidade_id', $id)->where('principal', 1)->first();
        if ((!$princ || !$princ->cli_cod) && !$sem) {
            $p[] = 'O proprietário principal precisa estar vinculado ao cadastro de clientes/fornecedores (necessário para o contas a pagar).';
        }
        return $p;
    }

    public function concluir(int $id, array $in): array
    {
        $this->exigir('fechar');
        $conta = (int) ($in['conta_id'] ?? 0);
        $criarCa = !empty($in['criar_empreendimento']);
        $caCod = (int) ($in['ca_cod'] ?? 0);
        $serie = !empty($in['serie_id']) ? (int) $in['serie_id'] : null;

        return $this->tx(function ($desfazer) use ($id, $conta, $criarCa, $caCod, $serie, $in) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['FECHAMENTO']);
            // terreno já vinculado a um centro de custo: o centro é o dele (não se escolhe outro nem se cria novo)
            $ligado = !empty($o->ca_cod) && (($o->modalidade ?? 'NOVA') !== 'EXISTENTE');
            if ($ligado) {
                $caCod = (int) $o->ca_cod;
                $criarCa = false;
                CentroCustoGuarda::exigir($db, $o, 'TerrenoFechamentoService::concluir');
            }
            $sem = $this->semGeracaoNoFluxo($o);   // o centro já tem os lançamentos da aquisição: não gera outros no fluxo
            $jaNoCentro = $sem ? $this->lancamentosAquisicao((int) $o->ca_cod) : null;
            $erros = $this->pendenciasConclusao($id, $o);
            if (!$sem && (!$conta || !$db->table('conta')->where('Cod', $conta)->exists())) {
                $erros[] = 'Selecione a conta do plano de contas para o lançamento.';
            }
            if (!$criarCa && (!$caCod || !$db->table('ca')->where('tipo_ca', 'D')->where('Cod', $caCod)->exists())) {
                $erros[] = 'Selecione o centro de custo/empreendimento ou marque "Criar empreendimento".';
            }
            if ($serie && !$db->table('serie')->where('Cod', $serie)->exists()) {
                $erros[] = 'Série inválida.';
            }
            if ($erros) {
                throw new TerrenoException(array_merge(['Não é possível concluir a aquisição:'], $erros));
            }

            $c = $this->contrato($id);
            $princ = $db->table('terreno_proprietarios')->where('oportunidade_id', $id)->where('principal', 1)->first();
            $f = $db->table('terreno_fechamento')->where('oportunidade_id', $id)->first();

            if ($criarCa) {
                $caCod = $this->criarCa($o, $in['nome_empreendimento'] ?? null, $desfazer);
            }

            $pagamentos = $db->table('terreno_pagamentos')->where('oportunidade_id', $id)->where('status', 'PLANEJADO')->orderBy('vencimento')->orderBy('id')->get();
            $fluxoIds = [];
            $n = 0;
            $dataCom = $c->data_assinatura ?: date('Y-m-d');
            foreach ($sem ? [] : $pagamentos as $pg) {
                $n++;
                $fid = FluxoPonte::de($db)->lancar('TER_PAGAMENTO', 'P' . $pg->id, [
                    'Dpl' => 'TR' . str_pad((string) $id, 5, '0', STR_PAD_LEFT) . '/' . str_pad((string) $n, 2, '0', STR_PAD_LEFT),
                    'Fornecedor' => (int) $princ->cli_cod, 'Desp' => $conta, 'Valor' => -$pg->valor, 'DataCom' => $dataCom,
                    'DataVenc' => $pg->vencimento, 'DataVencBaixa' => $pg->vencimento, 'ValorVenc' => -$pg->valor, 'CodCa' => $caCod,
                    'Obs' => mb_substr('Aquisição de terreno ' . $o->codigo . ' - ' . ($pg->descricao ?: $pg->tipo), 0, 199), 'Lanc' => 'CONTA', 'Tipo' => 'DÉBITO', // Lanc segue o padrao do sistema (sempre "CONTA"); a origem fica identificada por Doc/Dpl (TR...) e terreno_pagamentos.fluxo_id
                    'CodSerie' => $serie, 'Doc' => 'Em Aberto', 'NF' => $id, // Doc segue o padrao dos lancamentos em aberto (a baixa do financeiro limpa o campo) // NF nao pode ficar nula: usa o numero da oportunidade
                ], $desfazer);
                $fluxoIds[] = $fid;
                $db->table('terreno_pagamentos')->where('id', $pg->id)->update(['status' => 'GERADO', 'fluxo_id' => $fid, 'updated_at' => now()]);
            }

            if ($sem) {   // os pagamentos ficam registrados como referência e ligados ao que já existe no financeiro, sem gravar nada no fluxo
                $db->table('terreno_pagamentos')->where('oportunidade_id', $id)->where('status', 'PLANEJADO')->update(['status' => 'VINCULADO', 'updated_at' => now()]);
            }
            $despesas = (float) $pagamentos->whereNotIn('tipo', config('terreno.tipos_preco'))->sum('valor');
            $ativoId = (int) $db->table('terreno_ativos')->insertGetId([
                'oportunidade_id' => $id, 'descricao' => 'Terreno ' . $o->nome, 'matricula' => $f->registro_matricula ?: $o->matricula, 'area_total' => $o->area_total,
                'valor_aquisicao' => $c->valor, 'despesas_acessorias' => $despesas, 'valor_total' => round((float) $c->valor + $despesas, 2),
                'data_aquisicao' => $f->imissao_data, 'ca_cod' => $caCod, 'status' => 'ATIVO', 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $db->table('terreno_oportunidades')->where('id', $id)->update(['etapa' => 'CONCLUIDA', 'status' => 'CONCLUIDA', 'ca_cod' => $caCod, 'matricula' => $f->registro_matricula ?: $o->matricula, 'updated_at' => now()]);
            $this->registrar($id, 'AQUISIÇÃO CONCLUÍDA', ['etapa' => 'FECHAMENTO'], ['ativo_id' => $ativoId, 'lancamentos' => $fluxoIds, 'modo' => $sem ? 'VINCULADO_AO_LEGADO' : 'GERADO_NO_FLUXO', 'lancamentos_no_financeiro' => count($fluxoIds), 'ja_existentes_no_centro' => $jaNoCentro, 'conta' => $conta, 'ca_cod' => $caCod, 'valor_total' => round((float) $c->valor + $despesas, 2)], null, 'FECHAMENTO', 'CONCLUIDA');
            return ['ativo_id' => $ativoId, 'lancamentos' => count($fluxoIds), 'ca_cod' => $caCod, 'modo' => $sem ? 'VINCULADO_AO_LEGADO' : 'GERADO_NO_FLUXO'];
        });
    }

    /** Cria o empreendimento em ca (centro de custo tipo D). O desfazer apaga a linha se algo falhar depois. */
    private function criarCa($o, $nome, callable $desfazer): int
    {
        $db = $this->db();
        $nome = mb_strtoupper(trim((string) $nome) ?: $o->nome, 'UTF-8');
        $nome = mb_substr($nome, 0, 255);
        if ($db->table('ca')->where('tipo_ca', 'D')->where('Ca', $nome)->exists()) {
            throw new TerrenoException('Já existe um empreendimento com o nome "' . $nome . '". Informe outro nome.');
        }
        // empreendimentos usam codigos de 2000 a 2999 (as demais telas filtram essa faixa); o proximo e o maior da faixa + 1
        $cod = max(2000, (int) $db->table('ca')->whereBetween('Cod', [2000, 2999])->max('Cod') + 1);
        if ($cod > 2999) {
            throw new TerrenoException('A faixa de códigos de empreendimento (2000 a 2999) está esgotada.');
        }
        // SHOW COLUMNS funciona neste servidor; o getColumnListing do Laravel 12 usa information_schema.generation_expression, que ele nao tem
        $cols = array_map(function ($c) { return $c->Field; }, $db->select('SHOW COLUMNS FROM `ca`'));
        $dados = ['Cod' => $cod, 'Ca' => $nome, 'tipo_ca' => 'D', 'uf' => $o->uf, 'cidade' => $o->municipio, 'endereco' => $o->endereco, 'bairro' => $o->bairro, 'nome_obra' => $nome];
        $dados = array_intersect_key($dados, array_flip($cols));
        $n = $db->table('ca')->insertGetId($dados);
        $desfazer(function () use ($db, $cod) { $db->table('ca')->where('tipo_ca', 'D')->where('Cod', $cod)->delete(); });
        return $cod;
    }

    /** Converte a aquisicao concluida em empreendimento, reapontando os lancamentos ainda nao pagos. */
    public function converter(int $id, ?string $nome): array
    {
        $this->exigir('fechar');
        return $this->tx(function ($desfazer) use ($id, $nome) {
            $db = $this->db();
            $o = $this->opp($id, true);
            if (($o->modalidade ?? 'NOVA') === 'EXISTENTE') {
                // o centro de custo já existe e é o do próprio terreno: esta rotina criaria outro (ca) e reapontaria lançamentos
                throw new TerrenoException('Terreno já adquirido já tem centro de custo. Use "Constituir empreendimento" na Estruturação do Empreendimento.');
            }
            if ($o->status !== 'CONCLUIDA') {
                throw new TerrenoException('Conclua a aquisição antes de converter em empreendimento.');
            }
            if ($this->semGeracaoNoFluxo($o)) {
                // o centro de custo é o do projeto que já andava e os lançamentos já estavam nele: esta rotina criaria outro (ca) e reapontaria lançamentos
                throw new TerrenoException('Esta aquisição está vinculada ao centro de custo ' . $o->ca_cod . ', que já existia com os lançamentos. Use "Constituir empreendimento" na Estruturação do Empreendimento.');
            }
            if ($db->table('terreno_historicos')->where('oportunidade_id', $id)->where('acao', 'EMPREENDIMENTO CRIADO')->exists()) {
                throw new TerrenoException('Esta aquisição já foi convertida em empreendimento.');
            }
            $cod = $this->criarCa($o, $nome, $desfazer);
            $fluxoIds = $db->table('terreno_pagamentos')->where('oportunidade_id', $id)->whereNotNull('fluxo_id')->pluck('fluxo_id')->all();
            $ponte = FluxoPonte::de($db);
            $abertos = $ponte->abertos($fluxoIds, ['N', 'CodCa']);
            foreach ($abertos as $l) {
                $ponte->atualizar('TER_CONVERSAO', 'CA' . $id . '-' . $l->N, (int) $l->N, ['CodCa' => $cod], $desfazer);
            }
            $db->table('terreno_ativos')->where('oportunidade_id', $id)->update(['ca_cod' => $cod, 'updated_at' => now()]);
            $db->table('terreno_oportunidades')->where('id', $id)->update(['ca_cod' => $cod, 'updated_at' => now()]);
            $this->registrar($id, 'EMPREENDIMENTO CRIADO', ['ca_cod' => $o->ca_cod], ['ca_cod' => $cod, 'lancamentos_reapontados' => array_map(function ($l) { return $l->N; }, $abertos)]);
            return ['ca_cod' => $cod];
        });
    }
}

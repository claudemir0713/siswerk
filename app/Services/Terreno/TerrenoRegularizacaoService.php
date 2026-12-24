<?php

namespace App\Services\Terreno;

use App\Services\Integracao\CentroCustoGuarda;

/**
 * Aquisição de Terreno, modalidade "Terreno já adquirido" (EXISTENTE).
 *
 * Para um terreno que a empresa JÁ POSSUI não se repete negociação, contrato nem compra: o terreno é vinculado a um centro de custo
 * existente (ca, tipo D) e regularizado (cadastro, documentos, proprietários, valores declarados, histórico). Etapas: Vínculo →
 * Regularização → Concluída.
 *
 * Regras de segurança, que os testes comprovam:
 *  - NUNCA escreve no fluxo, em cli, ca, reservas nem rec_*: o fluxo é lido só por SELECT, como referência para o usuário conferir
 *    (nada é copiado para terreno_pagamentos). Este serviço não usa FluxoPonte.
 *  - Só grava em terreno_oportunidades, terreno_proprietarios (pelo serviço existente), terreno_documentos, terreno_ativos e terreno_historicos,
 *    todas InnoDB, dentro de uma transação.
 *  - O centro de custo passa pela CentroCustoGuarda (nulo, zero, negativo ou inexistente em ca é bloqueado) e não pode estar em uso por
 *    outro terreno ou empreendimento. A conferência roda sob trava nomeada, para dois usuários não vincularem o mesmo centro ao mesmo tempo.
 *  - Concluída a regularização, o terreno fica com status CONCLUIDA + ca_cod, o que já habilita "Constituir empreendimento" sem mudança.
 */
class TerrenoRegularizacaoService extends TerrenoBase
{
    /** Centros de custo de obra (ca tipo D), com o terreno ou empreendimento que já os usa. */
    public function centros(): array
    {
        $this->exigir('criar');
        $db = $this->db();
        $usados = [];
        foreach ($db->table('terreno_oportunidades')->where('ca_cod', '>', 0)->whereIn('status', ['ATIVA', 'CONCLUIDA'])->get(['ca_cod', 'codigo']) as $r) {
            $usados[(int) $r->ca_cod] = 'terreno ' . $r->codigo;
        }
        try {
            foreach ($db->table('emp_empreendimentos')->where('ca_cod', '>', 0)->get(['ca_cod', 'codigo']) as $r) {
                $usados[(int) $r->ca_cod] = 'empreendimento ' . $r->codigo;
            }
        } catch (\Throwable $e) {
            // base sem o módulo de empreendimento
        }
        return $db->table('ca')->where('tipo_ca', 'D')->orderBy('Ca')->get(['Cod', 'Ca', 'cidade', 'uf'])->map(function ($c) use ($usados) {
            return ['id' => (int) $c->Cod, 'nome' => $c->Ca, 'cidade' => $c->cidade, 'uf' => $c->uf, 'em_uso' => $usados[(int) $c->Cod] ?? null];
        })->all();
    }

    /**
     * Lançamentos de aquisição do centro de custo no fluxo, SOMENTE LEITURA, para o usuário conferir o que declara.
     * Nada daqui é gravado em lugar nenhum.
     */
    public function legado(int $caCod): array
    {
        $this->exigir('visualizar');
        $db = $this->db();
        $ca = $db->table('ca')->where('Cod', $caCod)->first(['Cod', 'Ca', 'cidade', 'uf']);
        if (!$ca) {
            throw new TerrenoException('Centro de custo não encontrado.', 404);
        }
        $contas = config('terreno.regularizacao.contas_aquisicao');
        $lim = (int) config('terreno.regularizacao.limite_referencia', 200);
        $linhas = $contas ? $db->table('fluxo')->where('CodCa', $caCod)->whereIn('Desp', $contas)
            ->orderBy('DataVenc')->orderBy('N')->limit($lim + 1)
            ->get(['N', 'Tipo', 'Desp', 'Fornecedor', 'Dpl', 'DataVenc', 'DataPagto', 'Valor', 'Obs'])->all() : [];
        $limitado = count($linhas) > $lim;
        $linhas = array_slice($linhas, 0, $lim);

        $data = function ($v) { return ($v && substr((string) $v, 0, 4) !== '0000') ? substr((string) $v, 0, 10) : null; };
        $total = 0.0;
        $pago = 0.0;
        $porForn = [];
        $itens = [];
        foreach ($linhas as $l) {
            $valor = round(abs((float) $l->Valor), 2);   // débito no fluxo é gravado com sinal negativo; aqui só o valor
            $paga = $data($l->DataPagto) !== null;
            $total += $valor;
            $pago += $paga ? $valor : 0;
            $f = (int) $l->Fornecedor;
            $porForn[$f] = ($porForn[$f] ?? 0) + $valor;
            $itens[] = ['n' => (int) $l->N, 'tipo' => $l->Tipo, 'conta' => (int) $l->Desp, 'fornecedor' => $f, 'doc' => $l->Dpl, 'vencimento' => $data($l->DataVenc),
                'pagamento' => $data($l->DataPagto), 'valor' => $valor, 'paga' => $paga, 'obs' => $l->Obs];
        }
        $forn = [];
        if ($porForn) {
            foreach ($db->table('cli')->whereIn('Cod', array_keys($porForn))->get(['Cod', 'Razao', 'Nome', 'Cnpj']) as $c) {
                $forn[] = ['cod' => (int) $c->Cod, 'nome' => $c->Razao ?: $c->Nome, 'cnpj' => $c->Cnpj, 'total' => round($porForn[(int) $c->Cod], 2)];
            }
        }
        return [
            'centro' => ['id' => (int) $ca->Cod, 'nome' => $ca->Ca, 'cidade' => $ca->cidade, 'uf' => $ca->uf],
            'contas' => $contas,
            'lancamentos' => $itens,
            'limitado' => $limitado,
            'totais' => ['total' => round($total, 2), 'pago' => round($pago, 2), 'aberto' => round($total - $pago, 2)],
            'fornecedores' => $forn,
            'aviso' => 'Somente leitura: estes lançamentos continuam no financeiro e não são copiados nem alterados pela regularização.',
        ];
    }

    /** Cria a oportunidade EXISTENTE já na etapa Regularização, ligada ao centro de custo. Não gera nenhum lançamento. */
    public function vincular(array $in): array
    {
        $this->exigir('criar');
        $caCod = (int) ($in['ca_cod'] ?? 0);
        $db = $this->db();
        return $this->comTrava('terreno_ca_' . $db->getDatabaseName() . '_' . $caCod, function () use ($in, $caCod) {
            return $this->tx(function () use ($in, $caCod) {
                $db = $this->db();
                CentroCustoGuarda::exigir($db, (object) ['id' => null, 'codigo' => 'vínculo de terreno', 'ca_cod' => $caCod], 'TerrenoRegularizacaoService::vincular');
                $ca = $db->table('ca')->where('Cod', $caCod)->where('tipo_ca', 'D')->first();
                if (!$ca) {
                    throw new TerrenoException('O centro de custo ' . $caCod . ' não é um centro de custo de obra (tipo D).');
                }
                if ($uso = $this->emUso($caCod)) {
                    throw new TerrenoException('O centro de custo ' . $caCod . ' (' . $ca->Ca . ') já está vinculado ao ' . $uso . '. Não é possível vincular de novo.');
                }
                $nome = mb_substr(trim((string) ($in['nome'] ?? '')) ?: (string) $ca->Ca, 0, 160);
                if (mb_strlen($nome) < 3) {
                    throw new TerrenoException('Informe o nome do terreno (mínimo de 3 caracteres).');
                }
                $ano = date('Y');
                $ult = $db->table('terreno_oportunidades')->where('codigo', 'like', "TR-$ano-%")->orderByDesc('codigo')->lockForUpdate()->first();
                $codigo = sprintf('TR-%s-%04d', $ano, $ult ? ((int) substr($ult->codigo, 8)) + 1 : 1);
                $uf = strtoupper(trim((string) ($in['uf'] ?? ($ca->uf ?? ''))));
                $dados = [
                    'nome' => $nome, 'municipio' => $this->txt($in['municipio'] ?? ($ca->cidade ?? null), 80), 'uf' => preg_match('/^[A-Z]{2}$/', $uf) ? $uf : null,
                    'endereco' => $this->txt($in['endereco'] ?? ($ca->endereco ?? null), 255), 'bairro' => $this->txt($in['bairro'] ?? ($ca->bairro ?? null), 80),
                    'responsavel' => $this->usuario(), 'prioridade' => 'Normal', 'area_total' => 0, 'valor_pedido' => 0,
                ];
                $id = (int) $db->table('terreno_oportunidades')->insertGetId($dados + [
                    'codigo' => $codigo, 'etapa' => 'REGULARIZACAO', 'status' => 'ATIVA', 'modalidade' => 'EXISTENTE', 'ca_cod' => $caCod,
                    'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $bloq = config('terreno.regularizacao.documentos_bloqueadores');
                foreach (config('terreno.documentos_padrao') as [$tipo, $obrig, $b]) {
                    $db->table('terreno_documentos')->insert([
                        'oportunidade_id' => $id, 'tipo' => $tipo, 'obrigatorio' => in_array($tipo, $bloq, true) ? 1 : ($obrig ? 1 : 0),
                        'bloqueador' => in_array($tipo, $bloq, true) ? 1 : 0, 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $this->registrar($id, 'VÍNCULO COM CENTRO DE CUSTO', null, $dados + ['codigo' => $codigo, 'ca_cod' => $caCod, 'centro' => $ca->Ca, 'modalidade' => 'EXISTENTE'],
                    'Terreno já adquirido: sem negociação, contrato ou compra; nenhum lançamento é gerado no financeiro.', null, 'REGULARIZACAO');
                return ['id' => $id, 'codigo' => $codigo];
            });
        });
    }

    /** Dados cadastrais e valores DECLARADOS. Não altera o centro de custo nem gera lançamento. */
    public function salvar(int $id, array $in): void
    {
        $this->exigir('criar');
        $this->tx(function () use ($id, $in) {
            $o = $this->opp($id, true);
            $this->exigirRegularizacao($o);
            $erros = [];
            $nome = trim((string) ($in['nome'] ?? ''));
            if (mb_strlen($nome) < 3) {
                $erros[] = 'Informe o nome do terreno (mínimo de 3 caracteres).';
            }
            $uf = strtoupper(trim((string) ($in['uf'] ?? '')));
            if ($uf !== '' && !preg_match('/^[A-Z]{2}$/', $uf)) {
                $erros[] = 'UF inválida.';
            }
            foreach (['area_total' => 'Área total', 'area_aproveitavel' => 'Área aproveitável', 'frente' => 'Frente', 'reg_valor_aquisicao' => 'Valor de aquisição', 'reg_despesas' => 'Despesas de aquisição'] as $k => $rot) {
                if (isset($in[$k]) && $in[$k] !== '' && $this->num($in[$k]) < 0) {
                    $erros[] = $rot . ' não pode ser negativo.';
                }
            }
            if ($this->num($in['area_aproveitavel'] ?? 0) > $this->num($in['area_total'] ?? 0) && $this->num($in['area_total'] ?? 0) > 0) {
                $erros[] = 'A área aproveitável não pode ser maior que a área total.';
            }
            $data = !empty($in['reg_data_aquisicao']) ? $in['reg_data_aquisicao'] : null;
            if ($data !== null && (!$this->dataValida($data) || $data > date('Y-m-d'))) {
                $erros[] = 'A data da aquisição é inválida ou está no futuro.';
            }
            if (!empty($in['mapa_url']) && !preg_match('~^(https?://|-?\d+[.,]\d+\s*[,;]\s*-?\d+[.,]\d+)~i', trim($in['mapa_url']))) {
                $erros[] = 'Informe o mapa como link (http/https) ou coordenadas "latitude, longitude".';
            }
            if ($erros) {
                throw new TerrenoException($erros);
            }
            $dec = function ($k) use ($in) { return isset($in[$k]) && $in[$k] !== '' ? round($this->num($in[$k]), 2) : null; };
            $dados = [
                'nome' => mb_substr($nome, 0, 160), 'endereco' => $this->txt($in['endereco'] ?? null, 255), 'bairro' => $this->txt($in['bairro'] ?? null, 80),
                'municipio' => $this->txt($in['municipio'] ?? null, 80), 'uf' => $uf ?: null, 'matricula' => $this->txt($in['matricula'] ?? null, 60),
                'cartorio' => $this->txt($in['cartorio'] ?? null, 120), 'mapa_url' => $this->txt($in['mapa_url'] ?? null, 255),
                'descricao' => $this->txt($in['descricao'] ?? null, 5000), 'area_total' => $dec('area_total') ?? 0, 'area_aproveitavel' => $dec('area_aproveitavel'),
                'frente' => $dec('frente'), 'reg_valor_aquisicao' => $dec('reg_valor_aquisicao'), 'reg_despesas' => $dec('reg_despesas'),
                'reg_data_aquisicao' => $data, 'reg_valor_fonte' => $this->txt($in['reg_valor_fonte'] ?? null, 120),
            ];
            [$ant, $novo] = $this->diferenca($o, $dados);
            if (!$novo) {
                return;
            }
            $this->db()->table('terreno_oportunidades')->where('id', $id)->update($dados + ['updated_at' => now()]);
            $this->registrar($id, 'REGULARIZAÇÃO ATUALIZADA', $ant, $novo);
        });
    }

    /** Pendências que impedem concluir a regularização. Lista vazia = pode concluir. */
    public function pendencias($o): array
    {
        $db = $this->db();
        $id = (int) $o->id;
        $p = [];
        try {
            CentroCustoGuarda::exigir($db, $o, 'TerrenoRegularizacaoService::pendencias');
            if (!$db->table('ca')->where('Cod', (int) $o->ca_cod)->where('tipo_ca', 'D')->exists()) {
                $p[] = 'O centro de custo vinculado não é um centro de custo de obra (tipo D).';
            }
        } catch (TerrenoException $e) {
            $p[] = $e->getMessage();
        }
        if ($o->ca_cod && ($uso = $this->emUso((int) $o->ca_cod, $id))) {
            $p[] = 'O centro de custo já está vinculado ao ' . $uso . '.';
        }
        if (mb_strlen(trim((string) $o->nome)) < 3) {
            $p[] = 'Informe o nome do terreno.';
        }
        if (!$o->municipio || !$o->uf) {
            $p[] = 'Informe município e UF.';
        }
        if (!$o->matricula) {
            $p[] = 'Informe a matrícula.';
        }
        if ((float) $o->area_total <= 0) {
            $p[] = 'Informe a área total do terreno.';
        }
        $prop = $db->table('terreno_proprietarios')->where('oportunidade_id', $id)->get();
        if (!$prop->count()) {
            $p[] = 'Cadastre ao menos um proprietário.';
        } else {
            if (abs($prop->sum('percentual') - 100) > 0.01) {
                $p[] = 'Os percentuais dos proprietários devem somar 100% (atual: ' . number_format($prop->sum('percentual'), 2, ',', '.') . '%).';
            }
            $principal = $prop->firstWhere('principal', 1);
            if (!$principal || !$principal->cli_cod) {
                $p[] = 'O proprietário principal precisa estar vinculado ao cadastro de clientes/fornecedores (código em cli).';
            }
        }
        if ($o->reg_valor_aquisicao === null || (float) $o->reg_valor_aquisicao <= 0) {
            $p[] = 'Informe o valor de aquisição declarado.';
        }
        if (!$o->reg_data_aquisicao) {
            $p[] = 'Informe a data da aquisição.';
        }
        $bloq = config('terreno.regularizacao.documentos_bloqueadores');
        foreach ($db->table('terreno_documentos')->where('oportunidade_id', $id)->whereIn('tipo', $bloq)->get() as $d) {
            if (!$this->docOk($d)) {
                $p[] = 'Documento obrigatório pendente: ' . $d->tipo . ' (' . ($d->situacao === 'Dispensado' ? 'dispensa sem justificativa' : $d->situacao) . ').';
            }
        }
        foreach ($bloq as $tipo) {
            if (!$db->table('terreno_documentos')->where('oportunidade_id', $id)->where('tipo', $tipo)->exists()) {
                $p[] = 'Documento obrigatório ausente no dossiê: ' . $tipo . '.';
            }
        }
        return $p;
    }

    /** Conclui: cria o ativo, marca CONCLUIDA e fixa o ca_cod. Não toca no financeiro. */
    public function concluir(int $id): array
    {
        $this->exigir('fechar');
        $o0 = $this->opp($id);
        $db = $this->db();
        return $this->comTrava('terreno_ca_' . $db->getDatabaseName() . '_' . (int) $o0->ca_cod, function () use ($id) {
            return $this->tx(function () use ($id) {
                $db = $this->db();
                $o = $this->opp($id, true);
                $this->exigirRegularizacao($o);
                $pend = $this->pendencias($o);
                if ($pend) {
                    throw new TerrenoException(array_merge(['Não é possível concluir a regularização. Resolva as pendências:'], $pend));
                }
                if ($db->table('terreno_ativos')->where('oportunidade_id', $id)->exists()) {
                    throw new TerrenoException('Esta regularização já foi concluída.');
                }
                $caCod = CentroCustoGuarda::exigir($db, $o, 'TerrenoRegularizacaoService::concluir');
                $valor = round((float) $o->reg_valor_aquisicao, 2);
                $desp = round((float) $o->reg_despesas, 2);
                $ativoId = (int) $db->table('terreno_ativos')->insertGetId([
                    'oportunidade_id' => $id, 'descricao' => 'Terreno ' . $o->nome, 'matricula' => $o->matricula, 'area_total' => $o->area_total,
                    'valor_aquisicao' => $valor, 'despesas_acessorias' => $desp, 'valor_total' => round($valor + $desp, 2),
                    'data_aquisicao' => $o->reg_data_aquisicao, 'ca_cod' => $caCod, 'status' => 'ATIVO', 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $db->table('terreno_oportunidades')->where('id', $id)->update(['etapa' => 'CONCLUIDA', 'status' => 'CONCLUIDA', 'updated_at' => now()]);
                $this->registrar($id, 'REGULARIZAÇÃO CONCLUÍDA', ['etapa' => 'REGULARIZACAO'], [
                    'ativo_id' => $ativoId, 'ca_cod' => $caCod, 'valor_aquisicao' => $valor, 'despesas' => $desp, 'valor_total' => round($valor + $desp, 2),
                    'data_aquisicao' => $o->reg_data_aquisicao, 'fonte_valor' => $o->reg_valor_fonte, 'lancamentos_no_financeiro' => 0,
                ], 'Valores declarados; nenhum lançamento foi gerado ou alterado no financeiro.', 'REGULARIZACAO', 'CONCLUIDA');
                return ['ativo_id' => $ativoId, 'ca_cod' => $caCod];
            });
        });
    }

    /** Bloco enviado na abertura da oportunidade EXISTENTE. */
    public function resumo($o): array
    {
        $db = $this->db();
        return [
            'centro' => $o->ca_cod ? $db->table('ca')->where('Cod', (int) $o->ca_cod)->first(['Cod', 'Ca', 'cidade', 'uf']) : null,
            'documentos_bloqueadores' => config('terreno.regularizacao.documentos_bloqueadores'),
        ];
    }

    /* ------------------------------------------------------------ apoio */

    /** Diferença campo a campo; os decimais comparam o número (o MySQL devolve "8150000.00" e a tela envia 8150000), para não gerar histórico à toa. */
    private function diferenca($antes, array $novo): array
    {
        $decimais = ['area_total', 'area_aproveitavel', 'frente', 'reg_valor_aquisicao', 'reg_despesas'];
        $a = [];
        $n = [];
        foreach ($novo as $k => $v) {
            $o = $antes->$k ?? null;
            $igual = in_array($k, $decimais, true) && $o !== null && $v !== null ? abs((float) $o - (float) $v) < 0.005 : (string) $o === (string) $v;
            if (!$igual) {
                $a[$k] = $o;
                $n[$k] = $v;
            }
        }
        return [$a, $n];
    }

    private function exigirRegularizacao($o): void
    {
        $this->exigirAtiva($o);
        if (($o->modalidade ?? 'NOVA') !== 'EXISTENTE') {
            throw new TerrenoException('Esta oportunidade não é de um terreno já adquirido.');
        }
        if ($o->etapa !== 'REGULARIZACAO') {
            throw new TerrenoException('A regularização só pode ser alterada na etapa Regularização.');
        }
    }

    /** Terreno ou empreendimento que já usa o centro de custo (null = livre). */
    private function emUso(int $caCod, ?int $exceto = null): ?string
    {
        $db = $this->db();
        $q = $db->table('terreno_oportunidades')->where('ca_cod', $caCod)->whereIn('status', ['ATIVA', 'CONCLUIDA']);
        if ($exceto) {
            $q->where('id', '<>', $exceto);
        }
        if ($r = $q->first(['codigo'])) {
            return 'terreno ' . $r->codigo;
        }
        $a = $db->table('terreno_ativos')->where('ca_cod', $caCod);
        if ($exceto) {
            $a->where('oportunidade_id', '<>', $exceto);
        }
        if ($a->exists()) {
            return 'ativo de outro terreno';
        }
        try {
            if ($e = $db->table('emp_empreendimentos')->where('ca_cod', $caCod)->first(['codigo'])) {
                return 'empreendimento ' . $e->codigo;
            }
        } catch (\Throwable $e) {
            // base sem o módulo de empreendimento
        }
        return null;
    }

    private function docOk($d): bool
    {
        if (!in_array($d->situacao, ['Recebido', 'Válido', 'Dispensado'], true)) {
            return false;
        }
        if (in_array($d->situacao, ['Recebido', 'Válido'], true) && $d->validade && $d->validade < date('Y-m-d')) {
            return false;
        }
        return $d->situacao !== 'Dispensado' || mb_strlen(trim((string) $d->observacao)) >= 10;
    }

    /** Trava nomeada do MySQL (vale para qualquer engine): serializa quem vincula/conclui o mesmo centro de custo. */
    private function comTrava(string $nome, callable $f)
    {
        $db = $this->db();
        if ($db->getDriverName() !== 'mysql') {
            return $f();
        }
        $r = $db->selectOne('SELECT GET_LOCK(?, 5) AS l', [mb_substr($nome, 0, 64)]);
        if (!$r || (int) $r->l !== 1) {
            throw new TerrenoException('Outro usuário está vinculando este centro de custo agora. Tente novamente em instantes.', 409);
        }
        try {
            return $f();
        } finally {
            try {
                $db->select('SELECT RELEASE_LOCK(?)', [mb_substr($nome, 0, 64)]);
            } catch (\Throwable $e) {
                // a trava some sozinha quando a conexão fecha
            }
        }
    }
}

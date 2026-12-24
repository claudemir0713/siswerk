<?php

namespace App\Services\Terreno;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Aquisicao de Terreno: oportunidade, proprietarios, analises, dossie documental, etapas (avancar/retornar),
 * pendencias bloqueadoras, exclusao e leitura completa. Pareceres, viabilidade, aprovacao e propostas ficam em
 * TerrenoDecisaoService; contrato, pagamentos e fechamento em TerrenoFechamentoService.
 */
class TerrenoService extends TerrenoBase
{
    const ORDEM = ['OPORTUNIDADE', 'TRIAGEM', 'DUE_DILIGENCE', 'VIABILIDADE', 'APROVACAO', 'NEGOCIACAO', 'CONTRATO', 'FECHAMENTO', 'CONCLUIDA'];
    const DOC_OK = ['Recebido', 'Válido', 'Dispensado'];
    const TIPOS_ANALISE = ['JURIDICA' => 'Jurídico', 'URBANISTICA' => 'Urbanístico', 'AMBIENTAL' => 'Ambiental', 'TECNICA' => 'Técnico'];

    /* ------------------------------------------------------------ utilidades */

    public static function cpfCnpjValido(string $v): bool
    {
        $d = preg_replace('/\D/', '', $v);
        if (strlen($d) === 11) {
            if (preg_match('/^(\d)\1{10}$/', $d)) {
                return false;
            }
            for ($t = 9; $t < 11; $t++) {
                $s = 0;
                for ($c = 0; $c < $t; $c++) {
                    $s += $d[$c] * (($t + 1) - $c);
                }
                $dig = ((10 * $s) % 11) % 10;
                if ((int) $d[$t] !== $dig) {
                    return false;
                }
            }
            return true;
        }
        if (strlen($d) === 14) {
            if (preg_match('/^(\d)\1{13}$/', $d)) {
                return false;
            }
            foreach ([12, 13] as $t) {
                $p = $t === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
                $s = 0;
                foreach ($p as $i => $pe) {
                    $s += $d[$i] * $pe;
                }
                $r = $s % 11;
                if ((int) $d[$t] !== ($r < 2 ? 0 : 11 - $r)) {
                    return false;
                }
            }
            return true;
        }
        return false;
    }

    private function docSituacao($d): string
    {
        if (in_array($d->situacao, ['Recebido', 'Válido'], true) && $d->validade && $d->validade < date('Y-m-d')) {
            return 'Vencido';
        }
        return $d->situacao;
    }

    private function docOk($d): bool
    {
        return in_array($this->docSituacao($d), self::DOC_OK, true);
    }

    private function analiseOk($a): bool
    {
        return in_array($a->situacao, config('terreno.situacoes_ok'), true);
    }

    /* ------------------------------------------------------------ leitura */

    public function indicadores(): array
    {
        $db = $this->db();
        $r = $db->table('terreno_oportunidades')->where('status', 'ATIVA')
            ->selectRaw("COUNT(*) qtd, COALESCE(SUM(valor_pedido),0) valor, COALESCE(SUM(area_total),0) area,
                SUM(CASE WHEN etapa='DUE_DILIGENCE' THEN 1 ELSE 0 END) analise,
                SUM(CASE WHEN etapa='APROVACAO' THEN 1 ELSE 0 END) decisao")->first();
        $emDecisao = (float) $db->table('terreno_oportunidades')->where('status', 'ATIVA')->where('etapa', 'APROVACAO')->sum('valor_pedido');
        $pend = $db->table('terreno_documentos as d')->join('terreno_oportunidades as o', 'o.id', '=', 'd.oportunidade_id')
            ->where('o.status', 'ATIVA')->where('d.obrigatorio', 1)->whereNotIn('d.situacao', self::DOC_OK)->count();
        $crit = $db->table('terreno_documentos as d')->join('terreno_oportunidades as o', 'o.id', '=', 'd.oportunidade_id')
            ->where('o.status', 'ATIVA')->where('d.bloqueador', 1)->whereNotIn('d.situacao', self::DOC_OK)->count();
        return [
            'ativas' => (int) $r->qtd, 'em_analise' => (int) $r->analise, 'valor' => (float) $r->valor, 'area' => (float) $r->area,
            'aguardando' => (int) $r->decisao, 'valor_aguardando' => $emDecisao, 'docs_pendentes' => (int) $pend, 'docs_criticos' => (int) $crit,
        ];
    }

    public function listar(array $f)
    {
        $q = $this->db()->table('terreno_oportunidades as o')
            ->leftJoin('terreno_proprietarios as p', function ($j) {
                $j->on('p.oportunidade_id', '=', 'o.id')->where('p.principal', 1);
            })
            ->select('o.*', 'p.nome as proprietario');
        if (!empty($f['busca'])) {
            $b = '%' . $f['busca'] . '%';
            $q->where(function ($x) use ($b) {
                $x->where('o.codigo', 'like', $b)->orWhere('o.nome', 'like', $b)->orWhere('o.municipio', 'like', $b)->orWhere('p.nome', 'like', $b)->orWhere('o.matricula', 'like', $b);
            });
        }
        if (!empty($f['etapa']) && isset(config('terreno.etapas')[$f['etapa']])) {
            $q->where('o.etapa', $f['etapa']);
        }
        if (!empty($f['status']) && in_array($f['status'], config('terreno.status'), true)) {
            $q->where('o.status', $f['status']);
        } elseif (empty($f['todas'])) {
            $q->where('o.status', 'ATIVA');
        }
        return $q->orderByDesc('o.id')->paginate(30);
    }

    public function opcoes(): array
    {
        $db = $this->db();
        return [
            'contas'  => $db->table('conta')->orderBy('Conta')->get(['Cod', 'Conta'])->map(function ($c) { return ['id' => $c->Cod, 'nome' => $c->Conta]; })->all(),
            'centros' => $db->table('ca')->where('tipo_ca', 'D')->orderBy('Ca')->get(['Cod', 'Ca'])->map(function ($c) { return ['id' => $c->Cod, 'nome' => $c->Ca]; })->all(),
            'series'  => $db->table('serie')->orderBy('Serie')->get(['Cod', 'Serie'])->map(function ($c) { return ['id' => $c->Cod, 'nome' => $c->Serie]; })->all(),
        ];
    }

    public function buscarCadastro(string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2 && !ctype_digit($q)) {
            return [];
        }
        $b = '%' . $q . '%';
        return $this->db()->table('cli')->where(function ($x) use ($b) {
            $x->where('Razao', 'like', $b)->orWhere('Nome', 'like', $b)->orWhere('Cnpj', 'like', $b)->orWhere('Cod', 'like', $b);
        })->orderByRaw('`Cod` = ? desc', [ctype_digit($q) ? (int) $q : -1])->orderBy('Razao')->limit(15)->get(['Cod', 'Razao', 'Cnpj', 'Fone', 'Email'])->all();
    }

    public function detalhe(int $id): array
    {
        $db = $this->db();
        $o = $this->opp($id);
        $docs = $db->table('terreno_documentos')->where('oportunidade_id', $id)->orderBy('id')->get()->map(function ($d) {
            $d->situacao_efetiva = $this->docSituacao($d);
            $d->ok = $this->docOk($d);
            $d->tem_arquivo = !empty($d->caminho);
            unset($d->caminho);
            return $d;
        })->all();
        $aprov = $db->table('terreno_aprovacoes')->where('oportunidade_id', $id)->orderByDesc('id')->get();
        $vig = $aprov->first();
        $condicoes = $vig ? $db->table('terreno_aprovacao_condicoes')->where('aprovacao_id', $vig->id)->orderBy('id')->get()->all() : [];
        $contrato = $db->table('terreno_contratos')->where('oportunidade_id', $id)->first();
        $prox = $this->proximaEtapa($o);

        return [
            'oportunidade'  => $o,
            'proprietarios' => $db->table('terreno_proprietarios')->where('oportunidade_id', $id)->orderByDesc('principal')->orderBy('id')->get()->all(),
            'analises'      => $db->table('terreno_analises')->where('oportunidade_id', $id)->orderBy('tipo')->orderBy('id')->get()->all(),
            'viabilidades'  => $db->table('terreno_viabilidades')->where('oportunidade_id', $id)->orderByDesc('versao')->get()->all(),
            'documentos'    => $docs,
            'pareceres'     => $db->table('terreno_pareceres')->where('oportunidade_id', $id)->orderByDesc('id')->get()->all(),
            'parecer_itens' => app(TerrenoParecerItemService::class)->listar($id),
            'areas_parecer' => app(TerrenoParecerAreaService::class)->todas(),
            'aprovacao'     => $vig,
            'aprovacoes'    => $aprov->all(),
            'condicoes'     => $condicoes,
            'propostas'     => $db->table('terreno_propostas')->where('oportunidade_id', $id)->orderByDesc('rodada')->get()->all(),
            'contrato'      => $contrato,
            'pagamentos'    => $db->table('terreno_pagamentos')->where('oportunidade_id', $id)->orderBy('vencimento')->orderBy('id')->get()->all(),
            'fechamento'    => $db->table('terreno_fechamento')->where('oportunidade_id', $id)->first(),
            'ativo'         => $db->table('terreno_ativos')->where('oportunidade_id', $id)->first(),
            'historico'     => $db->table('terreno_historicos')->where('oportunidade_id', $id)->orderByDesc('id')->limit(300)->get()->all(),
            'pendencias'    => $o->status === 'ATIVA' ? $this->pendenciasDaModalidade($o) : [],
            'modalidade'    => $o->modalidade ?? 'NOVA',
            'centro_vinculado' => $this->centroVinculado($o),
            'regularizacao' => ($o->modalidade ?? 'NOVA') === 'EXISTENTE' ? app(TerrenoRegularizacaoService::class)->resumo($o) : null,
            'proxima'       => $prox,
            'permissoes'    => TerrenoPermissao::todas(),
            'limite_alcada' => TerrenoPermissao::limite('aprovar'),
            'usuario_id'    => (int) \Illuminate\Support\Facades\Auth::id(),
        ];
    }

    /* ------------------------------------------------------------ oportunidade */

    private function validarOportunidade(array $in, bool $parcial = false): array
    {
        $erros = [];
        $nome = trim((string) ($in['nome'] ?? ''));
        if ($nome === '' || mb_strlen($nome) < 3) {
            $erros[] = 'Informe o nome da oportunidade (mínimo de 3 caracteres).';
        }
        $uf = strtoupper(trim((string) ($in['uf'] ?? '')));
        if ($uf !== '' && !preg_match('/^[A-Z]{2}$/', $uf)) {
            $erros[] = 'UF inválida.';
        }
        foreach (['area_total' => 'Área total', 'area_aproveitavel' => 'Área aproveitável', 'frente' => 'Frente', 'valor_pedido' => 'Valor pedido', 'entrada_proposta' => 'Entrada proposta'] as $k => $rot) {
            if (isset($in[$k]) && $in[$k] !== '' && $this->num($in[$k]) < 0) {
                $erros[] = $rot . ' não pode ser negativo.';
            }
        }
        if (!empty($in['area_aproveitavel']) && $this->num($in['area_aproveitavel']) > $this->num($in['area_total'] ?? 0) && $this->num($in['area_total'] ?? 0) > 0) {
            $erros[] = 'A área aproveitável não pode ser maior que a área total.';
        }
        if (!empty($in['validade_oferta']) && !$this->dataValida($in['validade_oferta'])) {
            $erros[] = 'Validade da oferta inválida.';
        }
        if (!empty($in['origem']) && !in_array($in['origem'], config('terreno.origens'), true)) {
            $erros[] = 'Origem inválida.';
        }
        if (!empty($in['prioridade']) && !in_array($in['prioridade'], config('terreno.prioridades'), true)) {
            $erros[] = 'Prioridade inválida.';
        }
        if (!empty($in['tipo_negocio']) && !in_array($in['tipo_negocio'], config('terreno.tipos_negocio'), true)) {
            $erros[] = 'Tipo de negócio inválido.';
        }
        if (!empty($in['mapa_url']) && !preg_match('~^(https?://|-?\d+[.,]\d+\s*[,;]\s*-?\d+[.,]\d+)~i', trim($in['mapa_url']))) {
            $erros[] = 'Informe o mapa como link (http/https) ou coordenadas "latitude, longitude".';
        }
        if (!empty($in['corretor_cli']) && !$this->db()->table('cli')->where('Cod', (int) $in['corretor_cli'])->exists()) {
            $erros[] = 'O corretor informado não existe no cadastro de clientes/fornecedores.';
        }
        if ($erros) {
            throw new TerrenoException($erros);
        }

        $area = round($this->num($in['area_total'] ?? 0), 2);
        return [
            'nome' => mb_substr($nome, 0, 160), 'origem' => $this->txt($in['origem'] ?? null, 30), 'responsavel' => $this->txt($in['responsavel'] ?? null, 100),
            'corretor_cli' => !empty($in['corretor_cli']) ? (int) $in['corretor_cli'] : null,
            'prioridade' => $in['prioridade'] ?? 'Normal', 'descricao' => $this->txt($in['descricao'] ?? null, 5000),
            'endereco' => $this->txt($in['endereco'] ?? null, 255), 'bairro' => $this->txt($in['bairro'] ?? null, 80),
            'municipio' => $this->txt($in['municipio'] ?? null, 80), 'uf' => $uf ?: null,
            'area_total' => $area, 'area_aproveitavel' => isset($in['area_aproveitavel']) && $in['area_aproveitavel'] !== '' ? round($this->num($in['area_aproveitavel']), 2) : null,
            'frente' => isset($in['frente']) && $in['frente'] !== '' ? round($this->num($in['frente']), 2) : null,
            'matricula' => $this->txt($in['matricula'] ?? null, 60), 'cartorio' => $this->txt($in['cartorio'] ?? null, 120), 'mapa_url' => $this->txt($in['mapa_url'] ?? null, 255),
            'valor_pedido' => round($this->num($in['valor_pedido'] ?? 0), 2), 'tipo_negocio' => $this->txt($in['tipo_negocio'] ?? null, 30),
            'entrada_proposta' => isset($in['entrada_proposta']) && $in['entrada_proposta'] !== '' ? round($this->num($in['entrada_proposta']), 2) : null,
            'parcelamento' => $this->txt($in['parcelamento'] ?? null, 120), 'validade_oferta' => !empty($in['validade_oferta']) ? $in['validade_oferta'] : null,
        ];
    }

    public function criar(array $in): array
    {
        $this->exigir('criar');
        $dados = $this->validarOportunidade($in);
        return $this->tx(function () use ($dados) {
            $db = $this->db();
            $ano = date('Y');
            $ult = $db->table('terreno_oportunidades')->where('codigo', 'like', "TR-$ano-%")->orderByDesc('codigo')->lockForUpdate()->first();
            $n = $ult ? ((int) substr($ult->codigo, 8)) + 1 : 1;
            $codigo = sprintf('TR-%s-%04d', $ano, $n);
            $dados['responsavel'] = $dados['responsavel'] ?: $this->usuario();
            $id = (int) $db->table('terreno_oportunidades')->insertGetId($dados + [
                'codigo' => $codigo, 'etapa' => 'OPORTUNIDADE', 'status' => 'ATIVA', 'usuario' => $this->usuario(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->registrar($id, 'OPORTUNIDADE CRIADA', null, $dados + ['codigo' => $codigo], null, null, 'OPORTUNIDADE');
            return ['id' => $id, 'codigo' => $codigo];
        });
    }

    public function atualizar(int $id, array $in): void
    {
        $this->exigir('criar');
        $this->tx(function () use ($id, $in) {
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->recusarSeExistente($o, 'esta edição');
            $dados = $this->validarOportunidade($in);
            // depois de aprovada a analise de preco, valor e area so mudam voltando a etapa (rastreabilidade da decisao)
            if (array_search($o->etapa, self::ORDEM) >= array_search('APROVACAO', self::ORDEM)) {
                foreach (['valor_pedido', 'area_total'] as $k) {
                    if (round((float) $o->$k, 2) !== round((float) $dados[$k], 2)) {
                        throw new TerrenoException('Valor pedido e área total só podem ser alterados antes da etapa de Aprovação. Retorne a oportunidade com justificativa.');
                    }
                }
            }
            [$ant, $novo] = $this->diff($o, $dados);
            if (!$novo) {
                return;
            }
            $this->db()->table('terreno_oportunidades')->where('id', $id)->update($dados + ['updated_at' => now()]);
            $this->registrar($id, 'DADOS ALTERADOS', $ant, $novo);
        });
    }

    /* ------------------------------------------------------------ proprietarios */

    public function salvarProprietario(int $id, array $in): void
    {
        $this->exigir('criar');
        $this->tx(function () use ($id, $in) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $pid = !empty($in['id']) ? (int) $in['id'] : null;
            $atual = $pid ? $db->table('terreno_proprietarios')->where('id', $pid)->where('oportunidade_id', $id)->first() : null;
            if ($pid && !$atual) {
                throw new TerrenoException('Proprietário não encontrado.', 404);
            }

            $cli = null;
            if (!empty($in['cli_cod'])) {
                $cli = $db->table('cli')->where('Cod', (int) $in['cli_cod'])->first();
                if (!$cli) {
                    throw new TerrenoException('O cadastro informado não existe em clientes/fornecedores.');
                }
            }
            $nome = trim((string) ($in['nome'] ?? '')) ?: ($cli->Razao ?? '');
            $doc = trim((string) ($in['cpf_cnpj'] ?? '')) ?: ($cli->Cnpj ?? '');
            $erros = [];
            if ($nome === '') {
                $erros[] = 'Informe o nome ou a razão social do proprietário.';
            }
            if ($doc !== '' && !self::cpfCnpjValido($doc)) {
                $erros[] = 'CPF/CNPJ inválido.';
            }
            $email = trim((string) ($in['email'] ?? '')) ?: ($cli->Email ?? '');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $erros[] = 'E-mail inválido.';
            }
            $perc = isset($in['percentual']) && $in['percentual'] !== '' ? round($this->num($in['percentual']), 2) : 100.0;
            if ($perc <= 0 || $perc > 100) {
                $erros[] = 'O percentual deve estar entre 0,01 e 100.';
            }
            $outros = (float) $db->table('terreno_proprietarios')->where('oportunidade_id', $id)->when($pid, function ($q) use ($pid) { $q->where('id', '<>', $pid); })->sum('percentual');
            if ($outros + $perc > 100.009) {
                $erros[] = 'A soma dos percentuais dos proprietários não pode passar de 100%.';
            }
            if ($erros) {
                throw new TerrenoException($erros);
            }

            $existe = $db->table('terreno_proprietarios')->where('oportunidade_id', $id)->count();
            $principal = !empty($in['principal']) || ($existe === 0);
            $dados = [
                'cli_cod' => $cli ? (int) $cli->Cod : null, 'nome' => mb_substr($nome, 0, 160), 'cpf_cnpj' => $this->txt($doc, 20),
                'telefone' => $this->txt($in['telefone'] ?? ($cli->Fone ?? null), 30), 'email' => $this->txt($email, 120),
                'representante' => $this->txt($in['representante'] ?? null, 120), 'percentual' => $perc, 'principal' => $principal ? 1 : 0,
            ];
            if ($principal) {
                $db->table('terreno_proprietarios')->where('oportunidade_id', $id)->update(['principal' => 0]);
            }
            if ($atual) {
                $db->table('terreno_proprietarios')->where('id', $pid)->update($dados + ['updated_at' => now()]);
                $this->registrar($id, 'PROPRIETÁRIO ALTERADO', (array) $atual, $dados);
            } else {
                $novo = $db->table('terreno_proprietarios')->insertGetId($dados + ['oportunidade_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
                $this->registrar($id, 'PROPRIETÁRIO INCLUÍDO', null, $dados + ['id' => $novo]);
            }
        });
    }

    /**
     * Cadastra o proprietario em clientes/fornecedores (tabela cli) e vincula ao registro.
     * Se ja existir cadastro com o mesmo CPF/CNPJ, apenas vincula (e marca como fornecedor, exigido no contas a pagar).
     */
    public function cadastrarProprietarioNoCadastro(int $id, int $pid): array
    {
        $this->exigir('criar');
        return $this->tx(function () use ($id, $pid) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $p = $db->table('terreno_proprietarios')->where('id', $pid)->where('oportunidade_id', $id)->lockForUpdate()->first();
            if (!$p) {
                throw new TerrenoException('Proprietário não encontrado.', 404);
            }
            if ($p->cli_cod) {
                throw new TerrenoException('Este proprietário já está vinculado ao cadastro (cód. ' . $p->cli_cod . ').');
            }
            $digitos = preg_replace('/\D/', '', (string) $p->cpf_cnpj);
            $cli = null;
            if ($digitos !== '') {
                $cli = $db->table('cli')->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(`Cnpj`, ''), '.', ''), '/', ''), '-', ''), ' ', '') = ?", [$digitos])->first();
            }
            if ($cli) {
                $cod = (int) $cli->Cod;
                if ((int) $cli->Forn !== -1) {
                    $db->table('cli')->where('Cod', $cod)->update(['Forn' => -1]);
                }
                $criado = false;
            } else {
                $doc = $p->cpf_cnpj;
                if (strlen($digitos) === 11) {
                    $doc = preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $digitos);
                } elseif (strlen($digitos) === 14) {
                    $doc = preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $digitos);
                }
                $cod = (int) $db->table('cli')->lockForUpdate()->max('Cod') + 1;
                $nome = mb_strtoupper(mb_substr((string) $p->nome, 0, 160));
                $db->table('cli')->insert([
                    'Cod' => $cod, 'Razao' => $nome, 'Nome' => $nome, 'Cnpj' => $doc,
                    'Fone' => $p->telefone, 'Email' => $p->email ? mb_strtolower($p->email) : null, 'Forn' => -1,
                ]);
                $criado = true;
            }
            $db->table('terreno_proprietarios')->where('id', $pid)->update(['cli_cod' => $cod, 'updated_at' => now()]);
            $this->registrar($id, $criado ? 'PROPRIETÁRIO CADASTRADO EM CLIENTES/FORNECEDORES' : 'PROPRIETÁRIO VINCULADO AO CADASTRO', ['cli_cod' => null], ['cli_cod' => $cod, 'proprietario' => $p->nome]);
            return ['cod' => $cod, 'criado' => $criado];
        });
    }

    public function removerProprietario(int $id, int $pid): void
    {
        $this->exigir('criar');
        $this->tx(function () use ($id, $pid) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $p = $db->table('terreno_proprietarios')->where('id', $pid)->where('oportunidade_id', $id)->first();
            if (!$p) {
                throw new TerrenoException('Proprietário não encontrado.', 404);
            }
            if (array_search($o->etapa, self::ORDEM) >= array_search('NEGOCIACAO', self::ORDEM)) {
                throw new TerrenoException('Após a aprovação, os proprietários não podem ser removidos (fazem parte da negociação).');
            }
            $db->table('terreno_proprietarios')->where('id', $pid)->delete();
            if ($p->principal) {
                $prox = $db->table('terreno_proprietarios')->where('oportunidade_id', $id)->orderBy('id')->first();
                if ($prox) {
                    $db->table('terreno_proprietarios')->where('id', $prox->id)->update(['principal' => 1]);
                }
            }
            $this->registrar($id, 'PROPRIETÁRIO REMOVIDO', (array) $p);
        });
    }

    /* ------------------------------------------------------------ analises */

    public function adicionarAnalise(int $id, array $in): void
    {
        $this->exigir('analisar');
        $this->tx(function () use ($id, $in) {
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $tipo = (string) ($in['tipo'] ?? '');
            $item = trim((string) ($in['item'] ?? ''));
            if (!isset(self::TIPOS_ANALISE[$tipo]) || mb_strlen($item) < 3) {
                throw new TerrenoException('Informe o tipo de análise e a descrição do item.');
            }
            $aid = $this->db()->table('terreno_analises')->insertGetId([
                'oportunidade_id' => $id, 'tipo' => $tipo, 'item' => mb_substr($item, 0, 200), 'bloqueador' => !empty($in['bloqueador']) ? 1 : 0,
                'situacao' => 'Pendente', 'atualizado_por' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->registrar($id, 'ANÁLISE INCLUÍDA', null, ['id' => $aid, 'tipo' => $tipo, 'item' => $item, 'bloqueador' => !empty($in['bloqueador'])]);
        });
    }

    public function salvarAnalise(int $id, int $aid, array $in): void
    {
        $this->exigir('analisar');
        $this->tx(function () use ($id, $aid, $in) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $a = $db->table('terreno_analises')->where('id', $aid)->where('oportunidade_id', $id)->first();
            if (!$a) {
                throw new TerrenoException('Item de análise não encontrado.', 404);
            }
            $sit = (string) ($in['situacao'] ?? '');
            if (!in_array($sit, config('terreno.situacoes_analise'), true)) {
                throw new TerrenoException('Situação inválida.');
            }
            // o resultado/observacao e opcional; campos ausentes (ex.: arrastar no kanban) preservam o valor atual
            $res = array_key_exists('resultado', $in) ? $this->txt($in['resultado'], 255) : $a->resultado;
            $data = array_key_exists('data_analise', $in) ? ($in['data_analise'] ?: null) : $a->data_analise;
            if (!array_key_exists('data_analise', $in) && !$data && in_array($sit, ['Conforme', 'Não conforme', 'Dispensado'], true)) {
                $data = date('Y-m-d');
            }
            if ($data && !$this->dataValida($data)) {
                throw new TerrenoException('Data da análise inválida.');
            }
            $dados = ['situacao' => $sit, 'resultado' => $res,
                'responsavel' => array_key_exists('responsavel', $in) ? $this->txt($in['responsavel'], 100) : $a->responsavel,
                'data_analise' => $data];
            [$ant, $novo] = $this->diff($a, $dados);
            if (!$novo) {
                return;
            }
            $db->table('terreno_analises')->where('id', $aid)->update($dados + ['atualizado_por' => $this->usuario(), 'updated_at' => now()]);
            $this->registrar($id, 'ANÁLISE ' . $a->tipo . ' ATUALIZADA', ['item' => $a->item] + $ant, $novo, $res);
            $this->recalcularScore($id);
        });
    }

    /* ------------------------------------------------------------ documentos */

    public function adicionarDocumento(int $id, array $in): void
    {
        $this->exigir('analisar');
        $this->tx(function () use ($id, $in) {
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $tipo = trim((string) ($in['tipo'] ?? ''));
            if (mb_strlen($tipo) < 3) {
                throw new TerrenoException('Informe o tipo do documento.');
            }
            $did = $this->db()->table('terreno_documentos')->insertGetId([
                'oportunidade_id' => $id, 'tipo' => mb_substr($tipo, 0, 80), 'obrigatorio' => !empty($in['obrigatorio']) ? 1 : 0,
                'bloqueador' => !empty($in['bloqueador']) ? 1 : 0, 'responsavel' => $this->txt($in['responsavel'] ?? null, 100),
                'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->registrar($id, 'DOCUMENTO SOLICITADO', null, ['id' => $did, 'tipo' => $tipo]);
        });
    }

    public function atualizarDocumento(int $id, int $did, array $in): void
    {
        $this->exigir('analisar');
        $this->tx(function () use ($id, $did, $in) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $d = $db->table('terreno_documentos')->where('id', $did)->where('oportunidade_id', $id)->first();
            if (!$d) {
                throw new TerrenoException('Documento não encontrado.', 404);
            }
            $sit = (string) ($in['situacao'] ?? $d->situacao);
            if (!in_array($sit, ['Pendente', 'Recebido', 'Válido', 'Dispensado'], true)) {
                throw new TerrenoException('Situação inválida.');
            }
            // campos ausentes na requisicao (ex.: arrastar no kanban) preservam o valor atual; a observacao e opcional
            $obs = array_key_exists('observacao', $in) ? $this->txt($in['observacao'], 255) : $d->observacao;
            $validade = array_key_exists('validade', $in) ? ($in['validade'] ?: null) : $d->validade;
            if ($validade && !$this->dataValida($validade)) {
                throw new TerrenoException('Validade inválida.');
            }
            $dados = ['situacao' => $sit, 'validade' => $validade, 'observacao' => $obs,
                'responsavel' => $this->txt($in['responsavel'] ?? $d->responsavel, 100)];
            [$ant, $novo] = $this->diff($d, $dados);
            if (!$novo) {
                return;
            }
            $db->table('terreno_documentos')->where('id', $did)->update($dados + ['usuario' => $this->usuario(), 'updated_at' => now()]);
            $this->registrar($id, 'DOCUMENTO ATUALIZADO', ['tipo' => $d->tipo] + $ant, $novo, $sit === 'Dispensado' ? $obs : null);
            $this->recalcularScore($id);
        });
    }

    public function anexarDocumento(int $id, int $did, UploadedFile $arq): void
    {
        $this->exigir('analisar');
        $ext = strtolower($arq->getClientOriginalExtension());
        if (!$arq->isValid() || !in_array($ext, config('terreno.anexo.extensoes'), true)) {
            throw new TerrenoException('Arquivo inválido. Extensões aceitas: ' . implode(', ', config('terreno.anexo.extensoes')) . '.');
        }
        if ($arq->getSize() > config('terreno.anexo.max_kb') * 1024) {
            throw new TerrenoException('O arquivo excede o limite de ' . (config('terreno.anexo.max_kb') / 1024) . ' MB.');
        }
        $caminho = null;
        $this->tx(function ($desfazer) use ($id, $did, $arq, $ext, &$caminho) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $d = $db->table('terreno_documentos')->where('id', $did)->where('oportunidade_id', $id)->first();
            if (!$d) {
                throw new TerrenoException('Documento não encontrado.', 404);
            }
            $caminho = $arq->storeAs('terrenos/' . session('base') . '/' . $id, bin2hex(random_bytes(10)) . '.' . $ext, 'local');
            $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            $nome = mb_substr(preg_replace('/[\r\n"]/', '', $arq->getClientOriginalName()), 0, 255);
            // a versao anterior NAO e apagada do disco: fica referenciada no historico
            $db->table('terreno_documentos')->where('id', $did)->update([
                'caminho' => $caminho, 'nome_arquivo' => $nome, 'versao' => (int) $d->versao + 1,
                'situacao' => in_array($d->situacao, ['Pendente', 'Dispensado'], true) ? 'Recebido' : $d->situacao,
                'usuario' => $this->usuario(), 'updated_at' => now(),
            ]);
            $this->registrar($id, 'DOCUMENTO ANEXADO', ['tipo' => $d->tipo, 'arquivo_anterior' => $d->caminho, 'versao' => $d->versao], ['arquivo' => $nome, 'versao' => (int) $d->versao + 1]);
            $this->recalcularScore($id);
        });
    }

    public function documentoArquivo(int $id, int $did)
    {
        $this->exigir('visualizar');
        $d = $this->db()->table('terreno_documentos')->where('id', $did)->where('oportunidade_id', $id)->first();
        if (!$d || !$d->caminho || !Storage::disk('local')->exists($d->caminho)) {
            throw new TerrenoException('Arquivo não encontrado.', 404);
        }
        return $d;
    }

    public function removerDocumento(int $id, int $did): void
    {
        $this->exigir('analisar');
        $this->tx(function () use ($id, $did) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $d = $db->table('terreno_documentos')->where('id', $did)->where('oportunidade_id', $id)->first();
            if (!$d) {
                throw new TerrenoException('Documento não encontrado.', 404);
            }
            if ($d->caminho) {
                throw new TerrenoException('O documento já possui arquivo anexado e não pode ser removido. Marque-o como dispensado, com justificativa, se não for mais necessário.');
            }
            if ($d->bloqueador || $d->obrigatorio) {
                throw new TerrenoException('Documento obrigatório não pode ser removido; use "Dispensar" com justificativa.');
            }
            $db->table('terreno_documentos')->where('id', $did)->delete();
            $this->registrar($id, 'DOCUMENTO REMOVIDO', (array) $d);
        });
    }

    /* ------------------------------------------------------------ score */

    public function recalcularScore(int $id): void
    {
        $db = $this->db();
        $docs = $db->table('terreno_documentos')->where('oportunidade_id', $id)->where('obrigatorio', 1)->get();
        $an = $db->table('terreno_analises')->where('oportunidade_id', $id)->get();
        $v = $db->table('terreno_viabilidades')->where('oportunidade_id', $id)->orderByDesc('versao')->first();
        if (!$docs->count() && !$an->count()) {
            return;
        }
        $pd = $docs->count() ? $docs->filter(function ($d) { return $this->docOk($d); })->count() / $docs->count() : 0;
        $pa = $an->count() ? $an->filter(function ($a) { return $this->analiseOk($a); })->count() / $an->count() : 0;
        $min = max(0.01, (float) config('terreno.margem_minima'));
        $pm = $v ? max(0, min(1, ((float) $v->margem) / ($min * 2))) : 0;
        $db->table('terreno_oportunidades')->where('id', $id)->update(['score' => (int) round(40 * $pd + 40 * $pa + 20 * $pm)]);
    }

    /* ------------------------------------------------------------ etapas */

    /** Pendencias conforme a modalidade: terreno ja adquirido tem as proprias (regularizacao). */
    /** Centro de custo já ligado a uma aquisição nova (sem criar nada): quantos lançamentos de aquisição ele já tem e se a conclusão deve gerar outros. */
    private function centroVinculado($o): ?array
    {
        if (empty($o->ca_cod) || (($o->modalidade ?? 'NOVA') === 'EXISTENTE')) {
            return null;
        }
        $fe = new TerrenoFechamentoService();
        $ca = $this->db()->table('ca')->where('Cod', $o->ca_cod)->first();
        $l = $fe->lancamentosAquisicao((int) $o->ca_cod);
        return ['cod' => (int) $o->ca_cod, 'nome' => $ca->Ca ?? null, 'lancamentos' => $l['n'], 'total' => $l['v'], 'sem_geracao' => $fe->semGeracaoNoFluxo($o)];
    }

    private function pendenciasDaModalidade($o): array
    {
        return ($o->modalidade ?? 'NOVA') === 'EXISTENTE' ? app(TerrenoRegularizacaoService::class)->pendencias($o) : $this->pendencias($o);
    }

    /** Terreno ja adquirido nao percorre as etapas de aquisicao nova. */
    private function recusarSeExistente($o, string $acao): void
    {
        if (($o->modalidade ?? 'NOVA') === 'EXISTENTE') {
            throw new TerrenoException('Terreno já adquirido não usa ' . $acao . '. Conclua a Regularização na própria oportunidade.');
        }
    }

    public function proximaEtapa($o): ?string
    {
        $i = array_search($o->etapa, self::ORDEM, true);
        return ($i === false || $i >= count(self::ORDEM) - 1) ? null : self::ORDEM[$i + 1];
    }

    /** Pendencias que impedem sair da etapa atual. Lista vazia = pode avancar. */
    public function pendencias($o): array
    {
        $db = $this->db();
        $id = (int) $o->id;
        $p = [];
        switch ($o->etapa) {
            case 'OPORTUNIDADE':
            case 'TRIAGEM':
                if (!$o->municipio || !$o->uf) {
                    $p[] = 'Informe município e UF do terreno.';
                }
                if ((float) $o->area_total <= 0) {
                    $p[] = 'Informe a área total do terreno.';
                }
                if ((float) $o->valor_pedido <= 0) {
                    $p[] = 'Informe o valor pedido.';
                }
                $prop = $db->table('terreno_proprietarios')->where('oportunidade_id', $id)->get();
                if (!$prop->count()) {
                    $p[] = 'Cadastre ao menos um proprietário.';
                } elseif (abs($prop->sum('percentual') - 100) > 0.01) {
                    $p[] = 'Os percentuais dos proprietários devem somar 100% (atual: ' . number_format($prop->sum('percentual'), 2, ',', '.') . '%).';
                }
                if ($o->validade_oferta && $o->validade_oferta < date('Y-m-d')) {
                    $p[] = 'A validade da oferta está vencida.';
                }
                break;
            case 'DUE_DILIGENCE':
                $an = $db->table('terreno_analises')->where('oportunidade_id', $id)->get();
                if (!$an->count()) {
                    $p[] = 'O checklist de análises não foi gerado.';
                }
                foreach ($an as $a) {
                    if ($a->bloqueador && !$this->analiseOk($a)) {
                        $p[] = 'Análise ' . self::TIPOS_ANALISE[$a->tipo] . ' pendente: ' . $a->item . ' (' . $a->situacao . ').';
                    }
                }
                foreach ($db->table('terreno_documentos')->where('oportunidade_id', $id)->get() as $d) {
                    if ($d->bloqueador && !$this->docOk($d)) {
                        $p[] = 'Documento obrigatório pendente: ' . $d->tipo . ' (' . $this->docSituacao($d) . ').';
                    }
                }
                break;
            case 'VIABILIDADE':
                $p[] = 'Use "Enviar para aprovação" para sair desta etapa (exige viabilidade congelada e pareceres).';
                break;
            case 'APROVACAO':
                $p[] = 'Aguardando a decisão da alçada de aprovação.';
                break;
            case 'NEGOCIACAO':
                $ap = $db->table('terreno_aprovacoes')->where('oportunidade_id', $id)->where('status', 'APROVADA')->orderByDesc('id')->first();
                if (!$ap || ($ap->validade && $ap->validade < date('Y-m-d'))) {
                    $p[] = 'A autorização de aprovação está vencida ou inexistente; solicite nova aprovação.';
                }
                if (!$db->table('terreno_propostas')->where('oportunidade_id', $id)->where('status', 'ACEITA')->exists()) {
                    $p[] = 'Nenhuma proposta foi aceita dentro da alçada aprovada.';
                }
                break;
            case 'CONTRATO':
                $c = $db->table('terreno_contratos')->where('oportunidade_id', $id)->first();
                if (!$c || $c->status !== 'ASSINADO') {
                    $p[] = 'O contrato ainda não foi assinado.';
                }
                foreach ($db->table('terreno_aprovacao_condicoes')->where('oportunidade_id', $id)->where('atendida', 0)
                    ->whereIn('aprovacao_id', function ($q) use ($id) { $q->select('id')->from('terreno_aprovacoes')->where('oportunidade_id', $id)->where('status', 'APROVADA'); })->get() as $cd) {
                    $p[] = 'Condição obrigatória não atendida: ' . $cd->texto;
                }
                $doc = $db->table('terreno_documentos')->where('oportunidade_id', $id)->where('tipo', 'Contrato assinado')->first();
                if (!$doc || !$this->docOk($doc)) {
                    $p[] = 'Anexe o contrato assinado ao dossiê.';
                }
                if ($c) {
                    $plan = $db->table('terreno_pagamentos')->where('oportunidade_id', $id)->whereIn('tipo', config('terreno.tipos_preco'))->where('status', '<>', 'CANCELADO')->sum('valor');
                    if ($this->centavos($plan) !== $this->centavos($c->valor - $c->permuta)) {
                        $p[] = 'O cronograma de pagamentos (sinal + parcelas: ' . $this->brl($plan) . ') deve fechar com a parte em dinheiro do contrato (' . $this->brl($c->valor - $c->permuta) . ').';
                    }
                }
                break;
            case 'FECHAMENTO':
                // lista o que de fato falta (a mesma conferência que bloqueia o "Concluir aquisição"), em vez de uma instrução genérica
                $p = (new TerrenoFechamentoService())->pendenciasConclusao($o->id, $o);
                if (!$p) {
                    $p[] = 'Tudo pronto: abra a aba Fechamento e clique em "Concluir aquisição".';
                }
                break;
        }
        return $p;
    }

    /** Gera os checklists de analise e documentos ao entrar em Due diligence (nunca duplica). */
    private function gerarChecklists(int $id): void
    {
        $db = $this->db();
        if (!$db->table('terreno_analises')->where('oportunidade_id', $id)->exists()) {
            foreach (config('terreno.analises_padrao') as [$tipo, $item, $bloq]) {
                $db->table('terreno_analises')->insert(['oportunidade_id' => $id, 'tipo' => $tipo, 'item' => $item, 'bloqueador' => $bloq ? 1 : 0, 'situacao' => 'Pendente', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        app(TerrenoParecerItemService::class)->gerarPadrao($id);
        $existentes = $db->table('terreno_documentos')->where('oportunidade_id', $id)->pluck('tipo')->all();
        foreach (config('terreno.documentos_padrao') as [$tipo, $obrig, $bloq]) {
            if (!in_array($tipo, $existentes, true)) {
                $db->table('terreno_documentos')->insert(['oportunidade_id' => $id, 'tipo' => $tipo, 'obrigatorio' => $obrig ? 1 : 0, 'bloqueador' => $bloq ? 1 : 0, 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function avancar(int $id): array
    {
        $this->exigir('avancar');
        return $this->tx(function () use ($id) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->recusarSeExistente($o, 'o avanço de etapas');
            $permitidas = ['OPORTUNIDADE', 'TRIAGEM', 'DUE_DILIGENCE', 'NEGOCIACAO', 'CONTRATO'];
            if (!in_array($o->etapa, $permitidas, true)) {
                throw new TerrenoException($o->etapa === 'VIABILIDADE' ? 'Use "Enviar para aprovação".' : ($o->etapa === 'APROVACAO' ? 'A etapa de Aprovação só avança pela decisão da alçada.' : 'Use "Concluir aquisição".'));
            }
            $pend = $this->pendencias($o);
            if ($pend && config('terreno.bloquear_avanco_pendencias')) {
                throw new TerrenoException(array_merge(['Não é possível avançar. Resolva as pendências:'], $pend));
            }
            $nova = $this->proximaEtapa($o);

            if ($o->etapa === 'TRIAGEM') {
                $this->gerarChecklists($id);
            }
            if ($o->etapa === 'NEGOCIACAO') {
                $prop = $db->table('terreno_propostas')->where('oportunidade_id', $id)->where('status', 'ACEITA')->orderByDesc('rodada')->first();
                if ($prop) { // sem proposta aceita (avanco com pendencia) nao ha dados para gerar a minuta
                    $dados = ['proposta_id' => $prop->id, 'valor' => $prop->valor, 'entrada' => $prop->entrada, 'permuta' => $prop->permuta, 'permuta_descricao' => $prop->permuta_descricao, 'parcelas' => $prop->parcelas, 'updated_at' => now()];
                    if ($db->table('terreno_contratos')->where('oportunidade_id', $id)->exists()) {
                        $db->table('terreno_contratos')->where('oportunidade_id', $id)->where('status', '<>', 'ASSINADO')->update($dados);
                    } else {
                        $db->table('terreno_contratos')->insert($dados + ['oportunidade_id' => $id, 'status' => 'MINUTA', 'usuario' => $this->usuario(), 'created_at' => now()]);
                    }
                }
                if (!$db->table('terreno_documentos')->where('oportunidade_id', $id)->where('tipo', 'Contrato assinado')->exists()) {
                    $db->table('terreno_documentos')->insert(['oportunidade_id' => $id, 'tipo' => 'Contrato assinado', 'obrigatorio' => 1, 'bloqueador' => 1, 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            if ($o->etapa === 'CONTRATO') {
                if (!$db->table('terreno_fechamento')->where('oportunidade_id', $id)->exists()) {
                    $db->table('terreno_fechamento')->insert(['oportunidade_id' => $id, 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
                }
            }

            $db->table('terreno_oportunidades')->where('id', $id)->update(['etapa' => $nova, 'updated_at' => now()]);
            // o avanco com pendencias fica registrado no historico
            $this->registrar($id, 'ETAPA ALTERADA', ['etapa' => $o->etapa], ['etapa' => $nova], $pend ? mb_substr('Avançou com pendências: ' . implode(' | ', $pend), 0, 3000) : null, $o->etapa, $nova);
            $this->recalcularScore($id);
            return ['etapa' => $nova];
        });
    }

    public function retornar(int $id, string $destino, string $justificativa): array
    {
        $this->exigir('avancar');
        $justificativa = trim($justificativa);
        return $this->tx(function () use ($id, $destino, $justificativa) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->recusarSeExistente($o, 'o retorno de etapas');
            $iAtual = array_search($o->etapa, self::ORDEM, true);
            $iDest = array_search($destino, self::ORDEM, true);
            if ($iDest === false || $iDest >= $iAtual) {
                throw new TerrenoException('Selecione uma etapa anterior à atual.');
            }
            if (in_array($o->etapa, ['FECHAMENTO', 'CONCLUIDA'], true)) {
                throw new TerrenoException('Após a assinatura do contrato a oportunidade não pode retornar. Se necessário, cancele com justificativa.');
            }
            $c = $db->table('terreno_contratos')->where('oportunidade_id', $id)->first();
            if ($c && $c->status === 'ASSINADO') {
                throw new TerrenoException('O contrato já está assinado; não é possível retornar etapas.');
            }
            if ($o->etapa === 'CONTRATO' && $destino !== 'NEGOCIACAO') {
                throw new TerrenoException('Do contrato só é possível retornar para a Negociação.');
            }
            if ($iDest < array_search('NEGOCIACAO', self::ORDEM, true)) {
                // a aprovacao deixa de valer: nova decisao sera necessaria
                $db->table('terreno_aprovacoes')->where('oportunidade_id', $id)->whereIn('status', ['PREPARADA', 'APROVADA'])->update(['status' => 'SUPERADA', 'updated_at' => now()]);
                $db->table('terreno_propostas')->where('oportunidade_id', $id)->whereIn('status', ['ENVIADA', 'CONTRAPROPOSTA', 'ACEITA'])->update(['status' => 'SUPERADA', 'updated_at' => now()]);
            } elseif ($o->etapa === 'CONTRATO') {
                $db->table('terreno_propostas')->where('oportunidade_id', $id)->where('status', 'ACEITA')->update(['status' => 'SUPERADA', 'updated_at' => now()]);
            }
            $db->table('terreno_oportunidades')->where('id', $id)->update(['etapa' => $destino, 'updated_at' => now()]);
            $this->registrar($id, 'ETAPA RETORNADA', ['etapa' => $o->etapa], ['etapa' => $destino], $justificativa, $o->etapa, $destino);
            return ['etapa' => $destino];
        });
    }

    public function encerrar(int $id, string $status, string $justificativa): void
    {
        $this->exigir($status === 'RECUSADA' ? 'aprovar' : 'avancar');
        if (!in_array($status, ['RECUSADA', 'CANCELADA'], true)) {
            throw new TerrenoException('Status inválido.');
        }
        $justificativa = trim($justificativa);
        $this->tx(function () use ($id, $status, $justificativa) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            if ($db->table('terreno_ativos')->where('oportunidade_id', $id)->exists() || $db->table('terreno_pagamentos')->where('oportunidade_id', $id)->where('status', 'GERADO')->exists()) {
                throw new TerrenoException('Já existe ativo/financeiro gerado; a oportunidade não pode ser cancelada.');
            }
            $db->table('terreno_oportunidades')->where('id', $id)->update(['status' => $status, 'motivo_encerramento' => mb_substr($justificativa, 0, 255), 'updated_at' => now()]);
            $db->table('terreno_aprovacoes')->where('oportunidade_id', $id)->whereIn('status', ['PREPARADA', 'APROVADA'])->update(['status' => 'SUPERADA', 'updated_at' => now()]);
            $this->registrar($id, $status === 'RECUSADA' ? 'OPORTUNIDADE RECUSADA' : 'OPORTUNIDADE CANCELADA', ['status' => $o->status], ['status' => $status], $justificativa, $o->etapa, $o->etapa);
        });
    }

    /* ------------------------------------------------------------ exclusao */

    public function dependencias(int $id): array
    {
        $db = $this->db();
        $dep = [];
        foreach (['terreno_viabilidades' => 'viabilidade(s)', 'terreno_pareceres' => 'parecer(es)', 'terreno_aprovacoes' => 'aprovação(ões)', 'terreno_propostas' => 'proposta(s)',
                     'terreno_contratos' => 'contrato(s)', 'terreno_pagamentos' => 'pagamento(s)', 'terreno_ativos' => 'ativo(s)'] as $t => $rot) {
            $n = $db->table($t)->where('oportunidade_id', $id)->count();
            if ($n) {
                $dep[] = $n . ' ' . $rot;
            }
        }
        $n = $db->table('terreno_documentos')->where('oportunidade_id', $id)->whereNotNull('caminho')->count();
        if ($n) {
            $dep[] = $n . ' documento(s) anexado(s)';
        }
        $n = $db->table('terreno_parecer_itens')->where('oportunidade_id', $id)->whereNotNull('caminho')->count();
        if ($n) {
            $dep[] = $n . ' documento(s) de parecer anexado(s)';
        }
        $n = $db->table('terreno_analises')->where('oportunidade_id', $id)->where('situacao', '<>', 'Pendente')->count();
        if ($n) {
            $dep[] = $n . ' análise(s) preenchida(s)';
        }
        return $dep;
    }

    public function excluir(int $id, string $justificativa): void
    {
        $this->exigir('excluir');
        $justificativa = trim($justificativa);
        if (mb_strlen($justificativa) < 10) {
            throw new TerrenoException('Informe a justificativa da exclusão (mínimo de 10 caracteres).');
        }
        $this->tx(function () use ($id, $justificativa) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $dep = $this->dependencias($id);
            if ($dep) {
                throw new TerrenoException(array_merge(['A oportunidade não pode ser excluída porque possui vínculos:'], $dep, ['Use "Cancelar oportunidade" para encerrá-la mantendo o histórico.']));
            }
            $snap = ['oportunidade' => (array) $o, 'proprietarios' => $db->table('terreno_proprietarios')->where('oportunidade_id', $id)->get()->all()];
            foreach (['terreno_proprietarios', 'terreno_analises', 'terreno_documentos', 'terreno_parecer_itens', 'terreno_fechamento'] as $t) {
                $db->table($t)->where('oportunidade_id', $id)->delete();
            }
            $db->table('terreno_oportunidades')->where('id', $id)->delete();
            $this->registrar($id, 'OPORTUNIDADE EXCLUÍDA', $snap, null, $justificativa, $o->etapa, null);
        });
    }
}

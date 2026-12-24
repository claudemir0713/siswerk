<?php

namespace App\Services\Orcamento;

use App\Services\Terreno\TerrenoException;

/**
 * Orcamento Executivo: versoes (imutaveis apos submetidas), parametros, EAP, quantitativos, precificacao por servico,
 * comparacoes e leitura consolidada para a tela. O pacote executivo e lido, nunca alterado.
 */
class OrcService extends OrcBase
{
    // ------------------------------------------------------------------ versoes
    private function pacoteLiberado(int $empId)
    {
        return $this->db()->table('prj_pacotes')->where('emp_id', $empId)->where('situacao', 'LIBERADO')->orderByDesc('versao')->first();
    }

    private function areaPacote(int $pacoteId): float
    {
        $d = $this->db()->table('prj_pacote_itens')->where('pacote_id', $pacoteId)->where('tipo', 'QUADRO_AREAS')->value('dados');
        $j = $d ? json_decode($d, true) : null;
        $s = 0.0;
        foreach (($j['unidades'] ?? []) as $u) {
            $s += (float) ($u['area_total'] ?? 0);
        }
        return round($s, 2);
    }

    private function parametros(array $in, $emp, $pacote, $base = null): array
    {
        $cfg = config('orcamento');
        $erros = [];
        $comp = $this->txt($in['competencia'] ?? ($base->competencia ?? ''), 7);
        if ($comp !== null && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $comp)) { $erros[] = 'Competência SINAPI inválida (use AAAA-MM).'; }
        $uf = strtoupper((string) ($in['uf'] ?? ($base->uf ?? 'SC')));
        if (!in_array($uf, $cfg['sinapi']['ufs_aceitas'], true)) { $erros[] = 'UF inválida.'; }
        $reg = (string) ($in['regime'] ?? ($base->regime ?? 'NAO_DESONERADO'));
        if (!isset($cfg['sinapi']['regimes'][$reg])) { $erros[] = 'Regime inválido.'; }
        $bdi = $this->num($in['bdi'] ?? ($base->bdi ?? $emp->bdi ?? 0));
        $enc = $this->num($in['encargos_pct'] ?? ($base->encargos_pct ?? 0));
        $ret = $this->num($in['retencao_pct'] ?? ($base->retencao_pct ?? 0));
        $dias = (int) ($in['cond_pgto_dias'] ?? ($base->cond_pgto_dias ?? 30));
        if ($bdi < 0 || $bdi > 100) { $erros[] = 'BDI deve estar entre 0 e 100%.'; }
        if ($enc < 0 || $enc > 300) { $erros[] = 'Encargos devem estar entre 0 e 300%.'; }
        if ($ret < 0 || $ret > 30) { $erros[] = 'Retenção deve estar entre 0 e 30%.'; }
        if ($dias < 0 || $dias > 180) { $erros[] = 'Prazo de pagamento deve estar entre 0 e 180 dias.'; }
        $db = $in['data_base'] ?? ($base->data_base ?? ($pacote->data_base ?? null));
        if ($db && !$this->dataValida((string) $db)) { $erros[] = 'Data-base inválida.'; }
        if ($erros) { throw new TerrenoException($erros); }
        // revisao do SINAPI: mantem a ja usada se a competencia/UF/regime nao mudou; senao usa a vigente (ultima publicada)
        $sinRev = 0;
        if ($comp) {
            if ($base && $base->competencia === $comp && $base->uf === $uf && $base->regime === $reg) {
                $sinRev = (int) ($base->sinapi_revisao ?? 0);
            } else {
                $sinRev = (int) (\App\Services\Sinapi\SinapiImportacaoService::revisaoVigente($this->db(), $comp, $uf, $reg) ?? 0);
            }
        }
        return ['competencia' => $comp, 'sinapi_revisao' => $sinRev, 'uf' => $uf, 'regime' => $reg, 'bdi' => $bdi, 'encargos_pct' => $enc, 'retencao_pct' => $ret, 'cond_pgto_dias' => $dias, 'data_base' => $db ?: null,
            'exige_vinculo' => array_key_exists('exige_vinculo', $in) ? (empty($in['exige_vinculo']) ? 0 : 1) : (int) ($base->exige_vinculo ?? 1)];
    }

    /** Primeiro orcamento do empreendimento: exige Pacote Executivo liberado. */
    public function criar(int $empId, array $in): int
    {
        $this->exigir('revisar');
        return $this->tx(function () use ($empId, $in) {
            $e = $this->empAcesso($empId, true);
            $db = $this->db();
            if ($db->table('orc_orcamentos')->where('emp_id', $empId)->exists()) {
                throw new TerrenoException('O empreendimento já possui orçamento. Crie uma nova revisão a partir da versão vigente.');
            }
            $pk = $this->pacoteLiberado($empId);
            if (!$pk) {
                throw new TerrenoException('O orçamento só inicia com um Pacote de Orçamento Executivo liberado no módulo Projetos, Compatibilização e Licenças.');
            }
            $p = $this->parametros($in, $e, $pk);
            $oid = (int) $db->table('orc_orcamentos')->insertGetId($p + ['emp_id' => $empId, 'versao' => 1, 'pacote_id' => $pk->id, 'pacote_hash' => $this->hashPacote((int) $pk->id), 'situacao' => 'RASCUNHO',
                'area_ref' => $this->areaPacote((int) $pk->id), 'justificativa' => $this->txt($in['justificativa'] ?? 'Orçamento inicial', 1000), 'dados_em' => now(), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $db->table('orc_eap')->insert(['orc_id' => $oid, 'pai_id' => null, 'tipo' => 'EMPREENDIMENTO', 'codigo' => '1', 'nome' => mb_substr($e->nome, 0, 150), 'ordem' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'ORÇAMENTO CRIADO', null, ['versao' => 1, 'pacote' => 'V' . $pk->versao] + $p, null, null, null, $oid);
            return $oid;
        });
    }

    /** Nova revisao: copia a versao-base (que permanece intacta), religa ao pacote liberado mais recente e exige justificativa. */
    public function revisar(int $empId, int $baseId, array $in): int
    {
        $this->exigir('revisar');
        $just = trim((string) ($in['justificativa'] ?? ''));
        if (mb_strlen($just) < 10) {
            throw new TerrenoException('Informe a justificativa da revisão (mínimo de 10 caracteres).');
        }
        return $this->tx(function () use ($empId, $baseId, $just) {
            $e = $this->empAcesso($empId, true);
            $db = $this->db();
            $b = $this->orc($empId, $baseId, true);
            if (in_array($b->situacao, ['RASCUNHO', 'EM_APROVACAO'], true)) {
                throw new TerrenoException('A versão V' . $b->versao . ' ainda está em andamento: finalize-a antes de criar outra revisão.');
            }
            if ($db->table('orc_orcamentos')->where('emp_id', $empId)->whereIn('situacao', ['RASCUNHO', 'EM_APROVACAO'])->exists()) {
                throw new TerrenoException('Já existe uma revisão em andamento para este empreendimento.');
            }
            $pk = $this->pacoteLiberado($empId);
            if (!$pk) {
                throw new TerrenoException('Não há Pacote Executivo liberado para vincular à revisão.');
            }
            $nova = (int) $db->table('orc_orcamentos')->insertGetId([
                'emp_id' => $empId, 'versao' => (int) $db->table('orc_orcamentos')->where('emp_id', $empId)->max('versao') + 1, 'pacote_id' => $pk->id, 'pacote_hash' => $this->hashPacote((int) $pk->id), 'situacao' => 'RASCUNHO',
                'data_base' => $b->data_base, 'competencia' => $b->competencia, 'sinapi_revisao' => (int) ($b->sinapi_revisao ?? 0), 'uf' => $b->uf, 'regime' => $b->regime, 'bdi' => $b->bdi, 'encargos_pct' => $b->encargos_pct, 'cond_pgto_dias' => $b->cond_pgto_dias, 'retencao_pct' => $b->retencao_pct,
                'exige_vinculo' => $b->exige_vinculo, 'justificativa' => mb_substr($just, 0, 1000), 'justificativa_viabilidade' => $b->justificativa_viabilidade, 'area_ref' => $this->areaPacote((int) $pk->id), 'base_id' => $b->id, 'dados_em' => now(),
                'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $map = [];
            $nos = $db->table('orc_eap')->where('orc_id', $baseId)->orderBy('id')->get();
            foreach ($nos as $n) {          // pais sempre antes dos filhos (ids crescentes)
                $a = (array) $n; unset($a['id']);
                $a['orc_id'] = $nova; $a['pai_id'] = $n->pai_id ? ($map[$n->pai_id] ?? null) : null;
                $map[$n->id] = (int) $db->table('orc_eap')->insertGetId($a);
            }
            foreach ($db->table('orc_quantitativos')->where('orc_id', $baseId)->get() as $q) {
                $a = (array) $q; unset($a['id']); $a['orc_id'] = $nova; $a['eap_id'] = $map[$q->eap_id];
                $db->table('orc_quantitativos')->insert($a);
            }
            foreach ($db->table('orc_itens')->where('orc_id', $baseId)->get() as $i) {
                $a = (array) $i; unset($a['id']); $a['orc_id'] = $nova; $a['eap_id'] = $map[$i->eap_id];
                $db->table('orc_itens')->insert($a);
            }
            foreach ($db->table('orc_cron_fisico')->where('orc_id', $baseId)->get() as $c) {
                $a = (array) $c; unset($a['id']); $a['orc_id'] = $nova; $a['eap_id'] = $map[$c->eap_id];
                $db->table('orc_cron_fisico')->insert($a);
            }
            $n = $db->table('orc_orcamentos')->where('id', $nova)->first();
            app(OrcPrecoService::class)->recalcular($n);
            $this->registrar($empId, 'ORÇAMENTO REVISADO', ['base' => 'V' . $b->versao, 'pacote_anterior' => (int) $b->pacote_id], ['versao' => $n->versao, 'pacote' => 'V' . $pk->versao], $just, null, null, $nova);
            return $nova;
        });
    }

    public function salvarParametros(int $empId, int $oid, array $in): void
    {
        $this->exigir('revisar');
        $this->tx(function () use ($empId, $oid, $in) {
            $e = $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $p = $this->parametros($in, $e, $this->pacote((int) $o->pacote_id), $o);
            $p['justificativa_viabilidade'] = array_key_exists('justificativa_viabilidade', $in) ? $this->txt($in['justificativa_viabilidade'], 2000) : $o->justificativa_viabilidade;
            $this->db()->table('orc_orcamentos')->where('id', $oid)->update($p + ['dados_em' => now(), 'updated_at' => now()]);
            app(OrcPrecoService::class)->recalcular($this->orc($empId, $oid));
            $this->registrar($empId, 'PARÂMETROS ALTERADOS', $this->diff($o, $p), $p, null, null, null, $oid);
        });
    }

    // ------------------------------------------------------------------ EAP
    public function salvarNo(int $empId, int $oid, array $in): int
    {
        $this->exigir('estruturar');
        return $this->tx(function () use ($empId, $oid, $in) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $cfg = config('orcamento');
            $nome = $this->txt($in['nome'] ?? '', 150);
            $erros = [];
            if (!$nome) { $erros[] = 'Informe o nome do item da EAP.'; }
            $id = (int) ($in['id'] ?? 0);
            $no = $id ? $db->table('orc_eap')->where('id', $id)->where('orc_id', $oid)->first() : null;
            if ($id && !$no) { throw new TerrenoException('Item da EAP não encontrado.', 404); }
            $tipo = $no ? $no->tipo : (string) ($in['tipo'] ?? '');
            $pai = $no ? ($no->pai_id ? $db->table('orc_eap')->where('id', $no->pai_id)->first() : null) : $db->table('orc_eap')->where('id', (int) ($in['pai_id'] ?? 0))->where('orc_id', $oid)->first();
            if (!$no) {
                if (!isset($cfg['eap_tipos'][$tipo]) || $tipo === 'EMPREENDIMENTO') { $erros[] = 'Informe o tipo do item.'; }
                elseif (!$pai) { $erros[] = 'Informe o item superior.'; }
                elseif (!in_array($tipo, $cfg['eap_filhos'][$pai->tipo], true)) { $erros[] = 'Um(a) ' . $cfg['eap_tipos'][$pai->tipo] . ' não pode conter ' . mb_strtolower($cfg['eap_tipos'][$tipo]) . '. Aceita: ' . (implode(', ', array_map(function ($t) use ($cfg) { return $cfg['eap_tipos'][$t]; }, $cfg['eap_filhos'][$pai->tipo])) ?: 'nenhum item') . '.'; }
            }
            $est = !empty($in['estrutura_id']) ? (int) $in['estrutura_id'] : null;
            $uni = !empty($in['unidade_id']) ? (int) $in['unidade_id'] : null;
            if ($est && !$db->table('emp_estrutura')->where('id', $est)->where('emp_id', $empId)->exists()) { $erros[] = 'Estrutura física não encontrada neste empreendimento.'; }
            if ($uni && !$db->table('emp_unidades')->where('id', $uni)->where('emp_id', $empId)->exists()) { $erros[] = 'Unidade não encontrada neste empreendimento.'; }
            $und = $this->txt($in['und'] ?? '', 10);
            if ($tipo === 'SERVICO' && !$und) { $erros[] = 'Informe a unidade de medida do serviço.'; }
            $cod = $this->txt($in['codigo'] ?? '', 30);
            if ($cod !== null && !preg_match('/^[A-Za-z0-9._-]+$/', $cod)) { $erros[] = 'O código aceita letras, números, ponto, hífen e sublinhado.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $dados = ['nome' => $nome, 'estrutura_id' => $est, 'unidade_id' => $uni, 'und' => $tipo === 'SERVICO' ? $und : null, 'updated_at' => now()];
            if ($no) {
                if ($cod !== null && $cod !== $no->codigo) {
                    if ($db->table('orc_eap')->where('orc_id', $oid)->where('codigo', $cod)->exists()) { throw new TerrenoException('Já existe item da EAP com o código ' . $cod . '.'); }
                    $dados['codigo'] = $cod;
                }
                $db->table('orc_eap')->where('id', $id)->update($dados);
            } else {
                if ($cod === null) {
                    $seq = (int) $db->table('orc_eap')->where('orc_id', $oid)->where('pai_id', $pai->id)->count() + 1;
                    do { $cod = $pai->codigo . '.' . $seq++; } while ($db->table('orc_eap')->where('orc_id', $oid)->where('codigo', $cod)->exists());
                } elseif ($db->table('orc_eap')->where('orc_id', $oid)->where('codigo', $cod)->exists()) {
                    throw new TerrenoException('Já existe item da EAP com o código ' . $cod . '.');
                }
                $id = (int) $db->table('orc_eap')->insertGetId($dados + ['orc_id' => $oid, 'pai_id' => $pai->id, 'tipo' => $tipo, 'codigo' => $cod, 'ordem' => (int) $db->table('orc_eap')->where('pai_id', $pai->id)->max('ordem') + 1, 'created_at' => now()]);
                if ($tipo === 'SERVICO') {
                    $db->table('orc_itens')->insert(['orc_id' => $oid, 'eap_id' => $id, 'fonte' => 'PROPRIA', 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            $this->tocar($oid);
            $this->registrar($empId, $no ? 'EAP ALTERADA' : 'EAP INCLUÍDA', $no, $dados + ['tipo' => $tipo, 'codigo' => $cod ?? ($dados['codigo'] ?? null)], null, null, null, $oid);
            return $id;
        });
    }

    public function excluirNo(int $empId, int $oid, int $nid): void
    {
        $this->exigir('excluir');
        $this->tx(function () use ($empId, $oid, $nid) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $n = $db->table('orc_eap')->where('id', $nid)->where('orc_id', $oid)->first();
            if (!$n) { throw new TerrenoException('Item da EAP não encontrado.', 404); }
            $deps = [];
            if ($n->tipo === 'EMPREENDIMENTO') { $deps[] = 'O item raiz não pode ser excluído.'; }
            if ($c = $db->table('orc_eap')->where('pai_id', $nid)->count()) { $deps[] = $c . ' item(ns) subordinado(s).'; }
            if ($c = $db->table('orc_quantitativos')->where('eap_id', $nid)->count()) { $deps[] = $c . ' quantitativo(s).'; }
            if ($c = $db->table('orc_cron_fisico')->where('eap_id', $nid)->count()) { $deps[] = 'lançamento no cronograma físico.'; }
            $it = $db->table('orc_itens')->where('eap_id', $nid)->first();
            if ($it && ($it->composicao_id || $it->sinapi_codigo || $it->prod_id || $it->preco_manual !== null)) { $deps[] = 'preço ou composição definidos.'; }
            if ($deps) { throw new TerrenoException(array_merge(['Não é possível excluir "' . $n->nome . '":'], $deps)); }
            $db->table('orc_itens')->where('eap_id', $nid)->delete();
            $db->table('orc_eap')->where('id', $nid)->delete();
            $this->tocar($oid);
            $this->registrar($empId, 'EAP EXCLUÍDA', $n, null, null, null, null, $oid);
        });
    }

    /** Gera os itens da EAP a partir da estrutura fisica (emp_estrutura) ja existente, sem duplicar os ja vinculados. */
    public function gerarEstrutura(int $empId, int $oid): array
    {
        $this->exigir('estruturar');
        return $this->tx(function () use ($empId, $oid) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $raiz = $db->table('orc_eap')->where('orc_id', $oid)->whereNull('pai_id')->first();
            $map = $db->table('orc_eap')->where('orc_id', $oid)->whereNotNull('estrutura_id')->pluck('id', 'estrutura_id')->all();
            $novos = 0;
            $linhas = $db->table('emp_estrutura')->where('emp_id', $empId)->orderBy('ordem')->orderBy('id')->get()->all();
            $pend = $linhas; $guard = 0;
            while ($pend && $guard++ < 50) {
                $resto = [];
                foreach ($pend as $l) {
                    if (isset($map[$l->id])) { continue; }
                    if ($l->pai_id && !isset($map[$l->pai_id])) { $resto[] = $l; continue; }
                    $pai = $l->pai_id ? $db->table('orc_eap')->where('id', $map[$l->pai_id])->first() : $raiz;
                    $seq = (int) $db->table('orc_eap')->where('orc_id', $oid)->where('pai_id', $pai->id)->count() + 1;
                    do { $cod = $pai->codigo . '.' . $seq++; } while ($db->table('orc_eap')->where('orc_id', $oid)->where('codigo', $cod)->exists());
                    $map[$l->id] = (int) $db->table('orc_eap')->insertGetId(['orc_id' => $oid, 'pai_id' => $pai->id, 'tipo' => config('orcamento.estrutura_para_eap')[$l->tipo] ?? 'AREA_COMUM', 'codigo' => $cod, 'nome' => mb_substr($l->nome, 0, 150), 'ordem' => (int) $l->ordem, 'estrutura_id' => $l->id, 'created_at' => now(), 'updated_at' => now()]);
                    $novos++;
                }
                $pend = $resto;
            }
            if ($novos) { $this->tocar($oid); }
            $this->registrar($empId, 'EAP GERADA DA ESTRUTURA', null, ['itens_novos' => $novos], null, null, null, $oid);
            return ['message' => $novos ? $novos . ' item(ns) incluído(s) na EAP a partir da estrutura física.' : 'A EAP já contém toda a estrutura física.'];
        });
    }

    // ------------------------------------------------------------------ quantitativos
    public function salvarQuantitativo(int $empId, int $oid, array $in): int
    {
        $this->exigir('estruturar');
        return $this->tx(function () use ($empId, $oid, $in) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $cfg = config('orcamento');
            $erros = [];
            $no = $db->table('orc_eap')->where('id', (int) ($in['eap_id'] ?? 0))->where('orc_id', $oid)->first();
            if (!$no) { $erros[] = 'Informe o item da EAP.'; }
            $desc = $this->txt($in['descricao'] ?? '', 150);
            $und = $this->txt($in['und'] ?? '', 10);
            $qtd = $this->num($in['quantidade'] ?? 0);
            $origem = (string) ($in['origem'] ?? '');
            $ref = ($in['referencia'] ?? '') === 'AREA_CONSTRUIDA' ? 'AREA_CONSTRUIDA' : null;
            $mem = $this->txt($in['memoria'] ?? '', 4000);
            if (!$desc) { $erros[] = 'Informe a descrição do quantitativo.'; }
            if (!$und) { $erros[] = 'Informe a unidade.'; }
            if ($qtd <= 0) { $erros[] = 'A quantidade deve ser maior que zero.'; }
            if (!isset($cfg['origens_quantitativo'][$origem])) { $erros[] = 'Informe a origem do quantitativo.'; }
            if (!$mem || mb_strlen($mem) < $cfg['memoria_min']) { $erros[] = 'Registre a memória de cálculo (mínimo de ' . $cfg['memoria_min'] . ' caracteres).'; }
            if ($no && $no->tipo !== 'SERVICO' && !$ref) { $erros[] = 'Quantitativos de custo só podem ser lançados em serviços. Itens superiores aceitam apenas quantitativo de referência (área construída).'; }
            if ($no && $no->tipo === 'SERVICO' && $ref) { $erros[] = 'A referência de área construída vale para bloco, pavimento, unidade ou área comum, não para serviço.'; }
            $proj = !empty($in['projeto_id']) ? (int) $in['projeto_id'] : null;
            $ver = !empty($in['versao_id']) ? (int) $in['versao_id'] : null;
            if ($origem === 'PROJETO' && (!$proj || !$ver)) { $erros[] = 'Quantitativo de projeto exige a disciplina e a versão do projeto.'; }
            if ($proj && !$db->table('emp_projetos')->where('id', $proj)->where('emp_id', $empId)->exists()) { $erros[] = 'Disciplina não encontrada.'; }
            if ($ver && !$db->table('emp_projeto_versoes')->where('id', $ver)->where('projeto_id', (int) $proj)->exists()) { $erros[] = 'A versão informada não pertence à disciplina.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $dados = ['eap_id' => $no->id, 'descricao' => $desc, 'und' => $und, 'quantidade' => round($qtd, 4), 'origem' => $origem, 'referencia' => $ref, 'memoria' => $mem, 'localizacao' => $this->txt($in['localizacao'] ?? '', 150),
                'projeto_id' => $proj, 'versao_id' => $ver, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => now()];
            $id = (int) ($in['id'] ?? 0);
            if ($id) {
                $ant = $db->table('orc_quantitativos')->where('id', $id)->where('orc_id', $oid)->first();
                if (!$ant) { throw new TerrenoException('Quantitativo não encontrado.', 404); }
                $db->table('orc_quantitativos')->where('id', $id)->update($dados);
            } else {
                $ant = null;
                $id = (int) $db->table('orc_quantitativos')->insertGetId($dados + ['orc_id' => $oid, 'created_at' => now()]);
            }
            $this->tocar($oid);
            app(OrcPrecoService::class)->recalcular($this->orc($empId, $oid));
            $this->registrar($empId, $ant ? 'QUANTITATIVO ALTERADO' : 'QUANTITATIVO INCLUÍDO', $ant, $dados, null, null, null, $oid);
            return $id;
        });
    }

    public function excluirQuantitativo(int $empId, int $oid, int $qid): void
    {
        $this->exigir('excluir');
        $this->tx(function () use ($empId, $oid, $qid) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $q = $this->db()->table('orc_quantitativos')->where('id', $qid)->where('orc_id', $oid)->first();
            if (!$q) { throw new TerrenoException('Quantitativo não encontrado.', 404); }
            $this->db()->table('orc_quantitativos')->where('id', $qid)->delete();
            $this->tocar($oid);
            app(OrcPrecoService::class)->recalcular($this->orc($empId, $oid));
            $this->registrar($empId, 'QUANTITATIVO EXCLUÍDO', $q, null, null, null, null, $oid);
        });
    }

    // ------------------------------------------------------------------ precificacao
    public function salvarItem(int $empId, int $oid, array $in): void
    {
        $this->exigir('precificar');
        $this->tx(function () use ($empId, $oid, $in) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $it = $db->table('orc_itens')->where('orc_id', $oid)->where('eap_id', (int) ($in['eap_id'] ?? 0))->first();
            if (!$it) { throw new TerrenoException('Serviço não encontrado na EAP.', 404); }
            $fonte = (string) ($in['fonte'] ?? '');
            $erros = [];
            if (!isset(config('orcamento.fontes_preco_item')[$fonte])) { $erros[] = 'Informe a fonte do preço.'; }
            $comp = !empty($in['composicao_id']) ? (int) $in['composicao_id'] : null;
            $sin = $this->txt($in['sinapi_codigo'] ?? '', 20);
            $prod = !empty($in['prod_id']) ? (int) $in['prod_id'] : null;
            $man = ($in['preco_manual'] ?? '') === '' ? null : $this->num($in['preco_manual']);
            $bdi = ($in['bdi_pct'] ?? '') === '' ? null : $this->num($in['bdi_pct']);
            $just = $this->txt($in['justificativa'] ?? '', 255);
            if ($comp) {
                $c = $db->table('orc_composicoes')->where('id', $comp)->first();
                if (!$c) { $erros[] = 'Composição não encontrada.'; }
                elseif ($c->situacao === 'RASCUNHO') { $erros[] = 'A composição ' . $c->codigo . ' V' . $c->versao . ' ainda é rascunho. Publique-a antes de usar no orçamento.'; }
            }
            if ($fonte === 'PROPRIA' && !$comp) { $erros[] = 'Selecione a composição própria.'; }
            if ($fonte === 'SINAPI' && (!$sin || $this->sinapiMissing($o, $sin))) { $erros[] = 'Informe um código de composição SINAPI existente na competência ' . ($o->competencia ?: '(não definida)') . '/' . $o->uf . '.'; }
            if ($fonte === 'COMPRA' && (!$prod || !$db->table('prod')->where('Id', $prod)->exists())) { $erros[] = 'Selecione o produto cadastrado para usar a última compra.'; }
            if ($fonte === 'MANUAL' && ($man === null || $man <= 0)) { $erros[] = 'Informe o valor manual.'; }
            if (in_array($fonte, ['MANUAL', 'COMPRA'], true) && (!$just || mb_strlen($just) < 10)) { $erros[] = 'Justifique a adoção de preço ' . ($fonte === 'MANUAL' ? 'manual' : 'pela última compra') . ' (mínimo de 10 caracteres).'; }
            if ($bdi !== null && ($bdi < 0 || $bdi > 100)) { $erros[] = 'BDI deve estar entre 0 e 100%.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $dados = ['fonte' => $fonte, 'composicao_id' => $comp, 'sinapi_codigo' => $sin, 'prod_id' => $prod, 'preco_manual' => $man, 'bdi_pct' => $bdi, 'justificativa' => $just, 'updated_at' => now()];
            $db->table('orc_itens')->where('id', $it->id)->update($dados);
            $this->tocar($oid);
            app(OrcPrecoService::class)->recalcular($this->orc($empId, $oid));
            $this->registrar($empId, 'PREÇO DO SERVIÇO DEFINIDO', $this->diff($it, $dados), $dados + ['eap_id' => $it->eap_id], $just, null, null, $oid);
        });
    }

    private function sinapiMissing($o, string $codigo): bool
    {
        return app(OrcPrecoService::class)->sinapiPreco($o, 'COMPOSICAO', $codigo) === null;
    }

    public function recalcular(int $empId, int $oid): void
    {
        $this->exigir('precificar');
        $this->tx(function () use ($empId, $oid) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            app(OrcPrecoService::class)->recalcular($o);
            $this->tocar($oid);
            $this->registrar($empId, 'PREÇOS RECALCULADOS', null, null, null, null, null, $oid);
        });
    }

    /** Orcamento analitico de um servico: composicao, quantidade, custos por insumo e comparacao de fontes. */
    public function analitico(int $empId, int $oid, int $eapId): array
    {
        $this->exigir('visualizar');
        $this->empAcesso($empId);
        $o = $this->orc($empId, $oid);
        $db = $this->db();
        $no = $db->table('orc_eap')->where('id', $eapId)->where('orc_id', $oid)->first();
        $it = $db->table('orc_itens')->where('eap_id', $eapId)->first();
        if (!$no || !$it) { throw new TerrenoException('Serviço não encontrado.', 404); }
        $cc = $it->composicao_id ? app(OrcPrecoService::class)->custoComposicao($o, (int) $it->composicao_id) : null;
        $q = (float) $it->quantidade;
        if ($cc) {
            foreach ($cc['linhas'] as &$l) { $l['total'] = round($l['custo'] * $q, 2); $l['qtd'] = round($l['coeficiente'] * $q * (1 + $l['perda_pct'] / 100), 4); }
        }
        return ['no' => $no, 'item' => $it, 'composicao' => $cc];
    }

    // ------------------------------------------------------------------ comparacoes
    /** EAP com totais acumulados (soma dos filhos). */
    public function arvore(int $oid): array
    {
        $db = $this->db();
        $nos = $db->table('orc_eap')->where('orc_id', $oid)->orderBy('id')->get();
        $tot = $db->table('orc_itens')->where('orc_id', $oid)->pluck('total', 'eap_id')->all();
        $acum = [];
        foreach ($nos as $n) { $acum[$n->id] = (float) ($tot[$n->id] ?? 0); }
        $pai = $nos->pluck('pai_id', 'id')->all();
        foreach ($nos->reverse() as $n) { if ($n->pai_id && isset($acum[$n->pai_id])) { $acum[$n->pai_id] += $acum[$n->id]; } }
        $r = [];
        foreach ($nos as $n) { $n->total = round($acum[$n->id], 2); $r[] = $n; }
        usort($r, function ($a, $b) { return strnatcmp($a->codigo, $b->codigo); });
        return $r;
    }

    public function comparar(int $empId, int $a, int $b): array
    {
        $this->exigir('visualizar');
        $this->empAcesso($empId);
        $oa = $this->orc($empId, $a); $ob = $this->orc($empId, $b);
        $ta = []; foreach ($this->arvore($a) as $n) { $ta[$n->codigo] = ['nome' => $n->nome, 'tipo' => $n->tipo, 'total' => $n->total]; }
        $tb = []; foreach ($this->arvore($b) as $n) { $tb[$n->codigo] = ['nome' => $n->nome, 'tipo' => $n->tipo, 'total' => $n->total]; }
        $linhas = [];
        foreach (array_unique(array_merge(array_keys($ta), array_keys($tb))) as $cod) {
            $va = $ta[$cod]['total'] ?? null; $vb = $tb[$cod]['total'] ?? null;
            if ($va !== null && $vb !== null && abs($va - $vb) < 0.005) { continue; }
            $linhas[] = ['codigo' => $cod, 'nome' => ($tb[$cod]['nome'] ?? $ta[$cod]['nome']), 'tipo' => ($tb[$cod]['tipo'] ?? $ta[$cod]['tipo']), 'a' => $va, 'b' => $vb, 'dif' => round(($vb ?? 0) - ($va ?? 0), 2), 'situacao' => $va === null ? 'Novo' : ($vb === null ? 'Removido' : 'Alterado')];
        }
        usort($linhas, function ($x, $y) { return strnatcmp($x['codigo'], $y['codigo']); });
        return ['a' => ['id' => $oa->id, 'versao' => $oa->versao, 'total' => (float) $oa->total, 'justificativa' => $oa->justificativa], 'b' => ['id' => $ob->id, 'versao' => $ob->versao, 'total' => (float) $ob->total, 'justificativa' => $ob->justificativa], 'linhas' => $linhas];
    }

    /** Viabilidade x orcamento anterior x atual x comprometido x projecao final. */
    public function comparativo($e, $o): array
    {
        $db = $this->db();
        $via = $db->table('emp_viabilidades')->where('emp_id', $e->id)->where('congelada', 1)->orderByDesc('versao')->first();
        $ant = $db->table('orc_orcamentos')->where('emp_id', $e->id)->where('versao', '<', $o->versao)->whereIn('situacao', ['APROVADO', 'SUPERADO'])->orderByDesc('versao')->first();
        $contr = (float) $db->table('prj_contratos')->where('emp_id', $e->id)->where('situacao', '<>', 'Cancelado')->sum('valor')
            + (float) $db->table('prj_aditivos')->where('emp_id', $e->id)->where('situacao', 'Aprovado')->sum('valor');
        $ped = 0.0;
        if ($e->ca_cod) {
            $ped = (float) $db->table('pedido')->where('id_centro_custo', (int) $e->ca_cod)->whereRaw("UPPER(COALESCE(status,'')) NOT LIKE 'CANCEL%'")->sum('total');
        }
        $atual = (float) $o->total;
        $comp = round($contr + $ped, 2);
        return ['viabilidade' => $via ? (float) $via->custo_construcao : null, 'viabilidade_versao' => $via ? (int) $via->versao : null, 'anterior' => $ant ? (float) $ant->total : null, 'anterior_versao' => $ant ? (int) $ant->versao : null,
            'atual' => $atual, 'comprometido' => $comp, 'comprometido_projetos' => round($contr, 2), 'comprometido_pedidos' => round($ped, 2), 'projecao' => round($comp + max(0, $atual - $comp), 2),
            'dif_viabilidade_pct' => ($via && (float) $via->custo_construcao > 0) ? round(($atual - (float) $via->custo_construcao) / (float) $via->custo_construcao * 100, 2) : null];
    }

    public function alertasPacote($o): array
    {
        $a = [];
        $p = $this->pacote((int) $o->pacote_id);
        $lib = $this->pacoteLiberado((int) $o->emp_id);
        if (!$p) { return ['O pacote executivo vinculado não foi encontrado.']; }
        if ($lib && (int) $lib->id !== (int) $p->id && (int) $lib->versao > (int) $p->versao) {
            $a[] = 'O Pacote Executivo V' . $lib->versao . ' foi liberado depois da V' . $p->versao . ' vinculada a este orçamento. ' . ($o->situacao === 'APROVADO' ? 'A linha de base aprovada permanece; crie uma nova revisão para incorporar o pacote atual.' : 'Crie uma nova revisão para religar o orçamento ao pacote atual.');
        }
        if ($p->situacao !== 'LIBERADO' && !($lib && (int) $lib->id !== (int) $p->id)) {
            $a[] = 'O pacote executivo vinculado está ' . $p->situacao . '.';
        }
        if ($o->pacote_hash && $this->hashPacote((int) $p->id) !== $o->pacote_hash) {
            $a[] = 'Os itens congelados do pacote V' . $p->versao . ' divergem do que foi vinculado ao orçamento.';
        }
        return $a;
    }
}

<?php

namespace App\Services\Orcamento;

use App\Services\Terreno\TerrenoException;

/**
 * EAP recursiva (ate config('orcamento.eap_nivel_max') niveis): criacao com codigo gerado pelo item-pai, edicao, mudanca de pai
 * (recodifica a subarvore), ordenacao, inativacao e exclusao com justificativa, bloqueio por dependencias e auditoria.
 * Tambem define a regra anti dupla contagem: quais itens precificados entram no total (ver contagem()).
 * O "tipo" interno (ETAPA, SERVICO, ATIVIDADE, OBRA...) e mantido por compatibilidade; a "natureza" e o papel do item na EAP.
 */
class OrcEapService extends OrcBase
{
    public static function norm(?string $s): string
    {
        $s = mb_strtolower(trim((string) $s));
        $s = strtr($s, ['á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']);
        return preg_replace('/\s+/', ' ', $s);
    }

    /** Unidade em forma canonica (M² = m2 = M2; UND = UN) para comparar unidades de EAP, quantitativo e composicao. */
    public static function unidadeCanon(?string $u): string
    {
        $u = mb_strtoupper(trim((string) $u));
        $u = str_replace(['.', ' '], '', $u);
        return config('orcamento.unidades_alias')[$u] ?? $u;
    }

    // ------------------------------------------------------------------ leitura
    /** EAP em ordem de arvore (ordem, id) com nivel, caminho, pai, totais acumulados e indicador de contagem. */
    public function arvore(int $oid): array
    {
        $db = $this->db();
        $nos = $db->table('orc_eap')->where('orc_id', $oid)->orderBy('ordem')->orderBy('id')->get();
        $tot = $db->table('orc_itens')->where('orc_id', $oid)->pluck('total', 'eap_id')->all();
        $filhos = $nos->groupBy(function ($n) { return $n->pai_id ?: 0; });
        $conta = $this->contagem($oid, $nos);
        $acum = [];
        foreach ($nos as $n) { $acum[$n->id] = (float) ($tot[$n->id] ?? 0); }
        foreach ($nos->sortByDesc('nivel') as $n) { if ($n->pai_id && isset($acum[$n->pai_id])) { $acum[$n->pai_id] += $acum[$n->id]; } }
        $r = [];
        $visita = function ($n, array $caminho) use (&$visita, &$r, $filhos, $acum, $conta, $nos) {
            $n->caminho = trim(implode(' › ', array_merge($caminho, [$n->codigo . ' ' . $n->nome])));
            $n->total = round($acum[$n->id], 2);
            $n->conta = isset($conta[$n->id]);
            $n->qtd_filhos = count($filhos[$n->id] ?? []);
            $n->pai_codigo = $n->pai_id ? ($nos->firstWhere('id', $n->pai_id)->codigo ?? null) : null;
            $r[] = $n;
            foreach ($filhos[$n->id] ?? [] as $f) { $visita($f, array_merge($caminho, [$n->codigo . ' ' . $n->nome])); }
        };
        foreach ($filhos[0] ?? [] as $raiz) { $visita($raiz, []); }
        return $r;
    }

    /**
     * Anti dupla contagem. Um item precificado entra no total se: esta ativo, todos os ancestrais estao ativos, nenhum ancestral usa
     * "valor proprio" (que ignora os filhos) e ele proprio nao esta como "somente soma dos filhos". Retorna [eap_id => true].
     */
    public function contagem(int $oid, $nos = null): array
    {
        $nos = $nos ?: $this->db()->table('orc_eap')->where('orc_id', $oid)->get();
        $por = $nos->keyBy('id');
        $r = [];
        foreach ($nos as $n) {
            if (!$n->ativo || $n->totalizacao === 'SOMENTE_FILHOS') { continue; }
            $ok = true; $x = $n->pai_id ? ($por[$n->pai_id] ?? null) : null; $g = 0;
            while ($x && $g++ < 20) {
                if (!$x->ativo || $x->totalizacao === 'PROPRIO') { $ok = false; break; }
                $x = $x->pai_id ? ($por[$x->pai_id] ?? null) : null;
            }
            if ($ok) { $r[$n->id] = true; }
        }
        return $r;
    }

    /** Ids do item e de todos os descendentes. */
    public function subarvore(int $oid, int $id): array
    {
        $db = $this->db();
        $ids = [$id]; $fila = [$id]; $g = 0;
        while ($fila && $g++ < 20) {
            $f = $db->table('orc_eap')->where('orc_id', $oid)->whereIn('pai_id', $fila)->pluck('id')->map(function ($x) { return (int) $x; })->all();
            $ids = array_merge($ids, $f); $fila = $f;
        }
        return $ids;
    }

    /** Onde cada item esta sendo usado: lista de frases "codigo nome — o que usa". */
    public function dependencias(int $oid, array $ids): array
    {
        $db = $this->db();
        $nos = $db->table('orc_eap')->where('orc_id', $oid)->whereIn('id', $ids)->get()->keyBy('id');
        $rot = function ($id) use ($nos) { $n = $nos[$id] ?? null; return $n ? $n->codigo . ' ' . $n->nome : '#' . $id; };
        $r = [];
        $grupo = function ($tabela, $col, $texto, $extra = null) use ($db, $ids, $rot, &$r) {
            $q = $db->table($tabela)->whereIn($col, $ids);
            if ($extra) { $extra($q); }
            foreach ($q->selectRaw($col . ' as e, COUNT(*) as n')->groupBy($col)->get() as $x) { $r[] = $rot($x->e) . ' — ' . $x->n . ' ' . $texto; }
        };
        $grupo('orc_quantitativos', 'eap_id', 'quantitativo(s)');
        $grupo('orc_cron_fisico', 'eap_id', 'lançamento(s) no cronograma físico');
        $grupo('orc_eap_local', 'eap_id', 'vínculo(s) na matriz EAP × Local');
        $grupo('orc_itens', 'eap_id', 'preço/composição definido(s)', function ($q) { $q->where(function ($w) { $w->whereNotNull('composicao_id')->orWhereNotNull('sinapi_codigo')->orWhereNotNull('prod_id')->orWhereNotNull('preco_manual'); }); });
        foreach (['exe_atividades' => 'atividade(s) da linha de base de execução (compras, contratos, medições e custo realizado são lançados nelas)'] as $t => $txt) {
            if ($db->getSchemaBuilder()->hasTable($t) && $db->getSchemaBuilder()->hasColumn($t, 'eap_id')) { $grupo($t, 'eap_id', $txt); }
        }
        return $r;
    }

    // ------------------------------------------------------------------ gravacao
    private function proximoCodigo(int $oid, $pai): string
    {
        $db = $this->db();
        $max = 0;
        foreach ($db->table('orc_eap')->where('orc_id', $oid)->where('pai_id', $pai->id)->pluck('codigo') as $c) {
            $seg = substr($c, strlen($pai->codigo) + 1);
            if (ctype_digit($seg)) { $max = max($max, (int) $seg); }
        }
        $seq = $max + 1;
        do { $cod = $pai->codigo . '.' . str_pad((string) $seq++, 2, '0', STR_PAD_LEFT); } while ($db->table('orc_eap')->where('orc_id', $oid)->where('codigo', $cod)->exists());
        return $cod;
    }

    private function exigirJust(?string $j): string
    {
        $j = trim((string) $j);
        if (mb_strlen($j) < 10) { throw new TerrenoException('Informe a justificativa (mínimo de 10 caracteres). Ela fica registrada na auditoria.'); }
        return mb_substr($j, 0, 255);
    }

    /** Cria (sem id) ou edita (com id) um item da EAP. A edicao exige justificativa. */
    public function salvar(int $empId, int $oid, array $in): int
    {
        $this->exigir('estruturar');
        return $this->tx(function () use ($empId, $oid, $in) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $cfg = config('orcamento');
            $erros = [];
            $id = (int) ($in['id'] ?? 0);
            $no = $id ? $db->table('orc_eap')->where('id', $id)->where('orc_id', $oid)->first() : null;
            if ($id && !$no) { throw new TerrenoException('Item da EAP não encontrado.', 404); }
            $nome = $this->txt($in['nome'] ?? '', 150);
            if (!$nome) { $erros[] = 'Informe o nome do item da EAP.'; }

            // natureza / tipo interno
            $natIn = (string) ($in['natureza'] ?? '');
            $tipoLegado = (string) ($in['tipo'] ?? '');
            if ($no) {
                $natureza = $natIn && isset($cfg['naturezas'][$natIn]) ? $natIn : $no->natureza;
                $tipo = $no->tipo;
                if ($natureza !== $no->natureza) {
                    $novoTipo = $cfg['natureza_tipo'][$natureza] ?? $no->tipo;
                    if (in_array($no->tipo, ['EMPREENDIMENTO', 'OBRA', 'BLOCO', 'PAVIMENTO', 'UNIDADE', 'AREA_COMUM'], true)) { $erros[] = 'A natureza de itens ligados à estrutura física não pode ser alterada.'; }
                    elseif ($novoTipo !== $no->tipo) {
                        $dep = $this->dependencias($oid, [$no->id]);
                        $filhos = $db->table('orc_eap')->where('pai_id', $no->id)->count();
                        if ($dep || $filhos) { $erros[] = 'Para mudar de ' . $cfg['naturezas'][$no->natureza] . ' para ' . $cfg['naturezas'][$natureza] . ' o item não pode ter filhos nem vínculos: ' . implode('; ', array_slice($dep, 0, 3)) . ($filhos ? ' ' . $filhos . ' filho(s).' : ''); }
                        $tipo = $novoTipo;
                    }
                }
            } else {
                if ($natIn && isset($cfg['naturezas'][$natIn])) { $natureza = $natIn; $tipo = $cfg['natureza_tipo'][$natIn]; }
                elseif (in_array($tipoLegado, ['OBRA', 'BLOCO', 'PAVIMENTO', 'UNIDADE', 'AREA_COMUM'], true)) { $natureza = 'AGRUPADOR'; $tipo = $tipoLegado; }
                else { $natureza = null; $tipo = null; $erros[] = 'Informe a natureza do item.'; }
            }
            $pai = $no ? ($no->pai_id ? $db->table('orc_eap')->where('id', $no->pai_id)->first() : null) : $db->table('orc_eap')->where('id', (int) ($in['pai_id'] ?? 0))->where('orc_id', $oid)->first();
            if (!$no) {
                if (!$pai) { $erros[] = 'Informe o item superior.'; }
                else {
                    if (!$pai->ativo) { $erros[] = 'O item superior está inativo.'; }
                    if ($tipo && !in_array($tipo, $cfg['eap_filhos'][$pai->tipo] ?? [], true)) {
                        $aceita = array_unique(array_map(function ($t) use ($cfg) { return $cfg['eap_tipos'][$t]; }, $cfg['eap_filhos'][$pai->tipo] ?? []));
                        $erros[] = 'Um(a) ' . $cfg['eap_tipos'][$pai->tipo] . ' não pode conter ' . mb_strtolower($cfg['naturezas'][$natureza] ?? $cfg['eap_tipos'][$tipo]) . '. Aceita: ' . (implode(', ', $aceita) ?: 'nenhum item') . '.';
                    }
                    if ($pai->nivel + 1 > $cfg['eap_nivel_max']) { $erros[] = 'A EAP aceita no máximo ' . $cfg['eap_nivel_max'] . ' níveis; "' . $pai->nome . '" já está no nível ' . $pai->nivel . '.'; }
                }
            }
            $est = !empty($in['estrutura_id']) ? (int) $in['estrutura_id'] : null;
            $uni = !empty($in['unidade_id']) ? (int) $in['unidade_id'] : null;
            if ($est && !$db->table('emp_estrutura')->where('id', $est)->where('emp_id', $empId)->exists()) { $erros[] = 'Estrutura física não encontrada neste empreendimento.'; }
            if ($uni && !$db->table('emp_unidades')->where('id', $uni)->where('emp_id', $empId)->exists()) { $erros[] = 'Unidade física não encontrada neste empreendimento.'; }
            $und = $this->txt($in['und'] ?? '', 10);
            if (($tipo ?? null) === 'SERVICO' && !$und) { $erros[] = 'Informe a unidade de medida do serviço (não é a unidade física do empreendimento).'; }
            $tot = (string) ($in['totalizacao'] ?? '');
            if ($tot === '') { $tot = $no ? $no->totalizacao : ($cfg['totalizacao_padrao'][$natureza ?? 'AGRUPADOR'] ?? 'SOMENTE_FILHOS'); }
            if (!isset($cfg['totalizacoes'][$tot])) { $erros[] = 'Regra de totalização inválida.'; }
            $cod = $this->txt($in['codigo'] ?? '', 30);
            if ($cod !== null && !preg_match('/^[A-Za-z0-9._-]+$/', $cod)) { $erros[] = 'O código aceita letras, números, ponto, hífen e sublinhado.'; }
            if ($nome && $pai && $db->table('orc_eap')->where('orc_id', $oid)->where('pai_id', $pai->id)->where('ativo', 1)->when($no, function ($q) use ($no) { $q->where('id', '!=', $no->id); })->get(['nome'])->contains(function ($x) use ($nome) { return self::norm($x->nome) === self::norm($nome); })) {
                $erros[] = 'Já existe "' . $nome . '" sob ' . $pai->codigo . ' ' . $pai->nome . '. Edite o existente em vez de duplicar.';
            }
            $just = null;
            if ($no) { try { $just = $this->exigirJust($in['justificativa'] ?? ''); } catch (TerrenoException $e) { $erros[] = $e->getMessage(); } }
            if ($erros) { throw new TerrenoException($erros); }

            $dados = ['nome' => $nome, 'natureza' => $natureza, 'totalizacao' => $tot, 'estrutura_id' => $est, 'unidade_id' => $uni, 'und' => $und, 'updated_at' => now()];
            if ($no) {
                if ($cod !== null && $cod !== $no->codigo) {
                    if ($db->table('orc_eap')->where('orc_id', $oid)->where('codigo', $cod)->exists()) { throw new TerrenoException('Já existe item da EAP com o código ' . $cod . '.'); }
                    $dados['codigo'] = $cod;
                }
                $dados['tipo'] = $tipo;
                $db->table('orc_eap')->where('id', $id)->update($dados);
                if ($tipo === 'SERVICO' && !$db->table('orc_itens')->where('eap_id', $id)->exists()) {
                    $db->table('orc_itens')->insert(['orc_id' => $oid, 'eap_id' => $id, 'fonte' => 'PROPRIA', 'created_at' => now(), 'updated_at' => now()]);
                }
            } else {
                if ($cod === null) { $cod = $this->proximoCodigo($oid, $pai); }
                elseif ($db->table('orc_eap')->where('orc_id', $oid)->where('codigo', $cod)->exists()) { throw new TerrenoException('Já existe item da EAP com o código ' . $cod . '.'); }
                $id = (int) $db->table('orc_eap')->insertGetId($dados + ['orc_id' => $oid, 'pai_id' => $pai->id, 'tipo' => $tipo, 'codigo' => $cod, 'nivel' => $pai->nivel + 1, 'ativo' => 1,
                    'ordem' => (int) $db->table('orc_eap')->where('pai_id', $pai->id)->max('ordem') + 1, 'created_at' => now()]);
                if ($tipo === 'SERVICO') { $db->table('orc_itens')->insert(['orc_id' => $oid, 'eap_id' => $id, 'fonte' => 'PROPRIA', 'created_at' => now(), 'updated_at' => now()]); }
            }
            $this->tocar($oid);
            app(OrcPrecoService::class)->recalcular($this->orc($empId, $oid));
            $this->registrar($empId, $no ? 'EAP ALTERADA' : 'EAP INCLUÍDA', $no, $dados + ['codigo' => $cod ?? ($dados['codigo'] ?? null)], $just, null, null, $oid);
            return $id;
        });
    }

    /** Muda o pai de um item (e da subarvore): recodifica pelos codigos do novo pai e ajusta os niveis. */
    public function mover(int $empId, int $oid, int $id, int $novoPaiId, ?string $just): array
    {
        $this->exigir('estruturar');
        return $this->tx(function () use ($empId, $oid, $id, $novoPaiId, $just) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $cfg = config('orcamento');
            $just = $this->exigirJust($just);
            $n = $db->table('orc_eap')->where('id', $id)->where('orc_id', $oid)->first();
            $p = $db->table('orc_eap')->where('id', $novoPaiId)->where('orc_id', $oid)->first();
            if (!$n || !$p) { throw new TerrenoException('Item da EAP não encontrado.', 404); }
            $erros = [];
            if (!$n->pai_id) { $erros[] = 'O item raiz não pode ser movido.'; }
            if ($n->pai_id == $p->id) { $erros[] = 'O item já está sob este pai.'; }
            $sub = $this->subarvore($oid, $id);
            if (in_array((int) $p->id, $sub, true)) { $erros[] = 'Um item não pode ser movido para dentro dele mesmo ou de um descendente.'; }
            if (!$p->ativo) { $erros[] = 'O novo pai está inativo.'; }
            if (in_array($n->tipo, ['OBRA', 'BLOCO', 'PAVIMENTO', 'UNIDADE', 'AREA_COMUM'], true)) { $erros[] = 'Itens ligados à estrutura física não são movidos pela EAP.'; }
            if (!in_array($n->tipo, $cfg['eap_filhos'][$p->tipo] ?? [], true)) { $erros[] = 'Um(a) ' . $cfg['eap_tipos'][$p->tipo] . ' não pode conter ' . mb_strtolower($cfg['eap_tipos'][$n->tipo] ?? $n->tipo) . '.'; }
            $profund = (int) $db->table('orc_eap')->whereIn('id', $sub)->max('nivel') - (int) $n->nivel;   // profundidade da subarvore
            $delta = ($p->nivel + 1) - (int) $n->nivel;
            if ($p->nivel + 1 + $profund > $cfg['eap_nivel_max']) { $erros[] = 'A subárvore ficaria no nível ' . ($p->nivel + 1 + $profund) . ' (máximo ' . $cfg['eap_nivel_max'] . ').'; }
            $irmaos = $db->table('orc_eap')->where('pai_id', $p->id)->where('ativo', 1)->get(['nome']);
            if ($irmaos->contains(function ($x) use ($n) { return self::norm($x->nome) === self::norm($n->nome); })) { $erros[] = 'Já existe "' . $n->nome . '" sob o novo pai.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $antigo = $n->codigo;
            $novo = $this->proximoCodigo($oid, $p);
            $conflito = $db->table('orc_eap')->where('orc_id', $oid)->whereNotIn('id', $sub)->where('codigo', 'like', $novo . '.%')->exists();
            if ($conflito) { throw new TerrenoException('Já existem códigos iniciados por ' . $novo . ' fora da subárvore.'); }
            foreach ($db->table('orc_eap')->whereIn('id', $sub)->get() as $x) {
                $db->table('orc_eap')->where('id', $x->id)->update([
                    'codigo' => $x->id == $n->id ? $novo : $novo . substr($x->codigo, strlen($antigo)),
                    'nivel' => $x->nivel + $delta, 'updated_at' => now(),
                ] + ($x->id == $n->id ? ['pai_id' => $p->id, 'ordem' => (int) $db->table('orc_eap')->where('pai_id', $p->id)->max('ordem') + 1] : []));
            }
            $this->tocar($oid);
            app(OrcPrecoService::class)->recalcular($this->orc($empId, $oid));
            $this->registrar($empId, 'EAP MOVIDA', ['pai' => $n->pai_id, 'codigo' => $antigo], ['pai' => $p->id, 'codigo' => $novo, 'itens' => count($sub)], $just, null, null, $oid);
            return ['message' => 'Item movido para ' . $p->codigo . ' (novo código ' . $novo . '; ' . count($sub) . ' item(ns) recodificado(s)).'];
        });
    }

    /** Sobe ou desce o item entre os irmaos (somente ordem de exibicao; os codigos nao mudam). */
    public function ordenar(int $empId, int $oid, int $id, string $sentido): void
    {
        $this->exigir('estruturar');
        $this->tx(function () use ($empId, $oid, $id, $sentido) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $n = $db->table('orc_eap')->where('id', $id)->where('orc_id', $oid)->first();
            if (!$n || !$n->pai_id) { throw new TerrenoException('Item da EAP não encontrado ou sem irmãos.', 404); }
            $irm = $db->table('orc_eap')->where('orc_id', $oid)->where('pai_id', $n->pai_id)->orderBy('ordem')->orderBy('id')->pluck('id')->map(function ($x) { return (int) $x; })->all();
            $i = array_search((int) $id, $irm, true);
            $j = $sentido === 'up' ? $i - 1 : $i + 1;
            if (!isset($irm[$j])) { return; }
            [$irm[$i], $irm[$j]] = [$irm[$j], $irm[$i]];
            foreach ($irm as $k => $x) { $db->table('orc_eap')->where('id', $x)->update(['ordem' => $k + 1]); }
            $this->tocar($oid);
            $this->registrar($empId, 'EAP REORDENADA', ['item' => $n->codigo], ['sentido' => $sentido], null, null, null, $oid);
        });
    }

    /** Inativa (ou reativa) o item e a subarvore. Itens inativos saem dos totais e das validacoes; o historico e mantido. */
    public function inativar(int $empId, int $oid, int $id, bool $inativar, ?string $just): int
    {
        $this->exigir('estruturar');
        $n = 0;
        $this->tx(function () use ($empId, $oid, $id, $inativar, $just, &$n) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $just = $this->exigirJust($just);
            $no = $db->table('orc_eap')->where('id', $id)->where('orc_id', $oid)->first();
            if (!$no) { throw new TerrenoException('Item da EAP não encontrado.', 404); }
            if (!$no->pai_id) { throw new TerrenoException('O item raiz não pode ser inativado.'); }
            if (!$inativar && $no->pai_id && !$db->table('orc_eap')->where('id', $no->pai_id)->value('ativo')) { throw new TerrenoException('Reative primeiro o item superior.'); }
            $ids = $this->subarvore($oid, $id);
            $db->table('orc_eap')->whereIn('id', $ids)->update(['ativo' => $inativar ? 0 : 1, 'inativado_just' => $inativar ? $just : null, 'inativado_em' => $inativar ? now() : null, 'updated_at' => now()]);
            $n = count($ids);
            $this->tocar($oid);
            app(OrcPrecoService::class)->recalcular($this->orc($empId, $oid));
            $this->registrar($empId, $inativar ? 'EAP INATIVADA' : 'EAP REATIVADA', ['codigo' => $no->codigo, 'nome' => $no->nome], ['itens' => $n], $just, null, null, $oid);
        });
        return $n;
    }

    /** Exclusao definitiva: so sem filhos (ou cascata) e sem nenhum vinculo. Se houver, informa exatamente onde o item e usado. */
    public function excluir(int $empId, int $oid, int $id, ?string $just, bool $cascata = false): int
    {
        $this->exigir('excluir');
        $total = 0;
        $this->tx(function () use ($empId, $oid, $id, $just, $cascata, &$total) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $just = $this->exigirJust($just);
            $n = $db->table('orc_eap')->where('id', $id)->where('orc_id', $oid)->first();
            if (!$n) { throw new TerrenoException('Item da EAP não encontrado.', 404); }
            if (!$n->pai_id) { throw new TerrenoException('O item raiz não pode ser excluído.'); }
            $ids = $cascata ? $this->subarvore($oid, $id) : [(int) $id];
            $msg = [];
            $filhos = $db->table('orc_eap')->where('pai_id', $id)->count();
            if ($filhos && !$cascata) { $msg[] = $filhos . ' item(ns) subordinado(s).'; }
            $msg = array_merge($msg, $this->dependencias($oid, $ids));
            if ($msg) {
                throw new TerrenoException(array_merge(['Não é possível excluir "' . $n->codigo . ' ' . $n->nome . '". Está em uso em:'], $msg, ['Alternativas: inativar o item (mantém o histórico), movê-lo para outro pai ou criar uma nova revisão do orçamento.']));
            }
            $db->table('orc_itens')->whereIn('eap_id', $ids)->delete();
            $db->table('orc_eap')->whereIn('id', $ids)->delete();
            $total = count($ids);
            $this->tocar($oid);
            app(OrcPrecoService::class)->recalcular($this->orc($empId, $oid));
            $this->registrar($empId, $total > 1 ? 'EAP EXCLUÍDA COM SUBITENS' : 'EAP EXCLUÍDA', $n, ['itens_excluidos' => $total], $just, null, null, $oid);
        });
        return $total;
    }

    /** Limpa a EAP: exclui todos os itens abaixo da raiz (a raiz fica). Mesmas protecoes da exclusao: so sem vinculos, com justificativa e auditoria. */
    public function limpar(int $empId, int $oid, ?string $just): int
    {
        $this->exigir('excluir');
        $total = 0;
        $this->tx(function () use ($empId, $oid, $just, &$total) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $just = $this->exigirJust($just);
            $raiz = $db->table('orc_eap')->where('orc_id', $oid)->whereNull('pai_id')->first();
            if (!$raiz) { throw new TerrenoException('EAP não encontrada.', 404); }
            $ids = array_values(array_diff($this->subarvore($oid, (int) $raiz->id), [(int) $raiz->id]));
            if (!$ids) { throw new TerrenoException('A EAP já está vazia.'); }
            $msg = $this->dependencias($oid, $ids);
            if ($msg) { throw new TerrenoException(array_merge(['Não é possível limpar a EAP. Há itens em uso:'], array_slice($msg, 0, 30), count($msg) > 30 ? ['e mais ' . (count($msg) - 30) . ' vínculo(s).'] : [], ['Remova esses vínculos ou inative os itens.'])); }
            $db->table('orc_itens')->whereIn('eap_id', $ids)->delete();
            $db->table('orc_eap')->whereIn('id', $ids)->delete();
            $db->table('orc_eap_lotes')->where('orc_id', $oid)->whereNull('desfeito_em')->update(['desfeito_em' => now(), 'desfeito_just' => 'EAP limpa: ' . mb_substr($just, 0, 230), 'desfeito_por' => $this->usuario()]);
            $total = count($ids);
            $this->tocar($oid);
            app(OrcPrecoService::class)->recalcular($this->orc($empId, $oid));
            $this->registrar($empId, 'EAP LIMPA', ['itens' => $total], null, $just, null, null, $oid);
        });
        return $total;
    }
}

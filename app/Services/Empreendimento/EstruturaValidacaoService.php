<?php

namespace App\Services\Empreendimento;

use App\Services\Terreno\TerrenoException;

/**
 * Validacao da estrutura fisica: areas por pavimento, quadro da arquitetura, unidades, vagas e fracoes.
 * "Gerada" nao e "validada": a conclusao grava uma assinatura dos dados; qualquer mudanca posterior volta a estrutura para "gerada".
 * Nada aqui altera unidades, tipologias ou fracoes.
 */
class EstruturaValidacaoService extends EmpreendimentoService
{
    const TIPOS_PAVIMENTO = ['PAVIMENTO', 'GARAGEM', 'AREA_COMUM', 'INFRA'];
    const AREA_MINIMA_VAGA = 12.0; // m2 de garagem por vaga (a vaga sozinha ja ocupa isso)

    /** A migration que cria area_computavel e a marca de validacao ja foi aplicada? */
    public function validacaoInstalada(): bool
    {
        $s = $this->db()->getSchemaBuilder();
        return $s->hasColumn('emp_estrutura', 'area_computavel') && $s->hasColumn('emp_empreendimentos', 'estrutura_validada_hash');
    }

    private function dados(int $id): array
    {
        $db = $this->db();
        return [
            'nos' => $db->table('emp_estrutura')->where('emp_id', $id)->orderBy('ordem')->orderBy('id')->get(),
            'un' => $db->table('emp_unidades')->where('emp_id', $id)->orderBy('id')->get(),
            'tip' => $db->table('emp_tipologias')->where('emp_id', $id)->orderBy('id')->get(),
            'areas' => $db->table('emp_areas')->where('emp_id', $id)->orderBy('id')->get(),
        ];
    }

    private function assinatura(array $d): string
    {
        $f = function ($linhas, array $campos) {
            $out = [];
            foreach ($linhas as $l) {
                $v = [];
                foreach ($campos as $c) {
                    $x = $l->$c ?? null;
                    $v[] = is_numeric($x) ? number_format((float) $x, 6, '.', '') : (string) $x;
                }
                $out[] = implode('|', $v);
            }
            sort($out);
            return $out;
        };
        return hash('sha256', json_encode([
            $f($d['nos'], ['id', 'pai_id', 'tipo', 'area_construida', 'area_computavel']),
            $f($d['un'], ['id', 'estrutura_id', 'tipologia_id', 'area_privativa', 'area_comum', 'vagas', 'fracao_ideal']),
            $f($d['tip'], ['id', 'quantidade', 'area_privativa', 'vagas']),
            $f($d['areas'], ['id', 'vinculo', 'area_construida']),
        ]));
    }

    /** "1, 2, 3, 5" -> "1 a 3, 5" */
    private function faixasTexto(array $nums): string
    {
        sort($nums);
        $partes = [];
        $ini = $fim = null;
        foreach ($nums as $n) {
            if ($ini !== null && $n === $fim + 1) {
                $fim = $n;
                continue;
            }
            if ($ini !== null) {
                $partes[] = $ini === $fim ? (string) $ini : $ini . ' a ' . $fim;
            }
            $ini = $fim = $n;
        }
        if ($ini !== null) {
            $partes[] = $ini === $fim ? (string) $ini : $ini . ' a ' . $fim;
        }
        return implode(', ', $partes);
    }

    private function m2(float $v): string
    {
        return number_format($v, 2, ',', '.') . ' m²';
    }

    /**
     * @return array{situacao:string, pendencias:array, resumo:array, instalado:bool}
     * cada pendencia: motivo, pavimentos, acao (areas|quadro|unidades|fracoes|tipologias), ids
     */
    public function validar(int $id): array
    {
        $db = $this->db();
        $e = $db->table('emp_empreendimentos')->where('id', $id)->first();
        if (!$e) {
            throw new TerrenoException('Empreendimento não encontrado.', 404);
        }
        $inst = $this->validacaoInstalada();
        $d = $this->dados($id);
        $pend = [];
        $add = function (string $motivo, string $acao, array $nos = []) use (&$pend) {
            $niveis = [];
            $nomes = [];
            foreach ($nos as $n) {
                if (!empty($n->nivel)) {
                    $niveis[] = (int) $n->nivel;
                } else {
                    $nomes[] = $n->nome;
                }
            }
            $onde = trim(($niveis ? $this->faixasTexto($niveis) : '') . ($nomes ? ($niveis ? '; ' : '') . implode(', ', array_slice($nomes, 0, 8)) : ''));
            $pend[] = ['motivo' => $motivo, 'pavimentos' => $onde, 'acao' => $acao, 'ids' => array_map(function ($n) { return (int) $n->id; }, $nos)];
        };

        $pav = $d['nos']->filter(function ($n) { return in_array($n->tipo, self::TIPOS_PAVIMENTO, true); })->values();
        $un = $d['un'];
        $classeDe = function ($n) { return $n->classe ?? $n->tipo; };

        if (!$un->count()) {
            $add('Nenhuma unidade cadastrada.', 'unidades');
        }
        if (!$pav->count()) {
            $add('Nenhum pavimento ou área cadastrada na estrutura.', 'unidades');
        }

        // areas obrigatorias por pavimento / item
        $zero = $pav->filter(function ($n) { return (float) $n->area_construida <= 0; })->values();
        foreach ($zero->groupBy($classeDe) as $classe => $g) {
            $add('Área construída zerada (' . $this->rotuloClasse($classe) . ').', 'areas', $g->all());
        }
        if ($inst) {
            $semComp = $pav->filter(function ($n) { return $n->area_computavel === null; })->values()->all();
            if ($semComp) {
                $add('Área computável não informada (use 0 quando o pavimento não computa).', 'areas', $semComp);
            }
            $maior = $pav->filter(function ($n) { return (float) $n->area_computavel > (float) $n->area_construida + 0.005; })->values()->all();
            if ($maior) {
                $add('Área computável maior que a área construída.', 'areas', $maior);
            }
        }

        // area privativa que ocupa cada pavimento (o duplex divide entre os dois niveis)
        $ocupa = [];
        foreach ($un as $u) {
            $sup = (int) ($u->estrutura_sup_id ?? 0);
            $parte = (float) $u->area_privativa / ($sup ? 2 : 1);
            $ocupa[(int) $u->estrutura_id] = ($ocupa[(int) $u->estrutura_id] ?? 0) + $parte;
            if ($sup) {
                $ocupa[$sup] = ($ocupa[$sup] ?? 0) + $parte;
            }
        }
        $menor = $pav->filter(function ($n) use ($ocupa) {
            $a = (float) $n->area_construida;
            return $a > 0 && ($ocupa[(int) $n->id] ?? 0) > $a + 0.005;
        })->values()->all();
        if ($menor) {
            $add('Área construída menor que a soma das áreas privativas das unidades do pavimento.', 'areas', $menor);
        }

        // unidades x tipologias
        $semArea = $un->filter(function ($u) { return (float) $u->area_privativa <= 0; })->count();
        if ($semArea) {
            $add($semArea . ' unidade(s) com área privativa zerada.', 'unidades');
        }
        foreach ($d['tip'] as $t) {
            $q = $un->where('tipologia_id', $t->id)->count();
            if ($q !== (int) $t->quantidade) {
                $add($t->codigo . ': ' . $q . ' unidade(s) cadastrada(s) de ' . (int) $t->quantidade . ' previstas.', 'tipologias');
            }
            $dif = $un->where('tipologia_id', $t->id)->filter(function ($u) use ($t) { return (int) $u->vagas !== (int) $t->vagas; })->count();
            if ($dif) {
                $add($t->codigo . ': ' . $dif . ' unidade(s) com número de vagas diferente da tipologia (' . (int) $t->vagas . ').', 'unidades');
            }
        }

        // garagem x vagas
        $vagas = (int) $un->sum('vagas');
        if ($vagas > 0) {
            $gar = $pav->filter(function ($n) { return $n->tipo === 'GARAGEM'; })->values();
            if (!$gar->count()) {
                $add('As unidades somam ' . $vagas . ' vagas, mas não há pavimento de garagem.', 'unidades');
            } else {
                $area = (float) $gar->sum('area_construida');
                if ($area > 0 && $area < $vagas * self::AREA_MINIMA_VAGA) {
                    $add('Garagem de ' . $this->m2($area) . ' é insuficiente para ' . $vagas . ' vagas (mínimo ' . $this->m2($vagas * self::AREA_MINIMA_VAGA) . ').', 'areas', $gar->all());
                }
            }
        }

        // quadro da arquitetura (tolerancia de 0,5%, minimo 1 m2)
        $construida = round((float) $pav->sum('area_construida'), 2);
        $informado = round((float) $d['areas']->sum('area_construida'), 2);
        // o quadro da arquitetura é opcional: sem ele não há pendência; informado, as áreas dos pavimentos são conferidas contra ele
        if ($informado > 0 && abs($construida - $informado) > max(1.0, $informado * 0.005)) {
            $add('Área construída dos pavimentos (' . $this->m2($construida) . ') difere do quadro da arquitetura (' . $this->m2($informado) . ') em ' . $this->m2($construida - $informado) . ', acima de 0,5%.', 'areas');
        }
        foreach ($this->quadroAreas($id)['grupos'] as $g) {
            if ($g['situacao'] === 'Revisar' && $g['chave'] !== 'UNIDADES') {
                $add($g['nome'] . ': ' . $this->m2($g['construida']) . ' na estrutura e ' . $this->m2((float) $g['informado']) . ' no quadro.', 'areas');
            }
        }
        $privInf = $d['areas']->where('vinculo', 'UNIDADES');
        if ($privInf->count()) {
            $priv = (float) $un->sum('area_privativa');
            $q = (float) $privInf->sum('area_privativa') ?: (float) $privInf->sum('area_construida');
            if (abs($priv - $q) > max(1.0, $q * 0.005)) {
                $add('Área privativa das unidades (' . $this->m2($priv) . ') difere do quadro (' . $this->m2($q) . ').', 'quadro');
            }
        }

        // fracoes: necessarias, mas sozinhas nao concluem nada
        $soma = round((float) $un->sum('fracao_ideal'), 6);
        if ($un->count() && (abs($soma - 100) > 0.0005 || $un->filter(function ($u) { return (float) $u->fracao_ideal <= 0; })->count())) {
            $add('Frações ideais somam ' . number_format($soma, 6, ',', '.') . '% (precisam fechar 100%, sem unidade zerada).', 'fracoes');
        }

        $validada = $inst && !$pend && $e->estrutura_validada_hash && hash_equals($e->estrutura_validada_hash, $this->assinatura($d));
        $situacao = !$un->count() ? 'SEM_ESTRUTURA' : ($validada ? 'VALIDADA' : ($pend ? 'GERADA_COM_PENDENCIAS' : 'GERADA_PRONTA'));

        return [
            'situacao' => $situacao,
            'instalado' => $inst,
            'pendencias' => $pend,
            'validada_em' => $validada ? $e->estrutura_validada_em : null,
            'validada_por' => $validada ? $e->estrutura_validada_por : null,
            'resumo' => ['construida' => $construida, 'computavel' => $inst ? round((float) $pav->sum('area_computavel'), 2) : null, 'quadro' => $informado, 'vagas' => $vagas],
        ];
    }

    private function rotuloClasse($c): string
    {
        $cl = config('empreendimento.estrutura_fisica.classes');
        return $cl[$c]['rotulo'] ?? (config('empreendimento.tipos_estrutura')[$c] ?? (string) $c);
    }

    /**
     * Preenche/corrige areas em lote. Linha: {pai_id, de, ate} (intervalo de pavimentos) ou {id} (item sem nivel),
     * com area_construida e/ou area_computavel por pavimento; campo vazio nao altera.
     */
    public function salvarAreas(int $id, array $linhas): int
    {
        $this->exigir('estruturar');
        $inst = $this->validacaoInstalada();
        return $this->tx(function () use ($id, $linhas, $inst) {
            $db = $this->db();
            $this->exigirAberto($this->emp($id, true));
            $nos = $db->table('emp_estrutura')->where('emp_id', $id)->whereIn('tipo', self::TIPOS_PAVIMENTO)->get();
            $num = function ($v, string $campo) {
                if ($v === null || trim((string) $v) === '') {
                    return null;
                }
                $s = trim((string) $v);
                if (strpos($s, ',') !== false) {
                    $s = str_replace(['.', ','], ['', '.'], $s);
                }
                if (!is_numeric($s) || (float) $s < 0 || (float) $s > 999999999) {
                    throw new TerrenoException('Valor inválido em ' . $campo . ': ' . $v);
                }
                return round((float) $s, 2);
            };
            $novos = [];
            foreach ($linhas as $l) {
                $c = $num($l['area_construida'] ?? null, 'Área construída');
                $p = $num($l['area_computavel'] ?? null, 'Área computável');
                if ($c === null && $p === null) {
                    continue;
                }
                if ($p !== null && !$inst) {
                    throw new TerrenoException('Para gravar a área computável, falta aplicar a migration da validação da estrutura.');
                }
                if (!empty($l['id'])) {
                    $alvo = $nos->where('id', (int) $l['id']);
                } else {
                    $de = (int) ($l['de'] ?? 0);
                    $ate = (int) ($l['ate'] ?? 0);
                    if ($de < 1 || $ate < $de) {
                        throw new TerrenoException('Intervalo inválido: De ' . $de . ' até ' . $ate . '.');
                    }
                    $pai = (int) ($l['pai_id'] ?? 0);
                    $alvo = $nos->filter(function ($n) use ($de, $ate, $pai) { return (int) $n->pai_id === $pai && $n->nivel >= $de && $n->nivel <= $ate; });
                }
                if (!$alvo->count()) {
                    throw new TerrenoException('Nenhum pavimento encontrado para uma das linhas.');
                }
                foreach ($alvo as $n) {
                    if (isset($novos[$n->id])) {
                        throw new TerrenoException('O pavimento "' . $n->nome . '" aparece em mais de uma linha.');
                    }
                    $novos[$n->id] = [$n, $c, $p];
                }
            }
            $antes = [];
            $depois = [];
            foreach ($novos as $nid => [$n, $c, $p]) {
                $up = [];
                if ($c !== null && abs((float) $n->area_construida - $c) > 0.001) {
                    $up['area_construida'] = $c;
                }
                if ($p !== null && ($n->area_computavel === null || abs((float) $n->area_computavel - $p) > 0.001)) {
                    $up['area_computavel'] = $p;
                    $up['computavel'] = $p > 0 ? 1 : 0;
                }
                if (!$up) {
                    continue;
                }
                $antes[$n->nome] = ['construida' => (float) $n->area_construida, 'computavel' => $n->area_computavel ?? null];
                $depois[$n->nome] = $up;
                $db->table('emp_estrutura')->where('id', $nid)->update($up + ['updated_at' => now()]);
            }
            if ($depois) {
                $this->registrar($id, 'ÁREAS DOS PAVIMENTOS ALTERADAS EM LOTE', $antes, $depois);
            }
            return count($depois);
        });
    }

    /** Marca a estrutura como validada (conclusao). So sem pendencias. */
    public function concluirEstrutura(int $id): void
    {
        $this->exigir('estruturar');
        if (!$this->validacaoInstalada()) {
            throw new TerrenoException('Para concluir a estrutura, falta aplicar a migration da validação da estrutura.');
        }
        $this->tx(function () use ($id) {
            $this->exigirAberto($this->emp($id, true));
            $v = $this->validar($id);
            if ($v['pendencias']) {
                throw new TerrenoException(array_merge(['A estrutura tem pendências:'], $this->textos($v['pendencias'])));
            }
            $this->db()->table('emp_empreendimentos')->where('id', $id)->update([
                'estrutura_validada_em' => now(), 'estrutura_validada_por' => (string) (\Illuminate\Support\Facades\Auth::user()->name ?? \Illuminate\Support\Facades\Auth::id()),
                'estrutura_validada_hash' => $this->assinatura($this->dados($id)), 'updated_at' => now(),
            ]);
            $this->registrar($id, 'ESTRUTURA FÍSICA VALIDADA E CONCLUÍDA', null, $v['resumo']);
        });
    }

    public function textos(array $pend): array
    {
        return array_map(function ($p) {
            return $p['motivo'] . ($p['pavimentos'] !== '' ? ' Pavimento(s): ' . $p['pavimentos'] . '.' : '');
        }, $pend);
    }
}

<?php

namespace App\Services\Empreendimento;

use App\Services\Terreno\TerrenoDecisaoService;
use App\Services\Terreno\TerrenoException;

/**
 * Viabilidade consolidada (versionada, com cenarios), aprovacao final por alcada e liberacao do empreendimento.
 * Reaproveita do modulo de Terrenos o calculo de TIR e a viabilidade congelada da compra (somente leitura).
 */
class EmpViabilidadeService extends EmpBase
{
    const CUSTOS = ['custo_terreno', 'custo_construcao', 'custo_projetos', 'custo_licencas', 'custo_comercial', 'tributos', 'custo_financeiro'];

    /** Margem (% sobre o VGV) e custo total a partir dos componentes. */
    private function totais(array $v): array
    {
        $custo = round(array_sum(array_map(function ($k) use ($v) { return (float) $v[$k]; }, self::CUSTOS)), 2);
        $vgv = (float) $v['vgv'];
        return ['custo_total' => $custo, 'margem' => $vgv > 0 ? round(($vgv - $custo) / $vgv * 100, 2) : 0.0];
    }

    private function unidadesProjetadas(int $id): int
    {
        $db = $this->db();
        $t = (int) $db->table('emp_tipologias')->where('emp_id', $id)->sum('quantidade');
        return $t ?: (int) $db->table('emp_unidades')->where('emp_id', $id)->count();
    }

    /** Recalcula e grava os tres cenarios (conservador, provavel, otimista) de uma versao. */
    private function gravarCenarios(int $id, int $vid, array $v): void
    {
        $db = $this->db();
        $db->table('emp_viab_cenarios')->where('viabilidade_id', $vid)->delete();
        $un = max(1, $this->unidadesProjetadas($id));
        foreach (config('empreendimento.cenarios') as $nome => [$desc, $dv, $dc, $fator]) {
            $vgv = round((float) $v['vgv'] * (1 + $dv / 100), 2);
            $outros = round(((float) $v['custo_total'] - (float) $v['custo_terreno']) * (1 + $dc / 100), 2);
            $custo = round((float) $v['custo_terreno'] + $outros, 2);
            $vendas = round((float) $v['vendas_mes'] * $fator, 2);
            $meses = max((int) $v['prazo_meses'], $vendas > 0 ? (int) ceil($un / $vendas) : (int) $v['prazo_meses']);
            $db->table('emp_viab_cenarios')->insert([
                'viabilidade_id' => $vid, 'cenario' => $nome, 'var_vgv' => $dv, 'var_custo' => $dc, 'vendas_mes' => $vendas, 'vgv' => $vgv, 'custo_total' => $custo,
                'margem' => $vgv > 0 ? round(($vgv - $custo) / $vgv * 100, 2) : 0,
                'tir_anual' => TerrenoDecisaoService::calcularTir($vgv, (float) $v['custo_terreno'], $outros, $meses),
            ]);
        }
    }

    /** Valores iniciais de uma nova versao: VGV das tipologias, custo do terreno incorporado e, se houver, a base da versao anterior ou da compra. */
    private function base(int $id, $e): array
    {
        $db = $this->db();
        $vgv = (float) $db->table('emp_tipologias')->where('emp_id', $id)->selectRaw('COALESCE(SUM(preco * quantidade),0) as v')->value('v');
        $ativo = $e->oportunidade_id ? $db->table('terreno_ativos')->where('oportunidade_id', $e->oportunidade_id)->first() : null;
        $ant = $db->table('emp_viabilidades')->where('emp_id', $id)->orderByDesc('versao')->first();
        $compra = $e->oportunidade_id ? $db->table('terreno_viabilidades')->where('oportunidade_id', $e->oportunidade_id)->where('congelada', 1)->orderByDesc('versao')->first() : null;
        $v = ['vgv' => $vgv, 'custo_terreno' => $ativo ? (float) $ativo->valor_total : 0, 'custo_construcao' => 0, 'custo_projetos' => 0, 'custo_licencas' => 0, 'custo_comercial' => 0, 'tributos' => 0, 'custo_financeiro' => 0,
            'prazo_meses' => 36, 'vendas_mes' => (float) $e->vendas_mes, 'premissas' => null];
        if ($e->inicio_previsto && $e->conclusao_prevista && $e->conclusao_prevista > $e->inicio_previsto) {
            $v['prazo_meses'] = max(1, (int) round((strtotime($e->conclusao_prevista) - strtotime($e->inicio_previsto)) / (30.4375 * 86400)));
        }
        if ($ant) {
            foreach (array_merge(self::CUSTOS, ['prazo_meses', 'vendas_mes', 'premissas']) as $k) {
                if ($k !== 'custo_terreno' || !$ativo) {
                    $v[$k] = $ant->$k;
                }
            }
            if ($vgv <= 0) {
                $v['vgv'] = (float) $ant->vgv;
            }
        } elseif ($compra) {
            $v['custo_construcao'] = (float) $compra->custo_construcao;
            $v['custo_projetos'] = (float) $compra->custo_projetos;
            $v['custo_comercial'] = (float) $compra->custo_comercial;
            $v['prazo_meses'] = (int) $compra->prazo_meses ?: 36;
            if ($v['vgv'] <= 0) {
                $v['vgv'] = (float) $compra->vgv;
            }
        }
        return $v;
    }

    public function novaVersao(int $id): array
    {
        $this->exigir('viabilizar');
        return $this->tx(function () use ($id) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $ult = $db->table('emp_viabilidades')->where('emp_id', $id)->orderByDesc('versao')->first();
            if ($ult && !$ult->congelada) {
                throw new TerrenoException('A versão V' . $ult->versao . ' ainda não foi congelada; edite ou congele antes de criar outra.');
            }
            $v = $this->base($id, $e);
            $t = $this->totais($v);
            $versao = ($ult ? (int) $ult->versao : 0) + 1;
            $vid = (int) $db->table('emp_viabilidades')->insertGetId($v + $t + ['emp_id' => $id, 'versao' => $versao, 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $v += $t;
            $tir = $this->tir($id, $v);
            $db->table('emp_viabilidades')->where('id', $vid)->update(['tir_anual' => $tir]);
            $this->gravarCenarios($id, $vid, $v);
            $this->registrar($id, 'VIABILIDADE CRIADA', null, ['versao' => $versao, 'vgv' => $v['vgv'], 'custo_total' => $t['custo_total']]);
            return ['id' => $vid, 'versao' => $versao];
        });
    }

    private function tir(int $id, array $v): ?float
    {
        return TerrenoDecisaoService::calcularTir((float) $v['vgv'], (float) $v['custo_terreno'], (float) $v['custo_total'] - (float) $v['custo_terreno'], max(1, (int) $v['prazo_meses']));
    }

    public function salvarViabilidade(int $id, int $vid, array $in): void
    {
        $this->exigir('viabilizar');
        $this->tx(function () use ($id, $vid, $in) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $v = $db->table('emp_viabilidades')->where('id', $vid)->where('emp_id', $id)->first();
            if (!$v) {
                throw new TerrenoException('Versão da viabilidade não encontrada.', 404);
            }
            if ($v->congelada) {
                throw new TerrenoException('A versão V' . $v->versao . ' está congelada. Crie uma nova versão para alterar.');
            }
            $erros = [];
            $d = [];
            foreach (array_merge(['vgv'], self::CUSTOS) as $k) {
                $n = round($this->num($in[$k] ?? $v->$k), 2);
                if ($n < 0) {
                    $erros[] = 'O valor de ' . str_replace('_', ' ', $k) . ' não pode ser negativo.';
                }
                $d[$k] = $n;
            }
            $ativo = $e->oportunidade_id ? $db->table('terreno_ativos')->where('oportunidade_id', $e->oportunidade_id)->first() : null;
            if ($ativo) {
                $d['custo_terreno'] = (float) $ativo->valor_total; // herdado da aquisicao: nao editavel
            }
            $prazo = (int) ($in['prazo_meses'] ?? $v->prazo_meses);
            if ($prazo < 1 || $prazo > 240) {
                $erros[] = 'O prazo deve estar entre 1 e 240 meses.';
            }
            if ($erros) {
                throw new TerrenoException($erros);
            }
            $d['prazo_meses'] = $prazo;
            $d['vendas_mes'] = round($this->num($in['vendas_mes'] ?? $v->vendas_mes), 2);
            $d['premissas'] = $this->txt($in['premissas'] ?? $v->premissas, 3000);
            $t = $this->totais($d);
            $d += $t;
            $d['tir_anual'] = $this->tir($id, $d);
            [$ant, $novo] = $this->diff($v, $d);
            if (!$novo) {
                return;
            }
            $db->table('emp_viabilidades')->where('id', $vid)->update($d + ['usuario' => $this->usuario(), 'updated_at' => now()]);
            $this->gravarCenarios($id, $vid, $d);
            $this->registrar($id, 'VIABILIDADE ATUALIZADA', ['versao' => $v->versao] + $ant, $novo);
        });
    }

    public function congelar(int $id, int $vid): void
    {
        $this->exigir('viabilizar');
        $this->tx(function () use ($id, $vid) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $v = $db->table('emp_viabilidades')->where('id', $vid)->where('emp_id', $id)->first();
            if (!$v) {
                throw new TerrenoException('Versão da viabilidade não encontrada.', 404);
            }
            if ($v->congelada) {
                throw new TerrenoException('Esta versão já está congelada.');
            }
            if ((float) $v->vgv <= 0 || (float) $v->custo_total <= 0) {
                throw new TerrenoException('Informe o VGV e os custos antes de congelar a versão.');
            }
            $db->table('emp_viabilidades')->where('id', $vid)->update(['congelada' => 1, 'congelada_por' => $this->usuario(), 'congelada_em' => now(), 'updated_at' => now()]);
            $this->registrar($id, 'VIABILIDADE CONGELADA', null, ['versao' => $v->versao, 'margem' => $v->margem, 'tir' => $v->tir_anual]);
        });
    }

    /** Retifica o custo do terreno na viabilidade congelada da compra (base de comparacao). Exige justificativa e fica na auditoria. */
    public function retificarCompra(int $id, $custoTerreno, string $justificativa): void
    {
        $this->exigir('viabilizar');
        $justificativa = trim($justificativa);
        if (mb_strlen($justificativa) < 10) {
            throw new TerrenoException('Informe a justificativa da retificação (mínimo de 10 caracteres).');
        }
        $novo = round($this->num($custoTerreno), 2);
        if ($novo < 0) {
            throw new TerrenoException('O custo do terreno não pode ser negativo.');
        }
        $this->tx(function () use ($id, $novo, $justificativa) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $c = $e->oportunidade_id ? $db->table('terreno_viabilidades')->where('oportunidade_id', $e->oportunidade_id)->where('congelada', 1)->orderByDesc('versao')->lockForUpdate()->first() : null;
            if (!$c) {
                throw new TerrenoException('Este empreendimento não tem viabilidade congelada da compra.');
            }
            $outros = (float) $c->custo_construcao + (float) $c->custo_projetos + (float) $c->custo_comercial;
            $total = round($novo + $outros, 2);
            $dados = [
                'custo_terreno' => $novo, 'custo_total' => $total,
                'margem' => (float) $c->vgv > 0 ? round(((float) $c->vgv - $total) / (float) $c->vgv * 100, 2) : 0,
                'tir_anual' => TerrenoDecisaoService::calcularTir((float) $c->vgv, $novo, $outros, max(1, (int) $c->prazo_meses)),
                'updated_at' => now(),
            ];
            $db->table('terreno_viabilidades')->where('id', $c->id)->update($dados);
            $this->registrar($id, 'VIABILIDADE DA COMPRA RETIFICADA',
                ['versao' => 'V' . $c->versao, 'custo_terreno' => $c->custo_terreno, 'custo_total' => $c->custo_total, 'margem' => $c->margem, 'tir_anual' => $c->tir_anual],
                ['versao' => 'V' . $c->versao, 'custo_terreno' => $novo, 'custo_total' => $total, 'margem' => $dados['margem'], 'tir_anual' => $dados['tir_anual']], $justificativa);
        });
    }

    /** Reabre uma versao congelada para edicao. Exige justificativa e nao permite se a versao esta em aprovacao final em andamento ou aprovada. */
    public function reabrir(int $id, int $vid, string $justificativa): void
    {
        $this->exigir('viabilizar');
        $justificativa = trim($justificativa);
        if (mb_strlen($justificativa) < 10) {
            throw new TerrenoException('Informe a justificativa da reabertura (mínimo de 10 caracteres).');
        }
        $this->tx(function () use ($id, $vid, $justificativa) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $v = $db->table('emp_viabilidades')->where('id', $vid)->where('emp_id', $id)->first();
            if (!$v) {
                throw new TerrenoException('Versão da viabilidade não encontrada.', 404);
            }
            if (!$v->congelada) {
                throw new TerrenoException('Esta versão não está congelada.');
            }
            $ap = $db->table('emp_aprovacoes')->where('emp_id', $id)->where('viabilidade_id', $vid)->whereIn('status', ['PREPARADA', 'APROVADA'])->first();
            if ($ap) {
                throw new TerrenoException('A versão V' . $v->versao . ' está em aprovação final (' . ($ap->status === 'APROVADA' ? 'aprovada' : 'aguardando decisão') . '). Ela não pode ser reaberta; crie uma nova versão.');
            }
            $db->table('emp_viabilidades')->where('id', $vid)->update(['congelada' => 0, 'congelada_por' => null, 'congelada_em' => null, 'updated_at' => now()]);
            $this->registrar($id, 'VIABILIDADE REABERTA', ['versao' => $v->versao, 'congelada_por' => $v->congelada_por, 'congelada_em' => $v->congelada_em], ['versao' => $v->versao], $justificativa);
        });
    }

    /* ------------------------------------------------------------ aprovacao final por alcada */

    public function solicitarAprovacao(int $id, array $in): void
    {
        $this->exigir('liberar');
        $this->tx(function () use ($id, $in) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $v = !empty($in['viabilidade_id'])
                ? $db->table('emp_viabilidades')->where('id', (int) $in['viabilidade_id'])->where('emp_id', $id)->first()
                : $db->table('emp_viabilidades')->where('emp_id', $id)->where('congelada', 1)->orderByDesc('versao')->first();
            if (!$v || !$v->congelada) {
                throw new TerrenoException('Congele uma versão da viabilidade consolidada antes de solicitar a aprovação final.');
            }
            $ult = $db->table('emp_aprovacoes')->where('emp_id', $id)->orderByDesc('id')->first();
            if ($ult && $ult->status === 'PREPARADA') {
                throw new TerrenoException('Já existe uma solicitação aguardando decisão.');
            }
            $alvo = $in['data_alvo'] ?? '';
            if ($alvo !== '' && !$this->dataValida($alvo)) {
                throw new TerrenoException('Data alvo inválida.');
            }
            if ($ult && $ult->status === 'APROVADA') {
                $db->table('emp_aprovacoes')->where('id', $ult->id)->update(['status' => 'SUPERADA', 'updated_at' => now()]);
            }
            $pend = array_values(array_filter(app(EmpreendimentoService::class)->pendenciasLiberacao($e), function ($p) { return !$p['ok']; }));
            $aid = (int) $db->table('emp_aprovacoes')->insertGetId([
                'emp_id' => $id, 'viabilidade_id' => $v->id, 'status' => 'PREPARADA', 'alcada' => $this->txt($in['alcada'] ?? 'Diretoria', 40), 'data_alvo' => $alvo ?: null,
                'observacoes' => $this->txt($in['observacoes'] ?? null, 3000), 'valor_custo' => $v->custo_total,
                'pendencias' => $pend ? json_encode(array_map(function ($p) { return ['chave' => $p['chave'], 'rotulo' => $p['rotulo'], 'detalhe' => $p['detalhe'], 'bloqueador' => $p['bloqueador']]; }, $pend), JSON_UNESCAPED_UNICODE) : null,
                'solicitado_por_id' => \Illuminate\Support\Facades\Auth::id(), 'solicitado_por' => $this->usuario(), 'solicitado_em' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->registrar($id, 'APROVAÇÃO FINAL SOLICITADA', null, ['aprovacao_id' => $aid, 'viabilidade' => 'V' . $v->versao, 'pendencias' => count($pend)], $this->txt($in['observacoes'] ?? null, 3000));
        });
    }

    public function decidir(int $id, array $in): array
    {
        $this->exigir('aprovar');
        $decisao = (string) ($in['decisao'] ?? '');
        $mapa = ['APROVAR' => 'APROVADA', 'RETORNAR' => 'RETORNADA', 'RECUSAR' => 'RECUSADA'];
        if (!isset($mapa[$decisao])) {
            throw new TerrenoException('Selecione a decisão.');
        }
        return $this->tx(function () use ($id, $in, $decisao, $mapa) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $ap = $db->table('emp_aprovacoes')->where('emp_id', $id)->orderByDesc('id')->lockForUpdate()->first();
            if (!$ap || $ap->status !== 'PREPARADA') {
                throw new TerrenoException('Não há solicitação de aprovação final aguardando decisão.');
            }
            $just = trim((string) ($in['justificativa'] ?? ''));
            $alerta = [];
            if ($decisao === 'APROVAR') {
                $lim = EmpPermissao::limite('aprovar');
                if ($lim !== null && (float) $ap->valor_custo > $lim) {
                    throw new TerrenoException('O custo total (' . $this->brl($ap->valor_custo) . ') excede a sua alçada (' . $this->brl($lim) . ').');
                }
                $v = $db->table('emp_viabilidades')->where('id', $ap->viabilidade_id)->first();
                $cen = $db->table('emp_viab_cenarios')->where('viabilidade_id', $ap->viabilidade_id)->get()->keyBy('cenario');
                if ((float) $v->margem < (float) $e->margem_minima) {
                    $alerta[] = 'margem provável ' . number_format($v->margem, 2, ',', '.') . '% abaixo do mínimo de ' . number_format($e->margem_minima, 2, ',', '.') . '%';
                }
                if ((float) $e->tir_minima > 0 && ($v->tir_anual === null || (float) $v->tir_anual < (float) $e->tir_minima)) {
                    $alerta[] = 'TIR abaixo do mínimo de ' . number_format($e->tir_minima, 2, ',', '.') . '%';
                }
                if (isset($cen['CONSERVADOR']) && (float) $cen['CONSERVADOR']->margem < (float) $e->margem_minima) {
                    $alerta[] = 'cenário conservador com margem ' . number_format($cen['CONSERVADOR']->margem, 2, ',', '.') . '% (decisão formal da Diretoria)';
                }
            }
            if (($decisao !== 'APROVAR' || $alerta) && mb_strlen($just) < 10) {
                throw new TerrenoException($decisao !== 'APROVAR'
                    ? 'Informe a justificativa da decisão (mínimo de 10 caracteres).'
                    : 'Justificativa obrigatória (mínimo de 10 caracteres): ' . implode('; ', $alerta) . '.');
            }
            $db->table('emp_aprovacoes')->where('id', $ap->id)->update(['status' => $mapa[$decisao], 'decidido_por_id' => \Illuminate\Support\Facades\Auth::id(), 'decidido_por' => $this->usuario(), 'decidido_em' => now(), 'justificativa' => $just ?: null, 'updated_at' => now()]);
            $n = 0;
            if ($decisao === 'APROVAR') {
                foreach (preg_split('/\r\n|\r|\n/', (string) ($in['condicoes'] ?? '')) as $linha) {
                    $linha = trim($linha);
                    if ($linha !== '') {
                        $db->table('emp_condicoes')->insert(['emp_id' => $id, 'aprovacao_id' => $ap->id, 'texto' => mb_substr($linha, 0, 255)]);
                        $n++;
                    }
                }
            }
            $this->registrar($id, 'APROVAÇÃO FINAL ' . $mapa[$decisao], ['status' => 'PREPARADA'], ['status' => $mapa[$decisao], 'condicoes' => $n, 'alertas' => $alerta], $just ?: null);
            return ['status' => $mapa[$decisao]];
        });
    }

    public function atenderCondicao(int $id, int $cid, string $evidencia): void
    {
        $this->exigir('liberar');
        $this->tx(function () use ($id, $cid, $evidencia) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $c = $db->table('emp_condicoes')->where('id', $cid)->where('emp_id', $id)->first();
            if (!$c) {
                throw new TerrenoException('Condição não encontrada.', 404);
            }
            if ($c->atendida) {
                throw new TerrenoException('Esta condição já foi atendida.');
            }
            if (mb_strlen(trim($evidencia)) < 3) {
                throw new TerrenoException('Informe a evidência do atendimento da condição.');
            }
            $db->table('emp_condicoes')->where('id', $cid)->update(['atendida' => 1, 'evidencia' => mb_substr(trim($evidencia), 0, 255), 'atendida_por' => $this->usuario(), 'atendida_em' => now()]);
            $this->registrar($id, 'CONDIÇÃO ATENDIDA', null, ['condicao' => $c->texto], trim($evidencia));
        });
    }

    /* ------------------------------------------------------------ liberacao */

    /** Libera Orcamento/Planejamento, Comercial, Engenharia e Financeiro quando nao ha bloqueadores nem condicoes em aberto. */
    public function liberar(int $id): array
    {
        $this->exigir('liberar');
        return $this->tx(function () use ($id) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $erros = [];
            foreach (app(EmpreendimentoService::class)->pendenciasLiberacao($e) as $p) {
                if ($p['bloqueador'] && !$p['ok']) {
                    $erros[] = $p['rotulo'] . ' — ' . $p['detalhe'] . '.';
                }
            }
            if ($erros) {
                throw new TerrenoException(array_merge(['Não é possível liberar o empreendimento. Resolva os bloqueadores:'], $erros));
            }
            foreach (array_keys(config('empreendimento.destinos')) as $d) {
                $db->table('emp_liberacoes')->where('emp_id', $id)->where('destino', $d)->update(['situacao' => 'LIBERADA', 'liberado_em' => now(), 'usuario' => $this->usuario(), 'updated_at' => now()]);
            }
            $db->table('emp_empreendimentos')->where('id', $id)->update(['etapa' => 'LIBERADO', 'status' => 'LIBERADO', 'updated_at' => now()]);
            $this->registrar($id, 'EMPREENDIMENTO LIBERADO', ['etapa' => $e->etapa], ['etapa' => 'LIBERADO', 'destinos' => array_keys(config('empreendimento.destinos'))], null, $e->etapa, 'LIBERADO');
            return ['destinos' => count(config('empreendimento.destinos'))];
        });
    }
}

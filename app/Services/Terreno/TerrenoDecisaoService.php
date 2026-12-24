<?php

namespace App\Services\Terreno;

use Illuminate\Support\Facades\Auth;

/**
 * Viabilidade (VGV, custo, margem, TIR), pareceres, aprovacao por alcada com segregacao, condicoes obrigatorias
 * e rodadas de proposta/contraproposta.
 */
class TerrenoDecisaoService extends TerrenoBase
{
    const PARECERES = ['Favorável', 'Favorável com ressalva', 'Desfavorável'];

    /* ------------------------------------------------------------ viabilidade */

    /**
     * TIR anual (%) do cenario: terreno no mes 0; demais custos lineares em N meses; receita (VGV) linear do
     * 1/3 do prazo ate o fim. Premissa simplificada e explicita; a versao aprovada guarda os numeros usados.
     */
    public static function calcularTir(float $vgv, float $terreno, float $outros, int $meses): ?float
    {
        if ($vgv <= 0 || $meses < 1) {
            return null;
        }
        $ini = max(1, (int) ceil($meses / 3));
        $fluxo = [-$terreno];
        for ($m = 1; $m <= $meses; $m++) {
            $fluxo[$m] = -($outros / $meses) + ($m >= $ini ? $vgv / ($meses - $ini + 1) : 0);
        }
        $f = function ($r) use ($fluxo) {
            $s = 0.0;
            foreach ($fluxo as $t => $v) {
                $s += $v / pow(1 + $r, $t);
            }
            return $s;
        };
        $lo = -0.5;
        $hi = 1.0;
        if ($f($lo) * $f($hi) > 0) {
            return null;
        }
        for ($i = 0; $i < 80; $i++) {
            $mid = ($lo + $hi) / 2;
            if ($f($lo) * $f($mid) <= 0) {
                $hi = $mid;
            } else {
                $lo = $mid;
            }
        }
        $r = ($lo + $hi) / 2;
        return round((pow(1 + $r, 12) - 1) * 100, 2);
    }

    public function salvarViabilidade(int $id, array $in): array
    {
        $this->exigir('analisar');
        return $this->tx(function () use ($id, $in) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['DUE_DILIGENCE', 'VIABILIDADE'], 'A viabilidade só pode ser editada em Due diligence ou Viabilidade.');
            $c = [];
            foreach (['vgv' => 'VGV', 'custo_terreno' => 'Terreno + despesas', 'custo_construcao' => 'Construção', 'custo_projetos' => 'Projetos, licenças e administração', 'custo_comercial' => 'Comercial, tributos e financeiro'] as $k => $rot) {
                $v = round($this->num($in[$k] ?? 0), 2);
                if ($v < 0) {
                    throw new TerrenoException($rot . ' não pode ser negativo.');
                }
                $c[$k] = $v;
            }
            $prazo = (int) ($in['prazo_meses'] ?? 36);
            $erros = [];
            if ($c['vgv'] <= 0) {
                $erros[] = 'Informe o VGV (valor geral de vendas) do cenário.';
            }
            if ($c['custo_terreno'] + $c['custo_construcao'] + $c['custo_projetos'] + $c['custo_comercial'] <= 0) {
                $erros[] = 'Informe ao menos um componente de custo.';
            }
            if ($prazo < 1 || $prazo > 180) {
                $erros[] = 'O prazo deve estar entre 1 e 180 meses.';
            }
            if ($erros) {
                throw new TerrenoException($erros);
            }
            $total = round($c['custo_terreno'] + $c['custo_construcao'] + $c['custo_projetos'] + $c['custo_comercial'], 2);
            $dados = $c + [
                'custo_total' => $total, 'margem' => round(($c['vgv'] - $total) / $c['vgv'] * 100, 2), 'prazo_meses' => $prazo,
                'tir_anual' => self::calcularTir($c['vgv'], $c['custo_terreno'], $total - $c['custo_terreno'], $prazo),
                'premissas' => $this->txt($in['premissas'] ?? null, 3000),
            ];
            $ult = $db->table('terreno_viabilidades')->where('oportunidade_id', $id)->orderByDesc('versao')->lockForUpdate()->first();
            if ($ult && !$ult->congelada) {
                [$ant, $novo] = $this->diff($ult, $dados);
                $db->table('terreno_viabilidades')->where('id', $ult->id)->update($dados + ['usuario' => $this->usuario(), 'updated_at' => now()]);
                $vid = (int) $ult->id;
                if ($novo) {
                    $this->registrar($id, 'VIABILIDADE V' . $ult->versao . ' ALTERADA', $ant, $novo);
                }
            } else {
                $versao = $ult ? (int) $ult->versao + 1 : 1;
                $vid = (int) $db->table('terreno_viabilidades')->insertGetId($dados + ['oportunidade_id' => $id, 'versao' => $versao, 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
                $this->registrar($id, 'VIABILIDADE V' . $versao . ' CRIADA', null, $dados);
            }
            app(TerrenoService::class)->recalcularScore($id);
            return ['viabilidade_id' => $vid, 'margem' => $dados['margem'], 'tir_anual' => $dados['tir_anual']];
        });
    }

    public function congelarViabilidade(int $id, int $vid): void
    {
        $this->exigir('analisar');
        $this->tx(function () use ($id, $vid) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['DUE_DILIGENCE', 'VIABILIDADE']);
            $v = $db->table('terreno_viabilidades')->where('id', $vid)->where('oportunidade_id', $id)->lockForUpdate()->first();
            if (!$v) {
                throw new TerrenoException('Viabilidade não encontrada.', 404);
            }
            if ($v->congelada) {
                throw new TerrenoException('Esta versão já está congelada.');
            }
            $db->table('terreno_viabilidades')->where('id', $vid)->update(['congelada' => 1, 'congelada_por' => $this->usuario(), 'congelada_em' => now(), 'updated_at' => now()]);
            $this->registrar($id, 'VIABILIDADE V' . $v->versao . ' CONGELADA', null, ['vgv' => $v->vgv, 'custo_total' => $v->custo_total, 'margem' => $v->margem, 'tir_anual' => $v->tir_anual]);
            // ao congelar a primeira versao em Due diligence, a oportunidade passa a figurar em Viabilidade apos checklist ok (via avancar)
        });
    }

    /* ------------------------------------------------------------ pareceres */

    public function registrarParecer(int $id, string $area, string $parecer, string $texto): void
    {
        // a Diretoria nao entra em AREAS (nao e exigida antes da aprovacao), mas quem tem a permissao de alcada pode registrar o parecer dela
        $areas = app(TerrenoParecerAreaService::class)->ativas();
        if ($area !== 'DIRETORIA' && !isset($areas[$area])) {
            throw new TerrenoException('Área de parecer inválida ou desativada.');
        }
        $this->exigir($area === 'DIRETORIA' ? 'aprovar' : TerrenoParecerAreaService::permissao($area));
        $texto = trim($texto);
        if ($parecer !== 'Pendente' && !in_array($parecer, self::PARECERES, true)) {
            throw new TerrenoException('Selecione o parecer.');
        }
        if ($parecer === 'Desfavorável' && mb_strlen($texto) < 10) {
            throw new TerrenoException('Informe a justificativa do parecer desfavorável (mínimo de 10 caracteres).');
        }
        $this->tx(function () use ($id, $area, $parecer, $texto, $areas) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['DUE_DILIGENCE', 'VIABILIDADE', 'APROVACAO']);
            if (in_array($parecer, ['Favorável', 'Favorável com ressalva'], true) && $area !== 'DIRETORIA') {
                $faltam = app(TerrenoParecerItemService::class)->pendentes($id, $area);
                if ($faltam) {
                    throw new TerrenoException(array_merge(['Confira os documentos de ' . $areas[$area]->nome . ' antes de dar um parecer favorável:'], $faltam));
                }
            }
            if ($parecer === 'Pendente') {
                // volta a area para Pendente: o parecer vigente e retirado (permanece no historico)
                $db->table('terreno_pareceres')->where('oportunidade_id', $id)->where('area', $area)->update(['vigente' => 0]);
                $this->registrar($id, 'PARECER ' . $area . ' RETIRADO', null, ['parecer' => 'Pendente'], $texto ?: null);
                return;
            }
            $db->table('terreno_pareceres')->where('oportunidade_id', $id)->where('area', $area)->update(['vigente' => 0]);
            $db->table('terreno_pareceres')->insert(['oportunidade_id' => $id, 'area' => $area, 'parecer' => $parecer, 'texto' => $this->txt($texto, 3000), 'vigente' => 1, 'usuario' => $this->usuario(), 'created_at' => now()]);
            $this->registrar($id, 'PARECER ' . $area, null, ['parecer' => $parecer], $texto ?: null);
        });
    }

    /* ------------------------------------------------------------ aprovacao */

    public function pendenciasAprovacao(int $id): array
    {
        $db = $this->db();
        $p = [];
        $v = $db->table('terreno_viabilidades')->where('oportunidade_id', $id)->orderByDesc('versao')->first();
        if (!$v) {
            $p[] = 'Elabore a viabilidade econômica.';
        } else {
            if (!$v->congelada) {
                $p[] = 'Congele a versão da viabilidade (V' . $v->versao . ') antes de enviar para aprovação.';
            }
        }
        $par = $db->table('terreno_pareceres')->where('oportunidade_id', $id)->where('vigente', 1)->get()->keyBy('area');
        foreach (app(TerrenoParecerAreaService::class)->ativas() as $area => $ar) {
            if (!$ar->obrigatoria) {
                continue;
            }
            $x = $par[$area] ?? null;
            $nome = $ar->nome;
            if (!$x) {
                $p[] = 'Parecer de ' . $nome . ' não registrado.';
            } elseif ($x->parecer === 'Desfavorável') {
                $p[] = 'Parecer de ' . $nome . ' desfavorável.';
            }
        }
        return $p;
    }

    public function prepararAprovacao(int $id, array $in): void
    {
        $this->exigir('preparar_aprovacao');
        $this->tx(function () use ($id, $in) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['VIABILIDADE']);
            $pend = $this->pendenciasAprovacao($id);
            if ($pend) {
                throw new TerrenoException(array_merge(['Não é possível enviar para aprovação:'], $pend));
            }
            $rec = round($this->num($in['valor_recomendado'] ?? 0), 2);
            if ($rec <= 0) {
                throw new TerrenoException('Informe o valor recomendado para a aquisição.');
            }
            $v = $db->table('terreno_viabilidades')->where('oportunidade_id', $id)->orderByDesc('versao')->first();
            $db->table('terreno_aprovacoes')->where('oportunidade_id', $id)->whereIn('status', ['PREPARADA', 'APROVADA'])->update(['status' => 'SUPERADA', 'updated_at' => now()]);
            $aid = $db->table('terreno_aprovacoes')->insertGetId([
                'oportunidade_id' => $id, 'viabilidade_id' => $v->id, 'status' => 'PREPARADA', 'valor_recomendado' => $rec,
                'preparado_por_id' => Auth::id(), 'preparado_por' => $this->usuario(), 'preparado_em' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $db->table('terreno_oportunidades')->where('id', $id)->update(['etapa' => 'APROVACAO', 'updated_at' => now()]);
            $this->registrar($id, 'ENVIADA PARA APROVAÇÃO', ['etapa' => 'VIABILIDADE'], ['aprovacao_id' => $aid, 'viabilidade' => 'V' . $v->versao, 'valor_recomendado' => $rec, 'margem' => (float) $v->margem, 'margem_abaixo_do_minimo' => (float) $v->margem < (float) config('terreno.margem_minima')], $this->txt($in['observacao'] ?? null, 1000), 'VIABILIDADE', 'APROVACAO');
        });
    }

    public function decidir(int $id, array $in): array
    {
        $this->exigir('aprovar');
        $decisao = (string) ($in['decisao'] ?? '');
        if (!in_array($decisao, ['APROVADA', 'RETORNADA', 'RECUSADA'], true)) {
            throw new TerrenoException('Selecione a decisão.');
        }
        $just = trim((string) ($in['justificativa'] ?? ''));

        return $this->tx(function () use ($id, $in, $decisao, $just) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['APROVACAO']);
            $ap = $db->table('terreno_aprovacoes')->where('oportunidade_id', $id)->where('status', 'PREPARADA')->orderByDesc('id')->lockForUpdate()->first();
            if (!$ap) {
                throw new TerrenoException('Não há aprovação preparada aguardando decisão.');
            }
            if (config('terreno.segregacao_aprovacao') && (int) $ap->preparado_por_id === (int) Auth::id()) {
                throw new TerrenoException('Segregação de funções: quem preparou a aprovação não pode dar a decisão final.', 403);
            }
            $base = ['decidido_por_id' => Auth::id(), 'decidido_por' => $this->usuario(), 'decidido_em' => now(), 'justificativa' => $just, 'updated_at' => now()];

            if ($decisao === 'APROVADA') {
                $max = round($this->num($in['valor_maximo'] ?? 0), 2);
                $ent = $this->num($in['entrada_maxima_pct'] ?? 0);
                $parc = (int) ($in['parcelas_minimas'] ?? 0);
                $val = (string) ($in['validade'] ?? '');
                $linhas = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) ($in['condicoes'] ?? '')))));
                $erros = [];
                if ($max <= 0) {
                    $erros[] = 'Informe o valor máximo autorizado.';
                }
                $lim = TerrenoPermissao::limite('aprovar');
                if ($lim !== null && $max > $lim) {
                    $erros[] = 'O valor máximo (' . $this->brl($max) . ') excede a sua alçada de aprovação (' . $this->brl($lim) . ').';
                }
                if ($ent < 0 || $ent > 100) {
                    $erros[] = 'A entrada máxima deve estar entre 0 e 100%.';
                }
                if ($parc < 0 || $parc > 360) {
                    $erros[] = 'Prazo mínimo do saldo inválido.';
                }
                if (!$this->dataValida($val) || $val < date('Y-m-d')) {
                    $erros[] = 'Informe a validade da autorização (data de hoje ou futura).';
                }
                foreach ($linhas as $l) {
                    if (mb_strlen($l) > 255) {
                        $erros[] = 'Cada condição deve ter no máximo 255 caracteres.';
                        break;
                    }
                }
                if ($erros) {
                    throw new TerrenoException($erros);
                }
                $db->table('terreno_aprovacoes')->where('id', $ap->id)->update($base + ['status' => 'APROVADA', 'valor_maximo' => $max, 'entrada_maxima_pct' => $ent, 'parcelas_minimas' => $parc, 'validade' => $val]);
                foreach ($linhas as $l) {
                    $db->table('terreno_aprovacao_condicoes')->insert(['aprovacao_id' => $ap->id, 'oportunidade_id' => $id, 'texto' => preg_replace('/^\s*\d+[\.\)\-]\s*/', '', $l), 'created_at' => now(), 'updated_at' => now()]);
                }
                $db->table('terreno_pareceres')->where('oportunidade_id', $id)->where('area', 'DIRETORIA')->update(['vigente' => 0]);
                $db->table('terreno_pareceres')->insert(['oportunidade_id' => $id, 'area' => 'DIRETORIA', 'parecer' => $linhas ? 'Favorável com ressalva' : 'Favorável', 'texto' => $just, 'vigente' => 1, 'usuario' => $this->usuario(), 'created_at' => now()]);
                $db->table('terreno_oportunidades')->where('id', $id)->update(['etapa' => 'NEGOCIACAO', 'updated_at' => now()]);
                $this->registrar($id, 'APROVAÇÃO CONCEDIDA', ['etapa' => 'APROVACAO'], ['valor_maximo' => $max, 'entrada_maxima_pct' => $ent, 'parcelas_minimas' => $parc, 'validade' => $val, 'condicoes' => $linhas, 'preparado_por' => $ap->preparado_por], $just, 'APROVACAO', 'NEGOCIACAO');
                return ['etapa' => 'NEGOCIACAO'];
            }

            $db->table('terreno_pareceres')->where('oportunidade_id', $id)->where('area', 'DIRETORIA')->update(['vigente' => 0]);
            $db->table('terreno_pareceres')->insert(['oportunidade_id' => $id, 'area' => 'DIRETORIA', 'parecer' => 'Desfavorável', 'texto' => $just, 'vigente' => 1, 'usuario' => $this->usuario(), 'created_at' => now()]);
            if ($decisao === 'RETORNADA') {
                $db->table('terreno_aprovacoes')->where('id', $ap->id)->update($base + ['status' => 'RETORNADA']);
                $db->table('terreno_oportunidades')->where('id', $id)->update(['etapa' => 'VIABILIDADE', 'updated_at' => now()]);
                $this->registrar($id, 'APROVAÇÃO RETORNADA', ['etapa' => 'APROVACAO'], ['etapa' => 'VIABILIDADE'], $just, 'APROVACAO', 'VIABILIDADE');
                return ['etapa' => 'VIABILIDADE'];
            }
            $db->table('terreno_aprovacoes')->where('id', $ap->id)->update($base + ['status' => 'RECUSADA']);
            $db->table('terreno_oportunidades')->where('id', $id)->update(['status' => 'RECUSADA', 'motivo_encerramento' => mb_substr($just, 0, 255), 'updated_at' => now()]);
            $this->registrar($id, 'APROVAÇÃO RECUSADA', ['status' => 'ATIVA'], ['status' => 'RECUSADA'], $just, 'APROVACAO', 'APROVACAO');
            return ['etapa' => 'APROVACAO', 'status' => 'RECUSADA'];
        });
    }

    public function atenderCondicao(int $id, int $cid, string $evidencia): void
    {
        $this->exigir('contratar');
        $evidencia = trim($evidencia);
        if (mb_strlen($evidencia) < 5) {
            throw new TerrenoException('Informe a evidência do atendimento (documento, protocolo ou observação).');
        }
        $this->tx(function () use ($id, $cid, $evidencia) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['NEGOCIACAO', 'CONTRATO']);
            $c = $db->table('terreno_aprovacao_condicoes')->where('id', $cid)->where('oportunidade_id', $id)->first();
            if (!$c) {
                throw new TerrenoException('Condição não encontrada.', 404);
            }
            if ($c->atendida) {
                throw new TerrenoException('Condição já atendida.');
            }
            $db->table('terreno_aprovacao_condicoes')->where('id', $cid)->update(['atendida' => 1, 'atendida_por' => $this->usuario(), 'atendida_em' => now(), 'evidencia' => mb_substr($evidencia, 0, 255), 'updated_at' => now()]);
            $this->registrar($id, 'CONDIÇÃO ATENDIDA', ['condicao' => $c->texto], ['atendida' => true], $evidencia);
        });
    }

    /* ------------------------------------------------------------ propostas */

    private function aprovacaoVigente(int $id)
    {
        $ap = $this->db()->table('terreno_aprovacoes')->where('oportunidade_id', $id)->where('status', 'APROVADA')->orderByDesc('id')->first();
        if (!$ap) {
            throw new TerrenoException('Não há aprovação vigente para negociar.');
        }
        if ($ap->validade && $ap->validade < date('Y-m-d')) {
            throw new TerrenoException('A autorização de aprovação venceu em ' . date('d/m/Y', strtotime($ap->validade)) . '. Solicite nova aprovação.');
        }
        return $ap;
    }

    /** Confere valor, entrada e prazo contra a alcada aprovada. */
    private function dentroDaAlcada($ap, float $valor, float $entrada, int $parcelas, float $permuta = 0): array
    {
        $e = [];
        if ($valor > (float) $ap->valor_maximo + 0.001) {
            $e[] = 'O valor ' . $this->brl($valor) . ' excede o máximo autorizado de ' . $this->brl($ap->valor_maximo) . '.';
        }
        // nada a parcelar em dinheiro (a vista e/ou permuta): os limites de entrada e de parcelas minimas nao se aplicam
        if ($valor > 0 && $valor - $permuta - $entrada <= 0.009) {
            return $e;
        }
        if ($valor > 0 && $ap->entrada_maxima_pct !== null && ($entrada / $valor * 100) > (float) $ap->entrada_maxima_pct + 0.001) {
            $e[] = 'A entrada excede o máximo autorizado de ' . number_format($ap->entrada_maxima_pct, 2, ',', '.') . '% do valor.';
        }
        if (($valor - $permuta - $entrada) > 0.009 && $ap->parcelas_minimas && $parcelas < (int) $ap->parcelas_minimas) {
            $e[] = 'O saldo deve ser parcelado em, no mínimo, ' . $ap->parcelas_minimas . ' parcelas.';
        }
        return $e;
    }

    public function registrarProposta(int $id, array $in): void
    {
        $this->exigir('negociar');
        $this->tx(function () use ($id, $in) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['NEGOCIACAO']);
            $ap = $this->aprovacaoVigente($id);
            if ($db->table('terreno_propostas')->where('oportunidade_id', $id)->where('status', 'ACEITA')->exists()) {
                throw new TerrenoException('Já existe proposta aceita. Avance para o contrato ou retorne a negociação com justificativa.');
            }
            $prop = (string) ($in['proponente'] ?? '');
            $valor = round($this->num($in['valor'] ?? 0), 2);
            $entrada = round($this->num($in['entrada'] ?? 0), 2);
            $parc = (int) ($in['parcelas'] ?? 0);
            $data = (string) ($in['data_proposta'] ?? date('Y-m-d'));
            $permuta = round($this->num($in['permuta'] ?? 0), 2);
            $permutaDesc = $this->txt($in['permuta_descricao'] ?? null, 255);
            // zero parcelas = pagamento a vista: tudo o que e em dinheiro (valor menos permuta) e pago de uma vez
            if ($parc === 0 && $valor > 0 && $permuta <= $valor && $entrada <= $valor - $permuta) {
                $entrada = round($valor - $permuta, 2);
            }
            $erros = [];
            if (!in_array($prop, ['CONSTRUTORA', 'PROPRIETARIO'], true)) {
                $erros[] = 'Informe o proponente.';
            }
            if ($valor <= 0) {
                $erros[] = 'Informe o valor da proposta.';
            }
            if ($permuta < 0 || $permuta > $valor) {
                $erros[] = 'A permuta deve estar entre zero e o valor da proposta.';
            } elseif ($entrada < 0 || $entrada > round($valor - $permuta, 2)) {
                $erros[] = 'A entrada deve estar entre zero e a parte em dinheiro (valor menos permuta).';
            }
            if ($permuta > 0 && mb_strlen((string) $permutaDesc) < 5) {
                $erros[] = 'Descreva os apartamentos da permuta.';
            }
            if ($parc < 0 || $parc > 360) {
                $erros[] = 'Quantidade de parcelas inválida.';
            }
            if (!$this->dataValida($data)) {
                $erros[] = 'Data da proposta inválida.';
            }
            if ($prop === 'CONSTRUTORA') {
                $erros = array_merge($erros, $this->dentroDaAlcada($ap, $valor, $entrada, $parc, $permuta));
            }
            if ($erros) {
                throw new TerrenoException($erros);
            }
            $db->table('terreno_propostas')->where('oportunidade_id', $id)->whereIn('status', ['ENVIADA', 'CONTRAPROPOSTA'])->update(['status' => 'SUPERADA', 'updated_at' => now()]);
            $rodada = (int) $db->table('terreno_propostas')->where('oportunidade_id', $id)->max('rodada') + 1;
            $pid = $db->table('terreno_propostas')->insertGetId([
                'oportunidade_id' => $id, 'rodada' => $rodada, 'proponente' => $prop, 'data_proposta' => $data, 'valor' => $valor, 'entrada' => $entrada, 'permuta' => $permuta, 'permuta_descricao' => $permuta > 0 ? $permutaDesc : null, 'parcelas' => $parc,
                'status' => $prop === 'PROPRIETARIO' ? 'CONTRAPROPOSTA' : 'ENVIADA', 'observacao' => $this->txt($in['observacao'] ?? null, 255),
                'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->registrar($id, 'PROPOSTA RODADA ' . $rodada, null, ['id' => $pid, 'proponente' => $prop, 'valor' => $valor, 'entrada' => $entrada, 'permuta' => $permuta, 'permuta_descricao' => $permutaDesc, 'parcelas' => $parc]);
        });
    }

    public function decidirProposta(int $id, int $pid, string $acao, string $justificativa): void
    {
        $this->exigir('negociar');
        if (!in_array($acao, ['ACEITAR', 'RECUSAR'], true)) {
            throw new TerrenoException('Ação inválida.');
        }
        $this->tx(function () use ($id, $pid, $acao, $justificativa) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, ['NEGOCIACAO']);
            $p = $db->table('terreno_propostas')->where('id', $pid)->where('oportunidade_id', $id)->lockForUpdate()->first();
            if (!$p) {
                throw new TerrenoException('Proposta não encontrada.', 404);
            }
            if (!in_array($p->status, ['ENVIADA', 'CONTRAPROPOSTA'], true)) {
                throw new TerrenoException('Somente a rodada em aberto pode ser ' . ($acao === 'ACEITAR' ? 'aceita' : 'recusada') . '.');
            }
            if ($acao === 'ACEITAR') {
                $ap = $this->aprovacaoVigente($id);
                $e = $this->dentroDaAlcada($ap, (float) $p->valor, (float) $p->entrada, (int) $p->parcelas, (float) $p->permuta);
                if ($e) {
                    throw new TerrenoException(array_merge(['A proposta está fora da alçada aprovada:'], $e));
                }
                $db->table('terreno_propostas')->where('id', $pid)->update(['status' => 'ACEITA', 'updated_at' => now()]);
                $db->table('terreno_propostas')->where('oportunidade_id', $id)->where('id', '<>', $pid)->whereIn('status', ['ENVIADA', 'CONTRAPROPOSTA'])->update(['status' => 'SUPERADA']);
                $this->registrar($id, 'PROPOSTA ACEITA', null, ['rodada' => $p->rodada, 'valor' => $p->valor], trim($justificativa) ?: null);
            } else {
                if (mb_strlen(trim($justificativa)) < 5) {
                    throw new TerrenoException('Informe o motivo da recusa.');
                }
                $db->table('terreno_propostas')->where('id', $pid)->update(['status' => 'RECUSADA', 'updated_at' => now()]);
                $this->registrar($id, 'PROPOSTA RECUSADA', null, ['rodada' => $p->rodada, 'valor' => $p->valor], trim($justificativa));
            }
        });
    }
}

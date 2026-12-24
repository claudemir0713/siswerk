<?php

namespace App\Services\Projetos;

use App\Services\Empreendimento\EmpreendimentoService;
use App\Services\Terreno\TerrenoException;

/**
 * Os 9 bloqueadores do modulo e o Pacote de Orcamento Executivo (versionado, congelado). O pacote so e liberado ao proximo
 * modulo quando nao ha nenhum bloqueador. O Orcamento Executivo em si nao faz parte deste modulo.
 */
class PrjBloqueioService extends PrjBase
{
    /** Avalia os bloqueadores. $integridade = false pula a conferencia de SHA-256 dos arquivos (usado no painel, que lista varios empreendimentos). */
    public function avaliar($e, bool $integridade = true): array
    {
        $db = $this->db();
        $id = (int) $e->id;
        $rot = config('projetos.bloqueadores');
        $r = [];
        $item = function ($chave, $ok, $detalhe) use (&$r, $rot) { $r[] = ['chave' => $chave, 'rotulo' => $rot[$chave], 'ok' => (bool) $ok, 'detalhe' => $detalhe]; };
        $lista = function (array $a, int $max = 4) { return implode('; ', array_slice($a, 0, $max)) . (count($a) > $max ? ' e mais ' . (count($a) - $max) : ''); };

        // 1. conflito critico aberto
        $crit = $db->table('emp_compatibilizacoes')->where('emp_id', $id)->where('prioridade', 'Crítica')->where('etapa', '<>', 'Encerrado')->get();
        $item('CONFLITO_CRITICO', !$crit->count(), $crit->count() ? $lista($crit->map(function ($c) { return ($c->numero ?: '#' . $c->id) . ' ' . mb_substr($c->descricao, 0, 40); })->all()) : 'Nenhum conflito crítico aberto');

        // 2. projeto obrigatorio ausente ou nao aprovado
        $minimos = $db->table('emp_projetos')->where('emp_id', $id)->where('minimo', 1)->get();
        $semAprov = $minimos->filter(function ($p) use ($db) { return !$db->table('emp_projeto_versoes')->where('projeto_id', $p->id)->where('status', 'Aprovada')->exists(); });
        $item('PROJETO_OBRIGATORIO', $minimos->count() > 0 && !$semAprov->count(), !$minimos->count() ? 'Nenhum projeto obrigatório definido' : ($semAprov->count() ? 'Sem versão aprovada: ' . $lista($semAprov->pluck('disciplina')->all()) : 'Todos aprovados'));

        // 3. versao divergente entre disciplinas (ciencia de disciplina dependente pendente)
        $div = $db->table('prj_ciencias as c')->join('emp_projeto_versoes as v', 'v.id', '=', 'c.versao_id')->join('emp_projetos as o', 'o.id', '=', 'v.projeto_id')->join('emp_projetos as a', 'a.id', '=', 'c.projeto_id')
            ->where('c.emp_id', $id)->where('c.area', 'PROJETO')->where('c.situacao', 'Pendente')->whereIn('v.status', ['Em análise', 'Aprovada'])->get(['a.disciplina as afetada', 'o.disciplina as origem', 'v.versao']);
        $item('VERSAO_DIVERGENTE', !$div->count(), $div->count() ? $lista($div->map(function ($x) { return $x->afetada . ' ainda não deu ciência da ' . $x->origem . ' V' . $x->versao; })->all()) : 'Disciplinas em dia com as versões vigentes');

        // 4. quadro de areas inconsistente (reaproveita o quadro calculado da Estruturacao)
        $emp = app(EmpreendimentoService::class);
        $q = $emp->quadroAreas($id);
        $un = $db->table('emp_unidades')->where('emp_id', $id)->get(['fracao_ideal']);
        $soma = round((float) $un->sum('fracao_ideal'), 6);
        $rev = array_values(array_filter($q['grupos'], function ($g) { return $g['situacao'] === 'Revisar'; }));
        $okQ = $un->count() > 0 && abs($soma - 100) <= 0.0005 && !$rev;
        $detQ = !$un->count() ? 'Nenhuma unidade cadastrada' : (abs($soma - 100) > 0.0005 ? 'Frações ideais somam ' . rtrim(rtrim(number_format($soma, 6, ',', '.'), '0'), ',') . '%' : ($rev ? 'Revisar: ' . $lista(array_map(function ($g) { return $g['nome'] . ' (dif. ' . number_format($g['diferenca'], 2, ',', '.') . ' m²)'; }, $rev)) : 'Quadro conferido'));
        $item('QUADRO_AREAS', $okQ, $detQ);

        // 5. ART/RRT obrigatoria ausente
        $hoje = date('Y-m-d');
        $semArt = $minimos->filter(function ($p) use ($db, $hoje) {
            if ($p->art_rrt_situacao === 'Dispensada') {
                return false;
            }
            return !$db->table('prj_art')->where('projeto_id', $p->id)->where('situacao', 'Válida')->where(function ($w) use ($hoje) { $w->whereNull('validade')->orWhere('validade', '>=', $hoje); })->exists();
        });
        $item('ART_RRT', $minimos->count() > 0 && !$semArt->count(), $semArt->count() ? 'Sem ART/RRT válida: ' . $lista($semArt->pluck('disciplina')->all()) : 'ART/RRT em dia');

        // 6. memorial incompativel
        $inc = collect(app(PrjVersaoService::class)->memoriaisVigentes($id))->filter(function ($a) { return $a->memorial_compat === 'Incompatível'; })->values();
        $cienMem = (int) $db->table('prj_ciencias as c')->join('emp_projeto_versoes as v', 'v.id', '=', 'c.versao_id')->where('c.emp_id', $id)->where('c.area', 'MEMORIAL')->where('c.situacao', 'Pendente')->whereIn('v.status', ['Em análise', 'Aprovada'])->count();
        $item('MEMORIAL', !$inc->count() && !$cienMem, $inc->count() ? 'Incompatível: ' . $lista($inc->map(function ($x) { return $x->disciplina . ' V' . $x->versao . ' — ' . $x->nome_arquivo; })->all()) : ($cienMem ? $cienMem . ' ciência(s) de memorial pendente(s)' : 'Memoriais compatíveis'));

        // 7. exigencia impeditiva de orgao
        $ex = $db->table('prj_exigencias')->where('emp_id', $id)->where('impeditiva', 1)->where('situacao', '<>', 'Atendida')->get();
        $item('EXIGENCIA_IMPEDITIVA', !$ex->count(), $ex->count() ? $lista($ex->map(function ($x) { return ($x->numero ?: '#' . $x->id) . ' ' . mb_substr($x->descricao, 0, 40); })->all()) : 'Sem exigências impeditivas');

        // 8. alteracao relevante sem atualizacao da viabilidade
        $rel = $db->table('emp_projeto_versoes as v')->join('emp_projetos as p', 'p.id', '=', 'v.projeto_id')->where('v.emp_id', $id)->whereIn('v.status', ['Em análise', 'Aprovada'])
            ->where(function ($w) { $w->where('v.afeta_areas', 1)->orWhere('v.afeta_viabilidade', 1); })->get(['p.disciplina', 'v.versao', 'v.created_at']);
        $ult = $db->table('emp_viabilidades')->where('emp_id', $id)->where('congelada', 1)->orderByDesc('congelada_em')->value('congelada_em');
        $desat = $rel->filter(function ($v) use ($ult) { return !$ult || $ult < $v->created_at; });
        $item('VIABILIDADE_ATUALIZADA', !$desat->count(), $desat->count() ? 'Sem viabilidade congelada após: ' . $lista($desat->map(function ($v) { return $v->disciplina . ' V' . $v->versao; })->all()) : 'Viabilidade em dia');

        // 9. arquivo aprovado alterado/substituido sem nova versao
        if ($integridade) {
            $alt = app(PrjVersaoService::class)->arquivosAlterados($id);
            $item('ARQUIVO_SUBSTITUIDO', !$alt, $alt ? 'Conteúdo diferente do registrado: ' . $lista($alt) : 'Arquivos aprovados íntegros (SHA-256)');
        } else {
            $item('ARQUIVO_SUBSTITUIDO', true, 'Conferido ao gerar ou liberar o pacote');
        }
        return $r;
    }

    private function abertos(array $b): array
    {
        return array_values(array_filter($b, function ($x) { return !$x['ok']; }));
    }

    /** Gera uma nova versao do pacote: congela a versao aprovada de cada projeto, memoriais, quadro de areas, ART/RRT e premissas. */
    public function gerarPacote(int $id, array $in): array
    {
        $this->exigir('pacote');
        $base = $in['data_base'] ?? date('Y-m-d');
        if (!$this->dataValida($base)) {
            throw new TerrenoException('Data-base inválida.');
        }
        return $this->tx(function () use ($id, $in, $base) {
            $db = $this->db();
            $e = $this->empAcesso($id, true);
            $this->exigirNaoCancelado($e);
            $bloq = $this->avaliar($e);
            $abertos = $this->abertos($bloq);
            $versao = (int) $db->table('prj_pacotes')->where('emp_id', $id)->max('versao') + 1;
            $pid = (int) $db->table('prj_pacotes')->insertGetId([
                'emp_id' => $id, 'versao' => $versao, 'data_base' => $base, 'situacao' => $abertos ? 'BLOQUEADO' : 'RASCUNHO', 'premissas' => $this->txt($in['premissas'] ?? null, 5000),
                'bloqueios' => json_encode($abertos, JSON_UNESCAPED_UNICODE), 'gerado_por' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ins = function ($tipo, $desc, $projeto = null, $versaoId = null, $hash = null, $dados = null) use ($db, $id, $pid) {
                $db->table('prj_pacote_itens')->insert(['emp_id' => $id, 'pacote_id' => $pid, 'tipo' => $tipo, 'projeto_id' => $projeto, 'versao_id' => $versaoId, 'descricao' => mb_substr($desc, 0, 255), 'hash_sha256' => $hash, 'dados' => $dados === null ? null : json_encode($dados, JSON_UNESCAPED_UNICODE)]);
            };
            $projetos = $db->table('emp_projetos')->where('emp_id', $id)->orderBy('id')->get();
            $nArq = 0;
            foreach ($projetos as $p) {
                $v = $db->table('emp_projeto_versoes')->where('projeto_id', $p->id)->where('status', 'Aprovada')->orderByDesc('versao')->first();
                if (!$v) {
                    $ins('PROJETO', $p->disciplina . ': sem versão aprovada', $p->id, null, null, ['pendente' => true, 'obrigatorio' => (bool) $p->minimo]);
                    continue;
                }
                $arqs = $db->table('prj_versao_arquivos')->where('versao_id', $v->id)->orderBy('id')->get();
                $ins('PROJETO', $p->disciplina . ' V' . $v->versao . ($v->revisao ? ' (' . $v->revisao . ')' : ''), $p->id, $v->id, null, ['versao' => $v->versao, 'aprovada_por' => $v->aprovada_por, 'aprovada_em' => $v->aprovada_em,
                    'arquivos' => $arqs->where('tipo', 'PROJETO')->map(function ($a) { return ['nome' => $a->nome_arquivo, 'sha256' => $a->hash_sha256, 'tamanho' => $a->tamanho]; })->values()->all()]);
                $arts = $db->table('prj_art')->where('projeto_id', $p->id)->where('situacao', 'Válida')->get();
                foreach ($arts as $a) {
                    $ins('ART_RRT', $p->disciplina . ' — ' . $a->tipo . ' ' . $a->numero, $p->id, null, null, ['tipo' => $a->tipo, 'conselho' => $a->conselho, 'numero' => $a->numero, 'responsavel_tecnico' => $a->responsavel_tecnico, 'emissao' => $a->emissao, 'validade' => $a->validade, 'pagamento' => $a->pagamento]);
                }
            }
            foreach (app(PrjVersaoService::class)->memoriaisVigentes($id) as $a) { // memoriais e especificacoes vigentes de cada disciplina
                $ins($a->tipo, $a->disciplina . ' V' . $a->versao . ' — ' . $a->nome_arquivo, $a->projeto_id, $a->versao_id, $a->hash_sha256, ['memorial_compat' => $a->memorial_compat]);
            }
            $q = app(EmpreendimentoService::class)->quadroAreas($id);
            $uns =$db->table('emp_unidades')->where('emp_id', $id)->get(['numero', 'area_privativa', 'area_comum', 'area_total', 'fracao_ideal']);
            $ins('QUADRO_AREAS', 'Quadro de áreas (' . $uns->count() . ' unidades)', null, null, null, ['quadro' => $q, 'unidades' => $uns->all(), 'soma_fracao' => round((float) $uns->sum('fracao_ideal'), 6)]);
            $via = $db->table('emp_viabilidades')->where('emp_id', $id)->where('congelada', 1)->orderByDesc('versao')->first();
            $ins('PREMISSAS', 'Premissas e data-base ' . $base, null, null, null, [
                'data_base' => $base, 'premissas' => $in['premissas'] ?? null, 'centro_custo' => $e->ca_cod, 'indice' => $e->indice, 'competencia' => $e->competencia, 'bdi' => $e->bdi, 'preco_m2' => $e->preco_m2,
                'viabilidade' => $via ? ['versao' => $via->versao, 'vgv' => $via->vgv, 'custo_total' => $via->custo_total, 'margem' => $via->margem, 'tir_anual' => $via->tir_anual] : null]);
            $this->registrar($id, 'PACOTE GERADO', null, ['versao' => $versao, 'situacao' => $abertos ? 'BLOQUEADO' : 'RASCUNHO', 'bloqueadores' => count($abertos)]);
            return ['id' => $pid, 'versao' => $versao, 'bloqueadores' => count($abertos)];
        });
    }

    /** Libera o pacote ao proximo modulo. Pendencias em aberto (reavaliadas agora) avisam, ficam registradas como ressalvas e nao bloqueiam. */
    public function liberarPacote(int $id, int $pid): int
    {
        $this->exigir('liberar');
        $total = 0;
        $this->tx(function () use ($id, $pid, &$total) {
            $db = $this->db();
            $e = $this->empAcesso($id, true);
            $this->exigirNaoCancelado($e);
            $pc = $db->table('prj_pacotes')->where('id', $pid)->where('emp_id', $id)->lockForUpdate()->first();
            if (!$pc) {
                throw new TerrenoException('Pacote não encontrado.', 404);
            }
            if (!in_array($pc->situacao, ['RASCUNHO', 'BLOQUEADO'], true)) {
                throw new TerrenoException('Este pacote já está ' . mb_strtolower($pc->situacao) . '.');
            }
            $ultimo = (int) $db->table('prj_pacotes')->where('emp_id', $id)->max('versao');
            if ((int) $pc->versao !== $ultimo) {
                throw new TerrenoException('Só a versão mais recente do pacote pode ser liberada (V' . $ultimo . ').');
            }
            // Pendencias em aberto nao impedem a liberacao: viram ressalvas registradas no pacote e na auditoria.
            $abertos = $this->abertos($this->avaliar($e));
            $db->table('prj_pacotes')->where('emp_id', $id)->where('situacao', 'LIBERADO')->update(['situacao' => 'SUPERADO', 'updated_at' => now()]);
            $db->table('prj_pacotes')->where('id', $pid)->update(['situacao' => 'LIBERADO', 'bloqueios' => $abertos ? json_encode($abertos, JSON_UNESCAPED_UNICODE) : '[]', 'liberado_por' => $this->usuario(), 'liberado_em' => now(), 'updated_at' => now()]);
            $this->registrar($id, $abertos ? 'PACOTE LIBERADO COM RESSALVAS' : 'PACOTE LIBERADO', ['situacao' => $pc->situacao], ['situacao' => 'LIBERADO', 'versao' => $pc->versao, 'ressalvas' => array_map(function ($b) { return $b['rotulo'] . ' — ' . $b['detalhe']; }, $abertos)]);
            $total = count($abertos);
        });
        return $total;
    }

    /** Reabre o pacote liberado (volta a rascunho) para ajustes. Exige justificativa; o Orcamento Executivo fica sem pacote liberado ate nova liberacao. */
    public function reabrirPacote(int $id, int $pid, string $justificativa): void
    {
        $this->exigir('liberar');
        $justificativa = trim($justificativa);
        if (mb_strlen($justificativa) < 10) {
            throw new TerrenoException('Informe a justificativa da reabertura (mínimo de 10 caracteres).');
        }
        $this->tx(function () use ($id, $pid, $justificativa) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            $pc = $db->table('prj_pacotes')->where('id', $pid)->where('emp_id', $id)->lockForUpdate()->first();
            if (!$pc) {
                throw new TerrenoException('Pacote não encontrado.', 404);
            }
            if ($pc->situacao !== 'LIBERADO') {
                throw new TerrenoException('Só é possível reabrir um pacote liberado.');
            }
            $db->table('prj_pacotes')->where('id', $pid)->update(['situacao' => 'RASCUNHO', 'liberado_por' => null, 'liberado_em' => null, 'updated_at' => now()]);
            $this->registrar($id, 'PACOTE REABERTO', ['situacao' => 'LIBERADO', 'liberado_por' => $pc->liberado_por, 'liberado_em' => $pc->liberado_em], ['situacao' => 'RASCUNHO', 'versao' => $pc->versao], $justificativa);
        });
    }
}

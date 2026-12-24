<?php

namespace App\Services\Projetos;

use App\Services\Terreno\TerrenoException;

/**
 * Central de documentos e versoes. As versoes sao IMUTAVEIS: nao existe edicao nem exclusao; cada envio cria uma nova versao
 * com os arquivos e seus SHA-256. A aprovacao supera a vigente anterior; alteracoes relevantes geram pedidos de ciencia.
 */
class PrjVersaoService extends PrjBase
{
    /** Versoes por projeto (mais recente primeiro), com arquivos e ciencias. */
    public function porProjeto(int $empId): array
    {
        $db = $this->db();
        $vs = $db->table('emp_projeto_versoes')->where('emp_id', $empId)->orderByDesc('versao')->orderByDesc('id')->get();
        $arq = $db->table('prj_versao_arquivos')->where('emp_id', $empId)->orderBy('id')->get()->groupBy('versao_id');
        $cie = $db->table('prj_ciencias')->where('emp_id', $empId)->orderBy('id')->get()->groupBy('versao_id');
        $out = [];
        foreach ($vs as $v) {
            $v->arquivos = ($arq[$v->id] ?? collect())->values()->all();
            $v->ciencias = ($cie[$v->id] ?? collect())->values()->all();
            $out[$v->projeto_id][] = $v;
        }
        return $out;
    }

    /**
     * Envia uma nova versao. $arquivos = [['file' => UploadedFile, 'tipo' => PROJETO|MEMORIAL|ESPECIFICACAO|OUTRO], ...].
     * Cria os pedidos de ciencia das areas afetadas (disciplinas dependentes, viabilidade, memorial).
     */
    public function novaVersao(int $id, int $pid, array $in, array $arquivos): array
    {
        $this->exigir('versionar');
        $desc = trim((string) ($in['descricao'] ?? ''));
        if (mb_strlen($desc) < 10) {
            throw new TerrenoException('Descreva as alterações desta versão (mínimo de 10 caracteres).');
        }
        if (!$arquivos) {
            throw new TerrenoException('Anexe ao menos um arquivo da versão.');
        }
        foreach ($arquivos as $a) {
            $this->validarArq($a['file']);
        }
        $entrega = $in['entrega_data'] ?? '';
        if ($entrega !== '' && !$this->dataValida($entrega)) {
            throw new TerrenoException('Data de entrega inválida.');
        }
        return $this->tx(function ($desfazer) use ($id, $pid, $in, $desc, $arquivos, $entrega) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            $p = $db->table('emp_projetos')->where('id', $pid)->where('emp_id', $id)->lockForUpdate()->first();
            if (!$p) {
                throw new TerrenoException('Projeto não encontrado.', 404);
            }
            $ult = $db->table('emp_projeto_versoes')->where('projeto_id', $pid)->orderByDesc('versao')->first();
            $versao = ($ult ? (int) $ult->versao : 0) + 1;
            $flags = [
                'afeta_projeto' => array_key_exists('afeta_projeto', $in) ? (!empty($in['afeta_projeto']) && $in['afeta_projeto'] !== '0' ? 1 : 0) : 1,
                'afeta_areas' => !empty($in['afeta_areas']) && $in['afeta_areas'] !== '0' ? 1 : 0,
                'afeta_memorial' => !empty($in['afeta_memorial']) && $in['afeta_memorial'] !== '0' ? 1 : 0,
                'afeta_viabilidade' => !empty($in['afeta_viabilidade']) && $in['afeta_viabilidade'] !== '0' ? 1 : 0,
            ];
            $dep = $db->table('prj_dependencias')->where('projeto_id', $pid)->value('depende_id');
            $base = $dep ? $db->table('emp_projeto_versoes')->where('projeto_id', $dep)->where('status', 'Aprovada')->orderByDesc('versao')->value('id') : null;
            $vid = (int) $db->table('emp_projeto_versoes')->insertGetId([
                'emp_id' => $id, 'projeto_id' => $pid, 'versao' => $versao, 'revisao' => $this->txt($in['revisao'] ?? null, 20), 'descricao' => mb_substr($desc, 0, 255),
                'entrega_data' => $entrega ?: null, 'usuario' => $this->usuario(), 'status' => 'Em análise', 'base_versao_id' => $base,
            ] + $flags);
            $primeiro = null;
            foreach ($arquivos as $a) {
                $tipo = array_key_exists($a['tipo'] ?? 'PROJETO', config('projetos.tipos_arquivo')) ? ($a['tipo'] ?? 'PROJETO') : 'PROJETO';
                $g = $this->guardar($a['file'], $id, 'projetos', $desfazer);
                $db->table('prj_versao_arquivos')->insert(['emp_id' => $id, 'versao_id' => $vid, 'tipo' => $tipo, 'caminho' => $g['caminho'], 'nome_arquivo' => $g['nome'], 'tamanho' => $g['tamanho'], 'hash_sha256' => $g['hash'], 'usuario' => $this->usuario()]);
                $primeiro = $primeiro ?: $g;
            }
            // compatibilidade com a aba Projetos da Estruturacao (mostra o primeiro arquivo)
            $db->table('emp_projeto_versoes')->where('id', $vid)->update(['caminho' => $primeiro['caminho'], 'nome_arquivo' => $primeiro['nome']]);

            // pedidos de ciencia das areas afetadas
            $alvos = [];
            if ($flags['afeta_projeto']) {
                $alvos = $db->table('prj_dependencias')->where('depende_id', $pid)->pluck('projeto_id')->map(function ($x) { return (int) $x; })->all();
                if (!$alvos && !$db->table('prj_dependencias')->where('emp_id', $id)->exists()) { // sem dependencias cadastradas: todas as outras disciplinas
                    $alvos = $db->table('emp_projetos')->where('emp_id', $id)->where('id', '<>', $pid)->pluck('id')->map(function ($x) { return (int) $x; })->all();
                }
            }
            foreach ($alvos as $alvo) {
                $db->table('prj_ciencias')->insert(['emp_id' => $id, 'versao_id' => $vid, 'area' => 'PROJETO', 'projeto_id' => $alvo, 'situacao' => 'Pendente', 'created_at' => now(), 'updated_at' => now()]);
            }
            $extras = [];
            if ($flags['afeta_areas'] || $flags['afeta_viabilidade']) {
                $extras[] = 'VIABILIDADE';
            }
            if ($flags['afeta_memorial']) {
                $extras[] = 'MEMORIAL';
            }
            foreach ($extras as $area) {
                $db->table('prj_ciencias')->insert(['emp_id' => $id, 'versao_id' => $vid, 'area' => $area, 'situacao' => 'Pendente', 'created_at' => now(), 'updated_at' => now()]);
            }
            $up = ['updated_at' => now()];
            if (in_array($p->fase, ['PLANEJADA', 'A_CONTRATAR', 'CONTRATADA'], true)) {
                $up['fase'] = 'EM_EXECUCAO';
            }
            if ($p->situacao === 'Não iniciado') {
                $up['situacao'] = 'Em desenvolvimento';
            }
            if ($p->inicio_real === null) {
                $up['inicio_real'] = date('Y-m-d');
            }
            $db->table('emp_projetos')->where('id', $pid)->update($up);
            $this->registrar($id, 'VERSÃO DE PROJETO ENVIADA', null, ['disciplina' => $p->disciplina, 'versao' => $versao, 'arquivos' => count($arquivos), 'ciencias' => count($alvos) + count($extras)], $desc);
            return ['id' => $vid, 'versao' => $versao, 'ciencias' => count($alvos) + count($extras)];
        });
    }

    /** Aprovacao interna (ou rejeicao) de uma versao. A aprovada supera a vigente anterior. ART/RRT obrigatoria para projeto minimo. */
    public function decidirVersao(int $id, int $vid, string $decisao, ?string $just): void
    {
        $this->exigir('versionar');
        if (!in_array($decisao, ['aprovar', 'rejeitar'], true)) {
            throw new TerrenoException('Decisão inválida.');
        }
        if ($decisao === 'rejeitar' && mb_strlen(trim((string) $just)) < 10) {
            throw new TerrenoException('Informe o motivo da rejeição (mínimo de 10 caracteres).');
        }
        $this->tx(function () use ($id, $vid, $decisao, $just) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            $v = $db->table('emp_projeto_versoes')->where('id', $vid)->where('emp_id', $id)->lockForUpdate()->first();
            if (!$v) {
                throw new TerrenoException('Versão não encontrada.', 404);
            }
            if ($v->status !== 'Em análise') {
                throw new TerrenoException('Só uma versão em análise pode ser decidida (a versão está "' . $v->status . '").');
            }
            $p = $db->table('emp_projetos')->where('id', $v->projeto_id)->first();
            if ($decisao === 'rejeitar') {
                $db->table('emp_projeto_versoes')->where('id', $vid)->update(['status' => 'Rejeitada', 'aprovada_por' => $this->usuario(), 'aprovada_em' => now()]);
                $this->registrar($id, 'VERSÃO REJEITADA', ['disciplina' => $p->disciplina, 'versao' => $v->versao], ['status' => 'Rejeitada'], trim($just));
                return;
            }
            if ($p->minimo && $p->art_rrt_situacao === 'Pendente') {
                throw new TerrenoException('A disciplina ' . $p->disciplina . ' não pode receber aprovação final sem a ART/RRT válida registrada.');
            }
            $db->table('emp_projeto_versoes')->where('projeto_id', $v->projeto_id)->where('status', 'Aprovada')->update(['status' => 'Superada']);
            $db->table('emp_projeto_versoes')->where('id', $vid)->update(['status' => 'Aprovada', 'aprovada_por' => $this->usuario(), 'aprovada_em' => now()]);
            $db->table('emp_projetos')->where('id', $v->projeto_id)->update(['fase' => 'APROVADO', 'situacao' => 'Aprovado', 'proxima_entrega' => null, 'fim_real' => $p->fim_real ?: date('Y-m-d'), 'progresso' => 100, 'updated_at' => now()]);
            $this->registrar($id, 'VERSÃO APROVADA', ['disciplina' => $p->disciplina], ['versao' => $v->versao, 'status' => 'Aprovada'], $just ? trim($just) : null);
        });
    }

    /** Ciencia de uma area afetada por uma nova versao. */
    public function ciente(int $id, int $cid, ?string $obs): void
    {
        $this->exigir('versionar');
        $this->tx(function () use ($id, $cid, $obs) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            $c = $db->table('prj_ciencias')->where('id', $cid)->where('emp_id', $id)->first();
            if (!$c) {
                throw new TerrenoException('Pedido de ciência não encontrado.', 404);
            }
            if ($c->situacao === 'Ciente') {
                throw new TerrenoException('Esta ciência já foi registrada.');
            }
            $db->table('prj_ciencias')->where('id', $cid)->update(['situacao' => 'Ciente', 'ciente_por' => $this->usuario(), 'ciente_em' => now(), 'observacao' => $this->txt($obs, 255), 'updated_at' => now()]);
            $this->registrar($id, 'CIÊNCIA REGISTRADA', null, ['versao_id' => $c->versao_id, 'area' => $c->area, 'projeto_id' => $c->projeto_id], $this->txt($obs, 255));
        });
    }

    /** Marca se o memorial e compativel com o projeto (so o parecer; o arquivo e o hash nao mudam). */
    public function marcarMemorial(int $id, int $aid, string $compat, ?string $just): void
    {
        $this->exigir('versionar');
        if (!in_array($compat, ['Compatível', 'Incompatível'], true)) {
            throw new TerrenoException('Informe se o memorial é compatível ou incompatível.');
        }
        $this->tx(function () use ($id, $aid, $compat, $just) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            $a = $db->table('prj_versao_arquivos')->where('id', $aid)->where('emp_id', $id)->first();
            if (!$a || !in_array($a->tipo, ['MEMORIAL', 'ESPECIFICACAO'], true)) {
                throw new TerrenoException('Arquivo de memorial não encontrado.', 404);
            }
            $db->table('prj_versao_arquivos')->where('id', $aid)->update(['memorial_compat' => $compat]);
            $this->registrar($id, 'MEMORIAL ' . mb_strtoupper($compat), ['arquivo' => $a->nome_arquivo, 'anterior' => $a->memorial_compat], ['memorial_compat' => $compat], $this->txt($just, 255));
        });
    }

    /**
     * Memoriais e especificacoes VIGENTES: por disciplina, os arquivos da versao mais recente (nao rejeitada) que trouxe algum.
     * Um memorial continua valendo ate ser substituido por uma versao posterior que traga outro.
     */
    public function memoriaisVigentes(int $empId): array
    {
        $db = $this->db();
        $arq = $db->table('prj_versao_arquivos')->where('emp_id', $empId)->whereIn('tipo', ['MEMORIAL', 'ESPECIFICACAO'])->orderBy('id')->get()->groupBy('versao_id');
        if (!$arq->count()) {
            return [];
        }
        $vs = $db->table('emp_projeto_versoes as v')->join('emp_projetos as p', 'p.id', '=', 'v.projeto_id')->where('v.emp_id', $empId)->whereIn('v.status', ['Em análise', 'Aprovada', 'Superada'])
            ->orderBy('p.id')->orderByDesc('v.versao')->get(['v.id', 'v.versao', 'v.projeto_id', 'p.disciplina']);
        $feito = [];
        $out = [];
        foreach ($vs as $v) {
            if (isset($feito[$v->projeto_id]) || !isset($arq[$v->id])) {
                continue;
            }
            $feito[$v->projeto_id] = true;
            foreach ($arq[$v->id] as $a) {
                $a->disciplina = $v->disciplina;
                $a->versao = $v->versao;
                $a->projeto_id = $v->projeto_id;
                $out[] = $a;
            }
        }
        return $out;
    }

    /** Arquivos de versoes aprovadas cujo conteudo mudou ou sumiu em relacao ao SHA-256 registrado. */
    public function arquivosAlterados(int $empId): array
    {
        $db = $this->db();
        $ruins = [];
        $q = $db->table('prj_versao_arquivos as a')->join('emp_projeto_versoes as v', 'v.id', '=', 'a.versao_id')->join('emp_projetos as p', 'p.id', '=', 'v.projeto_id')
            ->where('a.emp_id', $empId)->where('v.status', 'Aprovada')->get(['a.nome_arquivo', 'a.caminho', 'a.hash_sha256', 'v.versao', 'p.disciplina']);
        foreach ($q as $a) {
            if (!$this->arquivoIntegro($a->caminho, $a->hash_sha256)) {
                $ruins[] = $a->disciplina . ' V' . $a->versao . ' — ' . $a->nome_arquivo;
            }
        }
        return $ruins;
    }
}

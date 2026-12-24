<?php

namespace App\Services\Projetos;

use App\Services\Empreendimento\EmpreendimentoService;
use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Painel, plano de projetos, cronograma (dependencias, caminho critico, reprogramacao), contratacao (cadastros), compatibilizacao
 * (cadastro), ART/RRT, licencas, exigencias e catalogo de licencas. Estende as tabelas emp_* da Estruturacao e usa as prj_*.
 */
class PrjService extends PrjBase
{
    /**
     * Cadastros (CRUD generico). c = campos [tipo, parametro, obrigatorio]; dep = vinculos que impedem a exclusao;
     * tipos: txt(max) | int | num(casas) | date | enum(lista | cfg: | cfgkeys:) | bool | ref(tabela com emp_id) | cli.
     */
    const ENT = [
        'projetos' => ['t' => 'emp_projetos', 'a' => 'planejar', 'r' => 'projeto', 'dep' => [
            ['emp_projeto_versoes', 'projeto_id', 'versão(ões)'], ['emp_compatibilizacoes', 'projeto_id', 'compatibilização(ões)'], ['emp_compatibilizacoes', 'projeto_origem_id', 'compatibilização(ões) de origem'],
            ['prj_propostas', 'projeto_id', 'proposta(s)'], ['prj_contratos', 'projeto_id', 'contrato(s)'], ['prj_art', 'projeto_id', 'ART/RRT'], ['prj_dependencias', 'projeto_id', 'dependência(s)'],
            ['prj_dependencias', 'depende_id', 'disciplina(s) que dependem dele'], ['prj_exigencias', 'projeto_id', 'exigência(s)'], ['prj_reprogramacoes', 'projeto_id', 'reprogramação(ões)']], 'c' => [
            'disciplina' => ['txt', 80, 1], 'escopo' => ['txt', 255], 'entregaveis' => ['txt', 2000], 'responsavel' => ['txt', 120], 'cli_cod' => ['cli'], 'minimo' => ['bool'],
            'fase' => ['enum', 'cfgkeys:fases'], 'inicio_previsto' => ['date'], 'fim_previsto' => ['date'], 'progresso' => ['int']]],
        'propostas' => ['t' => 'prj_propostas', 'a' => 'contratar', 'r' => 'proposta', 'dep' => [['prj_contratos', 'proposta_id', 'contrato(s)']], 'c' => [
            'projeto_id' => ['ref', 'emp_projetos', 1], 'fornecedor_cli' => ['cli', 0, 1], 'valor' => ['num', 2], 'prazo_dias' => ['int'], 'revisoes' => ['int'], 'nota_tecnica' => ['num', 1],
            'escopo' => ['txt', 255], 'observacao' => ['txt', 255]]],
        'contratos' => ['t' => 'prj_contratos', 'a' => 'contratar', 'r' => 'contrato', 'dep' => [['prj_contrato_etapas', 'contrato_id', 'etapa(s)'], ['prj_aditivos', 'contrato_id', 'aditivo(s)'], ['prj_art', 'contrato_id', 'ART/RRT']], 'c' => [
            'projeto_id' => ['ref', 'emp_projetos', 1], 'fornecedor_cli' => ['cli', 0, 1], 'valor' => ['num', 2], 'prazo' => ['date'], 'conta_id' => ['int'], 'solicitacao_id' => ['int'], 'observacao' => ['txt', 255]]],
        'etapas' => ['t' => 'prj_contrato_etapas', 'a' => 'contratar', 'r' => 'etapa de pagamento', 'dep' => [], 'c' => [
            'contrato_id' => ['ref', 'prj_contratos', 1], 'descricao' => ['txt', 120, 1], 'percentual' => ['num', 2], 'valor' => ['num', 2], 'condicao' => ['txt', 120], 'vencimento' => ['date'], 'versao_id' => ['ref', 'emp_projeto_versoes']]],
        'aditivos' => ['t' => 'prj_aditivos', 'a' => 'contratar', 'r' => 'aditivo', 'dep' => [], 'c' => [
            'contrato_id' => ['ref', 'prj_contratos', 1], 'descricao' => ['txt', 255, 1], 'valor' => ['num', 2], 'prazo_dias' => ['int']]],
        'compat' => ['t' => 'emp_compatibilizacoes', 'a' => 'compatibilizar', 'r' => 'conflito', 'dep' => [['prj_evidencias', 'compat_id', 'evidência(s)']], 'c' => [
            'prioridade' => ['enum', 'cfg:prioridades'], 'projeto_origem_id' => ['ref', 'emp_projetos', 1], 'projeto_id' => ['ref', 'emp_projetos', 1], 'estrutura_id' => ['ref', 'emp_estrutura'], 'unidade_id' => ['ref', 'emp_unidades'],
            'local' => ['txt', 120], 'responsavel' => ['txt', 120], 'prazo' => ['date'], 'descricao' => ['txt', 255, 1], 'solucao' => ['txt', 2000], 'versao_corretiva_id' => ['ref', 'emp_projeto_versoes']]],
        'art' => ['t' => 'prj_art', 'a' => 'licenciar', 'r' => 'ART/RRT', 'dep' => [], 'c' => [
            'projeto_id' => ['ref', 'emp_projetos', 1], 'contrato_id' => ['ref', 'prj_contratos'], 'tipo' => ['enum', 'cfg:tipos_art'], 'conselho' => ['enum', 'cfg:conselhos'], 'responsavel_tecnico' => ['txt', 120, 1], 'numero' => ['txt', 40],
            'emissao' => ['date'], 'pagamento' => ['enum', 'Pendente,Pago'], 'pagamento_data' => ['date'], 'validade' => ['date']]],
        'licencas' => ['t' => 'emp_licencas', 'a' => 'licenciar', 'r' => 'licença', 'dep' => [['emp_licenca_documentos', 'licenca_id', 'documento(s) anexado(s)'], ['prj_exigencias', 'licenca_id', 'exigência(s)']], 'c' => [
            'nome' => ['txt', 120, 1], 'orgao' => ['txt', 80], 'municipio' => ['txt', 80], 'tipo' => ['txt', 40], 'protocolo' => ['txt', 40], 'data_protocolo' => ['date'], 'previsao' => ['date'], 'validade' => ['date'],
            'situacao' => ['enum', 'cfg:situacoes_licenca'], 'bloqueio' => ['enum', ',ALVARA_CONSTRUCAO,REGISTRO_INCORPORACAO'], 'bloqueia' => ['enum', ',Orçamento,Obra,Comercial'], 'responsavel_interno' => ['txt', 100],
            'pendencias' => ['txt', 255], 'observacao' => ['txt', 255]]],
        'exigencias' => ['t' => 'prj_exigencias', 'a' => 'licenciar', 'r' => 'exigência', 'dep' => [], 'c' => [
            'licenca_id' => ['ref', 'emp_licencas', 1], 'projeto_id' => ['ref', 'emp_projetos'], 'descricao' => ['txt', 255, 1], 'responsavel' => ['txt', 120], 'prazo' => ['date'], 'impeditiva' => ['bool'], 'situacao' => ['enum', 'cfg:situacoes_exigencia']]],
        'modelos' => ['t' => 'prj_licenca_modelos', 'a' => 'licenciar', 'r' => 'modelo de licença', 'global' => 1, 'dep' => [], 'c' => [
            'nome' => ['txt', 120, 1], 'orgao' => ['txt', 80], 'municipio' => ['txt', 80], 'uf' => ['txt', 2], 'tipo_empreendimento' => ['txt', 40], 'bloqueia' => ['enum', ',Orçamento,Obra,Comercial'], 'ordem' => ['int'], 'ativo' => ['bool']]],
    ];

    private function opcoes(string $spec): array
    {
        if (strpos($spec, 'cfgkeys:') === 0) {
            return array_keys(config('projetos.' . substr($spec, 8)));
        }
        if (strpos($spec, 'cfg:') === 0) {
            return config('projetos.' . substr($spec, 4));
        }
        return explode(',', $spec);
    }

    /* ------------------------------------------------------------ cadastros genericos */

    public function salvarItem(int $id, string $ent, array $in): int
    {
        $def = self::ENT[$ent] ?? null;
        if (!$def) {
            throw new TerrenoException('Cadastro inválido.');
        }
        $this->exigir($def['a']);
        return $this->tx(function () use ($id, $ent, $def, $in) {
            $db = $this->db();
            $global = !empty($def['global']);
            $e = $global ? null : $this->empAcesso($id, true);
            if ($e) {
                $this->exigirNaoCancelado($e);
            }
            $iid = !empty($in['id']) ? (int) $in['id'] : null;
            $q = $db->table($def['t'])->where('id', $iid ?: 0);
            $atual = $iid ? ($global ? $q->first() : $q->where('emp_id', $id)->first()) : null;
            if ($iid && !$atual) {
                throw new TerrenoException('Registro não encontrado.', 404);
            }
            $erros = [];
            $dados = [];
            foreach ($def['c'] as $campo => $spec) {
                $v = array_key_exists($campo, $in) ? $in[$campo] : ($atual->$campo ?? null);
                $tipo = $spec[0];
                $rot = str_replace('_', ' ', $campo);
                $obrig = !empty($spec[2]);
                $vazio = $v === null || $v === '';
                if ($obrig && $vazio) {
                    $erros[] = 'Informe ' . $rot . '.';
                    continue;
                }
                switch ($tipo) {
                    case 'txt':
                        $dados[$campo] = $this->txt($v, $spec[1]);
                        break;
                    case 'int':
                        $dados[$campo] = $vazio ? 0 : max(0, (int) $v);
                        break;
                    case 'num':
                        $dados[$campo] = $vazio ? 0 : round($this->num($v), $spec[1] ?? 2);
                        break;
                    case 'date':
                        if (!$vazio && !$this->dataValida($v)) {
                            $erros[] = 'Data inválida em ' . $rot . '.';
                        }
                        $dados[$campo] = $vazio ? null : $v;
                        break;
                    case 'bool':
                        $dados[$campo] = !empty($v) && $v !== '0' ? 1 : 0;
                        break;
                    case 'enum':
                        $ops = $this->opcoes($spec[1]);
                        if ($vazio) {
                            $dados[$campo] = in_array('', $ops, true) ? null : ($ops[0] ?? null);
                        } elseif (!in_array((string) $v, $ops, true)) {
                            $erros[] = 'Valor inválido em ' . $rot . '.';
                        } else {
                            $dados[$campo] = (string) $v;
                        }
                        break;
                    case 'ref':
                        if ($vazio) {
                            $dados[$campo] = null;
                        } elseif (!$db->table($spec[1])->where('id', (int) $v)->where('emp_id', $id)->exists()) {
                            $erros[] = 'Vínculo inválido em ' . $rot . '.';
                        } else {
                            $dados[$campo] = (int) $v;
                        }
                        break;
                    case 'cli':
                        if ($vazio) {
                            $dados[$campo] = null;
                        } elseif (!$db->table('cli')->where('Cod', (int) $v)->exists()) {
                            $erros[] = 'O cadastro informado não existe em clientes/fornecedores.';
                        } else {
                            $dados[$campo] = (int) $v;
                        }
                        break;
                }
            }
            $this->antes($ent, $id, $dados, $atual, $erros);
            if ($erros) {
                throw new TerrenoException($erros);
            }
            $rot = mb_strtoupper($def['r']);
            if ($atual) {
                [$ant, $novo] = $this->diff($atual, $dados);
                if ($novo) {
                    $db->table($def['t'])->where('id', $iid)->update($dados + ['updated_at' => now()]);
                    $this->registrar($global ? 0 : $id, $rot . ' ALTERADO(A)', ['id' => $iid] + $ant, $novo);
                }
                $this->depois($ent, $id, $iid, $dados);
                return $iid;
            }
            $novoId = (int) $db->table($def['t'])->insertGetId($dados + ($global ? [] : ['emp_id' => $id]) + ['created_at' => now(), 'updated_at' => now()]);
            $this->registrar($global ? 0 : $id, $rot . ' INCLUÍDO(A)', null, ['id' => $novoId] + $dados);
            $this->depois($ent, $id, $novoId, $dados);
            return $novoId;
        });
    }

    /** Regras especificas de cada cadastro (executadas antes de gravar). */
    private function antes(string $ent, int $id, array &$d, $atual, array &$erros): void
    {
        $db = $this->db();
        switch ($ent) {
            case 'projetos':
                if (!empty($d['cli_cod']) && empty($d['responsavel'])) {
                    $d['responsavel'] = $this->txt($db->table('cli')->where('Cod', $d['cli_cod'])->value('Razao'), 120);
                }
                $d['progresso'] = min(100, (int) ($d['progresso'] ?? 0));
                if (!$atual) {
                    $d['ordem'] = (int) $db->table('emp_projetos')->where('emp_id', $id)->max('ordem') + 1;
                }
                if (!empty($d['inicio_previsto']) && !empty($d['fim_previsto']) && $d['fim_previsto'] < $d['inicio_previsto']) {
                    $erros[] = 'O fim previsto não pode ser anterior ao início previsto.';
                }
                break;
            case 'propostas':
                if ((float) ($d['valor'] ?? 0) <= 0) {
                    $erros[] = 'Informe o valor da proposta.';
                }
                if ((float) ($d['nota_tecnica'] ?? 0) < 0 || (float) ($d['nota_tecnica'] ?? 0) > 10) {
                    $erros[] = 'A nota técnica deve estar entre 0 e 10.';
                }
                if (!$atual) {
                    $d['situacao'] = 'Recebida';
                    $d['usuario'] = $this->usuario();
                }
                break;
            case 'contratos':
                if ($atual && $atual->situacao !== 'Rascunho') {
                    $erros[] = 'Só é possível editar o contrato em rascunho. Use aditivo para alterações posteriores.';
                }
                if ((float) ($d['valor'] ?? 0) <= 0) {
                    $erros[] = 'Informe o valor do contrato.';
                }
                if (!empty($d['projeto_id']) && $db->table('prj_contratos')->where('emp_id', $id)->where('projeto_id', $d['projeto_id'])->whereIn('situacao', ['Rascunho', 'Aprovado', 'Em execução'])->when($atual, function ($q) use ($atual) { $q->where('id', '<>', $atual->id); })->exists()) {
                    $erros[] = 'Esta disciplina já possui um contrato em andamento.';
                }
                if (!$atual) {
                    $d['numero'] = 'PJ-' . str_pad((string) ((int) $db->table('prj_contratos')->where('emp_id', $id)->count() + 1), 3, '0', STR_PAD_LEFT);
                    $d['situacao'] = 'Rascunho';
                    $d['usuario'] = $this->usuario();
                }
                break;
            case 'etapas':
                $c = !empty($d['contrato_id']) ? $db->table('prj_contratos')->where('id', $d['contrato_id'])->first() : null;
                if ($c && $c->situacao !== 'Rascunho') {
                    $erros[] = 'As etapas só podem ser alteradas com o contrato em rascunho.';
                }
                if ($c && (float) $d['valor'] <= 0 && (float) $d['percentual'] > 0) {
                    $d['valor'] = round((float) $c->valor * (float) $d['percentual'] / 100, 2);
                }
                if ($atual && $atual->situacao !== 'Prevista') {
                    $erros[] = 'Esta etapa já foi liberada ou lançada e não pode ser alterada.';
                }
                break;
            case 'aditivos':
                $c = !empty($d['contrato_id']) ? $db->table('prj_contratos')->where('id', $d['contrato_id'])->first() : null;
                if ($c && !in_array($c->situacao, ['Aprovado', 'Em execução'], true)) {
                    $erros[] = 'O aditivo só vale para contrato aprovado ou em execução.';
                }
                if ($atual && $atual->situacao !== 'Proposto') {
                    $erros[] = 'Só é possível editar um aditivo ainda não decidido.';
                }
                break;
            case 'compat':
                if (!$atual) {
                    $d['numero'] = 'CP-' . str_pad((string) ((int) $db->table('emp_compatibilizacoes')->where('emp_id', $id)->count() + 1), 3, '0', STR_PAD_LEFT);
                    $d['situacao'] = 'Aberta';
                }
                break;
            case 'art':
                $d['situacao'] = $this->situacaoArt($d, $atual);
                break;
            case 'exigencias':
                if (!$atual) {
                    $d['numero'] = 'EX-' . str_pad((string) ((int) $db->table('prj_exigencias')->where('emp_id', $id)->count() + 1), 3, '0', STR_PAD_LEFT);
                }
                if (in_array($d['situacao'] ?? '', ['Respondida', 'Reenviada', 'Atendida'], true) && empty(trim((string) ($atual->resposta ?? '')))) {
                    $erros[] = 'Registre a resposta da exigência (use "Responder") antes de marcá-la como ' . mb_strtolower($d['situacao']) . '.';
                }
                break;
        }
    }

    private function depois(string $ent, int $id, int $iid, array $d): void
    {
        if ($ent === 'art' && !empty($d['projeto_id'])) {
            $this->sincronizarArt($id, (int) $d['projeto_id']);
        }
    }

    /** Situacao da ART/RRT: sem numero/emissao = Pendente; vencida pela validade; cancelada permanece. */
    private function situacaoArt(array $d, $atual): string
    {
        if ($atual && $atual->situacao === 'Cancelada') {
            return 'Cancelada';
        }
        if (empty($d['numero']) || empty($d['emissao'])) {
            return 'Pendente';
        }
        return (!empty($d['validade']) && $d['validade'] < date('Y-m-d')) ? 'Vencida' : 'Válida';
    }

    /** Mantem emp_projetos.art_rrt_* (usado pelos bloqueadores da Estruturacao) coerente com as ART/RRT validas. */
    public function sincronizarArt(int $id, int $projetoId): void
    {
        $db = $this->db();
        $p = $db->table('emp_projetos')->where('id', $projetoId)->where('emp_id', $id)->first();
        if (!$p || !in_array($p->art_rrt_situacao, ['Pendente', 'Recebida'], true)) {
            return; // 'Dispensada' definida na Estruturacao nao e sobrescrita
        }
        $valida = $db->table('prj_art')->where('projeto_id', $projetoId)->where('situacao', 'Válida')->where(function ($q) { $q->whereNull('validade')->orWhere('validade', '>=', date('Y-m-d')); })->orderByDesc('id')->first();
        $db->table('emp_projetos')->where('id', $projetoId)->update(['art_rrt_situacao' => $valida ? 'Recebida' : 'Pendente', 'art_rrt_numero' => $valida ? $this->txt($valida->numero, 40) : $p->art_rrt_numero, 'updated_at' => now()]);
    }

    /** Exclusao definitiva: so sem vinculos (dependencias validadas) e com auditoria. */
    public function excluirItem(int $id, string $ent, int $iid): void
    {
        $def = self::ENT[$ent] ?? null;
        if (!$def) {
            throw new TerrenoException('Cadastro inválido.');
        }
        $this->exigir('excluir');
        $this->tx(function () use ($id, $ent, $def, $iid) {
            $db = $this->db();
            $global = !empty($def['global']);
            if (!$global) {
                $this->exigirNaoCancelado($this->empAcesso($id, true));
            }
            $q = $db->table($def['t'])->where('id', $iid);
            $r = $global ? $q->first() : $q->where('emp_id', $id)->first();
            if (!$r) {
                throw new TerrenoException('Registro não encontrado.', 404);
            }
            $dep = [];
            foreach ($def['dep'] as [$tab, $col, $rot]) {
                $n = (int) $db->table($tab)->where($col, $iid)->count();
                if ($n) {
                    $dep[] = $n . ' ' . $rot;
                }
            }
            if ($ent === 'contratos' && $r->situacao !== 'Rascunho') {
                $dep[] = 'contrato já aprovado (cancele-o em vez de excluir)';
            }
            if ($ent === 'etapas' && $r->situacao !== 'Prevista') {
                $dep[] = 'etapa já liberada ou lançada no financeiro';
            }
            if ($ent === 'aditivos' && $r->situacao !== 'Proposto') {
                $dep[] = 'aditivo já decidido';
            }
            if ($ent === 'art' && !empty($r->caminho)) {
                $dep[] = 'arquivo anexado';
            }
            if ($dep) {
                throw new TerrenoException('Não é possível excluir: o registro possui vínculos (' . implode(', ', $dep) . ').');
            }
            $db->table($def['t'])->where('id', $iid)->delete();
            $this->registrar($global ? 0 : $id, mb_strtoupper($def['r']) . ' EXCLUÍDO(A)', (array) $r, null);
            if ($ent === 'art') {
                $this->sincronizarArt($id, (int) $r->projeto_id);
            }
        });
    }

    /* ------------------------------------------------------------ dependencias e cronograma */

    /** Reordena as disciplinas do plano (arrastar e soltar): $ids na nova ordem, todas do empreendimento. */
    public function reordenarProjetos(int $id, array $ids): void
    {
        $this->exigir('planejar');
        $this->tx(function () use ($id, $ids) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            $ids = array_values(array_unique(array_map('intval', $ids)));
            $atuais = $db->table('emp_projetos')->where('emp_id', $id)->orderBy('ordem')->orderBy('id')->pluck('id')->map(function ($x) { return (int) $x; })->all();
            if (count($ids) !== count($atuais) || array_diff($ids, $atuais)) {
                throw new TerrenoException('A lista de disciplinas mudou. Atualize a tela e tente de novo.');
            }
            if ($ids === $atuais) {
                return;
            }
            foreach ($ids as $i => $pid) {
                $db->table('emp_projetos')->where('id', $pid)->where('emp_id', $id)->update(['ordem' => $i + 1]);
            }
            $this->registrar($id, 'ORDEM DAS DISCIPLINAS ALTERADA', ['ordem' => $atuais], ['ordem' => $ids]);
        });
    }

    public function definirDependencias(int $id, int $pid, array $ids): void
    {
        $this->exigir('planejar');
        $this->tx(function () use ($id, $pid, $ids) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            if (!$db->table('emp_projetos')->where('id', $pid)->where('emp_id', $id)->exists()) {
                throw new TerrenoException('Projeto não encontrado.', 404);
            }
            $ids = array_values(array_unique(array_map('intval', $ids)));
            foreach ($ids as $d) {
                if ($d === $pid || !$db->table('emp_projetos')->where('id', $d)->where('emp_id', $id)->exists()) {
                    throw new TerrenoException('Dependência inválida: a disciplina não pode depender de si mesma nem de outro empreendimento.');
                }
            }
            // ciclo: partindo de cada nova dependencia, subindo pelas dependencias existentes (sem as antigas de $pid), nao pode chegar em $pid
            $pred = [];
            foreach ($db->table('prj_dependencias')->where('emp_id', $id)->where('projeto_id', '<>', $pid)->get() as $x) {
                $pred[(int) $x->projeto_id][] = (int) $x->depende_id;
            }
            foreach ($ids as $d) {
                $pilha = [$d];
                $visto = [];
                while ($pilha) {
                    $n = array_pop($pilha);
                    if ($n === $pid) {
                        throw new TerrenoException('Dependência circular: as disciplinas ficariam dependendo umas das outras.');
                    }
                    if (isset($visto[$n])) {
                        continue;
                    }
                    $visto[$n] = true;
                    foreach ($pred[$n] ?? [] as $p) {
                        $pilha[] = $p;
                    }
                }
            }
            $antes = $db->table('prj_dependencias')->where('projeto_id', $pid)->pluck('depende_id')->all();
            $db->table('prj_dependencias')->where('projeto_id', $pid)->delete();
            foreach ($ids as $d) {
                $db->table('prj_dependencias')->insert(['emp_id' => $id, 'projeto_id' => $pid, 'depende_id' => $d, 'created_at' => now(), 'updated_at' => now()]);
            }
            if ($antes != $ids) {
                $this->registrar($id, 'DEPENDÊNCIAS ALTERADAS', ['projeto_id' => $pid, 'dependencias' => $antes], ['dependencias' => $ids]);
            }
        });
    }

    public function reprogramar(int $id, int $pid, array $in): void
    {
        $this->exigir('planejar');
        $motivo = trim((string) ($in['motivo'] ?? ''));
        if (mb_strlen($motivo) < 5) {
            throw new TerrenoException('Informe o motivo da reprogramação.');
        }
        foreach (['inicio_novo', 'fim_novo'] as $k) {
            if (empty($in[$k]) || !$this->dataValida($in[$k])) {
                throw new TerrenoException('Informe o novo início e o novo fim (datas válidas).');
            }
        }
        if ($in['fim_novo'] < $in['inicio_novo']) {
            throw new TerrenoException('O novo fim não pode ser anterior ao novo início.');
        }
        $this->tx(function () use ($id, $pid, $in, $motivo) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            $p = $db->table('emp_projetos')->where('id', $pid)->where('emp_id', $id)->first();
            if (!$p) {
                throw new TerrenoException('Projeto não encontrado.', 404);
            }
            $db->table('prj_reprogramacoes')->insert(['emp_id' => $id, 'projeto_id' => $pid, 'inicio_anterior' => $p->inicio_previsto, 'fim_anterior' => $p->fim_previsto,
                'inicio_novo' => $in['inicio_novo'], 'fim_novo' => $in['fim_novo'], 'motivo' => mb_substr($motivo, 0, 255), 'usuario' => $this->usuario()]);
            $db->table('emp_projetos')->where('id', $pid)->update(['inicio_previsto' => $in['inicio_novo'], 'fim_previsto' => $in['fim_novo'], 'proxima_entrega' => $in['fim_novo'], 'updated_at' => now()]);
            $this->registrar($id, 'CRONOGRAMA REPROGRAMADO', ['disciplina' => $p->disciplina, 'inicio' => $p->inicio_previsto, 'fim' => $p->fim_previsto], ['inicio' => $in['inicio_novo'], 'fim' => $in['fim_novo']], $motivo);
        });
    }

    private function dias(?string $a, ?string $b): int
    {
        return (int) round((strtotime($b) - strtotime($a)) / 86400);
    }

    /** Cronograma: atrasos, conflitos de datas e caminho critico (pelas duracoes previstas e dependencias). */
    public function cronograma(int $id): array
    {
        $db = $this->db();
        $proj = $db->table('emp_projetos')->where('emp_id', $id)->orderBy('ordem')->orderBy('id')->get();
        $pred = [];
        $succ = [];
        foreach ($db->table('prj_dependencias')->where('emp_id', $id)->get() as $x) {
            $pred[(int) $x->projeto_id][] = (int) $x->depende_id;
            $succ[(int) $x->depende_id][] = (int) $x->projeto_id;
        }
        $dur = [];
        $p = [];
        foreach ($proj as $r) {
            $dur[$r->id] = ($r->inicio_previsto && $r->fim_previsto) ? max(1, $this->dias($r->inicio_previsto, $r->fim_previsto) + 1) : 0;
            $p[$r->id] = $r;
        }
        $ES = [];
        $EF = [];
        $resolvido = [];
        $guarda = count($proj) + 2;
        while (count($resolvido) < count($proj) && $guarda-- > 0) { // ordem topologica pela passagem repetida
            foreach ($proj as $r) {
                if (isset($resolvido[$r->id])) {
                    continue;
                }
                $ok = true;
                $es = 0;
                foreach ($pred[$r->id] ?? [] as $d) {
                    if (!isset($resolvido[$d])) {
                        $ok = false;
                        break;
                    }
                    $es = max($es, $EF[$d]);
                }
                if ($ok) {
                    $ES[$r->id] = $es;
                    $EF[$r->id] = $es + $dur[$r->id];
                    $resolvido[$r->id] = true;
                }
            }
        }
        $total = $EF ? max($EF) : 0;
        $LF = [];
        $LS = [];
        $pendente = array_keys($ES);
        $guarda = count($pendente) + 2;
        while ($pendente && $guarda-- > 0) {
            foreach ($pendente as $k => $rid) {
                $ok = true;
                $lf = $total;
                foreach ($succ[$rid] ?? [] as $s) {
                    if (!isset($LS[$s])) {
                        $ok = false;
                        break;
                    }
                    $lf = min($lf, $LS[$s]);
                }
                if ($ok) {
                    $LF[$rid] = $lf;
                    $LS[$rid] = $lf - $dur[$rid];
                    unset($pendente[$k]);
                }
            }
        }
        $hoje = date('Y-m-d');
        $out = [];
        $critico = [];
        foreach ($proj as $r) {
            $folga = isset($LS[$r->id], $ES[$r->id]) ? $LS[$r->id] - $ES[$r->id] : null;
            $crit = $dur[$r->id] > 0 && $folga !== null && $folga === 0;
            $fimDeps = null;
            foreach ($pred[$r->id] ?? [] as $d) {
                if (!empty($p[$d]->fim_previsto) && ($fimDeps === null || $p[$d]->fim_previsto > $fimDeps)) {
                    $fimDeps = $p[$d]->fim_previsto;
                }
            }
            $aprovado = in_array($r->fase, ['APROVADO', 'ENTREGUE'], true) || in_array($r->situacao, config('empreendimento.situacoes_projeto_ok'), true);
            $atraso = !$aprovado && $r->fim_previsto && $r->fim_previsto < $hoje ? $this->dias($r->fim_previsto, $hoje) : 0;
            $out[$r->id] = ['dependencias' => $pred[$r->id] ?? [], 'duracao' => $dur[$r->id], 'folga' => $folga, 'critico' => $crit, 'atraso_dias' => $atraso,
                'conflito_datas' => ($fimDeps && $r->inicio_previsto && $r->inicio_previsto <= $fimDeps) ? 'Começa antes de uma dependência terminar (' . $fimDeps . ')' : null];
            if ($crit) {
                $critico[] = (int) $r->id;
            }
        }
        return ['projetos' => $out, 'duracao_total' => $total, 'critico' => $critico];
    }

    /* ------------------------------------------------------------ exigencias, licencas, ART */

    public function responderExigencia(int $id, int $xid, array $in): void
    {
        $this->exigir('licenciar');
        $acao = (string) ($in['acao'] ?? 'responder');
        $this->tx(function () use ($id, $xid, $in, $acao) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            $x = $db->table('prj_exigencias')->where('id', $xid)->where('emp_id', $id)->first();
            if (!$x) {
                throw new TerrenoException('Exigência não encontrada.', 404);
            }
            $resposta = trim((string) ($in['resposta'] ?? '')) ?: (string) $x->resposta;
            $d = [];
            switch ($acao) {
                case 'responder':
                    if (mb_strlen($resposta) < 10) {
                        throw new TerrenoException('Descreva a resposta da exigência (mínimo de 10 caracteres).');
                    }
                    $d = ['resposta' => mb_substr($resposta, 0, 65000), 'situacao' => 'Respondida'];
                    if (!empty($in['versao_resposta_id'])) {
                        if (!$db->table('emp_projeto_versoes')->where('id', (int) $in['versao_resposta_id'])->where('emp_id', $id)->exists()) {
                            throw new TerrenoException('Versão de resposta inválida.');
                        }
                        $d['versao_resposta_id'] = (int) $in['versao_resposta_id'];
                    }
                    break;
                case 'reenviar':
                    if (empty($x->resposta)) {
                        throw new TerrenoException('Registre a resposta antes de reenviar ao órgão.');
                    }
                    $data = $in['reenvio_data'] ?? date('Y-m-d');
                    if (!$this->dataValida($data)) {
                        throw new TerrenoException('Data do reenvio inválida.');
                    }
                    $d = ['situacao' => 'Reenviada', 'reenvio_data' => $data];
                    break;
                case 'atender':
                    if (!in_array($x->situacao, ['Respondida', 'Reenviada'], true)) {
                        throw new TerrenoException('Responda e reenvie a exigência ao órgão antes de marcá-la como atendida.');
                    }
                    $d = ['situacao' => 'Atendida'];
                    break;
                case 'reabrir':
                    $d = ['situacao' => 'Em correção'];
                    break;
                default:
                    throw new TerrenoException('Ação inválida.');
            }
            $db->table('prj_exigencias')->where('id', $xid)->update($d + ['updated_at' => now()]);
            $this->registrar($id, 'EXIGÊNCIA ' . mb_strtoupper($acao), ['numero' => $x->numero, 'situacao' => $x->situacao], $d);
        });
    }

    /** Cria as licencas do empreendimento a partir do catalogo (por municipio, UF e tipo de empreendimento), sem duplicar por nome. */
    public function aplicarModelos(int $id, array $in): array
    {
        $this->exigir('licenciar');
        return $this->tx(function () use ($id, $in) {
            $db = $this->db();
            $e = $this->empAcesso($id, true);
            $this->exigirNaoCancelado($e);
            $mun = trim((string) ($in['municipio'] ?? ''));
            $tipo = $e->tipo;
            $modelos = $db->table('prj_licenca_modelos')->where('ativo', 1)->orderBy('ordem')->get()->filter(function ($m) use ($mun, $tipo) {
                $okMun = !$m->municipio || ($mun !== '' && mb_strtolower($m->municipio) === mb_strtolower($mun));
                $okTipo = !$m->tipo_empreendimento || mb_strtolower($m->tipo_empreendimento) === mb_strtolower((string) $tipo);
                return $okMun && $okTipo;
            });
            $existentes = array_map('mb_strtolower', $db->table('emp_licencas')->where('emp_id', $id)->pluck('nome')->all());
            $criadas = 0;
            foreach ($modelos as $m) {
                if (in_array(mb_strtolower($m->nome), $existentes, true)) {
                    continue;
                }
                $chave = preg_match('/alvar[aá]\s+de\s+constru/iu', $m->nome) ? 'ALVARA_CONSTRUCAO' : (preg_match('/registro\s+da\s+incorpora/iu', $m->nome) ? 'REGISTRO_INCORPORACAO' : null);
                $db->table('emp_licencas')->insert(['emp_id' => $id, 'nome' => $m->nome, 'orgao' => $m->orgao, 'municipio' => $mun ?: $m->municipio, 'bloqueia' => $m->bloqueia, 'bloqueio' => $chave, 'situacao' => 'Não iniciada', 'created_at' => now(), 'updated_at' => now()]);
                $criadas++;
            }
            $this->registrar($id, 'MODELOS DE LICENÇA APLICADOS', null, ['municipio' => $mun, 'criadas' => $criadas]);
            return ['criadas' => $criadas];
        });
    }

    public function anexarArt(int $id, int $aid, UploadedFile $arq): void
    {
        $this->exigir('licenciar');
        $this->validarArq($arq);
        $this->tx(function ($desfazer) use ($id, $aid, $arq) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            $a = $db->table('prj_art')->where('id', $aid)->where('emp_id', $id)->first();
            if (!$a) {
                throw new TerrenoException('ART/RRT não encontrada.', 404);
            }
            $g = $this->guardar($arq, $id, 'art', $desfazer);
            // o arquivo anterior nao e apagado do disco: fica referenciado no historico
            $db->table('prj_art')->where('id', $aid)->update(['caminho' => $g['caminho'], 'nome_arquivo' => $g['nome'], 'updated_at' => now()]);
            $this->registrar($id, 'ARQUIVO DA ART/RRT ANEXADO', ['arquivo_anterior' => $a->caminho], ['arquivo' => $g['nome'], 'sha256' => $g['hash']]);
        });
    }

    /** Busca de fornecedores (cli com Forn = -1) por nome, CNPJ ou codigo, para os formularios de proposta e contrato. */
    public function buscarFornecedores(string $q): array
    {
        $this->exigir('visualizar');
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $b = '%' . $q . '%';
        return $this->db()->table('cli')->where('Forn', -1)->where(function ($x) use ($b) {
            $x->where('Razao', 'like', $b)->orWhere('Nome', 'like', $b)->orWhere('Cnpj', 'like', $b)->orWhere('Cod', 'like', $b);
        })->orderBy('Razao')->limit(15)->get(['Cod', 'Razao', 'Cnpj'])->all();
    }

    /** Documento (protocolo, parecer, alvara...) anexado a uma licenca; os anteriores nunca sao removidos. */
    public function anexarDocumentoLicenca(int $id, int $lid, ?string $tipo, UploadedFile $arq): void
    {
        $this->exigir('licenciar');
        $this->validarArq($arq);
        $this->tx(function ($desfazer) use ($id, $lid, $tipo, $arq) {
            $db = $this->db();
            $this->exigirNaoCancelado($this->empAcesso($id, true));
            $l = $db->table('emp_licencas')->where('id', $lid)->where('emp_id', $id)->first();
            if (!$l) {
                throw new TerrenoException('Licença não encontrada.', 404);
            }
            $g = $this->guardar($arq, $id, 'licencas', $desfazer);
            $db->table('emp_licenca_documentos')->insert(['emp_id' => $id, 'licenca_id' => $lid, 'tipo' => $this->txt($tipo, 60), 'caminho' => $g['caminho'], 'nome_arquivo' => $g['nome'], 'usuario' => $this->usuario()]);
            $this->registrar($id, 'DOCUMENTO DE LICENÇA ANEXADO', null, ['licenca' => $l->nome, 'arquivo' => $g['nome'], 'sha256' => $g['hash']]);
        });
    }

    /** Arquivo de um registro do modulo: tipo versao | evidencia | art | licenca. */

    public function arquivo(int $id, string $tipo, int $aid)
    {
        $this->exigir('visualizar');
        $this->empAcesso($id);
        $db = $this->db();
        if ($tipo === 'versao') {
            $r = $db->table('prj_versao_arquivos')->where('id', $aid)->where('emp_id', $id)->first();
            $c = $r->caminho ?? null; $n = $r->nome_arquivo ?? null;
        } elseif ($tipo === 'evidencia') {
            $r = $db->table('prj_evidencias')->where('id', $aid)->where('emp_id', $id)->first();
            $c = $r->caminho ?? null; $n = $r->nome_arquivo ?? null;
        } elseif ($tipo === 'art') {
            $r = $db->table('prj_art')->where('id', $aid)->where('emp_id', $id)->first();
            $c = $r->caminho ?? null; $n = $r->nome_arquivo ?? null;
        } elseif ($tipo === 'licenca') {
            $r = $db->table('emp_licenca_documentos')->where('id', $aid)->where('emp_id', $id)->first();
            $c = $r->caminho ?? null; $n = $r->nome_arquivo ?? null;
        } else {
            throw new TerrenoException('Arquivo não encontrado.', 404);
        }
        if (!$c || !Storage::disk('local')->exists($c)) {
            throw new TerrenoException('Arquivo não encontrado.', 404);
        }
        return (object) ['caminho' => $c, 'nome' => $n ?: basename($c)];
    }

    /* ------------------------------------------------------------ painel e detalhe */

    public function painel(): array
    {
        $db = $this->db();
        $lib = PrjPermissao::empreendimentos();
        $q = $db->table('emp_empreendimentos')->where('status', '<>', 'CANCELADO')->orderByDesc('id');
        if ($lib !== null) {
            $q->whereIn('id', $lib ?: [0]);
        }
        $bl = app(PrjBloqueioService::class);
        $hoje = date('Y-m-d');
        $out = [];
        foreach ($q->get() as $e) {
            $id = (int) $e->id;
            $e->disciplinas = (int) $db->table('emp_projetos')->where('emp_id', $id)->count();
            $e->contratadas = (int) $db->table('prj_contratos')->where('emp_id', $id)->whereIn('situacao', ['Aprovado', 'Em execução', 'Concluído'])->count();
            $e->atrasos = (int) $db->table('emp_projetos')->where('emp_id', $id)->whereNotNull('fim_previsto')->where('fim_previsto', '<', $hoje)->whereNotIn('situacao', config('empreendimento.situacoes_projeto_ok'))->count();
            $e->conflitos = (int) $db->table('emp_compatibilizacoes')->where('emp_id', $id)->where('etapa', '<>', 'Encerrado')->count();
            $e->conflitos_criticos = (int) $db->table('emp_compatibilizacoes')->where('emp_id', $id)->where('etapa', '<>', 'Encerrado')->where('prioridade', 'Crítica')->count();
            $e->licencas_andamento = (int) $db->table('emp_licencas')->where('emp_id', $id)->whereNotIn('situacao', ['Não iniciada', 'Aprovada'])->count();
            $e->bloqueadores = count(array_filter($bl->avaliar($e, false), function ($b) { return !$b['ok']; }));
            $pac = $db->table('prj_pacotes')->where('emp_id', $id)->orderByDesc('versao')->first();
            $e->pacote = $pac ? $pac->situacao : null;
            $out[] = $e;
        }
        return $out;
    }

    public function indicadores(array $lista): array
    {
        $r = ['empreendimentos' => count($lista), 'disciplinas' => 0, 'atrasos' => 0, 'conflitos' => 0, 'licencas' => 0, 'bloqueadores' => 0];
        foreach ($lista as $e) {
            $r['disciplinas'] += $e->disciplinas;
            $r['atrasos'] += $e->atrasos;
            $r['conflitos'] += $e->conflitos;
            $r['licencas'] += $e->licencas_andamento;
            $r['bloqueadores'] += $e->bloqueadores;
        }
        return $r;
    }

    public function detalhe(int $id): array
    {
        $this->exigir('visualizar');
        $db = $this->db();
        $e = $this->empAcesso($id);
        $um = function ($t, $ord = 'id') use ($db, $id) { return $db->table($t)->where('emp_id', $id)->orderBy($ord)->orderBy('id')->get()->all(); };
        $ver = app(PrjVersaoService::class);
        $crono = $this->cronograma($id);
        $versoes = $ver->porProjeto($id);
        $projetos = $um('emp_projetos', 'ordem');
        foreach ($projetos as $p) {
            $p->versoes = $versoes[$p->id] ?? [];
            $vig = null;
            foreach ($p->versoes as $v) {
                if ($v->status === 'Aprovada' && !$vig) {
                    $vig = $v;
                }
            }
            $p->versao_atual = $p->versoes ? $p->versoes[0]->versao : 0;
            $p->versao_vigente = $vig ? $vig->versao : null;
            $p->cron = $crono['projetos'][$p->id] ?? null;
            $p->dependencias = $p->cron ? $p->cron['dependencias'] : [];
        }
        $contratos = $um('prj_contratos');
        $etapas = $db->table('prj_contrato_etapas')->where('emp_id', $id)->orderBy('vencimento')->orderBy('id')->get();
        $fluxo = $etapas->pluck('fluxo_id')->filter()->all();
        $pagos = $fluxo ? \App\Services\Integracao\FluxoPonte::de($db)->baixados($fluxo, ['N'])->keys()->all() : [];
        $adit = $um('prj_aditivos');
        foreach ($contratos as $c) {
            $c->etapas = $etapas->where('contrato_id', $c->id)->map(function ($x) use ($pagos) { $x->paga = $x->fluxo_id && in_array($x->fluxo_id, $pagos) ? 1 : 0; return $x; })->values()->all();
            $c->aditivos = array_values(array_filter($adit, function ($a) use ($c) { return (int) $a->contrato_id === (int) $c->id; }));
            $c->total = round((float) $c->valor + array_sum(array_map(function ($a) { return $a->situacao === 'Aprovado' ? (float) $a->valor : 0; }, $c->aditivos)), 2);
            $c->pago = round(array_sum(array_map(function ($x) { return $x->paga ? (float) $x->valor : 0; }, $c->etapas)), 2);
        }
        $licencas = $um('emp_licencas');
        $docs = $db->table('emp_licenca_documentos')->where('emp_id', $id)->orderBy('id')->get()->groupBy('licenca_id');
        foreach ($licencas as $l) {
            $l->documentos = ($docs[$l->id] ?? collect())->values()->all();
        }
        $art = $um('prj_art');
        foreach ($art as $a) {
            $a->situacao_efetiva = ($a->situacao === 'Válida' && $a->validade && $a->validade < date('Y-m-d')) ? 'Vencida' : $a->situacao;
        }
        $compat = $um('emp_compatibilizacoes');
        $evid = $db->table('prj_evidencias')->where('emp_id', $id)->orderBy('id')->get()->groupBy('compat_id');
        foreach ($compat as $c) {
            $c->evidencias = ($evid[$c->id] ?? collect())->values()->all();
        }
        $pacotes = $db->table('prj_pacotes')->where('emp_id', $id)->orderByDesc('versao')->get()->all();
        $itens = $db->table('prj_pacote_itens')->where('emp_id', $id)->orderBy('id')->get()->groupBy('pacote_id');
        foreach ($pacotes as $pc) {
            $pc->itens = ($itens[$pc->id] ?? collect())->map(function ($i) { $i->dados = null; return $i; })->values()->all(); // o retrato fica no banco; a tela mostra o resumo
        }
        $bloq = app(PrjBloqueioService::class)->avaliar($e);
        $hoje = date('Y-m-d');
        $propostas = $um('prj_propostas');
        $cods = array_values(array_unique(array_filter(array_merge(
            array_map(function ($x) { return (int) $x->fornecedor_cli; }, $propostas), array_map(function ($x) { return (int) $x->fornecedor_cli; }, $contratos), array_map(function ($x) { return (int) $x->cli_cod; }, $projetos)
        ))));
        $fornecedores = $cods ? $db->table('cli')->whereIn('Cod', $cods)->pluck('Razao', 'Cod')->all() : [];
        $flux = $this->fluxoModulo($projetos, $compat, $licencas, $pacotes, $bloq);

        return [
            'empreendimento' => $e, 'projetos' => $projetos, 'dependencias' => $um('prj_dependencias'), 'reprogramacoes' => $db->table('prj_reprogramacoes')->where('emp_id', $id)->orderByDesc('id')->limit(100)->get()->all(),
            'cronograma' => $crono, 'propostas' => $propostas, 'fornecedores' => $fornecedores, 'contratos' => $contratos, 'compat' => $compat, 'art' => $art, 'licencas' => $licencas, 'exigencias' => $um('prj_exigencias'),
            'modelos' => $db->table('prj_licenca_modelos')->orderBy('ordem')->orderBy('id')->get()->all(), 'pacotes' => $pacotes, 'bloqueadores' => $bloq, 'fluxo' => $flux,
            'estrutura' => $um('emp_estrutura', 'ordem'), 'unidades' => $db->table('emp_unidades')->where('emp_id', $id)->orderBy('numero')->get(['id', 'numero', 'estrutura_id'])->all(),
            'kpis' => [
                'disciplinas' => count($projetos),
                'contratadas' => count(array_filter($contratos, function ($c) { return in_array($c->situacao, ['Aprovado', 'Em execução', 'Concluído'], true); })),
                'atrasos' => count(array_filter($projetos, function ($p) { return $p->cron && $p->cron['atraso_dias'] > 0; })),
                'atrasos_criticos' => count(array_filter($projetos, function ($p) { return $p->cron && $p->cron['atraso_dias'] > 0 && $p->cron['critico']; })),
                'conflitos' => count(array_filter($compat, function ($c) { return $c->etapa !== 'Encerrado'; })),
                'conflitos_altos' => count(array_filter($compat, function ($c) { return $c->etapa !== 'Encerrado' && in_array($c->prioridade, ['Crítica', 'Alta'], true); })),
                'licencas_andamento' => count(array_filter($licencas, function ($l) { return !in_array($l->situacao, ['Não iniciada', 'Aprovada'], true); })),
                'protocolos' => count(array_filter($licencas, function ($l) { return $l->situacao === 'Protocolada'; })),
                'contratado' => round(array_sum(array_map(function ($c) { return in_array($c->situacao, ['Aprovado', 'Em execução', 'Concluído'], true) ? $c->total : 0; }, $contratos)), 2),
                'pago' => round(array_sum(array_map(function ($c) { return $c->pago; }, $contratos)), 2),
            ],
            'historico' => $db->table('prj_historicos')->where('emp_id', $id)->orderByDesc('id')->limit(300)->get()->all(),
            'permissoes' => PrjPermissao::todas(), 'limite_alcada' => PrjPermissao::limite('aprovar'), 'usuario_id' => (int) \Illuminate\Support\Facades\Auth::id(), 'hoje' => $hoje,
        ];
    }

    /** Etapas do modulo (8 passos da previa), derivadas do estado real. */
    private function fluxoModulo(array $projetos, array $compat, array $licencas, array $pacotes, array $bloq): array
    {
        $comVersao = array_filter($projetos, function ($p) { return !empty($p->versoes); });
        $minimos = array_filter($projetos, function ($p) { return $p->minimo; });
        $minOk = $minimos && !array_filter($minimos, function ($p) { return $p->versao_vigente === null; });
        $abertos = array_filter($compat, function ($c) { return $c->etapa !== 'Encerrado'; });
        $protocolos = array_filter($licencas, function ($l) { return !in_array($l->situacao, ['Não iniciada', 'Preparação'], true); });
        $criticas = array_filter($licencas, function ($l) { return $l->bloqueio || $l->bloqueia; });
        $licOk = $criticas && !array_filter($criticas, function ($l) { return $l->situacao !== 'Aprovada'; });
        $liberado = (bool) array_filter($pacotes, function ($p) { return $p->situacao === 'LIBERADO'; });
        $passos = [
            ['Empreendimento estruturado', true],
            ['Plano de projetos', (bool) array_filter($projetos, function ($p) { return $p->fim_previsto; })],
            ['Desenvolvimento', (bool) $minOk || ($comVersao && count($comVersao) === count($projetos))],
            ['Compatibilização', !$abertos && (bool) $comVersao],
            ['Aprovação interna', (bool) $minOk],
            ['Protocolos', (bool) $protocolos],
            ['Licenças', (bool) $licOk],
            ['Pacote executivo', $liberado],
        ];
        $atual = null;
        foreach ($passos as $i => $p) {
            if (!$p[1] && $atual === null) {
                $atual = $i;
            }
        }
        return ['passos' => array_map(function ($p, $i) use ($atual) { return ['nome' => $p[0], 'feito' => $p[1], 'atual' => $i === $atual]; }, $passos, array_keys($passos))];
    }
}

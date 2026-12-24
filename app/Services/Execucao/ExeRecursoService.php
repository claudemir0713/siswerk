<?php

namespace App\Services\Execucao;

use App\Services\Suprimentos\SupFornecedorService;
use App\Services\Terreno\TerrenoException;

/**
 * Equipes (próprias e terceirizadas) e equipamentos (próprios e locados) da obra, com indisponibilidades de equipamento.
 * Terceirizada/locado exige fornecedor (cli) regular no módulo Suprimentos; o contrato, quando informado, precisa estar ATIVO e
 * ser do mesmo fornecedor. Equipe própria pode listar funcionários do cadastro existente (x_funcionario), somente leitura.
 */
class ExeRecursoService extends ExeBase
{
    private function fornecedor(int $cli, array &$erros): ?string
    {
        $f = $this->db()->table('cli')->where('Cod', $cli)->where('Forn', -1)->first(['Razao']);
        if (!$f) { $erros[] = 'Fornecedor inválido.'; return null; }
        foreach (app(SupFornecedorService::class)->pendencias($cli) as $m) { $erros[] = $m; }
        return mb_substr($f->Razao, 0, 150);
    }

    private function contrato(int $empId, ?int $cid, ?int $cli, array &$erros): ?int
    {
        if (!$cid) { return null; }
        $c = $this->db()->table('sup_contratos')->where('id', $cid)->where('emp_id', $empId)->first(['situacao', 'fornecedor_cli']);
        if (!$c) { $erros[] = 'Contrato não pertence a este empreendimento.'; return null; }
        if ($c->situacao !== 'ATIVO') { $erros[] = 'O contrato precisa estar ativo.'; }
        if ($cli && (int) $c->fornecedor_cli !== $cli) { $erros[] = 'O contrato é de outro fornecedor.'; }
        return $cid;
    }

    public function equipes(int $empId): array
    {
        $aloc = $this->db()->table('exe_alocacoes')->where('emp_id', $empId)->where('situacao', 'ATIVA')->where('recurso', 'EQUIPE')->selectRaw('equipe_id, COUNT(*) as n')->groupBy('equipe_id')->pluck('n', 'equipe_id')->all();
        return array_map(function ($e) use ($aloc) { $e->funcionarios = $e->funcionarios ? json_decode($e->funcionarios, true) : []; $e->alocacoes_ativas = (int) ($aloc[$e->id] ?? 0); return $e; }, $this->db()->table('exe_equipes')->where('emp_id', $empId)->orderByDesc('ativa')->orderBy('nome')->get()->all());
    }

    public function equipamentos(int $empId): array
    {
        $db = $this->db(); $hoje = date('Y-m-d');
        $aloc = $db->table('exe_alocacoes')->where('emp_id', $empId)->where('situacao', 'ATIVA')->where('recurso', 'EQUIPAMENTO')->selectRaw('equipamento_id, COUNT(*) as n')->groupBy('equipamento_id')->pluck('n', 'equipamento_id')->all();
        $ind = $db->table('exe_equip_indisponibilidades')->where('emp_id', $empId)->where('inicio', '<=', $hoje)->where(function ($w) use ($hoje) { $w->whereNull('fim')->orWhere('fim', '>=', $hoje); })->pluck('equipamento_id')->all();
        return array_map(function ($e) use ($aloc, $ind) { $e->alocacoes_ativas = (int) ($aloc[$e->id] ?? 0); $e->indisponivel_hoje = in_array($e->id, $ind); return $e; }, $db->table('exe_equipamentos')->where('emp_id', $empId)->orderByDesc('ativo')->orderBy('nome')->get()->all());
    }

    public function indisponibilidades(int $empId): array
    {
        return $this->db()->table('exe_equip_indisponibilidades')->where('emp_id', $empId)->orderByDesc('inicio')->orderByDesc('id')->get()->all();
    }

    /** $id null = nova equipe. */
    public function salvarEquipe(int $empId, ?int $id, array $in): int
    {
        $this->exigir('gerir_equipes');
        return $this->tx(function () use ($empId, $id, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $erros = []; $atual = null;
            if ($id) {
                $atual = $db->table('exe_equipes')->where('id', $id)->where('emp_id', $empId)->lockForUpdate()->first();
                if (!$atual) { throw new TerrenoException('Equipe não encontrada.', 404); }
                if ((int) ($in['versao'] ?? 0) !== (int) $atual->versao) { throw new TerrenoException('A equipe foi alterada por outra pessoa. Recarregue e tente de novo.'); }
            }
            $nome = $this->txt($in['nome'] ?? '', 120); if (mb_strlen((string) $nome) < 3) { $erros[] = 'Informe o nome da equipe (mín. 3 caracteres).'; }
            $tipo = (string) ($in['tipo'] ?? ''); if (!isset(config('execucao.tipos_equipe')[$tipo])) { $erros[] = 'Informe o tipo da equipe.'; }
            $ef = (int) ($in['efetivo'] ?? 0); if ($ef < 1 || $ef > 9999) { $erros[] = 'Informe o efetivo (pessoas) da equipe.'; }
            $cli = ($in['fornecedor_cli'] ?? '') !== '' ? (int) $in['fornecedor_cli'] : null; $fnome = null;
            if ($tipo === 'TERCEIRIZADA') { if (!$cli) { $erros[] = 'Equipe terceirizada exige o fornecedor.'; } else { $fnome = $this->fornecedor($cli, $erros); } } else { $cli = null; }
            $cid = $this->contrato($empId, ($in['contrato_id'] ?? '') !== '' ? (int) $in['contrato_id'] : null, $cli, $erros);
            $enc = ($in['encarregado_id'] ?? '') !== '' ? (int) $in['encarregado_id'] : null; $encn = null;
            if ($enc) { $encn = $this->nomeUsuarioDaBase($enc); if (!$encn) { $erros[] = 'Encarregado inválido para esta empresa.'; } }
            $func = [];
            if ($tipo === 'PROPRIA') {
                foreach (array_unique(array_map('intval', (array) ($in['funcionarios'] ?? []))) as $cod) {
                    $x = $db->table('x_funcionario')->where('Cod', $cod)->where('ativo', 'S')->first(['Cod', 'nome']);
                    if (!$x) { $erros[] = 'Funcionário ' . $cod . ' não encontrado ou inativo.'; } else { $func[] = ['cod' => (int) $x->Cod, 'nome' => $x->nome]; }
                }
                if ($func && $ef < count($func)) { $ef = count($func); }
            }
            if ($nome && $db->table('exe_equipes')->where('emp_id', $empId)->where('nome', $nome)->where('id', '<>', (int) $id)->exists()) { $erros[] = 'Já existe equipe com este nome.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $d = ['nome' => $nome, 'tipo' => $tipo, 'fornecedor_cli' => $cli, 'fornecedor_nome' => $fnome, 'contrato_id' => $cid, 'especialidade' => $this->txt($in['especialidade'] ?? '', 80), 'efetivo' => $ef, 'encarregado_id' => $enc, 'encarregado' => $encn, 'funcionarios' => $func ? json_encode($func, JSON_UNESCAPED_UNICODE) : null, 'observacao' => $this->txt($in['observacao'] ?? '', 500), 'updated_at' => now()];
            if ($atual) {
                if ($ef < (int) $db->table('exe_alocacoes')->where('equipe_id', $id)->where('situacao', 'ATIVA')->max('quantidade')) { throw new TerrenoException('O efetivo não pode ficar abaixo do já alocado em atividades ativas.'); }
                $db->table('exe_equipes')->where('id', $id)->update($d + ['versao' => (int) $atual->versao + 1]);
                $this->registrar($empId, 'EQUIPE ALTERADA', ['nome' => $atual->nome, 'efetivo' => $atual->efetivo], ['nome' => $nome, 'efetivo' => $ef, 'tipo' => $tipo], null, null, null, 'EQUIPE', $id);
                return $id;
            }
            $nid = (int) $db->table('exe_equipes')->insertGetId($d + ['emp_id' => $empId, 'ativa' => 1, 'versao' => 1, 'created_at' => now()]);
            $this->registrar($empId, 'EQUIPE CADASTRADA', null, ['nome' => $nome, 'tipo' => $tipo, 'efetivo' => $ef, 'fornecedor' => $fnome], null, null, null, 'EQUIPE', $nid);
            return $nid;
        });
    }

    public function salvarEquipamento(int $empId, ?int $id, array $in): int
    {
        $this->exigir('gerir_equipamentos');
        return $this->tx(function () use ($empId, $id, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $erros = []; $atual = null;
            if ($id) {
                $atual = $db->table('exe_equipamentos')->where('id', $id)->where('emp_id', $empId)->lockForUpdate()->first();
                if (!$atual) { throw new TerrenoException('Equipamento não encontrado.', 404); }
                if ((int) ($in['versao'] ?? 0) !== (int) $atual->versao) { throw new TerrenoException('O equipamento foi alterado por outra pessoa. Recarregue e tente de novo.'); }
            }
            $nome = $this->txt($in['nome'] ?? '', 120); if (mb_strlen((string) $nome) < 3) { $erros[] = 'Informe o nome do equipamento (mín. 3 caracteres).'; }
            $posse = (string) ($in['posse'] ?? ''); if (!isset(config('execucao.posses_equipamento')[$posse])) { $erros[] = 'Informe se o equipamento é próprio ou locado.'; }
            $cli = ($in['fornecedor_cli'] ?? '') !== '' ? (int) $in['fornecedor_cli'] : null; $fnome = null;
            if ($posse === 'LOCADO') { if (!$cli) { $erros[] = 'Equipamento locado exige o fornecedor (locador).'; } else { $fnome = $this->fornecedor($cli, $erros); } } else { $cli = null; }
            $cid = $this->contrato($empId, ($in['contrato_id'] ?? '') !== '' ? (int) $in['contrato_id'] : null, $cli, $erros);
            $custo = ($in['custo_diario'] ?? '') !== '' ? round($this->num($in['custo_diario']), 2) : null; if ($custo !== null && $custo < 0) { $erros[] = 'Custo diário inválido.'; }
            if ($nome && $db->table('exe_equipamentos')->where('emp_id', $empId)->where('nome', $nome)->where('id', '<>', (int) $id)->exists()) { $erros[] = 'Já existe equipamento com este nome.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $d = ['nome' => $nome, 'codigo' => $this->txt($in['codigo'] ?? '', 40), 'posse' => $posse, 'fornecedor_cli' => $cli, 'fornecedor_nome' => $fnome, 'contrato_id' => $cid, 'custo_diario' => $custo, 'observacao' => $this->txt($in['observacao'] ?? '', 500), 'updated_at' => now()];
            if ($atual) {
                $db->table('exe_equipamentos')->where('id', $id)->update($d + ['versao' => (int) $atual->versao + 1]);
                $this->registrar($empId, 'EQUIPAMENTO ALTERADO', ['nome' => $atual->nome, 'posse' => $atual->posse], ['nome' => $nome, 'posse' => $posse], null, null, null, 'EQUIPAMENTO', $id);
                return $id;
            }
            $nid = (int) $db->table('exe_equipamentos')->insertGetId($d + ['emp_id' => $empId, 'ativo' => 1, 'versao' => 1, 'created_at' => now()]);
            $this->registrar($empId, 'EQUIPAMENTO CADASTRADO', null, ['nome' => $nome, 'posse' => $posse, 'fornecedor' => $fnome], null, null, null, 'EQUIPAMENTO', $nid);
            return $nid;
        });
    }

    /** tipo: equipe | equipamento. acao: desativar | reativar (justificativa para desativar). */
    public function ativacao(int $empId, string $tipo, int $id, string $acao, array $in): array
    {
        if (!in_array($tipo, ['equipe', 'equipamento'], true) || !in_array($acao, ['desativar', 'reativar'], true)) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($tipo === 'equipe' ? 'gerir_equipes' : 'gerir_equipamentos');
        return $this->tx(function () use ($empId, $tipo, $id, $acao, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $tab = $tipo === 'equipe' ? 'exe_equipes' : 'exe_equipamentos'; $col = $tipo === 'equipe' ? 'ativa' : 'ativo'; $fk = $tipo === 'equipe' ? 'equipe_id' : 'equipamento_id';
            $r = $db->table($tab)->where('id', $id)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$r) { throw new TerrenoException('Registro não encontrado.', 404); }
            $just = $this->txt($in['justificativa'] ?? '', 300);
            if ($acao === 'desativar') {
                if (!$r->$col) { throw new TerrenoException('Já está inativo.'); }
                if (mb_strlen((string) $just) < 10) { throw new TerrenoException('Informe a justificativa (mín. 10 caracteres).'); }
                if ($db->table('exe_alocacoes')->where($fk, $id)->where('situacao', 'ATIVA')->exists()) { throw new TerrenoException('Há alocações ativas: encerre ou cancele antes de desativar.'); }
            } elseif ($r->$col) { throw new TerrenoException('Já está ativo.'); }
            $db->table($tab)->where('id', $id)->update([$col => $acao === 'reativar' ? 1 : 0, 'versao' => (int) $r->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, strtoupper($tipo) . ($acao === 'desativar' ? ' DESATIVADO' : ' REATIVADO'), [$col => (int) $r->$col], [$col => $acao === 'reativar' ? 1 : 0], $just, null, null, strtoupper($tipo), $id);
            return ['message' => $acao === 'desativar' ? 'Desativado.' : 'Reativado.'];
        });
    }

    public function indisponibilidade(int $empId, int $equipId, array $in): int
    {
        $this->exigir('gerir_equipamentos');
        return $this->tx(function () use ($empId, $equipId, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $q = $db->table('exe_equipamentos')->where('id', $equipId)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$q) { throw new TerrenoException('Equipamento não encontrado.', 404); }
            $erros = []; $tipo = (string) ($in['tipo'] ?? ''); if (!isset(config('execucao.tipos_indisponibilidade')[$tipo])) { $erros[] = 'Informe o tipo da indisponibilidade.'; }
            $ini = (string) ($in['inicio'] ?? ''); $fim = ($in['fim'] ?? '') !== '' ? (string) $in['fim'] : null;
            if (!$this->dataValida($ini)) { $erros[] = 'Informe a data de início.'; } elseif ($fim !== null && (!$this->dataValida($fim) || $fim < $ini)) { $erros[] = 'Fim inválido (anterior ao início).'; }
            $mot = $this->txt($in['motivo'] ?? '', 300); if (mb_strlen((string) $mot) < 5) { $erros[] = 'Informe o motivo (mín. 5 caracteres).'; }
            if ($erros) { throw new TerrenoException($erros); }
            $id = (int) $db->table('exe_equip_indisponibilidades')->insertGetId(['emp_id' => $empId, 'equipamento_id' => $equipId, 'tipo' => $tipo, 'inicio' => $ini, 'fim' => $fim, 'motivo' => $mot, 'criada_por_id' => auth()->id(), 'criada_por' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'EQUIPAMENTO: INDISPONIBILIDADE', null, ['equipamento' => $q->nome, 'tipo' => $tipo, 'inicio' => $ini, 'fim' => $fim], $mot, null, null, 'EQUIPAMENTO', $equipId);
            return $id;
        });
    }

    public function encerrarIndisponibilidade(int $empId, int $iid, string $fim): void
    {
        $this->exigir('gerir_equipamentos');
        $this->tx(function () use ($empId, $iid, $fim) {
            $e = $this->empAcesso($empId, true); $db = $this->db();
            $i = $db->table('exe_equip_indisponibilidades')->where('id', $iid)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$i) { throw new TerrenoException('Indisponibilidade não encontrada.', 404); }
            if ($i->fim !== null) { throw new TerrenoException('A indisponibilidade já foi encerrada.'); }
            if (!$this->dataValida($fim) || $fim < $i->inicio) { throw new TerrenoException('Informe uma data de fim válida (não anterior ao início).'); }
            $db->table('exe_equip_indisponibilidades')->where('id', $iid)->update(['fim' => $fim, 'updated_at' => now()]);
            $this->registrar($empId, 'EQUIPAMENTO: INDISPONIBILIDADE ENCERRADA', ['fim' => null], ['fim' => $fim], null, null, null, 'EQUIPAMENTO', (int) $i->equipamento_id);
        });
    }
}

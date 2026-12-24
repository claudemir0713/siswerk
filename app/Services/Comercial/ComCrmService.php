<?php

namespace App\Services\Comercial;

use App\Services\Terreno\TerrenoException;

/**
 * CRM: leads (pessoa física ou jurídica), oportunidades por empreendimento, funil, contatos/visitas/tarefas e conversão.
 * Evita duplicidade por CPF/CNPJ (bloqueia), telefone e e-mail (avisa e exige confirmação). Toda mudança de etapa grava
 * usuário, data, origem e observação. Proposta, reserva, contrato e ganho avançam só pelos serviços do fluxo.
 */
class ComCrmService extends ComBase
{
    public function digitos($v): string { return preg_replace('/\D+/', '', (string) $v); }

    public function cpfValido(string $d): bool
    {
        if (strlen($d) !== 11 || preg_match('/^(\d)\1{10}$/', $d)) { return false; }
        for ($t = 9; $t < 11; $t++) {
            $s = 0; for ($i = 0; $i < $t; $i++) { $s += (int) $d[$i] * (($t + 1) - $i); }
            if (((10 * $s) % 11) % 10 !== (int) $d[$t]) { return false; }
        }
        return true;
    }

    public function cnpjValido(string $d): bool
    {
        if (strlen($d) !== 14 || preg_match('/^(\d)\1{13}$/', $d)) { return false; }
        foreach ([12 => [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], 13 => [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $pos => $pesos) {
            $s = 0; foreach ($pesos as $i => $p) { $s += (int) $d[$i] * $p; }
            $r = $s % 11; $dv = $r < 2 ? 0 : 11 - $r;
            if ($dv !== (int) $d[$pos]) { return false; }
        }
        return true;
    }

    /** Leads que já existem com o mesmo CPF/CNPJ, telefone ou e-mail. */
    public function duplicidade(array $in, ?int $ignorar = null): array
    {
        $db = $this->db();
        $doc = $this->digitos($in['cpf_cnpj'] ?? ''); $tel = $this->digitos($in['telefone'] ?? ''); $em = mb_strtolower(trim((string) ($in['email'] ?? '')));
        if (!$doc && strlen($tel) < 8 && !$em) { return []; }
        $q = $db->table('com_leads')->where(function ($w) use ($doc, $tel, $em) {
            if ($doc) { $w->orWhere('cpf_cnpj', $doc); }
            if (strlen($tel) >= 8) { $w->orWhere('telefone', $tel); }
            if ($em) { $w->orWhere('email', $em); }
        });
        if ($ignorar) { $q->where('id', '<>', $ignorar); }
        $r = [];
        foreach ($q->limit(10)->get(['id', 'nome', 'cpf_cnpj', 'telefone', 'email', 'corretor']) as $l) {
            $por = [];
            if ($doc && $l->cpf_cnpj === $doc) { $por[] = 'CPF/CNPJ'; }
            if (strlen($tel) >= 8 && $l->telefone === $tel) { $por[] = 'telefone'; }
            if ($em && $l->email === $em) { $por[] = 'e-mail'; }
            $r[] = ['id' => (int) $l->id, 'nome' => $l->nome, 'corretor' => $l->corretor, 'por' => $por, 'forte' => in_array('CPF/CNPJ', $por, true)];
        }
        return $r;
    }

    public function salvarLead(int $empId, array $in): array
    {
        $this->exigir('crm');
        $cfg = config('comercial');
        $nome = $this->txt($in['nome'] ?? '', 150);
        $tp = (string) ($in['tipo_pessoa'] ?? 'PF');
        $doc = $this->digitos($in['cpf_cnpj'] ?? ''); $tel = $this->digitos($in['telefone'] ?? ''); $em = mb_strtolower(trim((string) ($in['email'] ?? '')));
        $erros = [];
        if (!$nome) { $erros[] = 'Informe o nome ou a razão social.'; }
        if (!in_array($tp, ['PF', 'PJ'], true)) { $erros[] = 'Tipo de pessoa inválido.'; }
        if ($doc !== '' && !($tp === 'PF' ? $this->cpfValido($doc) : $this->cnpjValido($doc))) { $erros[] = ($tp === 'PF' ? 'CPF' : 'CNPJ') . ' inválido.'; }
        if ($tel !== '' && (strlen($tel) < 10 || strlen($tel) > 13)) { $erros[] = 'Telefone inválido (informe o DDD).'; }
        if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) { $erros[] = 'E-mail inválido.'; }
        if ($tel === '' && $em === '') { $erros[] = 'Informe ao menos um telefone ou e-mail.'; }
        if (empty($in['consentimento'])) { $erros[] = 'O consentimento do titular (LGPD) é necessário para registrar os dados.'; }
        foreach (['origem' => 'origens_lead', 'canal' => 'canais'] as $campo => $lista) { if (!empty($in[$campo]) && !isset($cfg[$lista][$in[$campo]])) { $erros[] = ucfirst($campo) . ' inválido.'; } }
        $fmin = ($in['faixa_min'] ?? '') === '' ? null : $this->num($in['faixa_min']); $fmax = ($in['faixa_max'] ?? '') === '' ? null : $this->num($in['faixa_max']);
        if ($fmin !== null && $fmax !== null && $fmax < $fmin) { $erros[] = 'A faixa de investimento máxima não pode ser menor que a mínima.'; }
        if ($erros) { throw new TerrenoException($erros); }
        $id = (int) ($in['id'] ?? 0);
        $dup = $this->duplicidade(['cpf_cnpj' => $doc, 'telefone' => $tel, 'email' => $em], $id ?: null);
        $forte = array_values(array_filter($dup, function ($d) { return $d['forte']; }));
        if ($forte) { throw new TerrenoException(['Já existe lead com este CPF/CNPJ: ' . $forte[0]['nome'] . ' (#' . $forte[0]['id'] . '). Use o cadastro existente.'], 409); }
        if ($dup && empty($in['confirmar_duplicidade'])) {
            throw new TerrenoException(array_merge(['Possíveis duplicidades encontradas. Confira e confirme para cadastrar mesmo assim:'], array_map(function ($d) { return '#' . $d['id'] . ' ' . $d['nome'] . ' (mesmo ' . implode(', ', $d['por']) . ')'; }, $dup)), 409);
        }
        return $this->tx(function () use ($empId, $in, $id, $nome, $tp, $doc, $tel, $em, $fmin, $fmax) {
            $e = $this->empAcesso($empId);
            $this->exigirOperavel($e);
            $db = $this->db();
            $dados = ['tipo_pessoa' => $tp, 'nome' => $nome, 'cpf_cnpj' => $doc ?: null, 'telefone' => $tel ?: null, 'email' => $em ?: null, 'origem' => $in['origem'] ?? null, 'canal' => $in['canal'] ?? null, 'campanha' => $this->txt($in['campanha'] ?? '', 80),
                'corretor' => $this->txt($in['corretor'] ?? '', 100), 'imobiliaria' => $this->txt($in['imobiliaria'] ?? '', 100), 'emp_id' => $empId, 'tipologia' => $this->txt($in['tipologia'] ?? '', 60), 'faixa_min' => $fmin, 'faixa_max' => $fmax,
                'prazo_decisao' => $this->txt($in['prazo_decisao'] ?? '', 40), 'consentimento' => 1, 'observacoes' => $this->txt($in['observacoes'] ?? '', 4000), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => now()];
            if ($id) {
                $a = $db->table('com_leads')->where('id', $id)->first();
                if (!$a) { throw new TerrenoException('Lead não encontrado.', 404); }
                if (!$a->consentimento_em) { $dados['consentimento_em'] = now(); }
                $db->table('com_leads')->where('id', $id)->update($dados);
                $this->registrar($empId, 'LEAD ALTERADO', $this->diff($a, $dados), $dados, null, null, null, 'LEAD', $id, 'MANUAL');
                return ['lead' => $id, 'oportunidade' => null];
            }
            $id = (int) $db->table('com_leads')->insertGetId($dados + ['consentimento_em' => now(), 'created_at' => now()]);
            $this->registrar($empId, 'LEAD CRIADO', null, $dados, null, null, null, 'LEAD', $id, 'MANUAL');
            $op = null;
            if (!empty($in['criar_oportunidade'])) { $op = $this->criarOportunidadeInterno($empId, $id, $in); }
            return ['lead' => $id, 'oportunidade' => $op];
        });
    }

    private function criarOportunidadeInterno(int $empId, int $leadId, array $in): int
    {
        $db = $this->db();
        $uid = !empty($in['unidade_id']) ? (int) $in['unidade_id'] : null;
        if ($uid && !$db->table('emp_unidades')->where('id', $uid)->where('emp_id', $empId)->exists()) { throw new TerrenoException('Unidade de interesse não encontrada.'); }
        $temp = isset(config('comercial.temperaturas')[$in['temperatura'] ?? '']) ? $in['temperatura'] : 'MORNA';
        $id = (int) $db->table('com_oportunidades')->insertGetId(['emp_id' => $empId, 'lead_id' => $leadId, 'etapa' => 'NOVO', 'temperatura' => $temp, 'corretor' => $this->txt($in['corretor'] ?? '', 100), 'unidade_id' => $uid, 'versao' => 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
        $this->registrar($empId, 'OPORTUNIDADE CRIADA', null, ['etapa' => 'NOVO', 'lead_id' => $leadId], null, null, null, 'OPORTUNIDADE', $id, 'MANUAL');
        return $id;
    }

    public function criarOportunidade(int $empId, int $leadId, array $in): int
    {
        $this->exigir('crm');
        return $this->tx(function () use ($empId, $leadId, $in) {
            $e = $this->empAcesso($empId);
            $this->exigirOperavel($e);
            if (!$this->db()->table('com_leads')->where('id', $leadId)->exists()) { throw new TerrenoException('Lead não encontrado.', 404); }
            if ($this->db()->table('com_oportunidades')->where('lead_id', $leadId)->where('emp_id', $empId)->whereNotIn('etapa', ['GANHO', 'PERDIDO'])->exists()) { throw new TerrenoException('Este lead já tem uma oportunidade em aberto neste empreendimento.'); }
            return $this->criarOportunidadeInterno($empId, $leadId, $in);
        });
    }

    public function salvarOportunidade(int $empId, int $opId, array $in): void
    {
        $this->exigir('crm');
        $this->tx(function () use ($empId, $opId, $in) {
            $this->empAcesso($empId);
            $db = $this->db();
            $o = $db->table('com_oportunidades')->where('id', $opId)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$o) { throw new TerrenoException('Oportunidade não encontrada.', 404); }
            if (isset($in['versao']) && (int) $in['versao'] !== (int) $o->versao) { throw new TerrenoException('A oportunidade foi alterada por outra pessoa. Atualize e tente novamente.', 409); }
            $uid = !empty($in['unidade_id']) ? (int) $in['unidade_id'] : null;
            if ($uid && !$db->table('emp_unidades')->where('id', $uid)->where('emp_id', $empId)->exists()) { throw new TerrenoException('Unidade de interesse não encontrada.'); }
            $dados = ['temperatura' => isset(config('comercial.temperaturas')[$in['temperatura'] ?? '']) ? $in['temperatura'] : $o->temperatura, 'corretor' => $this->txt($in['corretor'] ?? '', 100), 'unidade_id' => $uid, 'versao' => (int) $o->versao + 1, 'updated_at' => now()];
            $db->table('com_oportunidades')->where('id', $opId)->update($dados);
            $this->registrar($empId, 'OPORTUNIDADE ALTERADA', $this->diff($o, $dados), $dados, null, null, null, 'OPORTUNIDADE', $opId, 'MANUAL');
        });
    }

    /** Muda a etapa. $origem MANUAL só aceita as etapas manuais; o fluxo (proposta, reserva, contrato) usa FLUXO:*. */
    public function moverEtapa(int $empId, int $opId, string $etapa, array $in = [], string $origem = 'MANUAL'): object
    {
        $manual = $origem === 'MANUAL';
        if ($manual) { $this->exigir('crm'); }
        $cfg = config('comercial');
        if (!isset($cfg['funil'][$etapa])) { throw new TerrenoException('Etapa inválida.'); }
        if ($manual && !in_array($etapa, $cfg['funil_manual'], true)) { throw new TerrenoException('A etapa "' . $cfg['funil'][$etapa] . '" é alcançada pelo fluxo (proposta, reserva e contrato), não pelo funil.'); }
        return $this->tx(function () use ($empId, $opId, $etapa, $in, $origem, $manual, $cfg) {
            $this->empAcesso($empId);
            $db = $this->db();
            $o = $db->table('com_oportunidades')->where('id', $opId)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$o) { throw new TerrenoException('Oportunidade não encontrada.', 404); }
            if (isset($in['versao']) && (int) $in['versao'] !== (int) $o->versao) { throw new TerrenoException('A oportunidade foi movida por outra pessoa. Atualize o funil e tente novamente.', 409); }
            if ($o->etapa === $etapa) { throw new TerrenoException('A oportunidade já está nesta etapa.'); }
            if ($manual && in_array($o->etapa, ['PROPOSTA', 'RESERVA', 'CONTRATO', 'GANHO'], true)) { throw new TerrenoException('A oportunidade está em "' . $cfg['funil'][$o->etapa] . '" e só sai dessa etapa pelo fluxo próprio (cancelamento, expiração ou distrato).'); }
            $dados = ['etapa' => $etapa, 'versao' => (int) $o->versao + 1, 'updated_at' => now()];
            $obs = $this->txt($in['observacao'] ?? '', 255);
            if ($etapa === 'PERDIDO') {
                $mot = (string) ($in['motivo_perda'] ?? '');
                if (!isset($cfg['motivos_perda'][$mot])) { throw new TerrenoException('Informe o motivo da perda.'); }
                if ($mot === 'OUTRO' && (!$obs || mb_strlen($obs) < 5)) { throw new TerrenoException('Descreva o motivo da perda.'); }
                $dados += ['motivo_perda' => $mot, 'perda_obs' => $obs, 'perda_data' => date('Y-m-d'), 'concorrente' => $this->txt($in['concorrente'] ?? '', 100)];
            } elseif ($o->etapa === 'PERDIDO') {
                if (!$obs || mb_strlen($obs) < 10) { throw new TerrenoException('Para reabrir uma oportunidade perdida, informe a justificativa (mínimo de 10 caracteres).'); }
                $dados += ['motivo_perda' => null, 'perda_obs' => null, 'perda_data' => null];
            }
            $db->table('com_oportunidades')->where('id', $opId)->update($dados);
            $this->registrar($empId, 'FUNIL: ' . $cfg['funil'][$o->etapa] . ' → ' . $cfg['funil'][$etapa], ['etapa' => $o->etapa], ['etapa' => $etapa] + array_intersect_key($dados, ['motivo_perda' => 1, 'concorrente' => 1]), $obs, null, null, 'OPORTUNIDADE', $opId, $origem);
            return $db->table('com_oportunidades')->where('id', $opId)->first();
        });
    }

    public function registrarContato(int $empId, int $opId, array $in): int
    {
        $this->exigir('crm');
        return $this->tx(function () use ($empId, $opId, $in) {
            $e = $this->empAcesso($empId);
            $this->exigirOperavel($e);
            $db = $this->db();
            if (!$db->table('com_oportunidades')->where('id', $opId)->where('emp_id', $empId)->exists()) { throw new TerrenoException('Oportunidade não encontrada.', 404); }
            $tipo = (string) ($in['tipo'] ?? ''); $desc = $this->txt($in['descricao'] ?? '', 500); $dt = (string) ($in['data_hora'] ?? '');
            $erros = [];
            if (!isset(config('comercial.tipos_contato')[$tipo])) { $erros[] = 'Informe o tipo do registro.'; }
            if (!$desc || mb_strlen($desc) < 3) { $erros[] = 'Descreva o contato, a visita ou a tarefa.'; }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2})?/', $dt) || !$this->dataValida(substr($dt, 0, 10))) { $erros[] = 'Informe uma data válida.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $id = (int) $db->table('com_contatos')->insertGetId(['oportunidade_id' => $opId, 'tipo' => $tipo, 'data_hora' => str_replace('T', ' ', strlen($dt) === 10 ? $dt . ' 00:00' : $dt) . (strlen($dt) <= 16 ? ':00' : ''), 'descricao' => $desc, 'concluida' => $tipo === 'TAREFA' ? (empty($in['concluida']) ? 0 : 1) : 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'CONTATO REGISTRADO', null, ['tipo' => $tipo, 'descricao' => $desc], null, null, null, 'OPORTUNIDADE', $opId, 'MANUAL');
            return $id;
        });
    }

    public function concluirTarefa(int $empId, int $contatoId): void
    {
        $this->exigir('crm');
        $this->tx(function () use ($empId, $contatoId) {
            $this->empAcesso($empId);
            $db = $this->db();
            $c = $db->table('com_contatos as c')->join('com_oportunidades as o', 'o.id', '=', 'c.oportunidade_id')->where('c.id', $contatoId)->where('o.emp_id', $empId)->first(['c.*']);
            if (!$c || $c->tipo !== 'TAREFA') { throw new TerrenoException('Tarefa não encontrada.', 404); }
            $db->table('com_contatos')->where('id', $contatoId)->update(['concluida' => 1, 'updated_at' => now()]);
            $this->registrar($empId, 'TAREFA CONCLUÍDA', null, ['descricao' => $c->descricao], null, null, null, 'OPORTUNIDADE', (int) $c->oportunidade_id, 'MANUAL');
        });
    }

    public function listar(int $empId): array
    {
        $db = $this->db();
        $leads = $db->table('com_leads')->where('emp_id', $empId)->orderByDesc('id')->limit(500)->get();
        $ops = $db->table('com_oportunidades')->where('emp_id', $empId)->orderByDesc('updated_at')->get();
        $cont = $db->table('com_contatos')->whereIn('oportunidade_id', $ops->pluck('id')->all() ?: [0])->orderByDesc('data_hora')->get()->groupBy('oportunidade_id');
        foreach ($ops as $o) { $o->contatos = ($cont[$o->id] ?? collect())->values()->all(); $o->tarefas_abertas = ($cont[$o->id] ?? collect())->where('tipo', 'TAREFA')->where('concluida', 0)->count(); }
        return ['leads' => $leads->all(), 'oportunidades' => $ops->all()];
    }

    /** Conversão do funil: total, ganhas e perdidas por canal, corretor e etapa atual. */
    public function conversao(int $empId): array
    {
        $db = $this->db();
        $r = ['canal' => [], 'corretor' => [], 'etapa' => []];
        foreach ($db->table('com_oportunidades as o')->join('com_leads as l', 'l.id', '=', 'o.lead_id')->where('o.emp_id', $empId)->get(['o.etapa', 'o.corretor', 'l.canal']) as $x) {
            $c = $x->canal ?: 'SEM_CANAL'; $k = $x->corretor ?: 'Sem corretor';
            foreach ([['canal', $c], ['corretor', $k]] as $p) { $r[$p[0]][$p[1]] = $r[$p[0]][$p[1]] ?? ['total' => 0, 'ganhas' => 0, 'perdidas' => 0]; $r[$p[0]][$p[1]]['total']++; if ($x->etapa === 'GANHO') { $r[$p[0]][$p[1]]['ganhas']++; } if ($x->etapa === 'PERDIDO') { $r[$p[0]][$p[1]]['perdidas']++; } }
            $r['etapa'][$x->etapa] = ($r['etapa'][$x->etapa] ?? 0) + 1;
        }
        return $r;
    }
}

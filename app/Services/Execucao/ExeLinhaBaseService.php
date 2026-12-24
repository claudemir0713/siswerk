<?php

namespace App\Services\Execucao;

use App\Services\Orcamento\OrcBloqueioService;
use App\Services\Orcamento\OrcService;
use App\Services\Terreno\TerrenoException;

/**
 * Linha de base da execução: FOTOGRAFIA imutável do orçamento executivo APROVADO (EAP, cronograma físico e quantidades) e o plano
 * mensal derivado. Cada geração é uma versão nova; a anterior fica SUPERADA e nunca é alterada. Só se gera com orçamento
 * aprovado e íntegro (hash congelado), pacote de projetos liberado e cronograma físico programado. Uma linha de base com
 * atividade em execução ou concluída só muda por reprogramação (que preserva a original), nunca por nova geração.
 */
class ExeLinhaBaseService extends ExeBase
{
    /** Orçamento em vigor: o APROVADO de maior versão. */
    public function orcamentoReferencia(int $empId)
    {
        return $this->db()->table('orc_orcamentos')->where('emp_id', $empId)->where('situacao', 'APROVADO')->orderByDesc('versao')->first();
    }

    public function vigente(int $empId, bool $lock = false)
    {
        $q = $this->db()->table('exe_linhas_base')->where('emp_id', $empId)->where('situacao', 'VIGENTE');
        return $lock ? $q->lockForUpdate()->first() : $q->first();
    }

    /** Pendências para gerar a linha de base. */
    public function pendencias(int $empId, $o): array
    {
        if (!$o) { return ['Não há orçamento aprovado para este empreendimento.']; }
        $db = $this->db(); $p = [];
        if (!$o->linha_base) { $p[] = 'O orçamento aprovado não tem a linha de base congelada.'; }
        if (app(OrcBloqueioService::class)->integridade($o) === false) { $p[] = 'O orçamento aprovado não confere com o conteúdo congelado (hash divergente). Acione a auditoria do Orçamento.'; }
        $pac = $o->pacote_id ? $db->table('prj_pacotes')->where('id', $o->pacote_id)->first() : null;
        if (!$pac || $pac->situacao !== config('execucao.pacote_liberado')) { $p[] = 'O pacote de projetos do orçamento não está liberado (módulo Projetos).'; }
        if (!$db->table('orc_cron_fisico')->where('orc_id', $o->id)->exists()) { $p[] = 'O orçamento aprovado não tem cronograma físico programado.'; }
        return $p;
    }

    public function listar(int $empId): array
    {
        return $this->db()->table('exe_linhas_base')->where('emp_id', $empId)->orderByDesc('versao')->get()->all();
    }

    /** Monta as atividades da linha de base a partir do orçamento (somente leitura). */
    private function montar($o): array
    {
        $db = $this->db();
        $nos = app(OrcService::class)->arvore((int) $o->id);                 // com total acumulado por nó
        $por = []; foreach ($nos as $n) { $por[$n->id] = $n; }
        $cron = $db->table('orc_cron_fisico')->where('orc_id', $o->id)->get()->keyBy('eap_id');
        $itens = $db->table('orc_itens')->where('orc_id', $o->id)->selectRaw('eap_id, COUNT(*) as n, SUM(quantidade) as q')->groupBy('eap_id')->get()->keyBy('eap_id');
        $est = $db->table('emp_estrutura')->where('emp_id', $o->emp_id)->get()->keyBy('id');
        $cfg = config('execucao');
        // programado = tem cronograma e não é o item raiz
        $prog = [];
        foreach ($nos as $n) { if ($n->tipo !== 'EMPREENDIMENTO' && isset($cron[$n->id])) { $prog[$n->id] = true; } }
        $temFilhoProg = [];
        foreach (array_keys($prog) as $id) { $a = $por[$id]->pai_id; while ($a) { $temFilhoProg[$a] = true; $a = $por[$a]->pai_id ?? null; } }
        $r = [];
        foreach ($nos as $n) {
            if (!isset($prog[$n->id])) { continue; }
            $c = $cron[$n->id]; $it = $itens[$n->id] ?? null;
            // local: o primeiro nó da cadeia (do próprio para cima) ligado a estrutura ou unidade
            $loc = null; $a = $n; $g = 0;
            while ($a && $g++ < 30) { if ($a->estrutura_id || $a->unidade_id) { $loc = $a; break; } $a = $a->pai_id ? ($por[$a->pai_id] ?? null) : null; }
            $lt = 'GERAL'; $ld = null; $eid = null; $uid = null;
            if ($loc) {
                $eid = $loc->estrutura_id ?: null; $uid = $loc->unidade_id ?: null; $ld = mb_substr($loc->nome, 0, 200);
                $lt = $uid ? 'UNIDADE' : ($cfg['eap_tipo_local'][$loc->tipo] ?? ($eid && isset($est[$eid]) && isset($cfg['tipos_local'][$est[$eid]->tipo]) ? $est[$eid]->tipo : 'GERAL'));
            }
            $usaQtd = $it && (int) $it->n === 1 && $n->und && (float) $it->q > 0;
            $r[] = ['eap_id' => (int) $n->id, 'codigo' => $n->codigo, 'nome' => mb_substr($n->nome, 0, 200), 'eap_tipo' => $n->tipo, 'pai_eap_id' => $n->pai_id ?: null,
                'und' => $usaQtd ? mb_substr($n->und, 0, 12) : '%', 'qtd_prevista' => $usaQtd ? round((float) $it->q, 4) : 100.0, 'valor_previsto' => round((float) $n->total, 2),
                'folha' => empty($temFilhoProg[$n->id]) ? 1 : 0, 'inicio_base' => $c->inicio, 'fim_base' => $c->fim, 'local_tipo' => $lt, 'estrutura_id' => $eid, 'unidade_id' => $uid, 'local_descricao' => $ld];
        }
        usort($r, function ($a, $b) { return strnatcmp($a['codigo'], $b['codigo']); });
        return $r;
    }

    /** Distribui a quantidade da atividade pelos meses do intervalo, proporcional aos dias corridos; o último mês fecha o total. */
    public static function distribuir(string $ini, string $fim, float $qtd): array
    {
        $di = new \DateTime($ini); $df = new \DateTime($fim); $total = (int) $di->diff($df)->days + 1; $r = []; $acQ = 0.0; $acP = 0.0;
        $m = new \DateTime($di->format('Y-m-01')); $ult = $df->format('Y-m');
        while (true) {
            $c = $m->format('Y-m'); $ini2 = max($di, new \DateTime($c . '-01')); $fimM = new \DateTime($m->format('Y-m-t')); $fim2 = min($df, $fimM);
            $dias = (int) $ini2->diff($fim2)->days + 1;
            if ($c === $ult) { $q = round($qtd - $acQ, 4); $p = round(100 - $acP, 4); }
            else { $q = round($qtd * $dias / $total, 4); $p = round(100 * $dias / $total, 4); }
            $r[] = ['competencia' => $c, 'qtd_prevista' => $q, 'perc_previsto' => $p]; $acQ += $q; $acP += $p;
            if ($c === $ult) { break; }
            $m->modify('first day of next month');
        }
        return $r;
    }

    public function gerar(int $empId, string $motivo = ''): int
    {
        $this->exigir('planejar');
        return $this->tx(function () use ($empId, $motivo) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            $db = $this->db();
            $o = $this->orcamentoReferencia($empId);
            if ($pend = $this->pendencias($empId, $o)) { throw new TerrenoException($pend); }
            $ativ = $this->montar($o);
            if (!$ativ) { throw new TerrenoException('O cronograma físico do orçamento não tem atividade programável (programe etapas, blocos, pavimentos ou serviços).'); }
            $hash = hash('sha256', json_encode([$o->id, $o->hash_conteudo, array_map(function ($a) { return [$a['codigo'], $a['und'], $a['qtd_prevista'], $a['valor_previsto'], $a['inicio_base'], $a['fim_base']]; }, $ativ)]));
            $atual = $this->vigente($empId, true);
            if ($atual && $atual->hash_conteudo === $hash) { throw new TerrenoException('A linha de base vigente (V' . $atual->versao . ') já reflete o orçamento aprovado V' . $o->versao . ': não há o que atualizar.'); }
            $herdar = [];
            if ($atual) {
                if ($db->table('exe_atividades')->where('linha_base_id', $atual->id)->whereIn('situacao', ['EM_EXECUCAO', 'CONCLUIDA'])->exists()) {
                    throw new TerrenoException('A linha de base vigente tem atividades em execução ou concluídas: ela só muda por reprogramação (que preserva a original), não por nova geração.');
                }
                foreach ($db->table('exe_atividades')->where('linha_base_id', $atual->id)->get() as $x) { $herdar[$x->codigo] = $x; }
            }
            $versao = (int) $db->table('exe_linhas_base')->where('emp_id', $empId)->max('versao') + 1;
            $folhas = array_filter($ativ, function ($a) { return $a['folha']; });
            $vtot = (float) $o->total;
            $ini = min(array_column($ativ, 'inicio_base')); $fim = max(array_column($ativ, 'fim_base'));
            if ($atual) { $db->table('exe_linhas_base')->where('id', $atual->id)->update(['situacao' => 'SUPERADA', 'updated_at' => now()]); }
            $lid = (int) $db->table('exe_linhas_base')->insertGetId(['emp_id' => $empId, 'versao' => $versao, 'orc_id' => $o->id, 'orc_versao' => $o->versao, 'situacao' => 'VIGENTE', 'hash_conteudo' => $hash, 'hash_orcamento' => $o->hash_conteudo,
                'atividades_qtd' => count($ativ), 'valor_total' => round($vtot, 2), 'valor_programado' => round(array_sum(array_column($folhas, 'valor_previsto')), 2), 'inicio' => $ini, 'fim' => $fim,
                'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'motivo' => $this->txt($motivo, 500), 'created_at' => now(), 'updated_at' => now()]);
            $herdadas = 0; $pm = [];
            foreach ($ativ as $a) {
                $h = $herdar[$a['codigo']] ?? null; $x = $a + ['emp_id' => $empId, 'linha_base_id' => $lid, 'situacao' => 'PLANEJADA', 'versao' => 1, 'created_at' => now(), 'updated_at' => now()];
                if ($h) { foreach (['responsavel_id', 'responsavel', 'projeto_id', 'observacao'] as $k) { $x[$k] = $h->$k; } if ($h->local_tipo !== 'GERAL' || $a['local_tipo'] === 'GERAL') { foreach (['local_tipo', 'estrutura_id', 'unidade_id', 'local_descricao'] as $k) { $x[$k] = $h->$k; } } $herdadas++; }
                $aid = (int) $db->table('exe_atividades')->insertGetId($x);
                foreach (self::distribuir($a['inicio_base'], $a['fim_base'], (float) $a['qtd_prevista']) as $m) { $pm[] = $m + ['emp_id' => $empId, 'linha_base_id' => $lid, 'atividade_id' => $aid, 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]; }
            }
            foreach (array_chunk($pm, 300) as $lote) { $db->table('exe_plano_mensal')->insert($lote); }
            $this->registrar($empId, 'LINHA DE BASE GERADA', $atual ? ['versao' => $atual->versao] : null, ['versao' => $versao, 'orcamento' => $o->versao, 'atividades' => count($ativ), 'sha256' => $hash, 'herdadas' => $herdadas], $this->txt($motivo, 500), null, null, 'LINHA_BASE', $lid);
            return $lid;
        });
    }
}

<?php

namespace App\Services\Comercial;

use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Storage;

/**
 * Auditoria do Comercial e Vendas: consulta filtrada da trilha (com_historicos) e CONFERÊNCIA DE INTEGRIDADE, somente leitura,
 * que cruza o que os módulos gravaram: minutas e aditivos (hash do conteúdo), arquivos anexados (existência e SHA-256),
 * recebíveis x parcelas x financeiro, unidades x contratos, renegociações aplicadas, comissões (pago x liberado, rateio) e
 * simulações aprovadas. Cada execução da conferência fica registrada na trilha, com o resultado.
 */
class ComAuditoriaService extends ComBase
{
    public function historico(int $empId, array $f = [], int $limite = 300)
    {
        $q = $this->db()->table('com_historicos')->where('emp_id', $empId)->orderByDesc('id')->limit(max(1, min($limite, 5000)));
        if (!empty($f['entidade'])) { $q->where('entidade', (string) $f['entidade']); }
        if (!empty($f['usuario'])) { $q->where('usuario', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $f['usuario']) . '%'); }
        if (!empty($f['acao'])) { $q->where('acao', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $f['acao']) . '%'); }
        if (!empty($f['de'])) { $q->where('created_at', '>=', $f['de'] . ' 00:00:00'); }
        if (!empty($f['ate'])) { $q->where('created_at', '<=', $f['ate'] . ' 23:59:59'); }
        return $q->get();
    }

    public function consultar(int $empId, array $f): array
    {
        $this->exigir('auditar');
        $this->empAcesso($empId);
        foreach (['de', 'ate'] as $k) { if (!empty($f[$k]) && !$this->dataValida((string) $f[$k])) { throw new TerrenoException('Data de filtro inválida.'); } }
        return ['itens' => $this->historico($empId, $f, 300)->all(), 'entidades' => $this->db()->table('com_historicos')->where('emp_id', $empId)->whereNotNull('entidade')->distinct()->orderBy('entidade')->pluck('entidade')->all()];
    }

    /** Executa as conferências e devolve ['problemas' => [[area, ref, mensagem]], 'verificacoes' => n, 'arquivos' => n]. */
    public function conferir(int $empId): array
    {
        $this->exigir('auditar');
        $this->empAcesso($empId);
        $db = $this->db(); $p = []; $n = 0; $arq = 0; $disco = Storage::disk('local');
        $add = function ($area, $ref, $msg) use (&$p) { $p[] = ['area' => $area, 'ref' => $ref, 'mensagem' => $msg]; };

        // minutas e aditivos: hash do conteúdo
        foreach ($db->table('com_contrato_versoes as v')->join('com_contratos as c', 'c.id', '=', 'v.contrato_id')->where('c.emp_id', $empId)->get(['c.numero', 'v.versao', 'v.tipo', 'v.conteudo', 'v.hash_sha256']) as $v) {
            $n++; if (hash('sha256', $v->conteudo) !== $v->hash_sha256) { $add('Contratos', $v->numero, $v->tipo . ' V' . $v->versao . ': o conteúdo não confere com o hash registrado.'); }
        }
        // arquivos anexados
        $fontes = [['com_contrato_assinaturas', 'contrato_id', 'Assinaturas', 'com_contratos'], ['com_reserva_documentos', 'reserva_id', 'Reservas', 'com_reservas'], ['com_permuta_documentos', 'permuta_id', 'Permutas', 'com_permutas'], ['com_reneg_documentos', 'reneg_id', 'Renegociações', 'com_renegociacoes']];
        foreach ($fontes as $fo) {
            [$tb, $fk, $area, $pai] = $fo;
            foreach ($db->table($tb . ' as d')->join($pai . ' as x', 'x.id', '=', 'd.' . $fk)->where('x.emp_id', $empId)->whereNotNull('d.caminho')->limit(1000)->get(['d.id', 'd.caminho', 'd.hash_sha256', 'd.nome_arquivo', 'x.numero']) as $d) {
                $n++; $arq++;
                if (!$disco->exists($d->caminho)) { $add($area, $d->numero, 'Arquivo "' . $d->nome_arquivo . '" não encontrado no armazenamento.'); continue; }
                if ($d->hash_sha256 && hash_file('sha256', $disco->path($d->caminho)) !== $d->hash_sha256) { $add($area, $d->numero, 'Arquivo "' . $d->nome_arquivo . '" foi alterado: o SHA-256 não confere.'); }
            }
        }
        // contratos ativos x unidade x recebíveis
        $rc = app(ComRecebivelService::class);
        foreach ($db->table('com_contratos')->where('emp_id', $empId)->where('situacao', 'ATIVO')->get(['id', 'numero', 'unidade_id', 'preco', 'permuta_valor']) as $c) {
            $n++;
            $sit = $db->table('com_unidades')->where('unidade_id', $c->unidade_id)->value('situacao');
            if (!in_array($sit, ['VENDIDA', 'PERMUTADA'], true)) { $add('Contratos', $c->numero, 'Contrato ativo com unidade em situação ' . ($sit ?: '—') . '.'); }
            foreach ($rc->conferir((int) $c->id) as $m) { $add('Recebíveis', $c->numero, $m); }
            $soma = round((float) $db->table('com_contrato_parcelas')->where('contrato_id', $c->id)->sum('valor'), 2);
            if (abs($soma - (float) $c->preco) > 0.011) { $add('Contratos', $c->numero, 'As parcelas do contrato (R$ ' . number_format($soma, 2, ',', '.') . ') não fecham o preço (R$ ' . number_format((float) $c->preco, 2, ',', '.') . ').'); }
            if ((int) $db->table('com_contrato_assinaturas')->where('contrato_id', $c->id)->where('obrigatoria', 1)->where('situacao', '<>', 'ASSINADO')->count() > 0) { $add('Contratos', $c->numero, 'Contrato ativo com assinatura obrigatória pendente.'); }
        }
        foreach ($db->table('com_unidades as cu')->join('emp_unidades as u', 'u.id', '=', 'cu.unidade_id')->where('u.emp_id', $empId)->where('cu.situacao', 'VENDIDA')->get(['u.numero', 'cu.unidade_id']) as $u) {
            $n++; if (!$db->table('com_contratos')->where('unidade_id', $u->unidade_id)->where('situacao', 'ATIVO')->exists()) { $add('Unidades', $u->numero, 'Unidade vendida sem contrato ativo no módulo.'); }
        }
        // renegociações aplicadas
        foreach ($db->table('com_renegociacoes')->where('emp_id', $empId)->where('situacao', 'APLICADA')->get() as $g) {
            $n++;
            $novos = round((float) $db->table('com_recebiveis')->where('reneg_id', $g->id)->sum('valor_original'), 2);
            if (abs($novos - (float) $g->saldo_depois) > 0.011) { $add('Renegociações', $g->numero, 'Os recebíveis criados (R$ ' . number_format($novos, 2, ',', '.') . ') divergem do saldo aprovado.'); }
            if ($db->table('com_recebiveis')->where('substituido_por', $g->id)->count() !== (int) $g->qtd_antes) { $add('Renegociações', $g->numero, 'A quantidade de recebíveis substituídos difere da simulação.'); }
            if (!$g->termo_versao || !$db->table('com_reneg_documentos')->where('reneg_id', $g->id)->where('tipo', 'TERMO_ASSINADO')->exists()) { $add('Renegociações', $g->numero, 'Aplicada sem termo assinado registrado.'); }
        }
        // comissões
        $cs = app(ComComissaoService::class);
        foreach ($db->table('com_comissoes')->where('emp_id', $empId)->get() as $c) {
            $n++; $pos = $cs->posicao($c); $ref = (string) $db->table('com_contratos')->where('id', $c->contrato_id)->value('numero');
            if ($pos['pago'] - $pos['liberado'] > 0.011) { $add('Comissões', $ref, 'Pago (R$ ' . number_format($pos['pago'], 2, ',', '.') . ') acima do liberado (R$ ' . number_format($pos['liberado'], 2, ',', '.') . ').'); }
            $soma = (float) $db->table('com_comissao_beneficiarios')->where('comissao_id', $c->id)->sum('percentual');
            if ($soma > 0 && abs($soma - 100) > 0.0001) { $add('Comissões', $ref, 'O rateio dos beneficiários soma ' . number_format($soma, 4, ',', '.') . '%.'); }
        }
        foreach ($db->table('com_comissao_pagamentos')->where('emp_id', $empId)->where('tipo', 'PAGAMENTO')->where('situacao', 'PAGO')->get() as $x) {
            $n++; if (!$x->aprovado_por_id || !$x->pago_em || !$x->referencia) { $add('Comissões', '#' . $x->id, 'Pagamento efetivado sem aprovador, data ou referência.'); }
            if ($x->aprovado_por_id && (int) $x->aprovado_por_id === (int) $x->solicitado_por_id && !in_array((int) $x->aprovado_por_id, config('comercial.administradores', []), true)) { $add('Comissões', '#' . $x->id, 'Solicitante e aprovador são a mesma pessoa (segregação).'); }
        }
        // decisões sem justificativa na trilha
        foreach (['RENEGOCIAÇÃO: APROVADA', 'RENEGOCIAÇÃO: RECUSADA', 'PERMUTA: APROVADA', 'PERMUTA: RECUSADA'] as $a) {
            $n++; $sem = (int) $db->table('com_historicos')->where('emp_id', $empId)->where('acao', $a)->where(function ($w) { $w->whereNull('justificativa')->orWhere('justificativa', ''); })->count();
            if ($sem) { $add('Trilha', $a, $sem . ' registro(s) sem justificativa.'); }
        }
        $this->registrar($empId, 'AUDITORIA: CONFERÊNCIA DE INTEGRIDADE', null, ['verificacoes' => $n, 'arquivos' => $arq, 'problemas' => count($p)], count($p) ? count($p) . ' problema(s) encontrado(s)' : 'Sem problemas', null, null, 'AUDITORIA', null, 'MANUAL');
        return ['problemas' => $p, 'verificacoes' => $n, 'arquivos' => $arq, 'executada_em' => date('Y-m-d H:i:s')];
    }
}

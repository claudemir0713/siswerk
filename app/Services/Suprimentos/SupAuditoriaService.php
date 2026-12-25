<?php

namespace App\Services\Suprimentos;

use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Storage;

/**
 * Auditoria do módulo Suprimentos e Contratos: consulta filtrada da trilha (sup_historicos) e CONFERÊNCIA DE INTEGRIDADE, somente
 * leitura. Cruza o que cada etapa gravou: hash do plano de compras e da adjudicação, minutas e termos de aditivo, arquivos anexados
 * (existência e SHA-256), pedidos emitidos x cadastro de compras, contratos (parcelas, itens, assinaturas), títulos no financeiro e
 * retenção, estouros do orçado sem aprovação, segregação de funções, fornecedores bloqueados com contrato ou pedido ativo e decisões
 * sem justificativa. Cada execução fica na trilha com o resultado.
 */
class SupAuditoriaService extends SupBase
{
    public function historico(int $empId, array $f = [], int $limite = 300)
    {
        $esc = function ($v) { return str_replace(['%', '_'], ['\%', '\_'], (string) $v); };
        $q = $this->db()->table('sup_historicos')->where('emp_id', $empId)->orderByDesc('id')->limit(max(1, min($limite, 5000)));
        if (!empty($f['entidade'])) { $q->where('entidade', (string) $f['entidade']); }
        if (!empty($f['usuario'])) { $q->where('usuario', 'like', '%' . $esc($f['usuario']) . '%'); }
        if (!empty($f['acao'])) { $q->where('acao', 'like', '%' . $esc($f['acao']) . '%'); }
        if (!empty($f['de'])) { $q->where('created_at', '>=', $f['de'] . ' 00:00:00'); }
        if (!empty($f['ate'])) { $q->where('created_at', '<=', $f['ate'] . ' 23:59:59'); }
        return $q->get();
    }

    public function consultar(int $empId, array $f): array
    {
        $this->exigir('auditar'); $this->empAcesso($empId);
        foreach (['de', 'ate'] as $k) { if (!empty($f[$k]) && !$this->dataValida((string) $f[$k])) { throw new TerrenoException('Data de filtro inválida.'); } }
        return ['itens' => $this->historico($empId, $f, 300)->all(), 'entidades' => $this->db()->table('sup_historicos')->where('emp_id', $empId)->whereNotNull('entidade')->distinct()->orderBy('entidade')->pluck('entidade')->all()];
    }

    private function arquivos(int $empId, callable $add, int &$n, int &$arq): void
    {
        $db = $this->db(); $disco = Storage::disk('local');
        $fontes = [
            ['Cotações', $db->table('sup_cotacao_documentos as d')->join('sup_cotacao_fornecedores as f', 'f.id', '=', 'd.cotacao_fornecedor_id')->join('sup_cotacoes as c', 'c.id', '=', 'f.cotacao_id')->where('c.emp_id', $empId)->get(['d.nome_arquivo', 'd.caminho', 'd.hash_sha256', 'c.numero as ref'])],
            ['Contratos', $db->table('sup_contrato_assinaturas as a')->join('sup_contratos as c', 'c.id', '=', 'a.contrato_id')->where('c.emp_id', $empId)->whereNotNull('a.caminho')->get(['a.nome_arquivo', 'a.caminho', 'a.hash_sha256', 'c.numero as ref'])],
            ['Fornecedores', $db->table('sup_forn_documentos as d')->join('sup_fornecedores as f', 'f.fornecedor_cli', '=', 'd.fornecedor_cli')->get(['d.nome_arquivo', 'd.caminho', 'd.hash_sha256', 'f.nome as ref'])],
        ];
        foreach ($fontes as [$area, $lista]) {
            foreach ($lista->take(1000) as $d) {
                $n++; $arq++;
                if (!$disco->exists($d->caminho)) { $add($area, $d->ref, 'Arquivo "' . $d->nome_arquivo . '" não encontrado no armazenamento.'); continue; }
                if ($d->hash_sha256 && hash_file('sha256', $disco->path($d->caminho)) !== $d->hash_sha256) { $add($area, $d->ref, 'Arquivo "' . $d->nome_arquivo . '" foi alterado: o SHA-256 não confere.'); }
            }
        }
    }

    /** Executa as conferências: ['problemas' => [[area, ref, mensagem]], 'verificacoes' => n, 'arquivos' => n]. */
    public function conferir(int $empId): array
    {
        $this->exigir('auditar'); $this->empAcesso($empId);
        $db = $this->db(); $cfg = config('suprimentos'); $p = []; $n = 0; $arq = 0; $adm = $cfg['administradores'];
        $add = function ($area, $ref, $msg) use (&$p) { $p[] = ['area' => $area, 'ref' => $ref, 'mensagem' => $msg]; };

        // plano de compras: hash do conteúdo
        foreach ($db->table('sup_planos')->where('emp_id', $empId)->get() as $pl) {
            $n++;
            $itens = $db->table('sup_plano_itens')->where('plano_id', $pl->id)->orderBy('id')->get(['chave', 'qtd_orcada', 'valor_estimado'])->map(function ($x) { return [$x->chave, round((float) $x->qtd_orcada, 4), round((float) $x->valor_estimado, 2)]; })->all();
            if (hash('sha256', json_encode([$pl->orc_id, $itens])) !== $pl->hash_conteudo) { $add('Plano de compras', 'V' . $pl->versao, 'O conteúdo do plano não confere com o hash registrado.'); }
        }
        // cotações adjudicadas
        foreach ($db->table('sup_cotacoes')->where('emp_id', $empId)->where('situacao', 'ADJUDICADA')->get() as $c) {
            $n++;
            $h = hash('sha256', json_encode($db->table('sup_cotacao_adjudicacoes')->where('cotacao_id', $c->id)->orderBy('cotacao_item_id')->get(['cotacao_item_id', 'cotacao_fornecedor_id', 'quantidade', 'vlr_unit', 'valor_item', 'frete_rateado', 'valor_total'])->all()));
            if ($h !== $c->hash_adjudicacao) { $add('Cotações', $c->numero, 'A adjudicação foi alterada depois de aprovada (hash não confere).'); }
            $m = app(SupCotacaoService::class)->mapa((int) $c->id);
            if ($m['validas'] < (int) $c->min_propostas && !$c->dispensa_minimo) { $add('Cotações', $c->numero, 'Adjudicada com ' . $m['validas'] . ' proposta(s) válida(s) (mínimo ' . $c->min_propostas . ') sem dispensa registrada.'); }
            if ($db->table('sup_cotacao_adjudicacoes')->where('cotacao_id', $c->id)->where('acima_menor_pct', '>', 0)->where(function ($w) { $w->whereNull('justificativa')->orWhere('justificativa', ''); })->exists()) { $add('Cotações', $c->numero, 'Vencedor acima do menor preço sem justificativa.'); }
            if ($c->adjudicada_por_id && (int) $c->adjudicada_por_id === (int) $c->decidido_por_id && !in_array((int) $c->decidido_por_id, $adm, true)) { $add('Segregação', $c->numero, 'Quem propôs a adjudicação também a aprovou.'); }
        }
        // minutas e termos
        foreach ($db->table('sup_contrato_versoes as v')->join('sup_contratos as c', 'c.id', '=', 'v.contrato_id')->where('c.emp_id', $empId)->get(['c.numero', 'v.versao', 'v.tipo', 'v.conteudo', 'v.hash_sha256']) as $v) {
            $n++; if (hash('sha256', $v->conteudo) !== $v->hash_sha256) { $add('Contratos', $v->numero, ($v->tipo === 'ADITIVO' ? 'Termo de aditivo' : 'Minuta') . ' V' . $v->versao . ': o conteúdo não confere com o hash registrado.'); }
        }
        $this->arquivos($empId, $add, $n, $arq);

        // pedidos emitidos x cadastro de compras
        foreach ($db->table('sup_pedidos')->where('emp_id', $empId)->where('situacao', 'EMITIDO')->get() as $x) {
            $n++;
            if (SupLegadoEspelho::ativo()) {
                $l = $x->pedido_id ? SupLegadoEspelho::de($db)->pedidos([(int) $x->pedido_id])->get((int) $x->pedido_id) : null;
                if (!$l) { $add('Pedidos', $x->numero, 'Pedido emitido sem registro da cópia no cadastro de compras.'); }
                else {
                    if ($l->status === 'CANCELADO') { $add('Pedidos', $x->numero, 'Cancelado no cadastro de compras, mas emitido no módulo.'); }
                    if (abs((float) $l->total - (float) $x->total) > 0.011) { $add('Pedidos', $x->numero, 'Total no cadastro de compras (R$ ' . number_format((float) $l->total, 2, ',', '.') . ') difere do módulo (R$ ' . number_format((float) $x->total, 2, ',', '.') . ').'); }
                }
            }
            if ((float) $x->estouro_valor > (float) $x->estouro_aprovado + 0.005) { $add('Orçamento', $x->numero, 'Pedido emitido com estouro do orçado (R$ ' . number_format((float) $x->estouro_valor, 2, ',', '.') . ') sem aprovação.'); }
            if ($x->decidido_por_id && (int) $x->decidido_por_id === (int) $x->criado_por_id && !in_array((int) $x->decidido_por_id, $adm, true)) { $add('Segregação', $x->numero, 'Quem gerou o pedido também aprovou o estouro.'); }
            if ($db->table('sup_fornecedores')->where('fornecedor_cli', $x->fornecedor_cli)->where('situacao', 'BLOQUEADO')->exists()) { $add('Fornecedores', $x->numero, 'Fornecedor bloqueado com pedido emitido.'); }
        }
        // contratos
        foreach ($db->table('sup_contratos')->where('emp_id', $empId)->whereNotIn('situacao', ['RASCUNHO', 'CANCELADO'])->get() as $c) {
            $n++; $ref = $c->numero;
            $sp = (float) $db->table('sup_contrato_parcelas')->where('contrato_id', $c->id)->sum('valor'); $si = (float) $db->table('sup_contrato_itens')->where('contrato_id', $c->id)->sum('valor_total'); $pc = (float) $db->table('sup_contrato_parcelas')->where('contrato_id', $c->id)->sum('percentual');
            if ($c->pagamento === 'MEDICAO') { if ($sp - (float) $c->valor > 0.011) { $add('Contratos', $ref, 'As medições (R$ ' . number_format($sp, 2, ',', '.') . ') passam do valor do contrato.'); } } elseif (abs($sp - (float) $c->valor) > 0.011) { $add('Contratos', $ref, 'As parcelas (R$ ' . number_format($sp, 2, ',', '.') . ') não fecham o valor do contrato (R$ ' . number_format((float) $c->valor, 2, ',', '.') . ').'); }
            if (abs($si - (float) $c->valor) > 0.011) { $add('Contratos', $ref, 'Os itens (R$ ' . number_format($si, 2, ',', '.') . ') não fecham o valor do contrato.'); }
            if ($c->pagamento !== 'MEDICAO' && abs($pc - 100) > 0.05) { $add('Contratos', $ref, 'Os percentuais do cronograma somam ' . number_format($pc, 2, ',', '.') . '%.'); }
            if (in_array($c->situacao, ['ATIVO', 'ENCERRADO'], true) && $db->table('sup_contrato_assinaturas')->where('contrato_id', $c->id)->whereNull('aditivo_id')->where('situacao', '<>', 'ASSINADO')->exists()) { $add('Contratos', $ref, 'Contrato ativo com assinatura pendente.'); }
            if ($c->decidido_por_id && (int) $c->decidido_por_id === (int) $c->criado_por_id && !in_array((int) $c->decidido_por_id, $adm, true)) { $add('Segregação', $ref, 'Quem preparou o contrato também o aprovou.'); }
            if (in_array($c->situacao, ['ATIVO', 'ENCERRADO'], true) && (float) $c->estouro_valor > (float) $c->estouro_aprovado + 0.005) { $add('Orçamento', $ref, 'Contrato ativo com estouro do orçado sem aprovação.'); }
            if ($c->situacao === 'ATIVO' && $db->table('sup_fornecedores')->where('fornecedor_cli', $c->fornecedor_cli)->where('situacao', 'BLOQUEADO')->exists()) { $add('Fornecedores', $ref, 'Fornecedor bloqueado com contrato ativo.'); }
            foreach ($db->table('sup_contrato_parcelas')->where('contrato_id', $c->id)->whereIn('situacao', ['LIBERADA', 'PAGA'])->get() as $pa) {
                $fl = $pa->fluxo_n ? FluxoPonte::de($db)->titulo((int) $pa->fluxo_n, ['Valor']) : null;
                if (!$pa->fluxo_n || !$fl) { $add('Financeiro', $ref, 'Parcela ' . $pa->ordem . ' liberada sem título no financeiro.'); continue; }
                if (abs(abs((float) $fl->Valor) - (float) $pa->valor_liquido) > 0.005) { $add('Financeiro', $ref, 'Parcela ' . $pa->ordem . ': título (R$ ' . number_format(abs((float) $fl->Valor), 2, ',', '.') . ') difere do líquido liberado (R$ ' . number_format((float) $pa->valor_liquido, 2, ',', '.') . ').'); }
                if ($pa->situacao === 'PAGA' && (!$pa->pago_em || $pa->valor_pago === null)) { $add('Financeiro', $ref, 'Parcela ' . $pa->ordem . ' paga sem data ou valor do pagamento.'); }
                if (!$pa->condicao_cumprida) { $add('Financeiro', $ref, 'Parcela ' . $pa->ordem . ' liberada sem condição cumprida registrada.'); }
            }
            $ret = (float) $db->table('sup_retencoes')->where('contrato_id', $c->id)->where('tipo', 'RETENCAO')->sum('valor'); $lib = (float) $db->table('sup_retencoes')->where('contrato_id', $c->id)->where('tipo', 'LIBERACAO')->sum('valor'); $esp = (float) $db->table('sup_contrato_parcelas')->where('contrato_id', $c->id)->whereIn('situacao', ['LIBERADA', 'PAGA'])->sum('retencao_valor');
            if (abs($ret - $esp) > 0.011) { $add('Retenção', $ref, 'Retido no livro (R$ ' . number_format($ret, 2, ',', '.') . ') difere da soma das retenções das parcelas (R$ ' . number_format($esp, 2, ',', '.') . ').'); }
            if ($lib - $ret > 0.011) { $add('Retenção', $ref, 'Retenção liberada (R$ ' . number_format($lib, 2, ',', '.') . ') acima do retido.'); }
        }
        foreach ($db->table('sup_retencoes')->where('emp_id', $empId)->where('tipo', 'LIBERACAO')->get() as $r) { $n++; if (!$r->fluxo_n || !FluxoPonte::de($db)->existe((int) $r->fluxo_n)) { $add('Retenção', $r->chave, 'Liberação de retenção sem título no financeiro.'); } }
        // decisões sem justificativa
        foreach (['COTAÇÃO: ADJUDICAÇÃO APROVADA', 'COTAÇÃO: ADJUDICAÇÃO REPROVADA', 'PEDIDO: ESTOURO APROVADO', 'PEDIDO: ESTOURO REPROVADO', 'CONTRATO: APROVADO', 'CONTRATO: REPROVADO (VOLTA A RASCUNHO)', 'ADITIVO: APROVADO', 'ADITIVO: RECUSADO', 'CONTRATO: PARCELA LIBERADA E TÍTULO LANÇADO', 'CONTRATO: RETENÇÃO LIBERADA E TÍTULO LANÇADO', 'FORNECEDOR: BLOQUEADO', 'FORNECEDOR: IRREGULAR LIBERADO POR EXCEÇÃO'] as $a) {
            $n++; $sem = (int) $db->table('sup_historicos')->where('emp_id', $empId)->where('acao', $a)->where(function ($w) { $w->whereNull('justificativa')->orWhere('justificativa', ''); })->count();
            if ($sem) { $add('Trilha', $a, $sem . ' registro(s) sem justificativa.'); }
        }
        $this->registrar($empId, 'AUDITORIA: CONFERÊNCIA DE INTEGRIDADE', null, ['verificacoes' => $n, 'arquivos' => $arq, 'problemas' => count($p)], count($p) ? count($p) . ' problema(s) encontrado(s)' : 'Sem problemas', null, null, 'AUDITORIA', null, 'MANUAL');
        return ['problemas' => $p, 'verificacoes' => $n, 'arquivos' => $arq, 'executada_em' => date('Y-m-d H:i:s')];
    }
}

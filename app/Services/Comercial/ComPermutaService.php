<?php

namespace App\Services\Comercial;

use App\Services\Financeiro\FinReceberService;
use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Permutas na venda: bem oferecido -> documentos -> avaliação -> análise jurídica -> aprovação por alçada -> contrato ->
 * transferência -> recebimento -> liquidação da parcela. O valor informado pelo cliente nunca é aceito automaticamente: só o
 * valor APROVADO (≤ avaliado) entra no preço. Um bem só quita a parcela de permuta depois de transferido com comprovação.
 * No recebimento o bem é registrado no cadastro legado `permutas` (patrimônio) pelo serviço existente.
 */
class ComPermutaService extends ComBase
{
    private function permuta(int $empId, int $id, bool $lock = false)
    {
        $q = $this->db()->table('com_permutas')->where('id', $id)->where('emp_id', $empId);
        $p = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$p) { throw new TerrenoException('Permuta não encontrada.', 404); }
        return $p;
    }

    private function nome(string $sit): string { return mb_strtolower(config('comercial.situacoes_permuta')[$sit] ?? $sit); }

    private function numero(int $empId): string
    {
        $n = (int) $this->db()->table('com_permutas')->where('emp_id', $empId)->count() + 1;
        do { $num = 'PMT-' . $empId . '-' . str_pad((string) $n++, 5, '0', STR_PAD_LEFT); } while ($this->db()->table('com_permutas')->where('numero', $num)->exists());
        return $num;
    }

    private function dados(array $in, $base = null): array
    {
        $cfg = config('comercial'); $erros = [];
        $tipo = (string) ($in['tipo_bem'] ?? ($base->tipo_bem ?? ''));
        $desc = $this->txt($in['descricao'] ?? ($base->descricao ?? ''), 255);
        $inf = array_key_exists('valor_informado', $in) ? $this->num($in['valor_informado']) : (float) ($base->valor_informado ?? 0);
        $cond = (string) ($in['condicao_transferencia'] ?? ($base->condicao_transferencia ?? 'NA_ASSINATURA'));
        $prazo = array_key_exists('prazo_transferencia', $in) ? ($in['prazo_transferencia'] === '' ? null : (string) $in['prazo_transferencia']) : ($base->prazo_transferencia ?? null);
        if (!isset($cfg['tipos_bem_permuta'][$tipo])) { $erros[] = 'Informe o tipo do bem.'; }
        if (!$desc) { $erros[] = 'Descreva o bem oferecido.'; }
        if ($inf <= 0) { $erros[] = 'Informe o valor que o cliente atribui ao bem.'; }
        if (!isset($cfg['condicoes_transferencia'][$cond])) { $erros[] = 'Condição de transferência inválida.'; }
        if ($cond === 'CONDICAO_SUSPENSIVA' && !$this->txt($in['condicao_suspensiva'] ?? ($base->condicao_suspensiva ?? ''), 2000)) { $erros[] = 'Descreva a condição suspensiva.'; }
        if ($prazo !== null && !$this->dataValida($prazo)) { $erros[] = 'Prazo de transferência inválido.'; }
        $desp = array_key_exists('despesas', $in) ? $this->num($in['despesas']) : (float) ($base->despesas ?? 0); $trib = array_key_exists('tributos', $in) ? $this->num($in['tributos']) : (float) ($base->tributos ?? 0);
        if ($desp < 0 || $trib < 0) { $erros[] = 'Despesas e tributos não podem ser negativos.'; }
        if ($erros) { throw new TerrenoException($erros); }
        return ['tipo_bem' => $tipo, 'descricao' => $desc, 'proprietario' => $this->txt($in['proprietario'] ?? ($base->proprietario ?? ''), 150), 'identificacao' => $this->txt($in['identificacao'] ?? ($base->identificacao ?? ''), 120), 'localizacao' => $this->txt($in['localizacao'] ?? ($base->localizacao ?? ''), 200),
            'onus' => $this->txt($in['onus'] ?? ($base->onus ?? ''), 2000), 'valor_informado' => round($inf, 2), 'condicao_transferencia' => $cond, 'condicao_suspensiva' => $this->txt($in['condicao_suspensiva'] ?? ($base->condicao_suspensiva ?? ''), 2000), 'prazo_transferencia' => $prazo, 'despesas' => round($desp, 2), 'tributos' => round($trib, 2)];
    }

    public function criar(int $empId, array $in): int
    {
        $this->exigir('permutar');
        return $this->tx(function () use ($empId, $in) {
            $e = $this->empAcesso($empId);
            $this->exigirOperavel($e);
            $db = $this->db();
            $p = $db->table('com_propostas')->where('id', (int) ($in['proposta_id'] ?? 0))->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$p) { throw new TerrenoException('Proposta não encontrada.', 404); }
            if (!in_array($p->situacao, ['RASCUNHO', 'CALCULADA'], true)) { throw new TerrenoException('Bens em permuta só podem ser incluídos em proposta em rascunho ou calculada (a proposta enviada está congelada).'); }
            $d = $this->dados($in);
            $id = (int) $db->table('com_permutas')->insertGetId($d + ['numero' => $this->numero($empId), 'emp_id' => $empId, 'proposta_id' => $p->id, 'unidade_id' => $p->unidade_id, 'situacao' => 'OFERECIDO', 'criado_por_id' => auth()->id(), 'criado_por' => $this->usuario(), 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'PERMUTA: BEM OFERECIDO', null, $d, null, null, null, 'PERMUTA', $id);
            return $id;
        });
    }

    public function salvar(int $empId, int $id, array $in): void
    {
        $this->exigir('permutar');
        $this->tx(function () use ($empId, $id, $in) {
            $this->empAcesso($empId);
            $p = $this->permuta($empId, $id, true);
            if (!in_array($p->situacao, ['OFERECIDO', 'DOCUMENTOS'], true)) { throw new TerrenoException('A permuta está ' . $this->nome($p->situacao) . ' e os dados do bem não podem mais ser alterados.'); }
            if (isset($in['versao']) && (int) $in['versao'] !== (int) $p->versao) { throw new TerrenoException('A permuta foi alterada por outra pessoa. Atualize e tente novamente.', 409); }
            $d = $this->dados($in, $p);
            $this->db()->table('com_permutas')->where('id', $id)->update($d + ['versao' => (int) $p->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'PERMUTA: DADOS ALTERADOS', $this->diff($p, $d), $d, null, null, null, 'PERMUTA', $id);
        });
    }

    public function anexarDocumento(int $empId, int $id, string $tipo, UploadedFile $arq): void
    {
        $this->exigir('permutar');
        $cfg = config('comercial');
        if (!isset($cfg['tipos_doc_permuta'][$tipo])) { throw new TerrenoException('Tipo de documento inválido.'); }
        $ext = strtolower($arq->getClientOriginalExtension());
        if (!$arq->isValid() || !in_array($ext, $cfg['anexo_permuta']['extensoes'], true)) { throw new TerrenoException('Arquivo inválido. Aceitos: ' . implode(', ', $cfg['anexo_permuta']['extensoes']) . '.'); }
        if ($arq->getSize() > $cfg['anexo_permuta']['max_kb'] * 1024) { throw new TerrenoException('O arquivo excede ' . ($cfg['anexo_permuta']['max_kb'] / 1024) . ' MB.'); }
        $this->tx(function ($desfazer) use ($empId, $id, $tipo, $arq, $ext) {
            $this->empAcesso($empId);
            $p = $this->permuta($empId, $id, true);
            if (in_array($p->situacao, ['LIQUIDADA', 'RECUSADA', 'CANCELADA'], true)) { throw new TerrenoException('A permuta está ' . $this->nome($p->situacao) . ' e não recebe documentos.'); }
            if (in_array($tipo, ['ESCRITURA', 'REGISTRO', 'COMPROVANTE'], true) && !in_array($p->situacao, ['TRANSFERENCIA', 'RECEBIDA'], true)) { throw new TerrenoException('Documentos de transferência só entram quando a permuta está em transferência.'); }
            $hash = hash_file('sha256', $arq->getRealPath());
            $caminho = $arq->storeAs('empreendimentos/' . session('base') . '/' . $empId . '/permutas/' . $id, bin2hex(random_bytes(10)) . '.' . $ext, 'local');
            $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            $this->db()->table('com_permuta_documentos')->insert(['permuta_id' => $id, 'tipo' => $tipo, 'nome_arquivo' => mb_substr($this->nomeArquivo($arq), 0, 200), 'caminho' => $caminho, 'hash_sha256' => $hash, 'tamanho' => (int) $arq->getSize(), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
            $this->registrar($empId, 'PERMUTA: DOCUMENTO ANEXADO', null, ['tipo' => $tipo, 'sha256' => $hash], null, null, null, 'PERMUTA', $id);
        });
    }

    public function documento(int $empId, int $docId)
    {
        $this->exigir('visualizar');
        $this->empAcesso($empId);
        $d = $this->db()->table('com_permuta_documentos as d')->join('com_permutas as p', 'p.id', '=', 'd.permuta_id')->where('d.id', $docId)->where('p.emp_id', $empId)->first(['d.*']);
        if (!$d || !Storage::disk('local')->exists($d->caminho)) { throw new TerrenoException('Documento não encontrado.', 404); }
        return $d;
    }

    private function tem(int $id, string $tipo): bool { return $this->db()->table('com_permuta_documentos')->where('permuta_id', $id)->where('tipo', $tipo)->exists(); }

    /** Ações do fluxo. $in: valores/pareceres conforme a ação. */
    public function acao(int $empId, int $id, string $acao, array $in = []): array
    {
        $perm = ['enviar_avaliacao' => 'permutar', 'avaliar' => 'avaliar_permuta', 'juridico_aprovar' => 'analisar_permuta', 'juridico_reprovar' => 'analisar_permuta', 'aprovar' => 'aprovar_permuta', 'recusar' => 'aprovar_permuta', 'transferir' => 'receber_permuta', 'receber' => 'receber_permuta', 'liquidar' => 'receber_permuta', 'cancelar' => 'permutar', 'cumprir_suspensiva' => 'receber_permuta'];
        if (!isset($perm[$acao])) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($perm[$acao]);
        return $this->tx(function ($desfazer) use ($empId, $id, $acao, $in) {
            $empPermuta = $this->empAcesso($empId);
            $db = $this->db(); $cfg = config('comercial');
            $p = $this->permuta($empId, $id, true);
            $up = ['versao' => (int) $p->versao + 1, 'updated_at' => now()]; $hist = null; $just = null; $msg = '';
            $exige = function (array $de) use ($p) { if (!in_array($p->situacao, $de, true)) { throw new TerrenoException('A permuta está ' . $this->nome($p->situacao) . ': esta etapa não está disponível agora.'); } };
            switch ($acao) {
                case 'enviar_avaliacao':
                    $exige(['OFERECIDO', 'DOCUMENTOS']);
                    $falt = array_values(array_filter($cfg['docs_obrigatorios_permuta'], function ($t) use ($id) { return !$this->tem($id, $t); }));
                    if ($falt) { throw new TerrenoException(array_merge(['Documentos obrigatórios pendentes:'], array_map(function ($t) use ($cfg) { return $cfg['tipos_doc_permuta'][$t]; }, $falt))); }
                    $up['situacao'] = 'EM_AVALIACAO'; $hist = 'PERMUTA: ENVIADA À AVALIAÇÃO'; break;
                case 'avaliar':
                    $exige(['EM_AVALIACAO']);
                    $val = $this->num($in['valor_avaliado'] ?? 0); $av = $this->txt($in['avaliador'] ?? '', 120); $dt = (string) ($in['data_avaliacao'] ?? '');
                    $erros = [];
                    if ($val <= 0) { $erros[] = 'Informe o valor avaliado.'; }
                    if (!$av) { $erros[] = 'Informe o avaliador.'; }
                    if (!$this->dataValida($dt) || $dt > date('Y-m-d')) { $erros[] = 'Informe a data da avaliação (válida e não futura).'; }
                    if (!$this->tem($id, 'LAUDO')) { $erros[] = 'Anexe o laudo de avaliação.'; }
                    if ($erros) { throw new TerrenoException($erros); }
                    $up += ['valor_avaliado' => round($val, 2), 'avaliador' => $av, 'data_avaliacao' => $dt, 'situacao' => 'ANALISE_JURIDICA']; $hist = 'PERMUTA: AVALIAÇÃO REGISTRADA'; $msg = ' Avaliado em R$ ' . number_format($val, 2, ',', '.') . ' (informado R$ ' . number_format((float) $p->valor_informado, 2, ',', '.') . ').'; break;
                case 'juridico_aprovar': case 'juridico_reprovar':
                    $exige(['ANALISE_JURIDICA']);
                    $par = trim((string) ($in['parecer'] ?? ''));
                    if (mb_strlen($par) < 10) { throw new TerrenoException('Registre o parecer jurídico (mínimo de 10 caracteres), inclusive sobre ônus e gravames.'); }
                    $up += ['parecer_juridico' => $par, 'juridico_por' => $this->usuario(), 'juridico_em' => now()];
                    if ($acao === 'juridico_aprovar') { $up['situacao'] = 'AGUARDA_APROVACAO'; $hist = 'PERMUTA: PARECER JURÍDICO FAVORÁVEL'; }
                    else { $up += ['situacao' => 'RECUSADA', 'motivo' => $par]; $hist = 'PERMUTA: RECUSADA PELO JURÍDICO'; }
                    $just = $par; break;
                case 'aprovar':
                    $exige(['AGUARDA_APROVACAO']);
                    $apr = $this->num($in['valor_aprovado'] ?? 0); $just = trim((string) ($in['justificativa'] ?? ''));
                    if ($apr <= 0) { throw new TerrenoException('Informe o valor aprovado.'); }
                    if ($apr > (float) $p->valor_avaliado + 0.004) { throw new TerrenoException('O valor aprovado não pode ser maior que o valor avaliado (R$ ' . number_format((float) $p->valor_avaliado, 2, ',', '.') . ').'); }
                    if ($apr > (float) $p->valor_informado + 0.004) { throw new TerrenoException('O valor aprovado não pode ser maior que o informado pelo cliente.'); }
                    $dif = round((float) $p->valor_informado - $apr, 2); $difPct = round($dif / (float) $p->valor_informado * 100, 4);
                    $uid = (int) auth()->id();
                    if (config('comercial.segregacao_aprovacao') && ((string) $p->avaliador !== '' && mb_strtolower($p->avaliador) === mb_strtolower((string) $this->usuario()) || (int) $p->criado_por_id === $uid) && !in_array($uid, config('comercial.administradores', []), true)) { throw new TerrenoException('Quem registrou ou avaliou o bem não pode aprová-lo (segregação de funções).'); }
                    if ($difPct > 0.00005) {
                        if (mb_strlen($just) < 10) { throw new TerrenoException('Aprovar por valor menor que o informado exige justificativa (mínimo de 10 caracteres).'); }
                        if (!app(ComAlcadaService::class)->podeAprovar($empId, 'DIFERENCA_PERMUTA', $difPct, $uid)) { throw new TerrenoException('Você não tem alçada para aprovar diferença de ' . number_format($difPct, 2, ',', '.') . '% entre o valor informado e o aprovado.'); }
                    }
                    $up += ['valor_aprovado' => round($apr, 2), 'diferenca' => $dif, 'diferenca_pct' => $difPct, 'situacao' => 'APROVADA', 'decidido_por' => $this->usuario(), 'decidido_por_id' => $uid, 'decidido_em' => now()]; $hist = 'PERMUTA: APROVADA'; break;
                case 'recusar':
                    $exige(['OFERECIDO', 'DOCUMENTOS', 'AGUARDA_APROVACAO', 'ANALISE_JURIDICA', 'EM_AVALIACAO']);
                    $just = trim((string) ($in['motivo'] ?? ''));
                    if (mb_strlen($just) < 10) { throw new TerrenoException('A recusa exige motivo (mínimo de 10 caracteres).'); }
                    $up += ['situacao' => 'RECUSADA', 'motivo' => $just, 'decidido_por' => $this->usuario(), 'decidido_por_id' => auth()->id(), 'decidido_em' => now()]; $hist = 'PERMUTA: RECUSADA'; break;
                case 'cancelar':
                    $exige(['OFERECIDO', 'DOCUMENTOS', 'EM_AVALIACAO', 'ANALISE_JURIDICA', 'AGUARDA_APROVACAO', 'APROVADA', 'TRANSFERENCIA']);
                    $just = trim((string) ($in['motivo'] ?? ''));
                    if (mb_strlen($just) < 10) { throw new TerrenoException('O cancelamento exige motivo (mínimo de 10 caracteres).'); }
                    if ($p->contrato_id) { $ct = $db->table('com_contratos')->where('id', $p->contrato_id)->value('situacao'); if ($ct === 'ATIVO') { throw new TerrenoException('O contrato está ativo e inclui esta permuta no preço: o cancelamento do bem exige aditivo ou renegociação.'); } }
                    $up += ['situacao' => 'CANCELADA', 'motivo' => $just]; $hist = 'PERMUTA: CANCELADA'; break;
                case 'cumprir_suspensiva':
                    $exige(['TRANSFERENCIA']);
                    if ($p->condicao_transferencia !== 'CONDICAO_SUSPENSIVA') { throw new TerrenoException('Esta permuta não tem condição suspensiva.'); }
                    $just = trim((string) ($in['observacao'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('Descreva como a condição foi cumprida (mínimo de 10 caracteres).'); }
                    $up['suspensiva_cumprida'] = 1; $hist = 'PERMUTA: CONDIÇÃO SUSPENSIVA CUMPRIDA'; break;
                case 'transferir':
                    $exige(['TRANSFERENCIA']);
                    $dt = (string) ($in['data_transferencia'] ?? '');
                    if (!$this->dataValida($dt) || $dt > date('Y-m-d')) { throw new TerrenoException('Informe a data da transferência (válida e não futura).'); }
                    if ($p->condicao_transferencia === 'CONDICAO_SUSPENSIVA' && !$p->suspensiva_cumprida) { throw new TerrenoException('A condição suspensiva ainda não foi cumprida.'); }
                    if ($p->condicao_transferencia === 'NA_ENTREGA_CHAVES' && !$db->table('com_reajuste_eventos')->where('contrato_id', $p->contrato_id)->exists()) { throw new TerrenoException('A transferência está condicionada à entrega das chaves, ainda não registrada no contrato.'); }
                    if (!$this->tem($id, 'ESCRITURA') && !$this->tem($id, 'REGISTRO')) { throw new TerrenoException('Anexe a escritura ou o registro que comprova a transferência.'); }
                    $up['data_transferencia'] = $dt; $hist = 'PERMUTA: TRANSFERÊNCIA REGISTRADA'; break;
                case 'receber':
                    $exige(['TRANSFERENCIA']);
                    if (!$p->data_transferencia) { throw new TerrenoException('Registre a transferência (com a comprovação) antes de confirmar o recebimento.'); }
                    $dt = (string) ($in['data_recebimento'] ?? date('Y-m-d'));
                    if (!$this->dataValida($dt) || $dt > date('Y-m-d') || $dt < $p->data_transferencia) { throw new TerrenoException('A data de recebimento deve ser válida, não futura e posterior à transferência.'); }
                    $cli = (int) $db->table('com_leads')->where('id', $db->table('com_proposta_participantes')->where('proposta_id', $p->proposta_id)->where('papel', 'COMPRADOR')->value('lead_id'))->value('cli_cod');
                    if (!empty($p->legado_permuta_id) && $db->table('permutas')->where('id', $p->legado_permuta_id)->exists()) {
                        // cadastrado na ativação do contrato (com entrada e saída no fluxo): só marca como recebido
                        $lid = (int) $p->legado_permuta_id; $antesLeg = $db->table('permutas')->where('id', $lid)->first(['situacao', 'data_entrega']);
                        $db->table('permutas')->where('id', $lid)->update(['situacao' => 'Recebido', 'data_entrega' => $dt, 'updated_at' => now()]);
                        $desfazer(function () use ($lid, $antesLeg) { $this->db()->table('permutas')->where('id', $lid)->update(['situacao' => $antesLeg->situacao, 'data_entrega' => $antesLeg->data_entrega]); });
                        $up += ['data_recebimento' => $dt, 'situacao' => 'RECEBIDA']; $hist = 'PERMUTA: BEM RECEBIDO (CADASTRO DA ATIVAÇÃO)'; $msg = ' Cadastro de permutas atualizado para Recebido.'; break;
                    }
                    try {
                        $leg = app(\App\Services\Permuta\PermutaService::class)->criar(['tipo_bem' => $cfg['tipo_bem_legado'][$p->tipo_bem], 'situacao' => 'Recebido', 'descricao' => $p->descricao, 'identificacao' => $p->identificacao, 'data_entrega' => $dt, 'valor' => (float) $p->valor_aprovado, 'cod_cliente' => $cli ?: null, 'observacoes' => 'Recebido em permuta ' . $p->numero . ' (contrato ' . ($db->table('com_contratos')->where('id', $p->contrato_id)->value('numero') ?: '—') . ')']);
                    } catch (\App\Services\Permuta\PermutaException $e) { throw new TerrenoException(array_merge(['O cadastro de patrimônio recusou o bem:'], $e->erros())); }
                    $lid = (int) $leg['id'];
                    $desfazer(function () use ($lid) { foreach (['permuta_historicos', 'permuta_dados'] as $t) { try { $this->db()->table($t)->where('permuta_id', $lid)->delete(); } catch (\Throwable $x) { } } $this->db()->table('permutas')->where('id', $lid)->delete(); });
                    $up += ['data_recebimento' => $dt, 'legado_permuta_id' => $lid, 'situacao' => 'RECEBIDA']; $hist = 'PERMUTA: BEM RECEBIDO E REGISTRADO NO PATRIMÔNIO'; $msg = ' Registrado no patrimônio como ' . $leg['codigo'] . '.'; break;
                case 'liquidar':
                    $exige(['RECEBIDA']);
                    if (!$p->data_transferencia || !($this->tem($id, 'ESCRITURA') || $this->tem($id, 'REGISTRO'))) { throw new TerrenoException('Sem comprovação da transferência não há liquidação.'); }
                    $ct = $db->table('com_contratos')->where('id', $p->contrato_id)->first();
                    if (!$ct || $ct->situacao !== 'ATIVO') { throw new TerrenoException('A parcela de permuta só é liquidada com o contrato ativo.'); }
                    $rec = $db->table('com_recebiveis')->where('contrato_id', $ct->id)->where('tipo', 'PERMUTA')->lockForUpdate()->first();
                    if (!$rec) { throw new TerrenoException('O contrato não tem parcela de permuta.'); }
                    $novo = round((float) $rec->valor_recebido + (float) $p->valor_aprovado, 2);
                    if ($novo - (float) $rec->valor_original > 0.004) { throw new TerrenoException('O valor aprovado dos bens (R$ ' . number_format($novo, 2, ',', '.') . ') excede a parcela de permuta do contrato (R$ ' . number_format((float) $rec->valor_original, 2, ',', '.') . ').'); }
                    $db->table('com_recebiveis')->where('id', $rec->id)->update(['valor_recebido' => $novo, 'situacao' => $novo + 0.004 >= (float) $rec->valor_original ? 'RECEBIDA_PERMUTA' : 'NAO_FINANCEIRA', 'updated_at' => now()]);
                    // espelho financeiro (Contas a Receber) na MESMA transacao: se recusar, a liquidacao nao e registrada
                    app(FinReceberService::class)->espelharEmTransacao($empPermuta, (int) $ct->id, 'ComPermutaService::liquidar', 'permuta');
                    $up['situacao'] = 'LIQUIDADA'; $hist = 'PERMUTA: PARCELA LIQUIDADA'; $msg = $novo + 0.004 >= (float) $rec->valor_original ? ' Parcela de permuta quitada.' : ' Parcela parcialmente quitada (faltam outros bens).'; break;
            }
            $db->table('com_permutas')->where('id', $id)->update($up);
            $this->registrar($empId, $hist, ['situacao' => $p->situacao], array_diff_key($up, ['versao' => 1, 'updated_at' => 1]), $just, null, null, 'PERMUTA', $id);
            return ['message' => 'Permuta atualizada: ' . $cfg['situacoes_permuta'][$up['situacao'] ?? $p->situacao] . '.' . $msg];
        });
    }

    /** Proposta com permuta: o valor da permuta precisa estar coberto por bens APROVADOS (valor aprovado, nunca o informado). */
    public function exigirAprovadas(int $empId, int $propostaId, float $permutaValor): void
    {
        $db = $this->db();
        $ok = (float) $db->table('com_permutas')->where('proposta_id', $propostaId)->whereIn('situacao', ['APROVADA', 'TRANSFERENCIA', 'RECEBIDA', 'LIQUIDADA'])->sum('valor_aprovado');
        $pend = $db->table('com_permutas')->where('proposta_id', $propostaId)->whereNotIn('situacao', ['APROVADA', 'TRANSFERENCIA', 'RECEBIDA', 'LIQUIDADA', 'RECUSADA', 'CANCELADA'])->count();
        if ($permutaValor > 0.004 && $permutaValor - $ok > 0.004) {
            throw new TerrenoException('Permuta sem avaliação ou aprovação suficiente: a proposta tem R$ ' . number_format($permutaValor, 2, ',', '.') . ' em permuta e os bens aprovados somam R$ ' . number_format($ok, 2, ',', '.') . ($pend ? ' (' . $pend . ' bem(ns) ainda em andamento)' : '') . '. Só o valor aprovado compõe o preço.');
        }
    }

    /** Ao ativar o contrato, os bens aprovados da proposta passam a aguardar a transferência. */
    public function vincularContrato(int $empId, int $contratoId, int $propostaId): int
    {
        $db = $this->db();
        $ps = $db->table('com_permutas')->where('proposta_id', $propostaId)->where('situacao', 'APROVADA')->get();
        foreach ($ps as $p) {
            $db->table('com_permutas')->where('id', $p->id)->update(['contrato_id' => $contratoId, 'situacao' => 'TRANSFERENCIA', 'versao' => (int) $p->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'PERMUTA: CONTRATO ATIVADO, AGUARDA TRANSFERÊNCIA', ['situacao' => 'APROVADA'], ['contrato_id' => $contratoId, 'condicao' => $p->condicao_transferencia], null, null, null, 'PERMUTA', (int) $p->id, 'FLUXO:contrato');
        }
        return $ps->count();
    }

    /** Bens do contrato que entram no fluxo na ativação (já aprovados, ainda sem lançamento). */
    public function bensParaFluxo(int $propostaId)
    {
        return $this->db()->table('com_permutas')->where('proposta_id', $propostaId)->whereIn('situacao', ['APROVADA', 'TRANSFERENCIA'])->where('valor_aprovado', '>', 0)->get();
    }

    /** Pendências que impedem lançar a permuta na ativação (conta de saída do bem). */
    public function pendenciasFluxo(int $propostaId): array
    {
        $p = [];
        foreach ($this->bensParaFluxo($propostaId) as $b) {
            if (empty($b->conta_saida_id)) { $p[] = 'Permuta ' . $b->numero . ': informe a conta de saída do bem em Formas de pagamento › aba Permuta.'; }
            elseif (!$this->db()->table('conta')->where('Cod', (int) $b->conta_saida_id)->exists()) { $p[] = 'Permuta ' . $b->numero . ': a conta de saída ' . $b->conta_saida_id . ' não existe no plano de contas.'; }
        }
        return $p;
    }

    /**
     * Ativação do contrato: para cada bem em permuta lança no fluxo a ENTRADA (receita da venda, crédito) e a SAÍDA
     * (conta de saída do bem, débito), ambas já baixadas na data de entrega, e registra o bem no cadastro de permutas,
     * como a tela financeira da unidade faz ao gravar. Idempotente por bem (FluxoPonte: PE/PS + id do bem).
     */
    public function lancarFluxoAtivacao(int $empId, $c, $e, int $cliCod, callable $desfazer): array
    {
        $db = $this->db(); $cfg = config('comercial');
        $conta = (int) $cfg['conta_receita_venda'];
        $unidade = $db->table('emp_unidades')->where('id', $c->unidade_id)->value('numero');
        $colsLeg = array_flip($db->getSchemaBuilder()->getColumnListing('permutas'));
        $out = [];
        foreach ($this->bensParaFluxo((int) $c->proposta_id) as $b) {
            $v = round((float) $b->valor_aprovado, 2);
            $data = $b->prazo_transferencia ?: date('Y-m-d');
            $ref = $b->referencia ?: ('Contrato ' . $c->numero . ' - unidade ' . $unidade);
            $base = ['NF' => (int) $c->id, 'Fornecedor' => $cliCod, 'DataCom' => date('Y-m-d'), 'DataVenc' => $data, 'DataVencBaixa' => $data, 'DataPagto' => $data, 'CodCa' => (int) $e->ca_cod, 'Lanc' => 'CONTA'];
            $ent = FluxoPonte::de($db)->lancar('COM_PERMUTA_ENTRADA', 'PE' . $b->id, $base + ['Dpl' => mb_substr('C' . $c->id . '/PMT-E', 0, 13), 'Desp' => $conta, 'Valor' => $v, 'ValorVenc' => $v, 'ValorPagto' => $v,
                'Obs' => mb_substr('permuta ' . $b->numero . ' - contrato ' . $c->numero, 0, 199), 'Tipo' => 'CRÉDITO', 'CodSerie' => 1], $desfazer, (int) $c->emp_id);
            $sai = FluxoPonte::de($db)->lancar('COM_PERMUTA_SAIDA', 'PS' . $b->id, $base + ['Dpl' => mb_substr('C' . $c->id . '/PMT-S', 0, 13), 'Desp' => (int) $b->conta_saida_id, 'Valor' => -$v, 'ValorVenc' => -$v, 'ValorPagto' => -$v,
                'Obs' => mb_substr('permuta ' . $b->descricao . ' referente a Venda ' . $ref, 0, 199), 'Tipo' => 'DÉBITO', 'CodSerie' => 2], $desfazer, (int) $c->emp_id);
            $lid = (int) ($b->legado_permuta_id ?? 0);
            if (!$lid) {
                $leg = ['cod_cliente' => $cliCod ?: null, 'centro_custo' => (int) $e->ca_cod, 'nf' => (int) $c->id, 'data_permuta' => date('Y-m-d'), 'valor' => $v, 'tipo_bem' => $cfg['tipo_bem_legado'][$b->tipo_bem] ?? 'Outro',
                    'descricao' => mb_substr((string) $b->descricao, 0, 255), 'identificacao' => $b->identificacao, 'cartorio' => $b->cartorio ?? null, 'endereco' => $b->localizacao, 'data_entrega' => $data,
                    'situacao' => $b->situacao_bem ?: 'Pendente de recebimento', 'conta_entrada' => $conta, 'conta_saida' => (int) $b->conta_saida_id, 'fluxo_entrada_id' => $ent, 'fluxo_saida_id' => $sai, 'valor_atual' => $v,
                    'observacoes' => trim(($b->observacoes ?? '') . ' (permuta ' . $b->numero . ', contrato ' . $c->numero . ')'), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()];
                $lid = (int) $db->table('permutas')->insertGetId(array_intersect_key($leg, $colsLeg));
                $desfazer(function () use ($db, $lid) { foreach (['permuta_historicos', 'permuta_dados'] as $t) { try { $db->table($t)->where('permuta_id', $lid)->delete(); } catch (\Throwable $x) { } } $db->table('permutas')->where('id', $lid)->delete(); });
                if (isset($colsLeg['codigo'])) { $db->table('permutas')->where('id', $lid)->update(['codigo' => 'PMT-' . str_pad((string) $lid, 6, '0', STR_PAD_LEFT)]); }
                try { $db->table('permuta_historicos')->insert(['permuta_id' => $lid, 'acao' => 'CADASTRO AUTOMÁTICO PELA ATIVAÇÃO DO CONTRATO', 'dados_novos' => json_encode(['entrada' => $ent, 'saida' => $sai, 'valor' => $v, 'contrato' => $c->numero], JSON_UNESCAPED_UNICODE), 'usuario' => $this->usuario()]); } catch (\Throwable $x) { }
                $db->table('com_permutas')->where('id', $b->id)->update(['legado_permuta_id' => $lid, 'updated_at' => now()]);
            }
            $this->registrar($empId, 'PERMUTA: ENTRADA E SAÍDA LANÇADAS NO FLUXO', null, ['entrada' => $ent, 'saida' => $sai, 'valor' => $v, 'conta_saida' => (int) $b->conta_saida_id, 'cadastro_permutas' => $lid], null, null, null, 'PERMUTA', (int) $b->id, 'FLUXO:contrato');
            $out[] = ['permuta' => $b->numero, 'entrada' => $ent, 'saida' => $sai, 'valor' => $v, 'legado' => $lid];
        }
        return $out;
    }

    public function listar(int $empId): array
    {
        $db = $this->db();
        $ps = $db->table('com_permutas as p')->join('emp_unidades as u', 'u.id', '=', 'p.unidade_id')->join('com_propostas as pr', 'pr.id', '=', 'p.proposta_id')->leftJoin('com_contratos as c', 'c.id', '=', 'p.contrato_id')->where('p.emp_id', $empId)->orderByDesc('p.id')->limit(300)
            ->get(['p.*', 'u.numero as unidade_numero', 'pr.numero as proposta_numero', 'c.numero as contrato_numero']);
        $docs = $db->table('com_permuta_documentos')->whereIn('permuta_id', $ps->pluck('id')->all() ?: [0])->orderBy('id')->get(['id', 'permuta_id', 'tipo', 'nome_arquivo', 'hash_sha256', 'usuario', 'created_at'])->groupBy('permuta_id');
        foreach ($ps as $p) { $p->documentos = ($docs[$p->id] ?? collect())->values()->all(); }
        return $ps->all();
    }
}

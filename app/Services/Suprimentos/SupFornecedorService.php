<?php

namespace App\Services\Suprimentos;

use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Fornecedores: qualificação sobre o cadastro existente (cli, Forn = -1), certidões com validade (arquivo com SHA-256; a versão
 * nova do mesmo tipo substitui a anterior sem apagá-la), avaliação de desempenho imutável (uma por contrato ou pedido) e bloqueio.
 * REGULARIDADE: é irregular quem está BLOQUEADO ou REPROVADO, quem está QUALIFICADO mas com certidão obrigatória ausente ou vencida
 * ou com a qualificação vencida, e (se "exigir_qualificacao") quem ainda não foi qualificado. O bloqueio vale na cotação (convite e
 * adjudicação), no pedido (geração e emissão), no contrato (criação, aprovação e ativação) e, por configuração, na liberação de
 * pagamento. Seguir com fornecedor irregular exige a permissão "excecao_fornecedor" e justificativa, que ficam na trilha.
 */
class SupFornecedorService extends SupBase
{
    private function ficha(int $cli, bool $lock = false)
    {
        $q = $this->db()->table('sup_fornecedores')->where('fornecedor_cli', $cli);
        return $lock ? $q->lockForUpdate()->first() : $q->first();
    }

    private function cadastro(int $cli)
    {
        $f = $this->db()->table('cli')->where('Cod', $cli)->first(['Cod', 'Razao', 'Forn']);
        if (!$f || (int) $f->Forn !== -1) { throw new TerrenoException('Fornecedor não encontrado no cadastro (marcado como fornecedor).', 404); }
        return $f;
    }

    // ------------------------------------------------------------------ documentos

    /** Documento mais recente (não substituído) de cada tipo, com a situação pela validade. */
    public function documentos(int $cli): array
    {
        $cfg = config('suprimentos.documentos_fornecedor'); $hoje = date('Y-m-d'); $av = (int) config('suprimentos.documento_a_vencer_dias'); $limite = date('Y-m-d', strtotime("+$av days"));
        $out = [];
        foreach ($this->db()->table('sup_forn_documentos')->where('fornecedor_cli', $cli)->orderByDesc('id')->get() as $d) {
            $info = $cfg[$d->tipo] ?? ['nome' => $d->tipo, 'obrigatorio' => false, 'validade' => false];
            $sit = !$info['validade'] || !$d->validade ? 'VIGENTE' : ($d->validade < $hoje ? 'VENCIDO' : ($d->validade <= $limite ? 'A_VENCER' : 'VIGENTE'));
            $out[] = ['id' => (int) $d->id, 'tipo' => $d->tipo, 'nome' => $info['nome'], 'numero' => $d->numero, 'emissao' => $d->emissao, 'validade' => $d->validade, 'substituido' => (int) $d->substituido === 1, 'situacao' => $d->substituido ? 'SUBSTITUIDO' : $sit, 'nome_arquivo' => $d->nome_arquivo, 'hash_sha256' => $d->hash_sha256, 'usuario' => $d->usuario, 'created_at' => $d->created_at];
        }
        return $out;
    }

    public function anexarDocumento(int $empId, int $cli, string $tipo, array $in, ?UploadedFile $arq): void
    {
        $this->exigir('qualificar_fornecedor');
        $cfg = config('suprimentos.documentos_fornecedor'); $ax = config('suprimentos.anexo_fornecedor');
        if (!isset($cfg[$tipo])) { throw new TerrenoException('Tipo de documento inválido.'); }
        $ext = $arq ? strtolower($arq->getClientOriginalExtension()) : '';
        if ($arq && (!$arq->isValid() || !in_array($ext, $ax['extensoes'], true))) { throw new TerrenoException('Arquivo inválido. Aceitos: ' . implode(', ', $ax['extensoes']) . '.'); }
        if ($arq && $arq->getSize() > $ax['max_kb'] * 1024) { throw new TerrenoException('O arquivo excede ' . ($ax['max_kb'] / 1024) . ' MB.'); }
        $em = (string) ($in['emissao'] ?? ''); $val = (string) ($in['validade'] ?? '');
        $erros = [];
        if ($em !== '' && (!$this->dataValida($em) || $em > date('Y-m-d'))) { $erros[] = 'A emissão deve ser uma data válida, não futura.'; }
        if ($cfg[$tipo]['validade']) { if (!$this->dataValida($val)) { $erros[] = 'Informe a validade do documento.'; } elseif ($em !== '' && $val < $em) { $erros[] = 'A validade não pode ser anterior à emissão.'; } }
        elseif ($val !== '' && !$this->dataValida($val)) { $erros[] = 'Validade inválida.'; }
        if ($erros) { throw new TerrenoException($erros); }
        $this->tx(function ($desfazer) use ($empId, $cli, $tipo, $in, $arq, $ext, $em, $val) {
            $this->empAcesso($empId); $this->cadastro($cli); $db = $this->db();
            $fi = $this->ficha($cli, true); if (!$fi) { throw new TerrenoException('Cadastre a qualificação do fornecedor antes de anexar documentos.'); }
            $hash = ''; $caminho = '';   // arquivo opcional: sem ele fica só o registro (número, emissão, validade)
            if ($arq) {
                $hash = hash_file('sha256', $arq->getRealPath());
                $caminho = $arq->storeAs('empreendimentos/' . session('base') . '/fornecedores/' . $cli, bin2hex(random_bytes(10)) . '.' . $ext, 'local');
                $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            }
            $db->table('sup_forn_documentos')->where('fornecedor_cli', $cli)->where('tipo', $tipo)->update(['substituido' => 1]);
            $id = (int) $db->table('sup_forn_documentos')->insertGetId(['fornecedor_cli' => $cli, 'tipo' => $tipo, 'numero' => $this->txt($in['numero'] ?? '', 60), 'emissao' => $em ?: null, 'validade' => $val ?: null, 'substituido' => 0, 'nome_arquivo' => $arq ? mb_substr($this->nomeArquivo($arq), 0, 200) : '', 'caminho' => $caminho, 'hash_sha256' => $hash, 'tamanho' => $arq ? (int) $arq->getSize() : 0, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
            $this->registrar($empId, 'FORNECEDOR: DOCUMENTO ANEXADO', null, ['fornecedor' => $fi->nome, 'tipo' => $tipo, 'validade' => $val, 'sha256' => $hash], null, null, null, 'FORNECEDOR', (int) $fi->id);
        });
    }

    public function arquivo(int $empId, int $docId)
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $d = $this->db()->table('sup_forn_documentos')->where('id', $docId)->first();
        if (!$d || !Storage::disk('local')->exists($d->caminho)) { throw new TerrenoException('Documento não encontrado.', 404); }
        return $d;
    }

    // ------------------------------------------------------------------ regularidade

    /** Pendências que impedem o fornecedor de operar (lista vazia = apto). */
    public function pendencias(int $cli): array
    {
        $cfg = config('suprimentos'); $f = $this->ficha($cli); $p = [];
        if (!$f) { return $cfg['exigir_qualificacao'] ? ['Fornecedor sem qualificação cadastrada (a empresa exige fornecedor qualificado).'] : []; }
        if ($f->situacao === 'BLOQUEADO') { return ['Fornecedor bloqueado' . ($f->motivo ? ': ' . $f->motivo : '') . '.']; }
        if ($f->situacao === 'REPROVADO') { return ['Fornecedor reprovado na qualificação' . ($f->motivo ? ': ' . $f->motivo : '') . '.']; }
        if ($f->situacao === 'EM_ANALISE') { return $cfg['exigir_qualificacao'] ? ['Qualificação do fornecedor ainda em análise.'] : []; }
        $hoje = date('Y-m-d');
        if ($f->validade_qualificacao && $f->validade_qualificacao < $hoje) { $p[] = 'A qualificação venceu em ' . date('d/m/Y', strtotime($f->validade_qualificacao)) . ': requalifique o fornecedor.'; }
        $docs = []; foreach ($this->documentos($cli) as $d) { if (!$d['substituido']) { $docs[$d['tipo']] = $d; } }
        foreach ($cfg['documentos_fornecedor'] as $tipo => $info) {
            if (!$info['obrigatorio']) { continue; }
            if (!isset($docs[$tipo])) { $p[] = $info['nome'] . ': ausente.'; }
            elseif ($docs[$tipo]['situacao'] === 'VENCIDO') { $p[] = $info['nome'] . ': vencida em ' . date('d/m/Y', strtotime($docs[$tipo]['validade'])) . '.'; }
        }
        return $p;
    }

    /** Barra a operação quando há pendência, salvo exceção justificada por quem tem permissão. */
    public function exigirApto(int $empId, int $cli, string $contexto, ?string $justificativa = null): void
    {
        $p = $this->pendencias($cli); if (!$p) { return; }
        $nome = (string) ($this->ficha($cli)->nome ?? $this->db()->table('cli')->where('Cod', $cli)->value('Razao'));
        $j = trim((string) $justificativa);
        if (SupPermissao::pode('excecao_fornecedor') && mb_strlen($j) >= 10) {
            $this->registrar($empId, 'FORNECEDOR: IRREGULAR LIBERADO POR EXCEÇÃO', ['pendencias' => $p], ['fornecedor' => $nome, 'cli' => $cli, 'operacao' => $contexto], $j, null, null, 'FORNECEDOR', null, 'EXCECAO');
            return;
        }
        throw new TerrenoException(array_merge(['Fornecedor irregular para ' . $contexto . ' (' . $nome . '):'], $p, [SupPermissao::pode('excecao_fornecedor') ? 'Para seguir mesmo assim, informe a justificativa da exceção (mínimo de 10 caracteres).' : 'Regularize o cadastro do fornecedor ou peça a quem pode autorizar exceção.']));
    }

    // ------------------------------------------------------------------ cadastro e decisões

    public function salvar(int $empId, int $cli, array $in): int
    {
        $this->exigir('qualificar_fornecedor');
        return $this->tx(function () use ($empId, $cli, $in) {
            $this->empAcesso($empId); $c = $this->cadastro($cli); $db = $this->db();
            $dados = ['categorias' => $this->txt($in['categorias'] ?? '', 255), 'observacoes' => $this->txt($in['observacoes'] ?? '', 2000)];
            $f = $this->ficha($cli, true);
            if ($f) {
                if (isset($in['versao']) && (int) $in['versao'] !== (int) $f->versao) { throw new TerrenoException('O cadastro foi alterado por outra pessoa. Atualize e tente novamente.', 409); }
                $db->table('sup_fornecedores')->where('id', $f->id)->update($dados + ['versao' => (int) $f->versao + 1, 'updated_at' => now()]);
                $this->registrar($empId, 'FORNECEDOR: CADASTRO ALTERADO', $this->diff($f, $dados), $dados, null, null, null, 'FORNECEDOR', (int) $f->id);
                return (int) $f->id;
            }
            $id = (int) $db->table('sup_fornecedores')->insertGetId($dados + ['fornecedor_cli' => $cli, 'nome' => mb_substr($c->Razao, 0, 150), 'situacao' => 'EM_ANALISE', 'versao' => 1, 'criado_por_id' => auth()->id(), 'criado_por' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'FORNECEDOR: QUALIFICAÇÃO INICIADA', null, ['fornecedor' => $c->Razao, 'cli' => $cli], null, null, null, 'FORNECEDOR', $id);
            return $id;
        });
    }

    public function acao(int $empId, int $cli, string $acao, array $in = []): array
    {
        $perm = ['qualificar' => 'qualificar_fornecedor', 'reprovar' => 'qualificar_fornecedor', 'bloquear' => 'bloquear_fornecedor', 'desbloquear' => 'bloquear_fornecedor'];
        if (!isset($perm[$acao])) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($perm[$acao]);
        return $this->tx(function () use ($empId, $cli, $acao, $in) {
            $this->empAcesso($empId); $this->cadastro($cli); $db = $this->db(); $cfg = config('suprimentos');
            $f = $this->ficha($cli, true); if (!$f) { throw new TerrenoException('Fornecedor sem qualificação cadastrada.', 404); }
            $up = ['versao' => (int) $f->versao + 1, 'updated_at' => now()]; $just = trim((string) ($in['motivo'] ?? '')); $hist = ''; $msg = '';
            $exigeMotivo = function () use (&$just) { if (mb_strlen($just) < 10) { throw new TerrenoException('Informe o motivo (mínimo de 10 caracteres).'); } };
            $docsOk = function () use ($cli, $cfg) { $p = []; $docs = []; foreach ($this->documentos($cli) as $d) { if (!$d['substituido']) { $docs[$d['tipo']] = $d; } } foreach ($cfg['documentos_fornecedor'] as $t => $i) { if ($i['obrigatorio'] && (!isset($docs[$t]) || $docs[$t]['situacao'] === 'VENCIDO')) { $p[] = $i['nome'] . (isset($docs[$t]) ? ': vencida' : ': ausente'); } } return $p; };
            switch ($acao) {
                case 'qualificar':
                    if (!in_array($f->situacao, ['EM_ANALISE', 'QUALIFICADO', 'REPROVADO'], true)) { throw new TerrenoException('Fornecedor bloqueado: desbloqueie antes de qualificar.'); }
                    if ($p = $docsOk()) { throw new TerrenoException(array_merge(['Certidões obrigatórias pendentes:'], $p)); }
                    $just = $just ?: null; $val = date('Y-m-d', strtotime('+' . (int) $cfg['qualificacao_validade_meses'] . ' months'));
                    $up += ['situacao' => 'QUALIFICADO', 'qualificado_em' => date('Y-m-d'), 'validade_qualificacao' => $val, 'qualificado_por' => $this->usuario(), 'motivo' => null]; $hist = $f->situacao === 'QUALIFICADO' ? 'FORNECEDOR: REQUALIFICADO' : 'FORNECEDOR: QUALIFICADO'; $msg = ' Válida até ' . date('d/m/Y', strtotime($val)) . '.'; break;
                case 'reprovar':
                    if (!in_array($f->situacao, ['EM_ANALISE', 'QUALIFICADO'], true)) { throw new TerrenoException('O fornecedor está ' . mb_strtolower($cfg['situacoes_fornecedor'][$f->situacao]) . ': não há o que reprovar.'); }
                    $exigeMotivo(); $up += ['situacao' => 'REPROVADO', 'motivo' => $just, 'validade_qualificacao' => null]; $hist = 'FORNECEDOR: REPROVADO'; break;
                case 'bloquear':
                    if ($f->situacao === 'BLOQUEADO') { throw new TerrenoException('O fornecedor já está bloqueado.'); }
                    $exigeMotivo(); $up += ['situacao' => 'BLOQUEADO', 'motivo' => $just]; $hist = 'FORNECEDOR: BLOQUEADO'; break;
                case 'desbloquear':
                    if ($f->situacao !== 'BLOQUEADO') { throw new TerrenoException('O fornecedor não está bloqueado.'); }
                    $exigeMotivo(); $up += ['situacao' => 'EM_ANALISE', 'motivo' => null, 'validade_qualificacao' => null]; $hist = 'FORNECEDOR: DESBLOQUEADO (VOLTA À ANÁLISE)'; $msg = ' Requalifique para voltar a operar.'; break;
            }
            $db->table('sup_fornecedores')->where('id', $f->id)->update($up);
            $this->registrar($empId, $hist, ['situacao' => $f->situacao], array_diff_key($up, ['versao' => 1, 'updated_at' => 1]), $just ?: null, null, null, 'FORNECEDOR', (int) $f->id);
            return ['message' => 'Fornecedor ' . mb_strtolower($cfg['situacoes_fornecedor'][$up['situacao']]) . '.' . $msg];
        });
    }

    // ------------------------------------------------------------------ avaliação

    public function avaliar(int $empId, int $cli, array $in): array
    {
        $this->exigir('avaliar_fornecedor');
        return $this->tx(function () use ($empId, $cli, $in) {
            $this->empAcesso($empId); $this->cadastro($cli); $db = $this->db(); $cfg = config('suprimentos');
            $f = $this->ficha($cli, true); if (!$f) { throw new TerrenoException('Cadastre a qualificação do fornecedor antes de avaliá-lo.'); }
            $tipo = (string) ($in['ref_tipo'] ?? ''); $ref = (int) ($in['ref_id'] ?? 0);
            if ($tipo === 'CONTRATO') { $r = $db->table('sup_contratos')->where('id', $ref)->where('emp_id', $empId)->where('fornecedor_cli', $cli)->first(['situacao']); $ok = $r && in_array($r->situacao, ['ATIVO', 'ENCERRADO'], true); $m = 'O contrato precisa ser do fornecedor, deste empreendimento e estar ativo ou encerrado.'; }
            elseif ($tipo === 'PEDIDO') { $r = $db->table('sup_pedidos')->where('id', $ref)->where('emp_id', $empId)->where('fornecedor_cli', $cli)->first(['situacao']); $ok = $r && $r->situacao === 'EMITIDO'; $m = 'O pedido precisa ser do fornecedor, deste empreendimento e estar emitido.'; }
            else { throw new TerrenoException('Informe se a avaliação é de um contrato ou de um pedido.'); }
            if (!$ok) { throw new TerrenoException($m); }
            if ($db->table('sup_forn_avaliacoes')->where('fornecedor_cli', $cli)->where('ref_tipo', $tipo)->where('ref_id', $ref)->exists()) { throw new TerrenoException('Este ' . mb_strtolower($tipo) . ' já foi avaliado (a avaliação não se altera).'); }
            $n = []; $erros = [];
            foreach (['prazo', 'qualidade', 'preco', 'atendimento'] as $c) { $v = $this->num($in['nota_' . $c] ?? -1); if ($v < 0 || $v > 10) { $erros[] = 'Nota de ' . $c . ' entre 0 e 10.'; } $n[$c] = round($v, 1); }
            $com = trim((string) ($in['comentario'] ?? '')); if (!$erros && min($n) <= 3 && mb_strlen($com) < 10) { $erros[] = 'Nota 3 ou menos exige comentário explicando (mínimo de 10 caracteres).'; }
            if ($erros) { throw new TerrenoException($erros); }
            $pes = $cfg['criterios_avaliacao']; $nota = round(array_sum(array_map(function ($c) use ($n, $pes) { return $n[$c] * $pes[$c]; }, array_keys($n))) / max(1, array_sum($pes)), 2);
            $db->table('sup_forn_avaliacoes')->insert(['fornecedor_cli' => $cli, 'ref_tipo' => $tipo, 'ref_id' => $ref, 'nota_prazo' => $n['prazo'], 'nota_qualidade' => $n['qualidade'], 'nota_preco' => $n['preco'], 'nota_atendimento' => $n['atendimento'], 'nota' => $nota, 'comentario' => $com ?: null, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
            $med = round((float) $db->table('sup_forn_avaliacoes')->where('fornecedor_cli', $cli)->avg('nota'), 2); $q = (int) $db->table('sup_forn_avaliacoes')->where('fornecedor_cli', $cli)->count();
            $db->table('sup_fornecedores')->where('id', $f->id)->update(['nota_media' => $med, 'avaliacoes_qtd' => $q, 'updated_at' => now()]);
            $atencao = $q >= 3 && $med < (float) $cfg['nota_minima_atencao'];
            $this->registrar($empId, 'FORNECEDOR: AVALIADO', null, ['fornecedor' => $f->nome, 'ref' => $tipo . '#' . $ref, 'nota' => $nota, 'media' => $med, 'avaliacoes' => $q], $com ?: null, null, null, 'FORNECEDOR', (int) $f->id);
            return ['message' => 'Avaliação registrada: nota ' . number_format($nota, 2, ',', '.') . ' (média ' . number_format($med, 2, ',', '.') . ' em ' . $q . ' avaliação(ões)).' . ($atencao ? ' Atenção: média abaixo de ' . number_format((float) $cfg['nota_minima_atencao'], 1, ',', '.') . '.' : ''), 'nota' => $nota, 'media' => $med, 'atencao' => $atencao];
        });
    }

    // ------------------------------------------------------------------ consulta

    public function listar(int $empId): array
    {
        $db = $this->db(); $cfg = config('suprimentos');
        $fs = $db->table('sup_fornecedores')->orderBy('nome')->limit(500)->get();
        $av = $db->table('sup_forn_avaliacoes')->whereIn('fornecedor_cli', $fs->pluck('fornecedor_cli')->all() ?: [0])->orderByDesc('id')->get()->groupBy('fornecedor_cli');
        $ctr = $db->table('sup_contratos')->where('emp_id', $empId)->whereIn('situacao', ['ATIVO', 'ENCERRADO'])->get(['id', 'numero', 'fornecedor_cli'])->groupBy('fornecedor_cli');
        $ped = $db->table('sup_pedidos')->where('emp_id', $empId)->where('situacao', 'EMITIDO')->get(['id', 'numero', 'fornecedor_cli'])->groupBy('fornecedor_cli');
        foreach ($fs as $f) {
            $f->pendencias = $this->pendencias((int) $f->fornecedor_cli); $f->regular = !$f->pendencias;
            $f->documentos = $this->documentos((int) $f->fornecedor_cli);
            $f->avaliacoes = ($av[$f->fornecedor_cli] ?? collect())->values()->all();
            $f->atencao = (int) $f->avaliacoes_qtd >= 3 && $f->nota_media !== null && (float) $f->nota_media < (float) $cfg['nota_minima_atencao'];
            $jaAv = collect($f->avaliacoes);
            $f->avaliaveis = array_merge(
                ($ctr[$f->fornecedor_cli] ?? collect())->filter(function ($c) use ($jaAv) { return !$jaAv->where('ref_tipo', 'CONTRATO')->where('ref_id', $c->id)->count(); })->map(function ($c) { return ['tipo' => 'CONTRATO', 'id' => (int) $c->id, 'numero' => $c->numero]; })->values()->all(),
                ($ped[$f->fornecedor_cli] ?? collect())->filter(function ($p) use ($jaAv) { return !$jaAv->where('ref_tipo', 'PEDIDO')->where('ref_id', $p->id)->count(); })->map(function ($p) { return ['tipo' => 'PEDIDO', 'id' => (int) $p->id, 'numero' => $p->numero]; })->values()->all());
        }
        return $fs->all();
    }
}

<?php

namespace App\Services\Financeiro;

use App\Services\Terreno\TerrenoBase;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Financeiro: Conferência Financeira. Registra e aprova decisões sobre divergências do cadastro legado de recebíveis.
 *
 * Fluxo: PENDENTE → EM_ANALISE → PROPOSTA → EM_APROVACAO → APROVADA (e a devolução volta para EM_ANALISE).
 * Quem registra ou envia a proposta NÃO a aprova (vale para administradores também). Cada passo grava a trilha em
 * fin_conferencia_historico, na mesma transação InnoDB, com trava otimista (versao) e linha travada.
 *
 * ESTA ETAPA SÓ REGISTRA DECISÕES: escreve apenas nas tabelas fin_conferencia*. Contratos, parcelas, índices, cadastro de
 * clientes e fluxo são lidos para consulta e nunca alterados. Uma proposta aprovada NÃO aplica nenhuma correção.
 */
class FinConferenciaService extends TerrenoBase
{
    protected function exigir(string $acao): void
    {
        FinConferenciaPermissao::exigir($acao);
    }

    /* ------------------------------------------------------------------ consulta */

    public function lista(array $f = []): array
    {
        $this->exigir('fin_conf_ver');
        $db = $this->tabelas();
        $q = $db->table('fin_conferencias');
        if (!empty($f['situacao']) && isset(config('fin_conferencia.situacoes')[$f['situacao']])) { $q->where('situacao', $f['situacao']); }
        if (!empty($f['tipo']) && isset(config('fin_conferencia.tipos')[$f['tipo']])) { $q->where('tipo', $f['tipo']); }
        $busca = trim((string) ($f['q'] ?? ''));
        if ($busca !== '') {
            $l = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_substr($busca, 0, 60)) . '%';
            $q->where(function ($w) use ($l, $busca) {
                $w->where('titulo', 'like', $l)->orWhere('cliente', 'like', $l)->orWhere('unidade', 'like', $l);
                if (ctype_digit($busca)) { $w->orWhere('contrato_id', (int) $busca)->orWhere('reserva_id', (int) $busca)->orWhere('fluxo_n', (int) $busca); }
            });
        }
        $itens = $q->orderBy('tipo')->orderBy('contrato_id')->orderBy('id')->get()->map(function ($c) { return $this->linha($c); })->all();
        $por = $db->table('fin_conferencias')->selectRaw('situacao, count(*) as n')->groupBy('situacao')->pluck('n', 'situacao')->all();
        $kp = [];
        foreach (array_keys(config('fin_conferencia.situacoes')) as $s) { $kp[$s] = (int) ($por[$s] ?? 0); }
        return [
            'itens'      => $itens,
            'kpis'       => ['situacoes' => $kp, 'total' => array_sum($kp), 'diferenca' => round((float) $db->table('fin_conferencias')->where('tipo', 'CUB_COTACAO')->sum('diferenca'), 2)],
            'permissoes' => FinConferenciaPermissao::todas(),
            'usuario_id' => (int) Auth::id(),
        ];
    }

    public function detalhe(int $id): array
    {
        $this->exigir('fin_conf_ver');
        $db = $this->tabelas();
        $c = $db->table('fin_conferencias')->where('id', $id)->first();
        if (!$c) { throw new TerrenoException('Pendência não encontrada.', 404); }
        $resumo = json_decode((string) $c->resumo, true) ?: [];
        $docs = $db->table('fin_conferencia_documentos')->where('conferencia_id', $id)->orderBy('id')->get();
        return [
            'conferencia' => $this->linha($c, true),
            'resumo'      => $resumo,
            'parcelas'    => $db->table('fin_conferencia_parcelas')->where('conferencia_id', $id)->orderBy('vencimento')->orderBy('fluxo_n')->get()->map(function ($p) { return (array) $p; })->all(),
            'historico'   => $db->table('fin_conferencia_historico')->where('conferencia_id', $id)->orderBy('id')->get()->map(function ($h) {
                $a = (array) $h; $a['dados'] = $h->dados ? json_decode($h->dados, true) : null; return $a;
            })->all(),
            'documentos'  => $docs->map(function ($d) { return (array) $d; })->all(),
            'docs_pendentes' => $docs->where('situacao', 'PENDENTE')->count(),
            'legado'      => ['contrato' => $this->ler(function () use ($db, $c) { return $this->contratoLegado($db, $c); }),
                              'indices'  => $this->ler(function () use ($db, $resumo) { return $this->indicesLegado($db, $resumo); }),
                              'pagamentos' => $this->ler(function () use ($db, $c) { return $this->pagamentosLegado($db, $c); })],
            'opcoes'      => $this->opcoes($c, $resumo),
            'acoes'       => $this->acoesDe($c),
            'bloqueios'   => $this->bloqueiosDe($c),
            'permissoes'  => FinConferenciaPermissao::todas(),
            'usuario_id'  => (int) Auth::id(),
        ];
    }

    /* ------------------------------------------------------------------ fluxo de decisão */

    public function acao(int $id, string $acao, array $in): array
    {
        $perm = ['iniciar' => 'fin_conf_analisar', 'propor' => 'fin_conf_propor', 'submeter' => 'fin_conf_propor', 'aprovar' => 'fin_conf_aprovar', 'devolver' => 'fin_conf_aprovar'];
        if (!isset($perm[$acao])) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($perm[$acao]);
        $this->tabelas();
        return $this->tx(function () use ($id, $acao, $in) {
            $db = $this->db();
            $c = $db->table('fin_conferencias')->where('id', $id)->lockForUpdate()->first();
            if (!$c) { throw new TerrenoException('Pendência não encontrada.', 404); }
            if ((int) ($in['versao'] ?? 0) !== (int) $c->versao) {
                throw new TerrenoException('Esta pendência foi alterada por outra pessoa. Atualize a tela e tente novamente.', 409);
            }
            $r = $this->{'passo' . ucfirst($acao)}($db, $c, $in);
            return ['message' => $r];
        });
    }

    private function passoIniciar($db, $c, array $in): string
    {
        $this->exigirSituacao($c, ['PENDENTE'], 'Só uma pendência com situação "Pendente" pode entrar em análise.');
        $this->mudar($db, $c, ['situacao' => 'EM_ANALISE', 'analista_id' => Auth::id(), 'analista' => $this->usuario(), 'analise_em' => now()]);
        $this->hist($db, $c->id, 'FLUXO', 'Análise iniciada', 'PENDENTE', 'EM_ANALISE');
        return 'Análise iniciada.';
    }

    private function passoPropor($db, $c, array $in): string
    {
        $this->exigirSituacao($c, ['EM_ANALISE', 'PROPOSTA'], 'A proposta só pode ser registrada com a pendência em análise.');
        if ($c->situacao === 'PROPOSTA' && (int) $c->proposta_por_id !== (int) Auth::id()) {
            throw new TerrenoException('Só quem registrou a proposta pode alterá-la. Peça a devolução da análise se for outra pessoa.', 403);
        }
        $tipo = (string) ($in['correcao_tipo'] ?? '');
        $opcoes = config('fin_conferencia.correcoes')[$c->tipo] ?? [];
        if (!isset($opcoes[$tipo])) { throw new TerrenoException('Escolha a correção proposta.'); }
        $texto = trim((string) ($in['correcao_texto'] ?? ''));
        $min = (int) config('fin_conferencia.minimos.proposta');
        if (mb_strlen($texto) < $min) { throw new TerrenoException('Descreva a justificativa da proposta com ao menos ' . $min . ' caracteres.'); }
        $resumo = json_decode((string) $c->resumo, true) ?: [];
        $modo = $opcoes[$tipo]['valor'];
        $valor = null;
        if ($modo === 'obrigatorio') {
            $valor = $this->num($in['correcao_valor'] ?? null);
            if ($valor <= 0) { throw new TerrenoException('Informe o valor da correção proposta (maior que zero).'); }
            if ($c->tipo === 'CLIENTE_DIVERGENTE' && floor($valor) != $valor) { throw new TerrenoException('Informe o código do cliente (número inteiro).'); }
        } elseif ($modo === 'auto') {
            $valor = $resumo['valores_auto'][$tipo] ?? null;
        }
        $antes = ['correcao_tipo' => $c->correcao_tipo, 'correcao_valor' => $c->correcao_valor, 'correcao_texto' => $c->correcao_texto];
        $nova = ['correcao_tipo' => $tipo, 'correcao_valor' => $valor, 'correcao_texto' => $texto];
        $this->mudar($db, $c, $nova + [
            'situacao' => 'PROPOSTA', 'proposta_versao' => (int) $c->proposta_versao + 1,
            'proposta_por_id' => Auth::id(), 'proposta_por' => $this->usuario(), 'proposta_em' => now(),
            'submetida_por_id' => null, 'submetida_por' => null, 'submetida_em' => null,
        ]);
        $this->hist($db, $c->id, 'FLUXO', $c->situacao === 'PROPOSTA' ? 'Proposta alterada' : 'Proposta registrada', $c->situacao, 'PROPOSTA',
            $opcoes[$tipo]['rotulo'], $texto, ['antes' => $antes, 'depois' => $nova, 'proposta_versao' => (int) $c->proposta_versao + 1]);
        return 'Proposta registrada. Falta enviá-la para aprovação.';
    }

    private function passoSubmeter($db, $c, array $in): string
    {
        $this->exigirSituacao($c, ['PROPOSTA'], 'Só uma pendência com proposta registrada pode ser enviada para aprovação.');
        if ((int) $c->proposta_por_id !== (int) Auth::id()) {
            throw new TerrenoException('Só quem registrou a proposta pode enviá-la para aprovação.', 403);
        }
        if (!$c->correcao_tipo) { throw new TerrenoException('A proposta está incompleta.'); }
        $this->mudar($db, $c, ['situacao' => 'EM_APROVACAO', 'submetida_por_id' => Auth::id(), 'submetida_por' => $this->usuario(), 'submetida_em' => now()]);
        $this->hist($db, $c->id, 'FLUXO', 'Enviada para aprovação', 'PROPOSTA', 'EM_APROVACAO', null, null, ['proposta_versao' => (int) $c->proposta_versao]);
        return 'Proposta enviada para aprovação.';
    }

    private function passoAprovar($db, $c, array $in): string
    {
        $this->exigirSituacao($c, ['EM_APROVACAO'], 'Só uma pendência em aprovação pode ser aprovada.');
        $this->exigirOutraPessoa($c, 'aprovar');
        if ((int) ($in['proposta_versao'] ?? 0) !== (int) $c->proposta_versao) {
            throw new TerrenoException('A proposta mudou depois que você abriu a tela. Atualize e leia a proposta atual antes de aprovar.', 409);
        }
        $texto = trim((string) ($in['decisao_texto'] ?? ''));
        $min = (int) config('fin_conferencia.minimos.decisao');
        if (mb_strlen($texto) < $min) { throw new TerrenoException('Registre a justificativa da aprovação (ao menos ' . $min . ' caracteres).'); }
        $this->mudar($db, $c, ['situacao' => 'APROVADA', 'decisao_por_id' => Auth::id(), 'decisao_por' => $this->usuario(), 'decisao_em' => now(), 'decisao_texto' => $texto]);
        $this->hist($db, $c->id, 'FLUXO', 'Decisão aprovada', 'EM_APROVACAO', 'APROVADA', $this->rotuloProposta($c), $texto,
            ['proposta' => ['tipo' => $c->correcao_tipo, 'valor' => $c->correcao_valor, 'texto' => $c->correcao_texto, 'versao' => (int) $c->proposta_versao, 'por' => $c->proposta_por],
             'aplicada' => false]);
        return 'Decisão aprovada e registrada. Nenhuma correção foi aplicada ao sistema.';
    }

    private function passoDevolver($db, $c, array $in): string
    {
        $this->exigirSituacao($c, ['EM_APROVACAO'], 'Só uma pendência em aprovação pode ser devolvida.');
        $this->exigirOutraPessoa($c, 'devolver');
        $texto = trim((string) ($in['decisao_texto'] ?? ''));
        $min = (int) config('fin_conferencia.minimos.devolucao');
        if (mb_strlen($texto) < $min) { throw new TerrenoException('Informe o motivo da devolução (ao menos ' . $min . ' caracteres).'); }
        $this->mudar($db, $c, ['situacao' => 'EM_ANALISE', 'submetida_por_id' => null, 'submetida_por' => null, 'submetida_em' => null]);
        $this->hist($db, $c->id, 'FLUXO', 'Proposta devolvida para análise', 'EM_APROVACAO', 'EM_ANALISE', $this->rotuloProposta($c), $texto,
            ['proposta' => ['tipo' => $c->correcao_tipo, 'valor' => $c->correcao_valor, 'texto' => $c->correcao_texto, 'versao' => (int) $c->proposta_versao, 'por' => $c->proposta_por]]);
        return 'Proposta devolvida para análise.';
    }

    /** Situação do documento do checklist. Não muda a situação da pendência. */
    public function documento(int $id, int $docId, array $in): array
    {
        $this->exigir('fin_conf_analisar');
        $this->tabelas();
        return $this->tx(function () use ($id, $docId, $in) {
            $db = $this->db();
            $c = $db->table('fin_conferencias')->where('id', $id)->lockForUpdate()->first();
            if (!$c) { throw new TerrenoException('Pendência não encontrada.', 404); }
            $this->exigirSituacao($c, ['PENDENTE', 'EM_ANALISE', 'PROPOSTA', 'EM_APROVACAO'], 'A pendência já foi aprovada: os documentos não podem mais ser alterados.');
            $d = $db->table('fin_conferencia_documentos')->where('id', $docId)->where('conferencia_id', $id)->first();
            if (!$d) { throw new TerrenoException('Documento não encontrado.', 404); }
            $sit = (string) ($in['situacao'] ?? '');
            if (!isset(config('fin_conferencia.situacoes_documento')[$sit])) { throw new TerrenoException('Situação do documento inválida.'); }
            $ref = $this->txt($in['referencia'] ?? '', 200);
            $obs = $this->txt($in['observacao'] ?? '', 500);
            if ($sit === 'RECEBIDO' && ($ref === null || $ref === '')) { throw new TerrenoException('Informe a referência do documento recebido (número, pasta ou onde está arquivado).'); }
            $novo = ['situacao' => $sit, 'referencia' => $ref, 'observacao' => $obs];
            if ($d->situacao === $sit && (string) $d->referencia === (string) $ref && (string) $d->observacao === (string) $obs) { return ['message' => 'Nada mudou neste documento.']; }
            $db->table('fin_conferencia_documentos')->where('id', $docId)->update($novo + ['responsavel_id' => Auth::id(), 'responsavel' => $this->usuario(), 'atualizado_em' => now()]);
            $this->hist($db, $id, 'DOCUMENTO', 'Documento: ' . config('fin_conferencia.situacoes_documento')[$sit], null, null, $d->descricao, null,
                ['antes' => ['situacao' => $d->situacao, 'referencia' => $d->referencia, 'observacao' => $d->observacao], 'depois' => $novo]);
            return ['message' => 'Documento atualizado.'];
        });
    }

    /* ------------------------------------------------------------------ regras */

    /** Ações que o usuário atual pode fazer agora nesta pendência. */
    public function acoesDe($c): array
    {
        $u = (int) Auth::id();
        $s = $c->situacao;
        $a = [];
        if ($s === 'PENDENTE' && FinConferenciaPermissao::pode('fin_conf_analisar')) { $a[] = 'iniciar'; }
        if (in_array($s, ['EM_ANALISE', 'PROPOSTA'], true) && FinConferenciaPermissao::pode('fin_conf_propor') && ($s === 'EM_ANALISE' || (int) $c->proposta_por_id === $u)) { $a[] = 'propor'; }
        if ($s === 'PROPOSTA' && FinConferenciaPermissao::pode('fin_conf_propor') && (int) $c->proposta_por_id === $u) { $a[] = 'submeter'; }
        if ($s === 'EM_APROVACAO' && FinConferenciaPermissao::pode('fin_conf_aprovar') && !$this->mesmaPessoa($c)) { $a[] = 'aprovar'; $a[] = 'devolver'; }
        if ($s !== 'APROVADA' && FinConferenciaPermissao::pode('fin_conf_analisar')) { $a[] = 'documento'; }
        return $a;
    }

    /** Por que uma ação que o usuário esperaria não está disponível (para a tela explicar). */
    private function bloqueiosDe($c): array
    {
        $b = [];
        if ($c->situacao === 'EM_APROVACAO' && FinConferenciaPermissao::pode('fin_conf_aprovar') && $this->mesmaPessoa($c)) {
            $b[] = 'Você registrou ou enviou esta proposta, então outra pessoa com permissão de aprovação precisa decidir.';
        }
        if ($c->situacao === 'PROPOSTA' && FinConferenciaPermissao::pode('fin_conf_propor') && (int) $c->proposta_por_id !== (int) Auth::id()) {
            $b[] = 'A proposta foi registrada por ' . ($c->proposta_por ?: 'outra pessoa') . ': só ela pode alterá-la ou enviá-la para aprovação.';
        }
        return $b;
    }

    /**
     * Quem registrou, alterou ou enviou QUALQUER proposta desta pendência (a atual ou uma já devolvida) não decide sobre ela.
     * Vale também para administradores: o histórico, não só a proposta atual, define o conflito.
     */
    private function mesmaPessoa($c): bool
    {
        $u = (int) Auth::id();
        if ($u === (int) $c->proposta_por_id || $u === (int) $c->submetida_por_id) {
            return true;
        }
        return $this->db()->table('fin_conferencia_historico')->where('conferencia_id', $c->id)->where('categoria', 'FLUXO')
            ->whereIn('acao', ['Proposta registrada', 'Proposta alterada', 'Enviada para aprovação'])->where('usuario_id', $u)->exists();
    }

    private function exigirOutraPessoa($c, string $verbo): void
    {
        if ($this->mesmaPessoa($c)) {
            throw new TerrenoException('Quem registrou ou enviou uma proposta desta pendência não pode ' . $verbo . ' a decisão. Peça a outra pessoa com permissão de aprovação.', 403);
        }
    }

    private function exigirSituacao($c, array $ok, string $msg): void
    {
        if (!in_array($c->situacao, $ok, true)) { throw new TerrenoException($msg); }
    }

    /* ------------------------------------------------------------------ apoio */

    private function mudar($db, $c, array $campos): void
    {
        $n = $db->table('fin_conferencias')->where('id', $c->id)->where('versao', $c->versao)
            ->update($campos + ['versao' => (int) $c->versao + 1, 'updated_at' => now()]);
        if ($n !== 1) { throw new TerrenoException('Esta pendência foi alterada por outra pessoa. Atualize a tela e tente novamente.', 409); }
    }

    private function hist($db, int $cid, string $cat, string $acao, ?string $de = null, ?string $para = null, ?string $detalhe = null, ?string $just = null, $dados = null): void
    {
        $db->table('fin_conferencia_historico')->insert([
            'conferencia_id' => $cid, 'categoria' => $cat, 'acao' => mb_substr($acao, 0, 80), 'ocorrido_em' => now(),
            'de_situacao' => $de, 'para_situacao' => $para, 'detalhe' => $detalhe, 'justificativa' => $just,
            'dados' => $dados === null ? null : json_encode($dados, JSON_UNESCAPED_UNICODE),
            'usuario_id' => Auth::id(), 'usuario' => $this->usuario(), 'ip' => request()->ip(), 'created_at' => now(),
        ]);
    }

    private function rotuloProposta($c): ?string
    {
        return (config('fin_conferencia.correcoes')[$c->tipo][$c->correcao_tipo]['rotulo'] ?? null);
    }

    private function opcoes($c, array $resumo): array
    {
        $r = [];
        foreach ((config('fin_conferencia.correcoes')[$c->tipo] ?? []) as $cod => $o) {
            $r[] = ['codigo' => $cod, 'rotulo' => $o['rotulo'], 'valor' => $o['valor'], 'auto' => $o['valor'] === 'auto' ? ($resumo['valores_auto'][$cod] ?? null) : null];
        }
        return $r;
    }

    private function linha($c, bool $completa = false): array
    {
        $s = config('fin_conferencia.situacoes');
        $a = [
            'id' => (int) $c->id, 'chave' => $c->chave, 'tipo' => $c->tipo, 'tipo_nome' => config('fin_conferencia.tipos')[$c->tipo] ?? $c->tipo, 'titulo' => $c->titulo,
            'contrato_id' => $c->contrato_id, 'reserva_id' => $c->reserva_id, 'fluxo_n' => $c->fluxo_n, 'cli_cod' => $c->cli_cod, 'cliente' => $c->cliente, 'unidade' => $c->unidade,
            'empreendimento' => $c->empreendimento, 'parcelas_afetadas' => (int) $c->parcelas_afetadas, 'valor_afetado' => (float) $c->valor_afetado,
            'diferenca_base' => (float) $c->diferenca_base, 'diferenca' => (float) $c->diferenca, 'situacao' => $c->situacao, 'situacao_nome' => $s[$c->situacao] ?? $c->situacao,
            'versao' => (int) $c->versao, 'proposta_por' => $c->proposta_por, 'proposta_versao' => (int) $c->proposta_versao,
        ];
        if ($completa) {
            foreach (['analista_id', 'analista', 'analise_em', 'correcao_tipo', 'correcao_valor', 'correcao_texto', 'proposta_por_id', 'proposta_em', 'submetida_por_id', 'submetida_por', 'submetida_em',
                      'decisao_por_id', 'decisao_por', 'decisao_em', 'decisao_texto', 'importado_em', 'importado_por'] as $k) { $a[$k] = $c->$k; }
            $a['correcao_rotulo'] = $this->rotuloProposta($c);
        }
        return $a;
    }

    private function tabelas()
    {
        $db = $this->db();
        if (!Schema::connection($db->getName())->hasTable('fin_conferencias')) {
            throw new TerrenoException('A Conferência Financeira ainda não está disponível nesta empresa.', 404);
        }
        return $db;
    }

    /** Leitura do cadastro legado para consulta: nunca derruba a tela se a tabela não existir. */
    private function ler(callable $f)
    {
        try {
            return $f();
        } catch (\Throwable $e) {
            return ['indisponivel' => true];
        }
    }

    private function nomeCliente($db, $cod): ?string
    {
        if (!$cod) { return null; }
        $c = $db->table('cli')->where('Cod', $cod)->first(['Razao', 'Nome']);
        if (!$c) { return null; }
        $n = trim((string) $c->Razao);
        return $n !== '' ? $n : (trim((string) $c->Nome) ?: null);
    }

    private function contratoLegado($db, $c): array
    {
        $r = [];
        $ct = $c->contrato_id ? $db->table('rec_contratos')->where('id', $c->contrato_id)->first() : null;
        if ($ct) {
            $r['contrato'] = (array) $ct; $r['contrato']['cliente'] = $this->nomeCliente($db, $ct->cod_cli);
            $moedas = $db->table('moedas')->whereIn('id', array_filter([$ct->moeda_id, $ct->entrega_moeda_id]))->get(['id', 'moeda', 'defasagem']);
            $r['moedas'] = $moedas->map(function ($m) { return (array) $m; })->all();
        }
        $rid = $c->reserva_id ?: ($ct->id_reserva ?? null);
        $rs = $rid ? $db->table('reservas')->where('Id', $rid)->first(['Id', 'no_apto', 'Desc_apto', 'no_vagas_garagem', 'vl_negociado', 'cubs', 'Status', 'cod_cli', 'data_base', 'valor_cotacao', 'entrega_data']) : null;
        if ($rs) { $r['reserva'] = (array) $rs; $r['reserva']['cliente'] = $this->nomeCliente($db, $rs->cod_cli); }
        return $r;
    }

    private function indicesLegado($db, array $resumo): array
    {
        $meses = array_values(array_unique(array_filter((array) ($resumo['meses_cub'] ?? []))));
        if (!$meses) { return ['cub' => []]; }
        $anos = array_map(function ($m) { return (int) substr($m, 0, 4); }, $meses);
        $linhas = $db->table('cub')->whereBetween('ano', [min($anos), max($anos)])->get(['ano', 'mes', 'valor_cub']);
        $v = [];
        foreach ($linhas as $l) { $v[sprintf('%04d-%02d', $l->ano, $l->mes)] = (float) $l->valor_cub; }
        $r = [];
        foreach ($meses as $m) { $r[] = ['mes' => $m, 'valor' => $v[$m] ?? null]; }
        return ['cub' => $r];
    }

    private function pagamentosLegado($db, $c): array
    {
        $rid = $c->reserva_id;
        if (!$rid) { return ['recebimentos' => [], 'itens' => []]; }
        $rec = $db->table('rec_recebimentos')->where('id_reserva', $rid)->orderBy('created_at')->get(['id', 'data', 'valor_recebido', 'credito_usado', 'multa', 'juros', 'usuario', 'created_at', 'estornado_em']);
        $itens = $rec->isEmpty() ? collect() : $db->table('rec_recebimento_itens')->whereIn('recebimento_id', $rec->pluck('id')->all())->orderBy('id')->limit(300)->get(['id', 'recebimento_id', 'fluxo_n', 'criado', 'corrigido', 'multa', 'juros', 'pago']);
        return ['recebimentos' => $rec->map(function ($x) { return (array) $x; })->all(), 'itens' => $itens->map(function ($x) { return (array) $x; })->all()];
    }
}

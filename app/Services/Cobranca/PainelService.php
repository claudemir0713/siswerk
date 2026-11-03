<?php

namespace App\Services\Cobranca;

use App\Models\Cobranca\EventoCobranca;
use App\Models\Cobranca\PendenciaCobranca;
use App\Models\Cobranca\RetornoCobranca;
use App\Models\Cobranca\TituloCobranca;

/** Leituras das abas do painel (visão geral, boletos, pendências, liquidações, auditoria). Só consulta; formato igual ao do JS da tela. */
class PainelService
{
    /** Situações da tela (o JS usa 'pendente_envio' para o que ainda não foi aceito pelo banco). */
    public const STATUS = ['rascunho' => 'Pendente de envio', 'enviando' => 'Enviando', 'processando' => 'Processando', 'simulado' => 'Simulação', 'indefinido' => 'Sem resposta',
        'registrado' => 'Registrado', 'liquidando' => 'Liquidando', 'liquidado' => 'Liquidado', 'cancelado' => 'Cancelado', 'erro' => 'Recusado'];

    public const TIPOS = ['valor_divergente' => 'Valor divergente', 'pagamento_parcial' => 'Pagamento parcial', 'titulo_baixado' => 'Título já baixado', 'vinculo_ausente' => 'Sem vínculo financeiro',
        'cancelado_pago' => 'Boleto cancelado e pago', 'dados_incompletos' => 'Dados do pagamento incompletos', 'baixa_manual' => 'Baixa manual exigida', 'baixa_falhou' => 'Baixa não realizada'];

    private const MESES = ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    public function __construct(private FabricaProvedores $fabrica)
    {
    }

    private function rotulo(?string $p): string
    {
        return FabricaProvedores::PROVEDORES[$p ?? ''] ?? false ? $this->fabrica->para((string) $p)->rotulo() : (string) $p;
    }

    /** O JS espera o status da tela; "registrado" vencido aparece como "vencido". */
    private function t(TituloCobranca $t, bool $detalhe = false): array
    {
        $venc = $t->data_vencimento->toDateString();
        $vencido = $t->status === 'registrado' && $venc < now()->toDateString();
        $st = $t->status === 'rascunho' ? 'pendente_envio' : $t->status;
        $regras = (array) $t->regras;
        $r = [
            'id' => $t->id, 'provedor' => $t->provedor, 'provedor_rotulo' => $this->rotulo($t->provedor), 'fluxo_n' => $t->fluxo_n, 'config_id' => $t->config_id,
            'cliente' => $t->cliente_nome, 'documento' => $t->documento_pagador, 'seu_numero' => $t->seu_numero, 'nosso_numero' => $t->nosso_numero ?: '', 'codigo_externo' => $t->codigo_externo,
            'emissao' => $t->data_emissao->toDateString(), 'vencimento' => $venc, 'valor' => (float) $t->valor, 'valor_pago' => $t->valor_pago, 'data_pagamento' => $t->data_pagamento?->toDateString(),
            'status' => $vencido ? 'vencido' : $st, 'status_rotulo' => $vencido ? 'Vencido' : (self::STATUS[$t->status] ?? $t->status), 'status_banco' => $t->status_banco ?: $t->mensagem,
            'linha_digitavel' => $t->linha_digitavel, 'pix_copia_cola' => $t->pix_copia_cola, 'tentativas' => $t->tentativas, 'excluivel' => $t->excluivel(),
        ];
        if ($detalhe) {
            $m = (float) ($regras['multa']['percentual'] ?? 0);
            $j = (float) ($regras['juros']['percentual'] ?? 0);
            $r += ['regras' => ['multa' => $m > 0 ? ['percentual' => $m, 'dias' => 1] : null, 'juros' => $j > 0 ? ['percentual' => $j, 'dias' => 1] : null, 'desconto' => null, 'abatimento' => 0],
                'pagador' => $regras['pagador'] ?? [], 'registrado_em' => $t->registrado_em?->format('d/m/Y H:i'), 'cancelado_em' => $t->cancelado_em?->format('d/m/Y H:i')];
        }

        return $r;
    }

    private function e(EventoCobranca $e): array
    {
        return ['id' => $e->id, 'provedor' => $e->provedor, 'quando' => $e->created_at?->format('d/m/Y H:i:s'), 'operacao' => $e->operacao, 'origem' => $e->origem, 'titulo_id' => $e->titulo_id,
            'usuario' => $e->user_nome, 'resultado' => $e->resultado, 'http' => $e->http_status, 'codigo' => null, 'mensagem' => $e->mensagem, 'identificador' => $e->identificador, 'tentativa' => null];
    }

    public function resumo(): array
    {
        $hoje = now()->toDateString();
        $ini = now()->startOfMonth()->toDateString();
        $abertos = TituloCobranca::where('status', 'registrado');
        $liq = TituloCobranca::where('status', 'liquidado')->where('data_pagamento', '>=', $ini);
        $venc = TituloCobranca::where('status', 'registrado')->where('data_vencimento', '<', $hoje);

        $meses = [];
        for ($i = 5; $i >= 0; $i--) {
            $d = now()->startOfMonth()->subMonths($i);
            $meses[$d->format('Y-m')] = ['rotulo' => self::MESES[(int) $d->format('n')], 'valor' => 0.0];
        }
        foreach (TituloCobranca::where('status', 'liquidado')->where('data_pagamento', '>=', now()->startOfMonth()->subMonths(5)->toDateString())->get(['data_pagamento', 'valor_pago']) as $x) {
            $k = $x->data_pagamento->format('Y-m');
            if (isset($meses[$k])) {
                $meses[$k]['valor'] += (float) $x->valor_pago;
            }
        }

        return [
            'kpis' => [
                'aberto' => ['valor' => round((float) $abertos->sum('valor'), 2), 'qtd' => (clone $abertos)->count()],
                'liquidado_mes' => ['valor' => round((float) $liq->sum('valor_pago'), 2), 'qtd' => (clone $liq)->count()],
                'vencidos' => ['valor' => round((float) $venc->sum('valor'), 2), 'qtd' => (clone $venc)->count()],
                'pendencias' => PendenciaCobranca::where('status', 'aberta')->count(),
                'pendentes_envio' => TituloCobranca::whereIn('status', ['rascunho', 'indefinido'])->count(),
            ],
            'meses' => array_values($meses),
            'atividade' => EventoCobranca::orderByDesc('id')->limit(6)->get()->map(fn ($e) => $this->e($e))->all(),
            'proximos' => TituloCobranca::where('status', 'registrado')->where('data_vencimento', '>=', $hoje)->orderBy('data_vencimento')->limit(6)->get()->map(fn ($t) => $this->t($t))->all(),
        ];
    }

    public function boletos(array $f): array
    {
        $q = TituloCobranca::query()->orderByDesc('id');
        if (! empty($f['provedor'])) {
            $q->where('provedor', $f['provedor']);
        }
        if (! empty($f['status'])) {
            match ($f['status']) {
                'vencido' => $q->where('status', 'registrado')->where('data_vencimento', '<', now()->toDateString()),
                'pendente' => $q->whereIn('status', ['rascunho', 'indefinido', 'enviando']),
                default => $q->where('status', $f['status']),
            };
        }
        if (! empty($f['de'])) {
            $q->where('data_vencimento', '>=', $f['de']);
        }
        if (! empty($f['ate'])) {
            $q->where('data_vencimento', '<=', $f['ate']);
        }
        if (! empty($f['q'])) {
            $s = trim($f['q']);
            $q->where(fn ($w) => $w->where('cliente_nome', 'like', "%{$s}%")->orWhere('nosso_numero', 'like', '%'.ltrim($s, '0')."%")->orWhere('seu_numero', 'like', "%{$s}%")->orWhere('fluxo_n', (int) $s));
        }

        return ['total' => (clone $q)->count(), 'itens' => $q->limit(200)->get()->map(fn ($t) => $this->t($t))->all()];
    }

    public function boleto(int $id): array
    {
        $t = TituloCobranca::findOrFail($id);

        return $this->t($t, true) + ['excluivel' => $t->excluivel(), 'eventos' => EventoCobranca::where('titulo_id', $id)->orderByDesc('id')->limit(30)->get()->map(fn ($e) => $this->e($e))->all()];
    }

    public function pendencias(array $f): array
    {
        $q = PendenciaCobranca::query()->orderByRaw("status = 'aberta' DESC")->orderByDesc('id');
        if (($f['status'] ?? 'aberta') !== 'todas') {
            $q->where('status', $f['status'] ?? 'aberta');
        }
        foreach (['tipo', 'provedor'] as $k) {
            if (! empty($f[$k])) {
                $q->where($k, $f[$k]);
            }
        }
        if (! empty($f['q'])) {
            $q->where('motivo', 'like', '%'.$f['q'].'%');
        }
        $itens = $q->limit(200)->get();
        $tits = TituloCobranca::whereIn('id', $itens->pluck('titulo_id')->filter())->get()->keyBy('id');

        return ['abertas' => PendenciaCobranca::where('status', 'aberta')->count(), 'itens' => $itens->map(function ($p) use ($tits) {
            $t = $tits[$p->titulo_id] ?? null;

            return ['id' => $p->id, 'provedor' => $p->provedor, 'tipo' => $p->tipo, 'tipo_rotulo' => self::TIPOS[$p->tipo] ?? $p->tipo, 'motivo' => $p->motivo, 'status' => $p->status,
                'cliente' => $t?->cliente_nome, 'titulo' => $t ? 'Título '.$t->fluxo_n : null, 'nosso_numero' => $t?->nosso_numero ?: $t?->codigo_externo, 'valor_banco' => $p->valor_banco,
                'valor_financeiro' => $p->valor_financeiro, 'diferenca' => $p->valor_banco !== null && $p->valor_financeiro !== null ? round($p->valor_banco - $p->valor_financeiro, 2) : null,
                'data_pagamento' => $p->data_pagamento?->toDateString(), 'criada_em' => $p->created_at?->format('d/m/Y H:i'), 'historico' => []];
        })->all()];
    }

    public function liquidacoes(array $f): array
    {
        $q = RetornoCobranca::query()->orderByDesc('id');
        if (! empty($f['provedor'])) {
            $q->where('provedor', $f['provedor']);
        }
        if (! empty($f['status'])) {
            $q->where('status', $f['status']);
        }
        $itens = $q->limit(200)->get();
        $tits = TituloCobranca::whereIn('id', $itens->pluck('titulo_id')->filter())->get()->keyBy('id');
        if (! empty($f['q'])) {
            $s = ltrim($f['q'], '0');
            $itens = $itens->filter(fn ($w) => str_contains((string) ($tits[$w->titulo_id]->nosso_numero ?? ''), $s) || str_contains((string) $w->codigo_externo, $s))->values();
        }
        $dia = RetornoCobranca::whereDate('recebido_em', now()->toDateString());

        return [
            'kpis' => [
                'hoje' => ['valor' => round((float) (clone $dia)->sum('valor_pago'), 2), 'qtd' => (clone $dia)->count()],
                'baixados' => ['valor' => round((float) (clone $dia)->where('status', 'processado')->sum('valor_pago'), 2), 'qtd' => (clone $dia)->where('status', 'processado')->count()],
                'pendentes' => ['valor' => round((float) RetornoCobranca::where('status', 'pendente')->sum('valor_pago'), 2), 'qtd' => RetornoCobranca::where('status', 'pendente')->count()],
            ],
            'itens' => $itens->map(fn ($w) => ['id' => $w->id, 'provedor' => $w->provedor, 'recebido_em' => $w->recebido_em?->format('Y-m-d H:i'), 'data_pagamento' => $w->data_pagamento?->toDateString(),
                'cliente' => $tits[$w->titulo_id]->cliente_nome ?? null, 'titulo' => isset($tits[$w->titulo_id]) ? 'Título '.$tits[$w->titulo_id]->fluxo_n : null,
                'nosso_numero' => ($tits[$w->titulo_id]->nosso_numero ?? null) ?: $w->codigo_externo, 'valor' => $w->valor_pago, 'origem' => $w->origem, 'status' => $w->status, 'mensagem' => $w->mensagem])->all(),
        ];
    }

    public function auditoria(array $f): array
    {
        $q = EventoCobranca::query()->orderByDesc('id');
        foreach (['operacao', 'resultado', 'origem', 'provedor'] as $k) {
            if (! empty($f[$k])) {
                $q->where($k, $f[$k]);
            }
        }
        if (! empty($f['data'])) {
            $q->whereDate('created_at', $f['data']);
        }
        if (! empty($f['q'])) {
            $s = trim($f['q']);
            $q->where(fn ($w) => $w->where('mensagem', 'like', "%{$s}%")->orWhere('user_nome', 'like', "%{$s}%")->orWhere('identificador', 'like', "%{$s}%")->orWhere('titulo_id', (int) $s));
        }

        return ['itens' => $q->limit(300)->get()->map(fn ($e) => $this->e($e))->all()];
    }

    public function evento(int $id): array
    {
        $e = EventoCobranca::findOrFail($id);

        return $this->e($e) + ['requisicao' => json_decode((string) $e->requisicao, true) ?? $e->requisicao, 'resposta' => json_decode((string) $e->resposta, true) ?? $e->resposta, 'endpoint' => $e->endpoint, 'metodo' => $e->metodo];
    }
}

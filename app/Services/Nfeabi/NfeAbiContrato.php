<?php

namespace App\Services\Nfeabi;

/**
 * NF-e ABI a partir do contrato do Comercial (com_contratos). Monta, com os dados do contrato, os mesmos objetos que a
 * emissão pela unidade legada usa em NfeAbiService::montar(): "unidade" (empreendimento, preço, instrumento, data) e
 * "registro" (o imóvel da nota). Compradores = partes COMPRADOR do contrato (cli_cod gravado na ativação); parcelas =
 * parcelas do contrato. O que o contrato não tem (tipo do imóvel, matrícula, CIB...) fica em nfeabi_contratos.
 */
class NfeAbiContrato
{
    // tipo de parcela do Comercial => tipo da NF-e ABI (o reforço e a permuta vão com observação)
    private const TIPOS = ['SINAL' => 'Sinal', 'ENTRADA' => 'Entrada', 'CHAVES' => 'Chaves/entrega', 'FINANCIAMENTO' => 'Saldo residual'];

    public const USOS = ['RESIDENCIAL' => 'Residencial', 'COMERCIAL' => 'Comercial'];

    public const TIPOS_IMOVEL = ['Apartamento', 'Casa', 'Sala', 'Lote', 'Garagem', 'Box'];

    public function __construct(private NfeAbiService $nfe)
    {
    }

    /** As notas de contrato só existem depois da migration 2026_12_30_100000 (cada base roda a sua). */
    public function disponivel(): bool
    {
        static $tem = [];
        $db = $this->nfe->db();

        return $tem[$db->getName()] ??= $db->getSchemaBuilder()->hasColumn('nfeabi_notas', 'contrato_id')
            && $db->getSchemaBuilder()->hasTable('nfeabi_contratos');
    }

    /**
     * Contrato, empreendimento, dados fiscais gravados e os objetos para montar().
     *
     * @return array{contrato:object, emp:object, fiscal:?object, unidade:object, registro:object, clientes:int[], complementos:array}
     */
    public function carregar(int $cid): array
    {
        $db = $this->nfe->db();
        $c = $db->table('com_contratos as c')->join('emp_unidades as u', 'u.id', '=', 'c.unidade_id')
            ->leftJoin('emp_tipologias as t', 't.id', '=', 'u.tipologia_id')
            ->where('c.id', $cid)->first(['c.*', 'u.numero as unidade_numero', 't.descricao as tipologia']);
        abort_unless($c, 404, 'Contrato não encontrado.');
        $emp = $db->table('emp_empreendimentos')->where('id', $c->emp_id)->first();
        $f = $db->table('nfeabi_contratos')->where('contrato_id', $cid)->first();

        // data do contrato: a última assinatura registrada; sem ela, o dia da ativação
        $assinado = $db->table('com_contrato_assinaturas')->where('contrato_id', $cid)->where('situacao', 'ASSINADO')->max('assinado_em');
        $data = $f->dt_contrato ?? null ?: ($assinado ? substr((string) $assinado, 0, 10) : ($c->ativado_em ? substr((string) $c->ativado_em, 0, 10) : null));

        $unidade = (object) [
            'Id' => null, 'contrato_id' => (int) $c->id, 'origem_contrato' => true,
            'centro_custo' => (int) ($emp->ca_cod ?? 0), 'no_apto' => $c->unidade_numero, 'vl_negociado' => (float) $c->preco,
            'uso_imovel' => $f->uso_imovel ?? null ?: self::usoPadrao($emp),
            'dt_contrato' => $data, 'data_da_unidade' => false,
            'tp_instrumento' => $f->tp_instrumento ?? null ?: '01', 'det_operacao' => $f->det_operacao ?? null ?: '01',
            'redutor_ajuste' => $f->redutor_ajuste ?? null, 'redutor_social' => $f->redutor_social ?? null,
        ];
        $registro = (object) [
            'id' => 0, 'descricao' => $f->tipo_imovel ?? null ?: self::tipoPadrao((string) $c->tipologia),
            'matricula' => $f->matricula ?? '', 'inscricao_imobiliaria' => $f->inscricao_imobiliaria ?? '', 'cib' => $f->cib ?? '',
            'valor' => (float) $c->preco,
        ];
        $clientes = $db->table('com_contrato_partes')->where('contrato_id', $cid)->where('papel', 'COMPRADOR')
            ->whereNotNull('cli_cod')->orderBy('id')->pluck('cli_cod')->map(fn ($x) => (int) $x)->all();
        $ids = $c->complementos_ids ? (array) json_decode($c->complementos_ids, true) : [];
        $complementos = $ids ? $db->table('com_complementos')->whereIn('id', $ids)->pluck('codigo')->all() : [];

        return ['contrato' => $c, 'emp' => $emp, 'fiscal' => $f, 'unidade' => $unidade, 'registro' => $registro, 'clientes' => $clientes, 'complementos' => $complementos];
    }

    /** Pagamento previsto, contado das parcelas do contrato (sem as substituídas por renegociação: vale o contrato assinado). */
    public function parcelas(int $cid): array
    {
        $grupos = [];
        foreach ($this->nfe->db()->table('com_contrato_parcelas')->where('contrato_id', $cid)->orderBy('ordem')->get(['tipo', 'vencimento']) as $p) {
            $grupos[$p->tipo][] = (object) ['DataVenc' => $p->vencimento];
        }
        $linhas = [];
        foreach ($grupos as $tipo => $lista) {
            [$t, $obs] = match ($tipo) {
                'MENSAL' => ['Mensal', ''],
                'REFORCO' => [self::periodicidade($lista), 'Reforço'],
                'PERMUTA' => ['Isolada', 'Permuta (pagamento com bem)'],
                'FINANCIAMENTO' => ['Saldo residual', 'Financiamento'],
                default => [self::TIPOS[$tipo] ?? 'Isolada', ''],
            };
            $linhas[] = ['tipo' => $t, 'quantidade' => count($lista), 'observacao' => $obs];
        }

        return $linhas ?: [['tipo' => '', 'quantidade' => '', 'observacao' => '']];
    }

    /** Avisos próprios da venda pelo contrato (somam-se aos de montar()). */
    public function avisos(array $dados): array
    {
        $a = [];
        if ((float) $dados['contrato']->permuta_valor > 0) {
            $a[] = 'Contrato com permuta (R$ '.number_format((float) $dados['contrato']->permuta_valor, 2, ',', '.').'): a nota sai como compra e venda, com a permuta entre as parcelas. Confirme com o contador.';
        }
        if ($dados['complementos']) {
            $a[] = 'Vagas/depósitos no contrato ('.implode(', ', $dados['complementos']).'): vão na mesma nota. Se tiverem matrícula própria, o manual pede uma nota por matrícula.';
        }

        return $a;
    }

    /** Situação da nota de cada contrato, para a lista de contratos: [contrato_id => {id, situacao, numero, serie}]. */
    public function situacoes(array $ids): array
    {
        if (! $ids || ! $this->disponivel()) return [];
        $r = [];
        $notas = $this->nfe->db()->table('nfeabi_notas')->whereIn('contrato_id', $ids)->where('ambiente', $this->nfe->config()->ambiente)
            ->orderByRaw("situacao = 'CANCELADA'")->orderByDesc('id')->get(['id', 'contrato_id', 'situacao', 'serie', 'numero']);
        foreach ($notas as $n) {
            $r[(int) $n->contrato_id] ??= ['id' => (int) $n->id, 'situacao' => $n->situacao, 'serie' => (int) $n->serie, 'numero' => (int) $n->numero];
        }

        return $r;
    }

    private static function usoPadrao(?object $emp): string
    {
        return preg_match('/comercial|corporativ|sala|loja/i', (string) ($emp->tipo ?? '')) ? 'COMERCIAL' : 'RESIDENCIAL';
    }

    private static function tipoPadrao(string $tipologia): string
    {
        return match (true) {
            (bool) preg_match('/casa|sobrado/i', $tipologia) => 'Casa',
            (bool) preg_match('/sala|loja/i', $tipologia) => 'Sala',
            (bool) preg_match('/lote|terreno/i', $tipologia) => 'Lote',
            default => 'Apartamento',
        };
    }

    /** Tipo da parcela pelo intervalo (em meses) mais comum entre os vencimentos. */
    private static function periodicidade(array $titulos): string
    {
        $intervalos = [];
        for ($i = 1; $i < count($titulos); $i++) {
            [$a, $b] = [strtotime((string) $titulos[$i - 1]->DataVenc), strtotime((string) $titulos[$i]->DataVenc)];
            $meses = (int) round(($b - $a) / 2629800);
            if ($meses > 0) $intervalos[] = $meses;
        }
        if (! $intervalos) return 'Isolada';
        $vezes = array_count_values($intervalos);
        arsort($vezes);

        return [1 => 'Mensal', 2 => 'Bimestral', 3 => 'Trimestral', 4 => 'Quadrimestral', 6 => 'Semestral', 12 => 'Anual'][array_key_first($vezes)] ?? 'Isolada';
    }
}

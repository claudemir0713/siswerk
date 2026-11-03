<?php

namespace App\Services\BotCompras;

/**
 * Parte comum as IAs: as instrucoes, o formato JSON exigido da resposta e a
 * limpeza do que volta. Cada IA so implementa a chamada (gerarJson).
 *
 * As instrucoes e as listas de obras e unidades vao no "system", que quase nao
 * muda e pode ficar em cache; a data de hoje e a mensagem vao na parte do
 * usuario.
 */
abstract class ExtratorBase implements Extrator
{
    const INTENCOES = ['pedido', 'confirmar', 'cancelar', 'status', 'outro'];

    const DIAS = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];

    const INSTRUCOES = <<<'TXT'
Você lê mensagens de pedido de compra de materiais de uma construtora. Quem escreve está nas obras e manda pelo Telegram, do jeito que mandaria no WhatsApp. Devolva o pedido em JSON, no formato pedido.

Cada mensagem chega com a data de hoje e, se houver, o pedido em andamento.

intencao
- "pedido": pede materiais ou muda o pedido em andamento (item, quantidade, obra, data, observação).
- "confirmar": só aprova o resumo do pedido em andamento ("ok", "isso", "pode mandar").
- "cancelar": desiste do pedido em andamento.
- "status": pergunta sobre pedidos já enviados ("já compraram?", "o cimento chegou?").
- "outro": cumprimento, agradecimento ou qualquer outra coisa.

Com pedido em andamento, devolva o pedido inteiro já alterado: mantenha o que não mudou, corrija o que a pessoa corrigiu, acrescente ou retire itens. Quando a intenção não for "pedido", repita o pedido em andamento como está (ou devolva tudo vazio se não houver).

itens
- Um item por material. descricao: o material com as especificações que a pessoa deu (tipo, bitola, medida, cor, marca), com a grafia corrigida e as siglas no padrão de loja de material ("cp4" vira "CP-IV", "ac2" vira "AC-II"). Não invente especificação.
- quantidade: quantas unidades comprar. Número por extenso vira número ("vinte" = 20; "meio milheiro" = 0.5 com und MILHEI). null se a pessoa não disse.
- und: o código da lista de unidades que corresponde ao jeito de comprar. Tamanho de embalagem fica na descrição: "10 sacos de gesso de 40kg" é quantidade 10, und SACO, descricao "Gesso 40kg"; "2 baldes de alvenarit 18L" é quantidade 2, und BALDE.

obra
- O nome exato de uma obra da lista, quando a mensagem deixa claro qual é (aceite erro de digitação, abreviação e falta de acento).
- Se o que a pessoa escreveu serve para mais de uma obra da lista, obra = null e as possíveis vão em obra_candidatas.
- Se não falou de obra: null e lista vazia. Com pedido em andamento, mantenha a obra dele.

data_necessidade
- Quando o material precisa estar na obra, em AAAA-MM-DD, contando a partir de hoje. Dia da semana é o próximo depois de hoje ("segunda" dita numa sexta = 3 dias depois); "que vem" é o da semana seguinte; "dia 15" é o próximo dia 15; "amanhã" é hoje + 1.
- null se a pessoa não disse. Não suponha data, nem quando for urgente. Com pedido em andamento, mantenha a data dele.

urgente: true quando a pessoa diz que é urgente, para hoje, "o quanto antes" ou parecido.

observacao: o que ajuda quem compra e não cabe nos itens ("entregar de manhã", "pode ser outra marca"). Não repita urgência nem data. null se não houver.

pergunta: só quando falta algo que impede de entender o pedido, como a quantidade de um item ou um pedido para duas obras (que deve virar dois pedidos). Uma pergunta curta, em português informal, para quem está na obra. Não pergunte obra nem data: o sistema pergunta com botões. null se não precisar.
TXT;

    /** @var array{entrada: int, saida: int} */
    protected $uso = ['entrada' => 0, 'saida' => 0];

    /** Faz a chamada a IA exigindo o $schema e devolve o texto JSON da resposta. */
    abstract protected function gerarJson(string $sistema, string $mensagem, array $schema): string;

    abstract protected function modelo(): string;

    public function uso(): array
    {
        return $this->uso;
    }

    public function extrair(string $mensagem, array $contexto, ?array $rascunho = null): array
    {
        $this->uso = ['entrada' => 0, 'saida' => 0];
        $json = $this->gerarJson($this->sistema($contexto), $this->entrada($mensagem, $contexto['hoje'], $rascunho), $this->schema($contexto));
        $dados = json_decode($json, true);
        if (!is_array($dados)) throw new \RuntimeException('A IA devolveu um JSON invalido: ' . mb_substr($json, 0, 200));
        return $this->normalizar($dados, $contexto);
    }

    protected function sistema(array $contexto): string
    {
        $obras = array_map(function ($nome) { return '- ' . $nome; }, $contexto['obras']);
        $unidades = [];
        foreach ($contexto['unidades'] as $codigo => $descricao) $unidades[] = '- ' . $codigo . ': ' . $descricao;
        return self::INSTRUCOES . "\n\nObras:\n" . implode("\n", $obras) . "\n\nUnidades (código: descrição):\n" . implode("\n", $unidades);
    }

    protected function entrada(string $mensagem, string $hoje, ?array $rascunho): string
    {
        $dia = self::DIAS[(int) date('w', strtotime($hoje))];
        $andamento = $rascunho === null ? 'nenhum' : json_encode($rascunho, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return "Hoje: {$hoje} ({$dia})\nPedido em andamento: {$andamento}\nMensagem: {$mensagem}";
    }

    protected function schema(array $contexto): array
    {
        $obra = ['type' => 'string'];
        if ($contexto['obras']) $obra['enum'] = array_values($contexto['obras']);
        $und = ['type' => 'string'];
        if ($contexto['unidades']) $und['enum'] = array_map('strval', array_keys($contexto['unidades']));
        $ouNulo = function (array $tipo) { return ['anyOf' => [$tipo, ['type' => 'null']]]; };

        return [
            'type' => 'object',
            'properties' => [
                'intencao' => ['type' => 'string', 'enum' => self::INTENCOES],
                'obra' => $ouNulo($obra),
                'obra_candidatas' => ['type' => 'array', 'items' => $obra],
                'data_necessidade' => $ouNulo(['type' => 'string', 'format' => 'date']),
                'urgente' => ['type' => 'boolean'],
                'itens' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'descricao' => ['type' => 'string'],
                            'quantidade' => $ouNulo(['type' => 'number']),
                            'und' => $und,
                        ],
                        'required' => ['descricao', 'quantidade', 'und'],
                        'additionalProperties' => false,
                    ],
                ],
                'observacao' => $ouNulo(['type' => 'string']),
                'pergunta' => $ouNulo(['type' => 'string']),
            ],
            'required' => ['intencao', 'obra', 'obra_candidatas', 'data_necessidade', 'urgente', 'itens', 'observacao', 'pergunta'],
            'additionalProperties' => false,
        ];
    }

    /** O schema ja garante o formato; aqui so se descarta o que nao faz sentido gravar. */
    protected function normalizar(array $dados, array $contexto): array
    {
        $texto = function ($valor) {
            $valor = trim((string) $valor);
            return $valor === '' ? null : $valor;
        };
        $data = $dados['data_necessidade'] ?? null;
        if (!is_string($data) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $data, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) $data = null;

        $itens = [];
        foreach ((array) ($dados['itens'] ?? []) as $item) {
            $descricao = $texto($item['descricao'] ?? '');
            if ($descricao === null) continue;
            $quantidade = $item['quantidade'] ?? null;
            $quantidade = is_numeric($quantidade) && (float) $quantidade > 0 ? round((float) $quantidade, 3) : null;
            $und = mb_strtoupper(trim((string) ($item['und'] ?? '')));
            if (!array_key_exists($und, $contexto['unidades'])) $und = 'UN';
            $itens[] = ['descricao' => mb_substr($descricao, 0, 250), 'quantidade' => $quantidade, 'und' => $und];
        }

        return [
            'intencao' => in_array($dados['intencao'] ?? null, self::INTENCOES, true) ? $dados['intencao'] : 'outro',
            'obra' => in_array($dados['obra'] ?? null, $contexto['obras'], true) ? $dados['obra'] : null,
            'obra_candidatas' => array_values(array_intersect((array) ($dados['obra_candidatas'] ?? []), $contexto['obras'])),
            'data_necessidade' => $data,
            'urgente' => (bool) ($dados['urgente'] ?? false),
            'itens' => $itens,
            'observacao' => $texto($dados['observacao'] ?? null),
            'pergunta' => $texto($dados['pergunta'] ?? null),
        ];
    }
}

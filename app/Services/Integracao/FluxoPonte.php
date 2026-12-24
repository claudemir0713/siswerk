<?php

namespace App\Services\Integracao;

use App\Services\Terreno\TerrenoException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;

/**
 * Ponte única entre os módulos novos (Terreno, Projetos, Comercial, Suprimentos) e a tabela legada `fluxo` do financeiro.
 *
 * Nenhum módulo escreve nem lê `fluxo` diretamente: tudo passa por aqui. Assim a 2ª etapa do financeiro troca só esta classe.
 *  - lancar(): cria um título. Idempotente pela chave ORIGEM:chave (repetir não duplica) e registrado em int_fluxo_lancamentos.
 *  - atualizar(): altera só colunas permitidas de um título, guardando o estado anterior; devolve o "antes".
 *  - leituras (titulo, titulos, baixados, abertos, porNfc, existe): sempre pela ponte.
 *  - conferir(): compara o razão com o `fluxo` (título sumiu, valor mudou).
 *
 * A entrega é síncrona e dentro da transação do módulo (o chamador precisa do N na hora), com o mesmo desfazer por compensação que
 * já existia (o `fluxo` pode ser MyISAM em produção). O que é gravado no razão sai junto se a transação do módulo for desfeita.
 */
class FluxoPonte
{
    /** Colunas que um módulo pode alterar num título já existente. */
    const ALTERAVEIS = ['Valor', 'ValorVenc', 'Doc', 'Obs', 'CodCa'];

    /** Colunas que uma baixa (baixar/desbaixar) pode escrever. DataConc fica de fora de propósito: conciliar é passo do financeiro legado. */
    const BAIXA_COLS = ['Valor', 'ValorVenc', 'ValorPagto', 'DataPagto', 'DataVencBaixa', 'CodBancoMov', 'valor_correcao', 'valor_juros'];

    /** @var ConnectionInterface */
    private $db;

    private function __construct(ConnectionInterface $db)
    {
        $this->db = $db;
    }

    /** Ponte ligada à conexão da empresa ativa (a mesma do serviço que chama). */
    public static function de(ConnectionInterface $db): self
    {
        return new self($db);
    }

    // ------------------------------------------------------------------ escrita

    /**
     * Cria um título no fluxo. $origem: sigla do módulo (COM_RECEBIVEL, SUP_PARCELA...). $chave: identificador do fato gerador dentro
     * do módulo. Devolve fluxo.N. Se a mesma origem+chave já foi entregue e o título existe, devolve o mesmo N sem criar outro; se o
     * conteúdo mudou, recusa (o fato gerador é imutável).
     */
    public function lancar(string $origem, string $chave, array $titulo, callable $desfazer, ?int $empId = null): int
    {
        $k = $this->chaveCompleta($origem, $chave);
        $this->validarTitulo($titulo);
        $json = $this->json($titulo);
        $comparavel = $titulo;
        unset($comparavel['DataCom']); // a data de competência muda a cada dia: não faz parte da identidade do lançamento
        $hash = hash('sha256', $this->json($comparavel));
        $prev = $this->db->table('int_fluxo_lancamentos')->where('chave', $k)->lockForUpdate()->first();
        if ($prev) {
            if ($prev->operacao !== 'CRIAR') {
                throw new TerrenoException('A chave ' . $k . ' já foi usada em outra operação financeira.');
            }
            if ($prev->fluxo_n && $this->existe((int) $prev->fluxo_n)) {
                if ($prev->hash_payload !== $hash) {
                    throw new TerrenoException('O lançamento financeiro ' . $k . ' já foi enviado com valores diferentes. O fato gerador é imutável: corrija no financeiro ou use um novo lançamento.');
                }
                return (int) $prev->fluxo_n;
            }
        }
        $n = (int) $this->db->table('fluxo')->insertGetId($titulo);
        $db = $this->db;
        $desfazer(function () use ($db, $n) { $db->table('fluxo')->where('N', $n)->delete(); });
        if ($prev) {
            // o título entregue antes não existe mais no financeiro (foi excluído lá): reemite e guarda o histórico
            $this->db->table('int_fluxo_lancamentos')->where('id', $prev->id)->update(['fluxo_n' => $n, 'hash_payload' => $hash, 'payload' => $json, 'situacao' => 'REEMITIDO', 'antes' => json_encode(['fluxo_n_anterior' => $prev->fluxo_n]), 'tentativas' => (int) $prev->tentativas + 1, 'updated_at' => now()]);
        } else {
            $this->db->table('int_fluxo_lancamentos')->insert($this->linha($k, $origem, 'CRIAR', $empId, $n, $hash, $json, null));
        }
        return $n;
    }

    /**
     * Altera colunas de um título existente (só as de ALTERAVEIS). Registra o estado anterior e devolve esse "antes" (mesmas chaves de
     * $campos). Repetir a mesma origem+chave com o mesmo conteúdo não reaplica: devolve o "antes" guardado.
     */
    public function atualizar(string $origem, string $chave, int $n, array $campos, callable $desfazer, ?int $empId = null): array
    {
        $k = $this->chaveCompleta($origem, $chave);
        if (!$campos) {
            throw new TerrenoException('Nada a atualizar no título financeiro.');
        }
        foreach (array_keys($campos) as $c) {
            if (!in_array($c, self::ALTERAVEIS, true)) {
                throw new TerrenoException('A coluna "' . $c . '" do financeiro não pode ser alterada por um módulo.');
            }
        }
        $payload = ['N' => $n] + $campos;
        $json = $this->json($payload);
        $hash = hash('sha256', $json);
        $prev = $this->db->table('int_fluxo_lancamentos')->where('chave', $k)->lockForUpdate()->first();
        if ($prev) {
            if ($prev->operacao !== 'ATUALIZAR' || $prev->hash_payload !== $hash) {
                throw new TerrenoException('A chave ' . $k . ' já foi usada com outro conteúdo.');
            }
            return (array) json_decode((string) $prev->antes, true);
        }
        $fl = $this->db->table('fluxo')->where('N', $n)->lockForUpdate()->first();
        if (!$fl) {
            throw new TerrenoException('O título #' . $n . ' não existe no financeiro.');
        }
        $antes = [];
        foreach (array_keys($campos) as $c) {
            $antes[$c] = $fl->$c;
        }
        $this->db->table('fluxo')->where('N', $n)->update($campos);
        $db = $this->db;
        $desfazer(function () use ($db, $n, $antes) { $db->table('fluxo')->where('N', $n)->update($antes); });
        $this->db->table('int_fluxo_lancamentos')->insert($this->linha($k, $origem, 'ATUALIZAR', $empId, $n, $hash, $json, json_encode($antes, JSON_UNESCAPED_UNICODE)));
        return $antes;
    }

    /**
     * Baixa a PROVISÃO do mês (linha do fluxo sem fornecedor, mesma conta e centro de custo, vencimento no mesmo mês) pelo valor da
     * parcela lançada, como a entrada de nota antiga faz: a provisão (valor negativo) diminui até zero. Idempotente pela chave.
     * Devolve o "antes" da provisão ou null se não havia provisão para baixar.
     */
    public function consumirProvisao(string $origem, string $chave, int $conta, int $ca, string $vencimento, float $valorParcela, callable $desfazer, ?int $empId = null): ?array
    {
        $k = $this->chaveCompleta($origem, $chave);
        $prev = $this->db->table('int_fluxo_lancamentos')->where('chave', $k)->lockForUpdate()->first();
        if ($prev) {
            return $prev->antes ? (array) json_decode((string) $prev->antes, true) : null;
        }
        $partes = explode('-', $vencimento);
        if (count($partes) < 2) {
            return null;
        }
        $prov = $this->db->table('fluxo')->where('Desp', $conta)->where('CodCa', $ca)->whereYear('DataVencBaixa', (int) $partes[0])->whereMonth('DataVencBaixa', (int) $partes[1])->whereNull('Fornecedor')->orderBy('N')->lockForUpdate()->first();
        if (!$prov || (float) $prov->ValorVenc >= 0) {
            return null;
        }
        $novo = min(0.0, (float) $prov->ValorVenc + $valorParcela);
        $antes = ['ValorVenc' => $prov->ValorVenc];
        $this->db->table('fluxo')->where('N', $prov->N)->update(['ValorVenc' => $novo]);
        $db = $this->db; $n = (int) $prov->N; $velho = $prov->ValorVenc;
        $desfazer(function () use ($db, $n, $velho) { $db->table('fluxo')->where('N', $n)->update(['ValorVenc' => $velho]); });
        $payload = ['N' => $n, 'conta' => $conta, 'ca' => $ca, 'vencimento' => $vencimento, 'parcela' => round($valorParcela, 2), 'ValorVenc' => $novo];
        $this->db->table('int_fluxo_lancamentos')->insert($this->linha($k, $origem, 'PROVISAO', $empId, $n, hash('sha256', $this->json($payload)), $this->json($payload), json_encode($antes)));
        return $antes;
    }

    /**
     * Exclui um título ainda NÃO baixado (cancelamento do documento que o gerou). Recusa se já foi pago. A linha excluída fica inteira
     * no razão (campo "antes") e o desfazer a reinsere. Devolve false se o título já não existia.
     */
    public function excluir(string $origem, string $chave, int $n, callable $desfazer, ?int $empId = null): bool
    {
        $k = $this->chaveCompleta($origem, $chave) . ':EXC';   // a chave do lançamento original continua no razão; a exclusão é outro fato
        $prev = $this->db->table('int_fluxo_lancamentos')->where('chave', $k)->lockForUpdate()->first();
        if ($prev) {
            return false;
        }
        $fl = $this->db->table('fluxo')->where('N', $n)->lockForUpdate()->first();
        if (!$fl) {
            return false;
        }
        if ($fl->DataPagto || ($fl->ValorPagto !== null && (float) $fl->ValorPagto != 0.0)) {
            throw new TerrenoException('O título #' . $n . ' já foi baixado no financeiro: não pode ser excluído.');
        }
        $linha = (array) $fl; $db = $this->db;
        $this->db->table('fluxo')->where('N', $n)->delete();
        $desfazer(function () use ($db, $linha) { $db->table('fluxo')->insert($linha); });
        $payload = ['N' => $n];
        $this->db->table('int_fluxo_lancamentos')->insert($this->linha($k, $origem, 'EXCLUIR', $empId, $n, hash('sha256', $this->json($payload)), $this->json($payload), json_encode($linha, JSON_UNESCAPED_UNICODE)));
        return true;
    }

    /**
     * BAIXA de um título (Contas a Pagar efetivo). Escreve só as colunas de BAIXA_COLS, no padrão da baixa legada: DataPagto, ValorPagto,
     * ValorVenc, DataVencBaixa e CodBancoMov (a conciliação, DataConc, NUNCA é tocada: continua um passo do financeiro legado).
     * Com $saldoResidual (valor assinado), faz a divisão do legado: a linha original passa a valer o que foi pago e nasce uma linha de
     * saldo, cópia da original, em aberto (com $tagResidual no fim de Obs, para provar de onde veio o saldo). Recusa título já baixado. Idempotente pela chave: repetir com o mesmo conteúdo não regrava.
     * O fluxo pode ser MyISAM (sem rollback): a imagem anterior fica no razão e no desfazer, que restaura a linha e apaga a de saldo.
     * Devolve ['antes' => colunas anteriores, 'residual_n' => N da linha de saldo ou null].
     */
    public function baixar(string $origem, string $chave, int $n, array $campos, ?float $saldoResidual, callable $desfazer, ?int $empId = null, ?string $tagResidual = null): array
    {
        $k = $this->chaveCompleta($origem, $chave);
        if (!$campos) {
            throw new TerrenoException('Nada a baixar no título financeiro.');
        }
        foreach (array_keys($campos) as $c) {
            if (!in_array($c, self::BAIXA_COLS, true)) {
                throw new TerrenoException('A coluna "' . $c . '" do financeiro não pode ser escrita por uma baixa.');
            }
        }
        $json = $this->json(['N' => $n, 'campos' => $campos, 'residual' => $saldoResidual, 'tag' => $tagResidual]);
        $hash = hash('sha256', $json);
        $prev = $this->db->table('int_fluxo_lancamentos')->where('chave', $k)->lockForUpdate()->first();
        if ($prev) {
            if ($prev->operacao !== 'BAIXAR' || $prev->hash_payload !== $hash) {
                throw new TerrenoException('A chave ' . $k . ' já foi usada com outro conteúdo.');
            }
            return (array) json_decode((string) $prev->antes, true);
        }
        $fl = $this->db->table('fluxo')->where('N', $n)->lockForUpdate()->first();
        if (!$fl) {
            throw new TerrenoException('O título #' . $n . ' não existe no financeiro.');
        }
        if ($fl->DataPagto || ($fl->ValorPagto !== null && (float) $fl->ValorPagto != 0.0)) {
            throw new TerrenoException('O título #' . $n . ' já está baixado no financeiro.');
        }
        $sb = $this->db->getSchemaBuilder();
        foreach (['valor_correcao', 'valor_juros'] as $opc) {
            if (array_key_exists($opc, $campos) && !$sb->hasColumn('fluxo', $opc)) {
                unset($campos[$opc]);   // base sem a coluna: a composição fica só no vínculo da baixa
            }
        }
        $antes = [];
        foreach (array_keys($campos) as $c) {
            $antes[$c] = $fl->$c;
        }
        $copia = (array) $fl;
        unset($copia['N'], $copia['created_at'], $copia['updated_at']);
        $this->db->table('fluxo')->where('N', $n)->update($campos);
        $db = $this->db;
        $desfazer(function () use ($db, $n, $antes) { $db->table('fluxo')->where('N', $n)->update($antes); });
        $rn = null;
        if ($saldoResidual !== null) {
            $nova = array_merge($copia, ['Valor' => $saldoResidual, 'ValorVenc' => $saldoResidual, 'DataPagto' => null, 'ValorPagto' => null, 'CodBancoMov' => null, 'DataConc' => null]);
            foreach (['valor_correcao', 'valor_juros'] as $opc) {
                if (array_key_exists($opc, $nova)) {
                    $nova[$opc] = null;
                }
            }
            if ($tagResidual) {   // marca a origem do saldo na linha (a recuperação de falha acha a linha por esta marca)
                $nova['Obs'] = mb_substr(trim((string) ($nova['Obs'] ?? '')), 0, max(0, 196 - mb_strlen($tagResidual))) . ' | ' . $tagResidual;
            }
            $rn = (int) $this->db->table('fluxo')->insertGetId($nova);
            $desfazer(function () use ($db, $rn) { $db->table('fluxo')->where('N', $rn)->delete(); });
        }
        $registro = ['antes' => $antes, 'residual_n' => $rn];
        $this->db->table('int_fluxo_lancamentos')->insert($this->linha($k, $origem, 'BAIXAR', $empId, $n, $hash, $json, json_encode($registro, JSON_UNESCAPED_UNICODE)));
        return $registro;
    }

    /**
     * ESTORNO de uma baixa feita por baixar(): devolve o título às colunas anteriores ($restaurar) e apaga a linha de saldo, se havia.
     * Recusa o que não pode ser desfeito sem perder informação: título não baixado, CONCILIADO (DataConc: a conciliação é do
     * financeiro legado) e linha de saldo que já foi baixada, conciliada ou alterada (estorne antes a baixa seguinte).
     * Idempotente pela chave. Devolve ['antes' => colunas como estavam baixadas].
     */
    public function desbaixar(string $origem, string $chave, int $n, array $restaurar, ?int $residualN, ?float $saldoResidual, callable $desfazer, ?int $empId = null): array
    {
        $k = $this->chaveCompleta($origem, $chave);
        foreach (array_keys($restaurar) as $c) {
            if (!in_array($c, self::BAIXA_COLS, true)) {
                throw new TerrenoException('A coluna "' . $c . '" do financeiro não pode ser escrita por um estorno.');
            }
        }
        $json = $this->json(['N' => $n, 'restaurar' => $restaurar, 'residual_n' => $residualN, 'residual' => $saldoResidual]);
        $hash = hash('sha256', $json);
        $prev = $this->db->table('int_fluxo_lancamentos')->where('chave', $k)->lockForUpdate()->first();
        if ($prev) {
            if ($prev->operacao !== 'DESBAIXAR' || $prev->hash_payload !== $hash) {
                throw new TerrenoException('A chave ' . $k . ' já foi usada com outro conteúdo.');
            }
            return (array) json_decode((string) $prev->antes, true);
        }
        $fl = $this->db->table('fluxo')->where('N', $n)->lockForUpdate()->first();
        if (!$fl) {
            throw new TerrenoException('O título #' . $n . ' não existe no financeiro.');
        }
        if (!$fl->DataPagto) {
            throw new TerrenoException('O título #' . $n . ' não está baixado no financeiro: não há o que estornar.');
        }
        if ($fl->DataConc) {
            throw new TerrenoException('O título #' . $n . ' já foi conciliado com o banco em ' . substr((string) $fl->DataConc, 0, 10) . ': desfaça a conciliação no financeiro antes de estornar.');
        }
        $sb = $this->db->getSchemaBuilder();
        foreach (['valor_correcao', 'valor_juros'] as $opc) {
            if (array_key_exists($opc, $restaurar) && !$sb->hasColumn('fluxo', $opc)) {
                unset($restaurar[$opc]);
            }
        }
        $antes = [];
        foreach (array_keys($restaurar) as $c) {
            $antes[$c] = $fl->$c;
        }
        $db = $this->db;
        if ($residualN) {
            $r = $this->db->table('fluxo')->where('N', $residualN)->lockForUpdate()->first();
            if (!$r) {
                throw new TerrenoException('A linha de saldo #' . $residualN . ' deixou de existir no financeiro: o estorno não pode devolver o saldo ao título.');
            }
            if ($r->DataPagto || ($r->ValorPagto !== null && (float) $r->ValorPagto != 0.0) || $r->DataConc) {
                throw new TerrenoException('A linha de saldo #' . $residualN . ' já foi baixada ou conciliada: estorne antes a baixa seguinte.');
            }
            if ($saldoResidual !== null && abs((float) $r->Valor - $saldoResidual) > 0.011) {
                throw new TerrenoException('A linha de saldo #' . $residualN . ' foi alterada no financeiro (vale ' . $r->Valor . ', o esperado era ' . $saldoResidual . '): confira antes de estornar.');
            }
            $linha = (array) $r;
            $this->db->table('fluxo')->where('N', $residualN)->delete();
            $desfazer(function () use ($db, $linha) { $db->table('fluxo')->insert($linha); });
            $antes['_residual'] = $linha;
        }
        $this->db->table('fluxo')->where('N', $n)->update($restaurar);
        $volta = array_diff_key($antes, ['_residual' => 1]);
        $desfazer(function () use ($db, $n, $volta) { $db->table('fluxo')->where('N', $n)->update($volta); });
        $this->db->table('int_fluxo_lancamentos')->insert($this->linha($k, $origem, 'DESBAIXAR', $empId, $n, $hash, $json, json_encode($antes, JSON_UNESCAPED_UNICODE)));
        return $antes;
    }

    // ------------------------------------------------------------------ leitura

    public function existe(int $n): bool
    {
        return $this->db->table('fluxo')->where('N', $n)->exists();
    }

    public function titulo(int $n, array $cols = ['*'])
    {
        return $this->db->table('fluxo')->where('N', $n)->first($cols);
    }

    /** Títulos indexados por N (inclui 'N' nas colunas pedidas). */
    public function titulos(array $ns, array $cols = ['*']): Collection
    {
        $ns = array_values(array_unique(array_filter(array_map('intval', $ns))));
        if (!$ns) {
            return collect();
        }
        if ($cols !== ['*'] && !in_array('N', $cols, true)) {
            $cols[] = 'N';
        }
        return $this->db->table('fluxo')->whereIn('N', $ns)->get($cols)->keyBy('N');
    }

    /** Títulos já baixados (com data de pagamento), indexados por N. */
    public function baixados(array $ns, array $cols = ['*']): Collection
    {
        $ns = array_values(array_unique(array_filter(array_map('intval', $ns))));
        if (!$ns) {
            return collect();
        }
        if ($cols !== ['*'] && !in_array('N', $cols, true)) {
            $cols[] = 'N';
        }
        return $this->db->table('fluxo')->whereIn('N', $ns)->whereNotNull('DataPagto')->get($cols)->keyBy('N');
    }

    /** Títulos ainda não baixados. */
    public function abertos(array $ns, array $cols = ['*']): array
    {
        $ns = array_values(array_unique(array_filter(array_map('intval', $ns))));
        return $ns ? $this->db->table('fluxo')->whereIn('N', $ns)->whereNull('DataPagto')->get($cols)->all() : [];
    }

    /** Títulos ligados a reservas do cadastro antigo de vendas (fluxo.id_reserva). Só leitura. */
    public function porReserva(array $reservaIds, array $cols = ['*']): Collection
    {
        $reservaIds = array_values(array_unique(array_filter(array_map('intval', $reservaIds))));
        return $reservaIds ? $this->db->table('fluxo')->whereIn('id_reserva', $reservaIds)->orderBy('N')->get($cols) : collect();
    }

    /** Títulos gerados por notas fiscais de compra (fluxo.id_nfc). */
    public function porNfc(array $nfcIds, array $cols = ['*']): Collection
    {
        $nfcIds = array_values(array_unique(array_filter(array_map('intval', $nfcIds))));
        return $nfcIds ? $this->db->table('fluxo')->whereIn('id_nfc', $nfcIds)->get($cols) : collect();
    }

    // ------------------------------------------------------------------ conferência

    /** Compara o razão do empreendimento com o fluxo. Devolve [ ['chave','problema'] ... ]. */
    public function conferir(?int $empId = null): array
    {
        $r = [];
        $q = $this->db->table('int_fluxo_lancamentos');
        if ($empId) {
            $q->where('emp_id', $empId);
        }
        foreach ($q->orderBy('id')->get() as $l) {
            if ($l->operacao === 'EXCLUIR') {
                if ($l->fluxo_n && $this->existe((int) $l->fluxo_n)) {
                    $r[] = ['chave' => $l->chave, 'problema' => 'título #' . $l->fluxo_n . ' foi excluído pelo módulo mas voltou a existir no financeiro'];
                }
                continue;
            }
            if (!$l->fluxo_n || !$this->existe((int) $l->fluxo_n)) {
                if (!$this->db->table('int_fluxo_lancamentos')->where('chave', $l->chave . ':EXC')->exists()) {
                    $r[] = ['chave' => $l->chave, 'problema' => 'título #' . $l->fluxo_n . ' não existe mais no financeiro'];
                }
                continue;
            }
            if ($l->operacao === 'CRIAR') {
                $p = json_decode((string) $l->payload, true);
                $fl = $this->titulo((int) $l->fluxo_n, ['Valor', 'DataPagto']);
                if (isset($p['Valor']) && $fl && abs((float) $fl->Valor - (float) $p['Valor']) > 0.004 && !$fl->DataPagto) {
                    $r[] = ['chave' => $l->chave, 'problema' => 'valor no financeiro (' . $fl->Valor . ') diferente do enviado (' . $p['Valor'] . ')'];
                }
            }
        }
        return $r;
    }

    // ------------------------------------------------------------------ internos

    private function chaveCompleta(string $origem, string $chave): string
    {
        $k = strtoupper(trim($origem)) . ':' . trim($chave);
        if ($origem === '' || $chave === '' || strlen($k) > 140) {
            throw new TerrenoException('Chave financeira inválida.');
        }
        return $k;
    }

    private function validarTitulo(array $t): void
    {
        foreach (['Dpl', 'Desp', 'Valor', 'DataVenc'] as $c) {
            if (!array_key_exists($c, $t) || $t[$c] === null || $t[$c] === '') {
                throw new TerrenoException('Título financeiro sem o campo ' . $c . '.');
            }
        }
        if (!is_numeric($t['Valor'])) {
            throw new TerrenoException('Valor do título financeiro inválido.');
        }
        if (isset($t['Tipo']) && (float) $t['Valor'] != 0.0) {
            $cred = mb_strtoupper((string) $t['Tipo']) === 'CRÉDITO';
            if (($cred && (float) $t['Valor'] < 0) || (!$cred && (float) $t['Valor'] > 0)) {
                throw new TerrenoException('O sinal do valor não confere com o tipo do título (crédito positivo, débito negativo).');
            }
        }
    }

    private function json(array $d): string
    {
        ksort($d);
        return json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    private function linha(string $k, string $origem, string $op, ?int $empId, int $n, string $hash, string $json, ?string $antes): array
    {
        $u = auth()->user();
        return ['chave' => $k, 'origem' => strtoupper($origem), 'operacao' => $op, 'emp_id' => $empId, 'fluxo_n' => $n, 'situacao' => 'ENTREGUE', 'hash_payload' => $hash, 'payload' => $json, 'antes' => $antes, 'tentativas' => 1,
            'usuario_id' => auth()->id(), 'usuario' => $u ? mb_substr((string) $u->name, 0, 100) : null, 'created_at' => now(), 'updated_at' => now()];
    }
}

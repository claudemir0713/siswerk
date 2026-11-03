<?php

namespace App\Services\Conta;

use App\Support\BasesSincronizadas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Cadastro de conta nova replicado nas tres bases com o mesmo codigo.
 *
 * Tabela em cada base: conta (N = chave interna auto incremento, Cod = codigo
 * unico usado pelo sistema, Conta varchar(50), Debito/Credito -1 ou 0,
 * adiantamento S/N). O Cod e o mesmo nas tres; o N segue a sequencia de cada base.
 *
 * As tabelas sao MyISAM (sem transacao): o rollback apaga o que ja foi gravado
 * nas outras bases. As transacoes abertas so valem se um dia virarem InnoDB.
 */
class ContaSincronizadaService
{
    const LOCK = 'schmitt_conta_cadastro_sincronizado';

    /** Confere codigo comum e duplicidade de descricao nas tres bases, sem gravar. */
    public function analisar(array $dados): array
    {
        $dados = $this->normalizar($dados);
        $codigo = $this->proximoCodigo();
        $nomes = BasesSincronizadas::nomes();
        $bases = [];
        $erros = [];

        foreach (BasesSincronizadas::BASES as $base) {
            $db = DB::connection($base);
            $nome = $nomes[$base];
            $linha = ['base' => $base, 'nome' => $nome, 'codigo_livre' => !$db->table('conta')->where('Cod', $codigo)->exists(), 'duplicado' => null];
            if (!$linha['codigo_livre']) $erros[] = "O código {$codigo} já existe na base {$nome}.";

            if ($dados['conta'] !== '') {
                $existente = $db->table('conta')->whereRaw('UPPER(TRIM(Conta)) = ?', [$dados['conta']])->value('Cod');
                $linha['duplicado'] = $existente !== null ? (int) $existente : false;
                if ($existente !== null) $erros[] = "Já existe a conta \"{$dados['conta']}\" com o código {$existente} na base {$nome}.";
            }
            $bases[] = $linha;
        }

        return [
            'codigo' => $codigo,
            'conta' => $dados['conta'],
            'bases' => $bases,
            'erros' => $erros,
            'pronto' => $dados['conta'] !== '' && !$erros,
        ];
    }

    /**
     * Grava a conta nas tres bases com o mesmo codigo. Qualquer falha desfaz o que
     * ja tinha sido gravado nas outras.
     *
     * @throws ContaSincronizacaoException
     */
    public function cadastrar(array $dados): array
    {
        try {
            return BasesSincronizadas::comTrava(self::LOCK, function () use ($dados) {
                // Revalida dentro da trava: entre a previa e o salvar outra pessoa pode ter gravado.
                $analise = $this->analisar($dados);
                if ($analise['erros']) throw new ContaSincronizacaoException(implode('<br>', $analise['erros']), 422);

                $dados = $this->normalizar($dados);
                $this->gravar($analise['codigo'], $dados);

                return [
                    'codigo' => $analise['codigo'],
                    'conta' => $dados['conta'],
                    'bases' => array_values(BasesSincronizadas::nomes()),
                    'debito' => $dados['Debito'] === -1,
                    'credito' => $dados['Credito'] === -1,
                    'adiantamento' => $dados['adiantamento'] === 'S',
                ];
            }, 'Outra conta está sendo cadastrada neste momento. Tente novamente.');
        } catch (ContaSincronizacaoException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            if ($e->getCode() === 409) throw new ContaSincronizacaoException($e->getMessage(), 409);
            throw $e;
        }
    }

    private function gravar(int $codigo, array $dados): void
    {
        // base => N inserido por ESTE cadastro (null = ainda nao gravou nessa base).
        $gravado = [];
        $baseAtual = null;

        try {
            foreach (BasesSincronizadas::BASES as $base) {
                $baseAtual = $base;
                $db = DB::connection($base);
                $db->beginTransaction();
                $gravado[$base] = null;

                $n = ((int) $db->table('conta')->max('N')) + 1;
                $db->table('conta')->insert([
                    'N' => $n,
                    'Cod' => $codigo,
                    'Conta' => $dados['conta'],
                    'Debito' => $dados['Debito'],
                    'Credito' => $dados['Credito'],
                    'adiantamento' => $dados['adiantamento'],
                ]);
                $gravado[$base] = $n;

                $db->commit();
            }
        } catch (\Throwable $e) {
            report($e);
            $pendentes = $this->desfazer($codigo, $gravado);
            $nome = BasesSincronizadas::nomes()[$baseAtual] ?? $baseAtual;

            if ($pendentes) {
                throw new ContaSincronizacaoException("Falha ao gravar na base {$nome} e não foi possível desfazer a gravação do código {$codigo} em: " . implode(', ', $pendentes) . '. Verifique o cadastro manualmente.', 500);
            }
            throw new ContaSincronizacaoException("Falha ao gravar na base {$nome}. As gravações já realizadas nas outras bases foram desfeitas; nenhuma base ficou com a conta.", 500);
        }
    }

    /** @return string[] nomes das bases em que a compensacao falhou */
    private function desfazer(int $codigo, array $gravado): array
    {
        $pendentes = [];
        foreach (array_reverse($gravado, true) as $base => $n) {
            try {
                $db = DB::connection($base);
                while ($db->transactionLevel() > 0) $db->rollBack();

                // MyISAM ignora o rollBack: apaga so a linha inserida aqui (N e Cod deste cadastro).
                if ($n !== null) $db->table('conta')->where('N', $n)->where('Cod', $codigo)->delete();
            } catch (\Throwable $e) {
                Log::critical('Cadastro sincronizado de conta: falha ao desfazer gravacao', ['base' => $base, 'codigo' => $codigo, 'erro' => $e->getMessage()]);
                $pendentes[] = BasesSincronizadas::nomes()[$base] ?? $base;
            }
        }
        return $pendentes;
    }

    /** Maior Cod das tres bases + 1. */
    private function proximoCodigo(): int
    {
        $maior = 0;
        foreach (BasesSincronizadas::BASES as $base) {
            $maior = max($maior, (int) DB::connection($base)->table('conta')->max('Cod'));
        }
        return $maior + 1;
    }

    private function normalizar(array $dados): array
    {
        return [
            'conta' => mb_strtoupper(trim((string) ($dados['Conta'] ?? '')), 'UTF-8'),
            'Debito' => (string) ($dados['Debito'] ?? '0') === '-1' ? -1 : 0,
            'Credito' => (string) ($dados['Credito'] ?? '0') === '-1' ? -1 : 0,
            'adiantamento' => ($dados['adiantamento'] ?? 'N') === 'S' ? 'S' : 'N',
        ];
    }
}

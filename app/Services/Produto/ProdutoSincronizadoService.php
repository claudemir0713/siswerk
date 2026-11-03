<?php

namespace App\Services\Produto;

use App\Support\BasesSincronizadas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Cadastro de produto novo replicado nas tres bases (empresas) com o mesmo codigo.
 *
 * Tabelas em cada base: prod (Id, gru_cod, sub_cod, descricao, und, tipo,
 * mov_estoque), prod_conversao (id_prod, und, fator, operador), prod_grupo
 * (gru_cod), prod_sub_grupo (gru_cod, sub_cod) e und_medida (und).
 * Grupo, subgrupo e unidade sao localizados pelo codigo em cada base; nada e
 * copiado por Id de uma base para outra.
 *
 * As tabelas sao MyISAM (sem transacao): o rollback e feito apagando o que ja
 * foi gravado nas outras bases. As transacoes abertas so valem se um dia as
 * tabelas virarem InnoDB.
 */
class ProdutoSincronizadoService
{
    /** Conexoes de config/database.php, na ordem de gravacao. */
    const BASES = BasesSincronizadas::BASES;

    /** Impede que dois cadastros simultaneos calculem o mesmo codigo. */
    const LOCK = 'schmitt_prod_cadastro_sincronizado';

    /**
     * Confere correspondencias e duplicidade nas tres bases sem gravar nada.
     * Campos ainda nao preenchidos ficam como null (pendente) na resposta.
     */
    public function analisar(array $dados, ?array $restrito = null): array
    {
        $dados = $this->normalizar($dados);
        $nomes = $this->nomesBases();
        $bases = [];
        $erros = [];

        foreach ($restrito ?? self::BASES as $base) {
            $db = DB::connection($base);
            $nome = $nomes[$base] ?? $base;
            $linha = ['base' => $base, 'nome' => $nome, 'grupo' => null, 'subgrupo' => null, 'unidade' => null, 'conversoes' => null, 'duplicado' => null];

            if ($dados['grupo']) {
                $linha['grupo'] = $db->table('prod_grupo')->where('gru_cod', $dados['grupo'])->exists();
                if (!$linha['grupo']) $erros[] = "Grupo {$dados['grupo']} não cadastrado na base {$nome}.";
            }
            if ($dados['grupo'] && $dados['subgrupo']) {
                $linha['subgrupo'] = $db->table('prod_sub_grupo')->where('gru_cod', $dados['grupo'])->where('sub_cod', $dados['subgrupo'])->exists();
                if (!$linha['subgrupo']) $erros[] = "Subgrupo {$dados['grupo']}/{$dados['subgrupo']} não cadastrado na base {$nome}.";
            }
            if ($dados['und'] !== '') {
                $linha['unidade'] = $this->unidadeExiste($db, $dados['und']);
                if (!$linha['unidade']) $erros[] = "Unidade {$dados['und']} não cadastrada na base {$nome}.";
            }
            if ($dados['conversoes']) {
                $faltando = [];
                foreach (array_unique(array_column($dados['conversoes'], 'und')) as $und) {
                    if (!$this->unidadeExiste($db, $und)) $faltando[] = $und;
                }
                $linha['conversoes'] = !$faltando;
                foreach ($faltando as $und) $erros[] = "Unidade de conversão {$und} não cadastrada na base {$nome}.";
            }
            if ($dados['descricao'] !== '') {
                $existente = $db->table('prod')->whereRaw('TRIM(descricao) = ?', [$dados['descricao']])->value('Id');
                $linha['duplicado'] = $existente ? (int) $existente : false;
                if ($existente) $erros[] = "Já existe o produto \"{$dados['descricao']}\" com o código {$existente} na base {$nome}.";
            }

            $bases[] = $linha;
        }

        $obrigatorios = $dados['grupo'] && $dados['subgrupo'] && $dados['descricao'] !== '' && $dados['und'] !== '' && $dados['tipo'] !== '';

        return [
            'codigo' => $this->proximoCodigo(),
            'bases' => $bases,
            'erros' => $erros,
            'pronto' => $obrigatorios && !$erros,
        ];
    }

    /**
     * Grava o produto nas tres bases com o mesmo codigo. Qualquer falha desfaz
     * o que ja tinha sido gravado nas outras.
     *
     * @throws ProdutoSincronizacaoException
     */
    public function cadastrar(array $dados, ?array $restrito = null): array
    {
        $controle = DB::connection(self::BASES[0]);
        if ((int) $controle->selectOne('SELECT GET_LOCK(?, 10) AS ok', [self::LOCK])->ok !== 1) {
            throw new ProdutoSincronizacaoException('Outro produto está sendo cadastrado neste momento. Tente novamente.', 409);
        }

        try {
            // Revalida dentro do lock: entre a previa e o salvar outra pessoa pode ter gravado.
            $analise = $this->analisar($dados, $restrito);
            if ($analise['erros']) {
                throw new ProdutoSincronizacaoException(implode('<br>', $analise['erros']), 422);
            }
            $dados = $this->normalizar($dados);
            $codigo = $analise['codigo'];
            $this->gravar($codigo, $dados, $restrito);
        } finally {
            $controle->selectOne('SELECT RELEASE_LOCK(?) AS ok', [self::LOCK]);
        }

        return [
            'codigo' => $codigo,
            'descricao' => $dados['descricao'],
            'bases' => $restrito ? $restrito : array_values($this->nomesBases()),
            'conversoes' => count($dados['conversoes']),
        ];
    }

    private function gravar(int $codigo, array $dados, ?array $restrito = null): void
    {
        // base => ['produto' => bool, 'conversoes' => [Id...]]: so o que ESTE cadastro inseriu.
        $gravado = [];
        $baseAtual = null;

        try {
            foreach ($restrito ?? self::BASES as $base) {
                $baseAtual = $base;
                $db = DB::connection($base);
                $db->beginTransaction();
                $gravado[$base] = ['produto' => false, 'conversoes' => []];

                $db->table('prod')->insert([
                    'Id' => $codigo,
                    'gru_cod' => $dados['grupo'],
                    'sub_cod' => $dados['subgrupo'],
                    'descricao' => $dados['descricao'],
                    'und' => $this->unidadeDaBase($db, $dados['und']),
                    'tipo' => $dados['tipo'],
                    'mov_estoque' => $dados['mov_estoque'],
                ]);
                $gravado[$base]['produto'] = true;

                foreach ($dados['conversoes'] as $conversao) {
                    $gravado[$base]['conversoes'][] = $db->table('prod_conversao')->insertGetId([
                        'id_prod' => $codigo,
                        'und' => $this->unidadeDaBase($db, $conversao['und']),
                        'fator' => $conversao['fator'],
                        'operador' => $conversao['operador'],
                    ]);
                }

                $db->commit();
            }
        } catch (\Throwable $e) {
            report($e);
            $pendentes = $this->desfazer($codigo, $gravado);
            $nome = $this->nomesBases()[$baseAtual] ?? $baseAtual;

            if ($pendentes) {
                throw new ProdutoSincronizacaoException("Falha ao gravar na base {$nome} e não foi possível desfazer a gravação do código {$codigo} em: " . implode(', ', $pendentes) . '. Verifique o cadastro manualmente.', 500);
            }
            throw new ProdutoSincronizacaoException("Falha ao gravar na base {$nome}. As gravações já realizadas nas outras bases foram desfeitas; nenhuma base ficou com o produto.", 500);
        }
    }

    /** @return string[] nomes das bases em que a compensacao falhou */
    private function desfazer(int $codigo, array $gravado): array
    {
        $pendentes = [];
        foreach (array_reverse($gravado, true) as $base => $itens) {
            try {
                $db = DB::connection($base);
                while ($db->transactionLevel() > 0) $db->rollBack();

                // MyISAM ignora o rollBack: apaga explicitamente so as linhas inseridas aqui.
                if ($itens['conversoes']) $db->table('prod_conversao')->whereIn('Id', $itens['conversoes'])->delete();
                if ($itens['produto']) $db->table('prod')->where('Id', $codigo)->delete();
            } catch (\Throwable $e) {
                Log::critical('Cadastro sincronizado de produto: falha ao desfazer gravacao', ['base' => $base, 'codigo' => $codigo, 'erro' => $e->getMessage()]);
                $pendentes[] = $this->nomesBases()[$base] ?? $base;
            }
        }
        return $pendentes;
    }

    /**
     * Maior codigo das tres bases + 1. Considera tambem prod_conversao.id_prod
     * para o produto novo nao herdar conversoes orfas de um produto excluido.
     */
    private function proximoCodigo(): int
    {
        $maior = 0;
        foreach (self::BASES as $base) {
            $db = DB::connection($base);
            $maior = max($maior, (int) $db->table('prod')->max('Id'), (int) $db->table('prod_conversao')->max('id_prod'));
        }
        return $maior + 1;
    }

    private function unidadeExiste($db, string $und): bool
    {
        return $db->table('und_medida')->where('und', $und)->exists();
    }

    /** Codigo da unidade como esta cadastrado na base de destino. */
    private function unidadeDaBase($db, string $und): string
    {
        return rtrim((string) $db->table('und_medida')->where('und', $und)->value('und'));
    }

    private function normalizar(array $dados): array
    {
        $conversoes = [];
        foreach ((array) ($dados['und_conv'] ?? []) as $i => $und) {
            $und = trim((string) $und);
            if ($und === '') continue;
            $operador = ($dados['operador'][$i] ?? '*') === '/' ? '/' : '*';
            $fator = $dados['conversao'][$i] ?? 1;
            $conversoes[] = ['und' => $und, 'fator' => is_numeric($fator) && $fator > 0 ? (float) $fator : 1, 'operador' => $operador];
        }

        $mov = strtoupper(substr(trim((string) ($dados['mov_estoque'] ?? 'S')), 0, 1));

        return [
            'grupo' => (int) ($dados['grupo'] ?? 0),
            'subgrupo' => (int) ($dados['SubGrupo'] ?? 0),
            'descricao' => trim((string) ($dados['descricao'] ?? '')),
            'und' => trim((string) ($dados['und'] ?? '')),
            'tipo' => trim((string) ($dados['tipo'] ?? '')),
            'mov_estoque' => $mov === 'N' ? 'N' : 'S',
            'conversoes' => $conversoes,
        ];
    }

    /** @return array<string, string> conexao => nome da empresa (tabela bases do banco de acesso) */
    public function nomesBases(): array
    {
        return BasesSincronizadas::nomes();
    }
}

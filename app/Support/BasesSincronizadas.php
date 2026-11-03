<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * As tres empresas (bases) que recebem os cadastros sincronizados: conexoes de
 * config/database.php, na ordem de gravacao. Os nomes vem da tabela `bases` do
 * banco de acesso (conexao padrao).
 */
class BasesSincronizadas
{
    const BASES = ['schmitt', 'dma', 'dsz'];

    /** @return array<string, string> conexao => nome da empresa */
    public static function nomes(): array
    {
        static $nomes = null;
        if ($nomes !== null) return $nomes;

        try {
            $cadastro = DB::connection(config('database.default'))->table('bases')->pluck('nome', 'base')->all();
        } catch (\Throwable $e) {
            $cadastro = [];
        }
        $nomes = [];
        foreach (self::BASES as $base) $nomes[$base] = $cadastro[$base] ?? strtoupper($base);
        return $nomes;
    }

    /**
     * Executa $callback com uma trava do MySQL (GET_LOCK) na primeira base, para dois
     * cadastros simultaneos nao calcularem o mesmo codigo.
     *
     * @return mixed retorno do callback
     * @throws \RuntimeException quando a trava nao sai em 10 segundos
     */
    public static function comTrava(string $nome, callable $callback, string $mensagemOcupado)
    {
        $controle = DB::connection(self::BASES[0]);
        if ((int) $controle->selectOne('SELECT GET_LOCK(?, 10) AS ok', [$nome])->ok !== 1) {
            throw new \RuntimeException($mensagemOcupado, 409);
        }
        try {
            return $callback();
        } finally {
            $controle->selectOne('SELECT RELEASE_LOCK(?) AS ok', [$nome]);
        }
    }
}

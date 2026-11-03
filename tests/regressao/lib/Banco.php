<?php

/**
 * Acesso ao MariaDB descartavel: consultas (para escolher parametros de rota
 * e conferir o que um fluxo gravou) e o dump normalizado do estado final.
 */
class Banco
{
    public const BASES = ['schmitt', 'dma', 'dsz'];
    public const TODOS = ['schmitt_acesso', 'schmitt', 'dma', 'dsz'];

    private array $pdo = [];

    public function __construct(private string $host = '127.0.0.1', private int $porta = 33061)
    {
    }

    public function pdo(string $banco): PDO
    {
        if (!isset($this->pdo[$banco])) {
            $this->pdo[$banco] = new PDO(
                "mysql:host={$this->host};port={$this->porta};dbname=$banco;charset=utf8",
                'schmitt_app',
                'regressao',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
            );
        }
        return $this->pdo[$banco];
    }

    public function linhas(string $banco, string $sql, array $p = []): array
    {
        $st = $this->pdo($banco)->prepare($sql);
        $st->execute($p);
        return $st->fetchAll();
    }

    public function valor(string $banco, string $sql, array $p = [])
    {
        $st = $this->pdo($banco)->prepare($sql);
        $st->execute($p);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    }

    /**
     * Dump dos 4 bancos, uma tabela por arquivo, com o "agora" normalizado.
     * Feito pelo cliente de dentro do container, para nao depender da versao
     * do cliente MySQL desta maquina.
     */
    public function despejar(string $pasta, Normalizador $norm, string $compose): void
    {
        @mkdir($pasta, 0777, true);
        foreach (self::TODOS as $banco) {
            $cmd = sprintf(
                'docker compose -f %s exec -T mariadb mariadb-dump -uroot -pregressao --skip-dump-date --skip-comments --order-by-primary --skip-extended-insert --lock-all-tables %s 2>/dev/null',
                escapeshellarg($compose),
                escapeshellarg($banco)
            );
            $dump = shell_exec($cmd);
            if (!is_string($dump) || $dump === '') {
                throw new RuntimeException("dump vazio de $banco");
            }
            $tabelas = preg_split('/^-- Table structure for table `([^`]+)`$/m', $dump, -1, PREG_SPLIT_DELIM_CAPTURE);
            if (count($tabelas) < 2) {
                // --skip-comments tira os marcadores; separa pelo DROP TABLE.
                $tabelas = preg_split('/^DROP TABLE IF EXISTS `([^`]+)`;$/m', $dump, -1, PREG_SPLIT_DELIM_CAPTURE);
            }
            for ($i = 1; $i < count($tabelas); $i += 2) {
                $nome = $tabelas[$i];
                $conteudo = $tabelas[$i + 1];
                file_put_contents("$pasta/$banco.$nome.sql", $norm->texto($conteudo));
            }
        }
    }
}

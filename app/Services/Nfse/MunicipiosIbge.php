<?php

namespace App\Services\Nfse;

use App\Support\BaseEmpresa;
use Illuminate\Support\Facades\DB;

/**
 * Municipios do IBGE (anexo A da NFS-e nacional, database/data/ibge_municipios.csv): o cadastro de clientes (cli) guarda so o NOME do
 * municipio e a UF, e a DPS exige o codigo IBGE de 7 digitos. Aqui se resolve nome+UF em codigo e se busca por nome para corrigir cadastros.
 */
class MunicipiosIbge
{
    const UFS = ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'];

    private function db()
    {
        return DB::connection(BaseEmpresa::nome());
    }

    /** MAIUSCULAS, sem acento, so letras/numeros/espaco: "São João d'Oeste" == "SAO JOAO D OESTE". */
    public static function normalizar(?string $s): string
    {
        // tabela fixa em vez de iconv //TRANSLIT: o resultado do iconv muda entre Windows e Linux
        static $acentos = ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
            'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
            'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ç' => 'C', 'Ñ' => 'N'];
        $s = strtoupper(preg_replace('/[^A-Za-z0-9]+/', ' ', strtr((string) $s, $acentos)));

        return trim(preg_replace('/\s+/', ' ', $s));
    }

    /** Carrega (ou recarrega) a tabela nfse_municipios a partir do CSV oficial. Idempotente. */
    public static function carregar($conexao, ?string $csv = null): int
    {
        $csv = $csv ?: database_path('data/ibge_municipios.csv');
        if (! is_file($csv)) {
            throw new NfseException('Arquivo de municípios do IBGE não encontrado: '.$csv);
        }
        $linhas = [];
        $h = fopen($csv, 'r');
        fgets($h);                                                  // cabecalho
        while (($l = fgets($h)) !== false) {
            [$cod, $uf, $nome] = explode(';', rtrim($l, "\r\n"));
            $linhas[] = ['codigo' => $cod, 'uf' => $uf, 'nome' => $nome, 'nome_busca' => self::normalizar($nome)];
        }
        fclose($h);
        foreach (array_chunk($linhas, 500) as $lote) {
            $conexao->table('nfse_municipios')->upsert($lote, ['codigo'], ['uf', 'nome', 'nome_busca']);
        }

        return count($linhas);
    }

    /** @var array<string, array<int, array{codigo:string,nome:string,uf:string}>>|null nome normalizado => municipios (carregado uma vez por instancia) */
    private ?array $indice = null;

    /** A tabela vem da migration 2026_11_26_110000; sem ela a busca de clientes segue funcionando, so que sem resolver o IBGE. */
    public function instalado(): bool
    {
        return \Illuminate\Support\Facades\Schema::connection(BaseEmpresa::nome())->hasTable('nfse_municipios');
    }

    private function indice(): array
    {
        if ($this->indice === null) {
            $this->indice = [];
            foreach ($this->instalado() ? $this->db()->table('nfse_municipios')->get(['codigo', 'nome', 'uf', 'nome_busca']) : [] as $r) {
                $this->indice[$r->nome_busca][] = ['codigo' => $r->codigo, 'nome' => $r->nome, 'uf' => $r->uf];
            }
        }

        return $this->indice;
    }

    /** Codigo IBGE do municipio pelo nome (e UF). Devolve null quando nao acha ou quando o nome e ambiguo sem UF. */
    public function resolver(?string $nome, ?string $uf): ?array
    {
        $n = self::normalizar($nome);
        if ($n === '') {
            return null;
        }
        $achados = $this->indice()[$n] ?? [];
        $uf = strtoupper(trim((string) $uf));
        if (in_array($uf, self::UFS, true)) {
            $achados = array_values(array_filter($achados, fn ($m) => $m['uf'] === $uf));
        }

        return count($achados) === 1 ? $achados[0] : null;
    }

    public function porCodigo(string $codigo): ?array
    {
        $r = $this->db()->table('nfse_municipios')->where('codigo', $codigo)->first(['codigo', 'nome', 'uf']);

        return $r ? (array) $r : null;
    }

    /** Busca por parte do nome (aceita "nome/UF" e "nome UF"), para o campo de municipio da correcao. */
    public function buscar(string $termo, int $limite = 12): array
    {
        $termo = trim($termo);
        $uf = null;
        if (preg_match('~^(.*?)[\s/\-]+([A-Za-z]{2})$~', $termo, $m) && in_array(strtoupper($m[2]), self::UFS, true)) {
            [$termo, $uf] = [$m[1], strtoupper($m[2])];
        }
        $n = self::normalizar($termo);
        if (mb_strlen($n) < 2) {
            return [];
        }
        $q = $this->db()->table('nfse_municipios')->where('nome_busca', 'like', str_replace(['%', '_'], ['\\%', '\\_'], $n).'%');
        if ($uf) {
            $q->where('uf', $uf);
        }

        return $q->orderBy('nome_busca')->orderBy('uf')->limit($limite)->get(['codigo', 'nome', 'uf'])->map(fn ($r) => (array) $r)->all();
    }
}

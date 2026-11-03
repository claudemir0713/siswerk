<?php

namespace App\Services\Cobranca;

/** Formatos comuns aos bancos: textos, documentos, valores, datas e enderecos. */
class Normalizador
{
    /** MAIUSCULAS, sem acento, so A-Z 0-9 e espaco (regra de Itau/Bradesco); $max corta. */
    public function texto(?string $v, int $max = 0): string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return '';
        }
        // transliteracao propria: iconv //TRANSLIT depende do locale/SO (no Windows deixa ~ ` ^ no meio da palavra)
        $t = strtr($v, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
            'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
            'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ç' => 'C', 'Ñ' => 'N', 'º' => 'o', 'ª' => 'a']);
        $t = strtoupper((string) preg_replace('/[^A-Za-z0-9 ]/', ' ', $t));
        $t = trim((string) preg_replace('/\s+/', ' ', $t));

        return $max > 0 ? substr($t, 0, $max) : $t;
    }

    public function digitos(?string $v): string
    {
        return (string) preg_replace('/\D/', '', (string) $v);
    }

    /** [tipo, numero]: tipo 1 = CPF, 2 = CNPJ; null se o tamanho nao bate ou o digito verificador e invalido. */
    public function documento(?string $v): ?array
    {
        $d = $this->digitos($v);
        if (strlen($d) === 11 && $this->cpfValido($d)) {
            return [1, $d];
        }
        if (strlen($d) === 14 && $this->cnpjValido($d)) {
            return [2, $d];
        }

        return null;
    }

    private function cpfValido(string $c): bool
    {
        if (preg_match('/^(\d)\1{10}$/', $c)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $s = 0;
            for ($i = 0; $i < $t; $i++) {
                $s += (int) $c[$i] * (($t + 1) - $i);
            }
            if ((int) $c[$t] !== ((10 * $s) % 11) % 10) {
                return false;
            }
        }

        return true;
    }

    private function cnpjValido(string $c): bool
    {
        if (preg_match('/^(\d)\1{13}$/', $c)) {
            return false;
        }
        foreach ([12 => [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], 13 => [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $pos => $pesos) {
            $s = 0;
            foreach ($pesos as $i => $p) {
                $s += (int) $c[$i] * $p;
            }
            $r = $s % 11;
            if ((int) $c[$pos] !== ($r < 2 ? 0 : 11 - $r)) {
                return false;
            }
        }

        return true;
    }

    /** Trunca (nao arredonda) em $casas, como o Bradesco exige. */
    public function truncar(float|string|null $v, int $casas = 2): string
    {
        $f = 10 ** $casas;

        return number_format(floor(round((float) $v * $f, 6)) / $f, $casas, '.', '');
    }

    /** Itau: valor em 15 inteiros + 2 decimais, sem ponto (R$ 10,00 => "00000000000001000"). */
    public function valor15x2(float|string $v): string
    {
        return str_pad((string) (int) round(((float) $v) * 100), 17, '0', STR_PAD_LEFT);
    }

    /** Itau: percentual em 7 inteiros + 5 decimais, sem ponto (1% => "000000100000"). */
    public function percentual7x5(float|string $v): string
    {
        return str_pad((string) (int) round(((float) $v) * 100000), 12, '0', STR_PAD_LEFT);
    }

    /** Valor devolvido pelo banco (string decimal com ponto, ou centavos inteiros) para float. */
    public function valorRetorno(mixed $v, bool $centavos = false): float
    {
        if ($v === null || $v === '') {
            return 0.0;
        }
        $f = is_string($v) ? (float) str_replace(',', '.', $v) : (float) $v;

        return round($centavos ? $f / 100 : $f, 2);
    }

    /** AAAA-MM-DD, DD/MM/AAAA, DDMMAAAA, AAAAMMDD ou timestamp ISO => AAAA-MM-DD (ou null). */
    public function dataIso(mixed $v): ?string
    {
        $s = trim((string) $v);
        if ($s === '' || $s === '0') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "$m[1]-$m[2]-$m[3]" : null;
        }
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $s, $m) || preg_match('/^(\d{2})(\d{2})(\d{4})$/', $s, $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? "$m[3]-$m[2]-$m[1]" : null;
        }
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "$m[1]-$m[2]-$m[3]" : null;
        }

        return null;
    }

    public function dataPonto(?string $iso): string
    {
        return $iso ? date('d.m.Y', strtotime($iso)) : '';
    }

    public function dataDdmmaaaa(?string $iso): int
    {
        return $iso ? (int) date('dmY', strtotime($iso)) : 0;
    }

    /** "Rua X, 123 - sala 4" => [logradouro, numero, complemento]. */
    public function endereco(?string $e): array
    {
        $e = trim((string) $e);
        if (preg_match('/^(.*?)[,\s]+(\d+[A-Za-z]?)\s*[-,]?\s*(.*)$/u', $e, $m)) {
            return [trim($m[1], " ,-"), $m[2], trim($m[3])];
        }

        return [$e, 'S/N', ''];
    }

    /** CNPJ em raiz(8), filial(4), controle(2). */
    public function partesDocumento(string $d): array
    {
        $d = str_pad($this->digitos($d), 14, '0', STR_PAD_LEFT);

        return [(int) substr($d, 0, 8), (int) substr($d, 8, 4), (int) substr($d, 12, 2)];
    }

    /** Texto seguro para gravar/mostrar (sem quebras, sem dados longos). */
    public function seguro(?string $v, int $max = 255): string
    {
        $t = trim((string) preg_replace('/\s+/', ' ', (string) $v));

        return function_exists('mb_substr') ? mb_substr($t, 0, $max) : substr($t, 0, $max);
    }
}

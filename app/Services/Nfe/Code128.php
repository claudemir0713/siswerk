<?php

namespace App\Services\Nfe;

use InvalidArgumentException;

/** Código de barras CODE-128C da chave de acesso, como o DANFE exige, desenhado em SVG. */
class Code128
{
    /** Larguras alternadas de barra e espaço de cada símbolo (0 a 106). */
    public const PADROES = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    private const INICIO_C = 105;

    private const FIM = 106;

    /** @return int[] início, pares de dígitos, dígito verificador e fim */
    public static function simbolos(string $digitos): array
    {
        if (! preg_match('/^(\d\d)+$/', $digitos)) {
            throw new InvalidArgumentException('O CODE-128C precisa de uma quantidade par de dígitos.');
        }
        $pares = array_map('intval', str_split($digitos, 2));
        $soma = self::INICIO_C;
        foreach ($pares as $i => $valor) {
            $soma += $valor * ($i + 1);
        }

        return [self::INICIO_C, ...$pares, $soma % 103, self::FIM];
    }

    public static function svg(string $digitos): string
    {
        $x = 10; // margem em branco exigida pelos leitores
        $barras = '';
        foreach (self::simbolos($digitos) as $simbolo) {
            foreach (str_split(self::PADROES[$simbolo]) as $i => $largura) {
                if ($i % 2 === 0) {
                    $barras .= '<rect x="'.$x.'" width="'.$largura.'" height="50"/>';
                }
                $x += (int) $largura;
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.($x + 10).' 50" preserveAspectRatio="none" shape-rendering="crispEdges" fill="#000">'.$barras.'</svg>';
    }
}

<?php

namespace App\Services\BotCompras;

/** Datas e quantidades como aparecem nas mensagens do bot. */
class Formato
{
    const DIAS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];

    /** "seg 05/10" */
    public static function data(?string $data): string
    {
        if (!$data) return 'sem data';
        $momento = strtotime($data);
        return self::DIAS[(int) date('w', $momento)] . ' ' . date('d/m', $momento);
    }

    /** 80 -> "80", 0.5 -> "0,5", 2496 -> "2.496" */
    public static function quantidade($valor): string
    {
        return rtrim(rtrim(number_format((float) $valor, 3, ',', '.'), '0'), ',');
    }
}

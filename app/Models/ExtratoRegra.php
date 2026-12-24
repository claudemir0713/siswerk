<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Regra "histórico do extrato → conta, centro de custo, pessoa e série" aprendida a cada lançamento feito pela importação. */
class ExtratoRegra extends Model
{
    protected $table = 'extrato_regras';
    public $timestamps = false;
    protected $guarded = [];

    public function getConnectionName()
    {
        return session()->has('base') ? session('base') : config('database.default');
    }

    /** Histórico sem acentos, números e pontuação ("TARIFA COBRANCA 30/10 0001" → "TARIFA COBRANCA"), para casar o que se repete. */
    public static function chave(string $historico): string
    {
        $t = mb_strtoupper($historico, 'UTF-8');
        $t = strtr($t, ['Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Í' => 'I', 'Ì' => 'I', 'Î' => 'I',
            'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ç' => 'C', 'Ñ' => 'N']);
        $t = preg_replace('/[^A-Z ]+/', ' ', $t);

        return mb_substr(trim(preg_replace('/\s+/', ' ', $t)), 0, 120);
    }

    public static function sinal(float $valor): int
    {
        return $valor < 0 ? -1 : 1;
    }
}

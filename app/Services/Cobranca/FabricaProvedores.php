<?php

namespace App\Services\Cobranca;

use App\Models\Cobranca\ConfiguracaoCobranca;
use App\Models\Cobranca\TituloCobranca;
use App\Services\Cobranca\Bradesco\BradescoProvedor;
use App\Services\Cobranca\Caixa\CaixaProvedor;
use App\Services\Cobranca\Contracts\ProvedorCobranca;
use App\Services\Cobranca\Inter\InterProvedor;
use App\Services\Cobranca\Itau\ItauProvedor;

/** Resolve o adaptador pelo banco da configuracao ou do boleto. Banco novo = uma linha aqui e um adaptador. */
class FabricaProvedores
{
    public const PROVEDORES = ['inter' => InterProvedor::class, 'itau' => ItauProvedor::class, 'bradesco' => BradescoProvedor::class, 'caixa' => CaixaProvedor::class];

    public function para(string $provedor, string $origem = 'usuario'): ProvedorCobranca
    {
        $classe = self::PROVEDORES[$provedor] ?? throw new CobrancaException('Banco desconhecido: '.$provedor);
        $p = app($classe);
        $p->origem = $origem;

        return $p;
    }

    public function daConfig(ConfiguracaoCobranca $c, string $origem = 'usuario'): ProvedorCobranca
    {
        return $this->para((string) $c->provedor, $origem);
    }

    public function doTitulo(TituloCobranca $t, string $origem = 'usuario'): ProvedorCobranca
    {
        return $this->para((string) $t->provedor, $origem);
    }

    public function todos(): array
    {
        $r = [];
        foreach (array_keys(self::PROVEDORES) as $k) {
            $r[$k] = $this->para($k);
        }

        return $r;
    }
}

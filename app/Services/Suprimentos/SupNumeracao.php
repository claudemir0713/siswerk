<?php

namespace App\Services\Suprimentos;

/**
 * Numeração própria do módulo (por empreendimento e tipo), independente de solicitacao_compra_sequencias do cadastro antigo.
 * Deve ser chamada dentro da transação do módulo: a linha da sequência fica travada até o commit, então duas gravações simultâneas
 * nunca recebem o mesmo número. O contador nunca volta, mesmo que o documento seja cancelado.
 */
class SupNumeracao
{
    public static function proximo($db, int $empId, string $tipo): int
    {
        $agora = now();
        $db->table('sup_sequencias')->insertOrIgnore(['emp_id' => $empId, 'tipo' => $tipo, 'ultima_sequencia' => 0, 'created_at' => $agora, 'updated_at' => $agora]);
        $l = $db->table('sup_sequencias')->where('emp_id', $empId)->where('tipo', $tipo)->lockForUpdate()->first();
        $n = (int) $l->ultima_sequencia + 1;
        $db->table('sup_sequencias')->where('id', $l->id)->update(['ultima_sequencia' => $n, 'updated_at' => $agora]);
        return $n;
    }
}

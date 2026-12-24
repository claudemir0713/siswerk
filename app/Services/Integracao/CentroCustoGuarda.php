<?php

namespace App\Services\Integracao;

use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Guarda financeira do centro de custo do empreendimento. Toda operação que gera parcela ou lançamento no `fluxo` legado
 * precisa de um `ca_cod` válido: não nulo, diferente de 0 e existente na tabela `ca`. É a mesma regra (e a mesma mensagem)
 * que os demais módulos já aplicam com `!$e->ca_cod`, acrescida da conferência de existência em `ca`.
 *
 * Só LÊ (uma consulta em `ca`): não cria centro de custo, não altera o empreendimento e não grava nada. Cada bloqueio fica
 * registrado em log (laravel.log, nível warning) com o serviço, o empreendimento, o usuário e o motivo; o log fica fora da
 * transação do serviço, então não se perde quando ela é desfeita.
 */
class CentroCustoGuarda
{
    /**
     * @param  \Illuminate\Database\ConnectionInterface  $db  conexão da base ativa (a mesma do serviço)
     * @param  object  $emp  linha de emp_empreendimentos
     * @param  string  $origem  serviço/ação que pediu a conferência (vai para o log)
     * @return int  o ca_cod validado
     * @throws TerrenoException
     */
    public static function exigir($db, $emp, string $origem): int
    {
        $ca = (int) ($emp->ca_cod ?? 0);
        if ($ca <= 0) {
            self::bloquear($emp, $origem, $emp->ca_cod ?? null, 'sem centro de custo (NULL ou 0)');
            throw new TerrenoException('O empreendimento não tem centro de custo (ca) definido.');
        }
        if (!$db->table('ca')->where('Cod', $ca)->exists()) {
            self::bloquear($emp, $origem, $ca, 'centro de custo inexistente na tabela ca');
            throw new TerrenoException('O centro de custo (ca) ' . $ca . ' do empreendimento não existe no cadastro de centros de custo. Regularize o vínculo antes de gerar parcelas ou lançamentos financeiros.');
        }

        return $ca;
    }

    private static function bloquear($emp, string $origem, $ca, string $motivo): void
    {
        try {
            Log::warning('Operação financeira bloqueada: ' . $motivo, [
                'origem' => $origem,
                'emp_id' => $emp->id ?? null,
                'emp_codigo' => $emp->codigo ?? null,
                'ca_cod' => $ca,
                'usuario_id' => Auth::id(),
            ]);
        } catch (\Throwable $e) {
            // o log nunca pode impedir o bloqueio
        }
    }
}

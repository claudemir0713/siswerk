<?php

namespace App\Support;

/**
 * Aparencia do status do pedido de compra na listagem (/pedido).
 * So decide classe, icone e texto exibido; o valor gravado no banco nao muda.
 * Status gravados pelo sistema: ABERTO, PARCIAL, ATENDIDO.
 */
class StatusPedido
{
    /** chave normalizada => [classe, icone Font Awesome, texto exibido (null = o original)] */
    private const MAPA = [
        'ABERTO'                => ['pedido-status-aberto', 'fa-circle', 'ABERTO'],
        'PARCIAL'               => ['pedido-status-parcial', 'fa-adjust', 'PARCIALMENTE ATENDIDO'],
        'PARCIALMENTE ATENDIDO' => ['pedido-status-parcial', 'fa-adjust', 'PARCIALMENTE ATENDIDO'],
        'ATENDIDO'              => ['pedido-status-atendido', 'fa-check', 'ATENDIDO'],
        'CANCELADO'             => ['pedido-status-cancelado', 'fa-ban', 'CANCELADO'],
        'ENCERRADO'             => ['pedido-status-encerrado', 'fa-lock', 'ENCERRADO'],
        'DIVERGENTE'            => ['pedido-status-divergente', 'fa-exclamation-triangle', 'DIVERGENTE'],
    ];

    /** Maiusculas e sem acento, so para comparar. */
    private static function normalizar($status): string
    {
        $texto = mb_strtoupper(trim((string) $status), 'UTF-8');
        return strtr($texto, ['Á'=>'A','À'=>'A','Â'=>'A','Ã'=>'A','É'=>'E','Ê'=>'E','Í'=>'I','Ó'=>'O','Ô'=>'O','Õ'=>'O','Ú'=>'U','Ü'=>'U','Ç'=>'C']);
    }

    public static function badge($status): string
    {
        [$classe, $icone, $texto] = self::MAPA[self::normalizar($status)] ?? ['pedido-status-default', 'fa-circle', (string) $status];
        return '<span class="pedido-status ' . $classe . '"><i class="fas ' . $icone . '"></i> ' . e($texto) . '</span>';
    }
}

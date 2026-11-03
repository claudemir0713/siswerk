<?php

namespace App\Support;

/**
 * Aparencia do status da solicitacao de compra nas listagens.
 * So decide classe e icone; o texto exibido e o valor original, sem alteracao.
 */
class StatusSolicitacao
{
    /** chave normalizada => [classe, icone Font Awesome] */
    private const MAPA = [
        'RASCUNHO'              => ['status-rascunho', 'fa-pencil-alt'],
        'EM ANALISE'            => ['status-analise', 'fa-search'],
        'SOLICITADO'            => ['status-aguardando', 'fa-hourglass-half'],
        'AGUARDANDO COMPRA'     => ['status-aguardando', 'fa-hourglass-half'],
        'PARCIAL'               => ['status-parcial', 'fa-adjust'],
        'PARCIALMENTE ATENDIDO' => ['status-parcial', 'fa-adjust'],
        'PEDIDO GERADO'         => ['status-pedido', 'fa-check'],
        'NOTA GERADA'           => ['status-concluido', 'fa-check-double'],
        'CONCLUIDO'             => ['status-concluido', 'fa-check-double'],
        'CANCELADO'             => ['status-cancelado', 'fa-times'],
    ];

    /** Maiusculas e sem acento, so para comparar. */
    private static function normalizar($status): string
    {
        $texto = mb_strtoupper(trim((string) $status), 'UTF-8');
        return strtr($texto, ['Á'=>'A','À'=>'A','Â'=>'A','Ã'=>'A','É'=>'E','Ê'=>'E','Í'=>'I','Ó'=>'O','Ô'=>'O','Õ'=>'O','Ú'=>'U','Ü'=>'U','Ç'=>'C']);
    }

    /** Texto exibido; o valor interno (ex.: EM ANALISE) nao muda, so a exibicao ganha acento. */
    private const ROTULOS = ['EM ANALISE' => 'EM ANÁLISE'];

    public static function rotulo($status): string
    {
        $texto = (string) $status;
        return self::ROTULOS[self::normalizar($texto)] ?? $texto;
    }

    public static function badge($status): string
    {
        [$classe, $icone] = self::MAPA[self::normalizar($status)] ?? ['status-default', 'fa-circle'];
        return '<span class="status-badge ' . $classe . '"><i class="fas ' . $icone . '"></i> ' . e(self::rotulo($status)) . '</span>';
    }
}

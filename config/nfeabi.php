<?php

// Web services da NF-e ABI, por ambiente (1 = produção, 2 = homologação).
// Fonte: https://dfe-portal.svrs.rs.gov.br/NFABI/Servicos (lido em 14/12/2026). A produção ainda não tem endereços de envio.
$homologacao = 'https://homologacao.nfeabi.fazenda.pr.gov.br/nfeabi/';

return [
    'status' => [1 => env('NFEABI_URL_STATUS_PRODUCAO'), 2 => env('NFEABI_URL_STATUS_HOMOLOGACAO', $homologacao.'NFeABIStatusServico')],
    'autorizacao' => [1 => env('NFEABI_URL_AUTORIZACAO_PRODUCAO'), 2 => env('NFEABI_URL_AUTORIZACAO_HOMOLOGACAO', $homologacao.'NFeABIAutorizacao')],
    'consulta' => [1 => env('NFEABI_URL_CONSULTA_PRODUCAO'), 2 => env('NFEABI_URL_CONSULTA_HOMOLOGACAO', $homologacao.'NFeABIConsulta')],

    'evento' => [1 => env('NFEABI_URL_EVENTO_PRODUCAO'), 2 => env('NFEABI_URL_EVENTO_HOMOLOGACAO', $homologacao.'NFeABIRecepcaoEvento')],

    // QR-Code e consulta pública: o portal só lista os de produção; o manual permite o mesmo endereço nos dois ambientes
    'qrcode' => env('NFEABI_URL_QRCODE', 'https://www.fazenda.pr.gov.br/nfeabi/qrcode'),
    'url_chave' => env('NFEABI_URL_CHAVE', 'https://www.fazenda.pr.gov.br/nfeabi'),

    'xsd' => resource_path('nfeabi/xsd/1.00'),
];

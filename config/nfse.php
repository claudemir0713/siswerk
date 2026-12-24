<?php

/**
 * Emissao de NFS-e pelo padrao nacional (Sefin Nacional / Emissor Nacional). Tudo que pode mudar (enderecos, nomes dos campos do envelope,
 * algoritmos da assinatura, versao do leiaute) fica aqui ou no .env. Dados fiscais do prestador e dos servicos (cTribNac, aliquota de ISS,
 * retencoes, IBS/CBS) NAO ficam aqui: ficam nas tabelas nfse_configuracoes e nfse_servicos, editaveis sem mexer no codigo.
 *
 * Fontes: Manual do Emissor Publico Nacional (API SN-NFSe v1.0), Guia das APIs do ADN v1.1, XSD v1.01 e Anexo I (leiaute da DPS).
 * Itens marcados "CONFIRMAR" nao constam nos manuais lidos e devem ser conferidos no Swagger da producao restrita antes de usar.
 */
return [
    // Emitir/cancelar em PRODUCAO (ambiente 1) so com "Emissao em producao" liberada na Configuracao do prestador (nfse_configuracoes.producao_liberada).

    'timeout' => (int) env('NFSE_TIMEOUT', 30),

    'versao_leiaute' => '1.01',
    'ver_aplic' => env('NFSE_VER_APLIC', 'siswerk-1.0'),
    'fuso' => 'America/Sao_Paulo',

    // distribuicao das NFS-e recebidas (Ambiente de Dados Nacional, somente leitura) e horario da busca diaria
    'adn_url' => env('NFSE_ADN_URL', 'https://adn.nfse.gov.br/contribuintes'),
    'adn_horario' => env('NFSE_ADN_HORARIO', '05:30'),

    // pasta dos XSD oficiais (resources/nfse/xsd/<versao>/)
    'xsd_dir' => resource_path('nfse/xsd'),

    // CONFIRMAR: base dos endpoints derivada das paginas de documentacao do gov.br (".../docs/index"); conferir no Swagger.
    // 'xsd' = pasta em resources/nfse/xsd/ usada para validar a DPS antes de enviar. 'dps_rtc' = leiaute novo (reforma tributaria): finNFSe e indDest
    // obrigatorios na DPS. A producao restrita ja roda o esquema de 24/11/2026 (confirmado: a Sefin rejeitou a DPS antiga com E1235, exigindo finNFSe);
    // a producao segue no esquema de 09/02/2026 ate o governo publicar o novo. Quando migrar, basta trocar estas duas chaves (ou o .env).
    'ambientes' => [
        1 => ['nome' => 'Produção', 'sefin' => env('NFSE_SEFIN_PRODUCAO', 'https://sefin.nfse.gov.br/SefinNacional'),
            'xsd' => env('NFSE_XSD_PRODUCAO', '1.01'), 'dps_rtc' => (bool) env('NFSE_DPS_RTC_PRODUCAO', false)],
        2 => ['nome' => 'Produção restrita (homologação)', 'sefin' => env('NFSE_SEFIN_RESTRITA', 'https://sefin.producaorestrita.nfse.gov.br/API/SefinNacional'),
            'xsd' => env('NFSE_XSD_RESTRITA', '1.01-restrita-20261124'), 'dps_rtc' => (bool) env('NFSE_DPS_RTC_RESTRITA', true)],
    ],

    // caminhos relativos a base (manual do Emissor Publico: itens 1.2 a 1.5)
    'caminhos' => [
        'emitir' => '/nfse',                              // POST
        'consultar' => '/nfse/{chave}',                   // GET
        'consultar_dps' => '/dps/{id}',                   // GET (devolve a chave) / HEAD (so informa se existe)
        'eventos' => '/nfse/{chave}/eventos',             // POST (registrar) / GET (consultar)
        'convenio' => '/parametros_municipais/{municipio}/convenio',
        'servico' => '/parametros_municipais/{municipio}/{servico}',
    ],

    // CONFIRMAR: o manual diz so "arquivo XML da DPS"; o corpo do POST vem do Swagger. Padrao: JSON com o XML em GZip+Base64.
    'envio' => [
        'compactar' => true,                              // false = envia o XML puro no campo
        'campo_dps' => 'dpsXmlGZipB64',
        'campo_evento' => 'pedidoRegistroEventoXmlGZipB64',
    ],
    'resposta' => [
        'campo_nfse' => 'nfseXmlGZipB64',
        'campo_evento' => 'eventoXmlGZipB64',
        'campo_chave' => 'chaveAcesso',
        'campo_id_dps' => 'idDps',
        'campo_erros' => 'erros',
    ],

    // Manual do Sistema Nacional NFS-e (item 6.1.4 "Padrao de Assinatura Digital"): RSA-SHA1 + digest SHA-1, enveloped + C14N,
    // certificado ICP-Brasil A1/A3 e cadeia EndCertOnly (so o certificado do usuario final no KeyInfo). Ajustavel por .env se a Sefin mudar.
    'assinatura' => [
        'digest' => env('NFSE_ASSINATURA_DIGEST', 'sha1'),                 // sha1|sha256
        'algoritmo' => env('NFSE_ASSINATURA_ALGORITMO', 'rsa-sha1'),       // rsa-sha1|rsa-sha256
        'incluir_cadeia' => (bool) env('NFSE_ASSINATURA_CADEIA', false),   // false = EndCertOnly (padrao do manual)
    ],

    // valores iniciais ao criar uma configuracao (a tela/banco pode sobrescrever)
    'padroes' => [
        'cod_municipio' => '4214805',                     // Rio do Sul/SC
        'op_simp_nac' => 1,                               // 1 = nao optante (Lucro Real)
        'reg_esp_trib' => 0,                              // 0 = nenhum
        'ambiente' => 2,                                  // comeca em homologacao
    ],
];

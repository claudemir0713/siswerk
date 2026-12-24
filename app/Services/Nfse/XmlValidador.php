<?php

namespace App\Services\Nfse;

/** Valida o XML contra os XSD oficiais (resources/nfse/xsd/<versao>/) antes de assinar e enviar. */
class XmlValidador
{
    const ARQUIVOS = ['DPS' => 'DPS_v%s.xsd', 'NFSe' => 'NFSe_v%s.xsd', 'pedRegEvento' => 'pedRegEvento_v%s.xsd', 'evento' => 'evento_v%s.xsd'];

    /**
     * @param  string  $tipo  DPS | NFSe | pedRegEvento | evento
     * @return string[] mensagens de erro (vazio = valido)
     */
    public function validar(string $xml, string $tipo, ?string $versao = null, ?string $pasta = null): array
    {
        $versao = $versao ?: (string) config('nfse.versao_leiaute', '1.01');
        $pasta = $pasta ?: $versao;                                  // pasta do pacote de XSD (ex.: "1.01" ou "1.01-restrita-20261124")
        $arquivo = sprintf(self::ARQUIVOS[$tipo] ?? '', $versao);
        $xsd = rtrim((string) config('nfse.xsd_dir'), '/\\').DIRECTORY_SEPARATOR.$pasta.DIRECTORY_SEPARATOR.$arquivo;
        if (! isset(self::ARQUIVOS[$tipo]) || ! is_file($xsd)) {
            throw new NfseException("Esquema XSD não encontrado para $tipo (pacote $pasta).");
        }

        $uso = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $doc = new \DOMDocument();
            if (! $doc->loadXML($xml)) {
                return $this->erros();
            }
            if ($doc->schemaValidate($xsd)) {
                return [];
            }

            return $this->erros();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($uso);
        }
    }

    private function erros(): array
    {
        $r = [];
        foreach (libxml_get_errors() as $e) {
            $r[] = trim($e->message).' (linha '.$e->line.')';
        }

        return $r ?: ['XML inválido.'];
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Nfse\DpsBuilder;
use App\Services\Nfse\XmlValidador;
use Illuminate\Console\Command;

/**
 * Gera uma DPS de exemplo e valida no XSD oficial, sem banco, sem certificado e sem rede.
 * Serve para conferir com o contador como cada dado fiscal vira campo do XML (cTribNac, aliquota, retencoes, IBS/CBS).
 */
class NfseExemplo extends Command
{
    protected $signature = 'nfse:exemplo
        {--cnpj=11444777000161 : CNPJ do prestador (fictício por padrão)}
        {--valor=1000 : valor do serviço}
        {--ctribnac=100101 : código de tributação nacional (6 dígitos)}
        {--aliquota=5 : alíquota de ISS em %}
        {--irrf=0 : retenção de IRRF em % sobre o valor}
        {--csll=0 : retenção de CSLL em %}
        {--ibscbs= : arquivo JSON com o grupo IBSCBS}';

    protected $description = 'Gera e valida (XSD) uma DPS de exemplo da NFS-e nacional, sem enviar nada';

    public function handle(): int
    {
        $valor = (float) $this->option('valor');
        $dados = [
            'ambiente' => 2, 'data_emissao' => new \DateTimeImmutable('now'), 'serie' => '1', 'n_dps' => 1,
            'competencia' => date('Y-m-d'), 'cod_municipio' => config('nfse.padroes.cod_municipio'),
            'prestador' => ['cnpj' => $this->option('cnpj'), 'op_simp_nac' => config('nfse.padroes.op_simp_nac'), 'reg_esp_trib' => config('nfse.padroes.reg_esp_trib')],
            'tomador' => ['cnpj' => '11222333000181', 'nome' => 'TOMADOR DE EXEMPLO LTDA'],
            'servico' => ['c_trib_nac' => $this->option('ctribnac'), 'descricao' => 'Serviço de exemplo'],
            'valores' => [
                'servico' => $valor, 'trib_issqn' => 1, 'tp_ret_issqn' => 1, 'aliquota_iss' => $this->option('aliquota'),
                'ret_irrf' => round($valor * (float) $this->option('irrf') / 100, 2), 'ret_csll' => round($valor * (float) $this->option('csll') / 100, 2),
            ],
        ];
        if ($arq = $this->option('ibscbs')) {
            $json = is_file($arq) ? json_decode((string) file_get_contents($arq), true) : null;
            if (! is_array($json)) {
                $this->error('Arquivo IBSCBS inválido (JSON esperado).');

                return self::FAILURE;
            }
            $dados['ibscbs'] = $json;
        }

        [$xml, $id] = (new DpsBuilder())->dps($dados);
        $this->line($xml);
        $this->newLine();
        $this->info("Id da DPS: $id");
        $erros = (new XmlValidador())->validar($xml, 'DPS');
        if ($erros) {
            $this->error('Reprovada no XSD:');
            foreach ($erros as $e) {
                $this->line(' - '.$e);
            }

            return self::FAILURE;
        }
        $this->info('Válida no XSD 1.01 (não foi assinada nem enviada).');

        return self::SUCCESS;
    }
}

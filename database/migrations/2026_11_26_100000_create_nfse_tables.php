<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Emissao de NFS-e (padrao nacional). Tudo configuravel por tabela, sem valor fiscal fixo no codigo:
 *  - nfse_configuracoes: prestador (CNPJ, IM, municipio, regime), ambiente, serie e numeracao da DPS, IBS/CBS padrao.
 *  - nfse_servicos: catalogo de servicos (cTribNac, aliquota de ISS, retencoes, IBS/CBS por servico).
 *  - nfse_notas: cada DPS/NFS-e, com o XML enviado, o XML devolvido, chave de acesso, status e erros.
 *  - nfse_eventos: cancelamento e demais eventos da nota.
 * Idempotente e por base: so cria onde a base tem a tabela empresa. Decimais usam colunas simples e JSON fica em text (MySQL antigo).
 */
class CreateNfseTables extends Migration
{
    private function conexoes(): array
    {
        $lista = [];
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') === 'mysql') {
                $lista[] = $nome;
            }
        }
        return $lista;
    }

    /** Cria as tabelas que ainda nao existem no schema informado (usado tambem pelos testes, em SQLite). */
    public static function criar($s): void
    {
        if (!$s->hasTable('nfse_configuracoes')) {
            $s->create('nfse_configuracoes', function (Blueprint $t) {
                $t->increments('id');
                $t->string('cnpj', 14);
                $t->string('im', 30)->nullable();
                $t->string('razao', 150)->nullable();
                $t->string('cod_municipio', 7)->default('4214805');
                $t->unsignedTinyInteger('ambiente')->default(2);          // 1 producao, 2 producao restrita
                $t->string('serie', 5)->default('1');
                $t->unsignedBigInteger('proximo_numero')->default(1);     // proximo nDPS livre desta serie/ambiente
                $t->unsignedTinyInteger('op_simp_nac')->default(1);       // 1 nao optante, 2 MEI, 3 ME/EPP
                $t->unsignedTinyInteger('reg_esp_trib')->default(0);
                $t->string('versao_leiaute', 4)->default('1.01');
                $t->text('info_complementar')->nullable();               // xInfComp padrao
                $t->text('ibscbs_padrao')->nullable();                   // JSON do grupo IBSCBS usado quando o servico nao tem o seu
                $t->boolean('ativo')->default(true);
                $t->boolean('producao_liberada')->default(false);      // libera emitir/cancelar de verdade quando ambiente = 1 (tela de Configuracao)
                $t->timestamp('created_at')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unique(['cnpj', 'ambiente', 'serie'], 'nfse_cfg_unica');
            });
        }
        if (!$s->hasTable('nfse_servicos')) {
            $s->create('nfse_servicos', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('config_id')->index();
                $t->string('codigo', 30);                                 // codigo interno (ex.: LOC-IMOVEL)
                $t->string('descricao', 150);
                $t->string('c_trib_nac', 6);                              // item(2) + subitem(2) + desdobro(2) da LC 116
                $t->string('c_trib_mun', 3)->nullable();
                $t->string('c_nbs', 9)->nullable();
                $t->text('x_desc_serv');                                  // texto que sai na nota
                $t->unsignedTinyInteger('trib_issqn')->default(1);        // 1 tributavel, 2 imunidade, 3 exportacao, 4 nao incidencia
                $t->unsignedTinyInteger('tp_ret_issqn')->default(1);      // 1 nao retido, 2 retido pelo tomador, 3 pelo intermediario
                $t->decimal('aliquota_iss', 5, 2)->nullable();            // % (ex.: 5.00)
                $t->string('pis_cofins_cst', 2)->nullable();              // vazio = nao informa PIS/COFINS na DPS
                $t->decimal('pis_aliq', 5, 2)->nullable();
                $t->decimal('cofins_aliq', 5, 2)->nullable();
                $t->unsignedTinyInteger('pis_cofins_ret')->nullable();    // tpRetPisCofins
                $t->decimal('ret_irrf_pct', 7, 4)->nullable();            // % sobre o valor do servico
                $t->decimal('ret_csll_pct', 7, 4)->nullable();
                $t->decimal('ret_cp_pct', 7, 4)->nullable();
                $t->text('ibscbs')->nullable();                           // JSON do grupo IBSCBS deste servico
                $t->boolean('ativo')->default(true);
                $t->timestamp('created_at')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unique(['config_id', 'codigo'], 'nfse_srv_unico');
            });
        }
        if (!$s->hasTable('nfse_notas')) {
            $s->create('nfse_notas', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('config_id')->index();
                $t->unsignedInteger('servico_id')->nullable();
                $t->unsignedInteger('cliente_id')->nullable()->index();   // cli.Cod
                $t->text('tomador');                                      // JSON (snapshot do tomador no momento da emissao)
                $t->date('competencia');
                $t->decimal('valor_servico', 15, 2);
                $t->unsignedTinyInteger('ambiente');
                $t->string('serie', 5);
                $t->unsignedBigInteger('n_dps');
                $t->string('id_dps', 45)->index();
                $t->string('status', 20)->default('rascunho')->index();  // rascunho|enviando|emitida|rejeitada|cancelada
                $t->longText('dps_xml')->nullable();
                $t->longText('nfse_xml')->nullable();
                $t->string('chave_acesso', 50)->nullable()->index();
                $t->string('numero_nfse', 20)->nullable();
                $t->text('erros')->nullable();                            // JSON [{Codigo, Descricao}]
                $t->text('resposta')->nullable();                         // corpo bruto (truncado) para suporte
                $t->string('origem', 40)->nullable();                     // futuro: contrato / recebimento do mes
                $t->unsignedInteger('origem_id')->nullable();
                $t->unsignedInteger('usuario_id')->nullable();
                $t->timestamp('emitida_em')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unique(['config_id', 'ambiente', 'serie', 'n_dps'], 'nfse_nota_dps');
            });
        }
        if (!$s->hasTable('nfse_eventos')) {
            $s->create('nfse_eventos', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('nota_id')->index();
                $t->string('tipo', 6);                                    // 101101 = cancelamento
                $t->unsignedTinyInteger('motivo_codigo')->nullable();
                $t->text('motivo')->nullable();
                $t->longText('xml')->nullable();
                $t->string('status', 20)->default('enviando');            // enviando|registrado|rejeitado
                $t->text('erros')->nullable();
                $t->text('resposta')->nullable();
                $t->unsignedInteger('usuario_id')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->timestamp('updated_at')->nullable();
            });
        }
    }

    public function up()
    {
        foreach ($this->conexoes() as $nome) {
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('empresa')) {
                    continue;
                }
                self::criar($s);
            } catch (\Throwable $e) {
                // base inacessivel neste ambiente: segue para as demais
            }
        }
    }

    public function down()
    {
        // intencionalmente vazio: as notas emitidas sao documento fiscal e nao podem ser perdidas por rollback
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NFS-e recebidas pela distribuicao do Ambiente de Dados Nacional (ADN).
 *  - nfse_recebidas: uma linha por NFS-e (chave de acesso), com o XML no proprio banco.
 *  - nfse_recebidas_eventos: cancelamentos e demais eventos, por NSU.
 *  - nfse_dist_controle: ultimo NSU lido por CNPJ.
 * Idempotente e por base: so cria onde a base tem a tabela empresa.
 */
class CreateNfseRecebidasTables extends Migration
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

    public static function criar($s): void
    {
        if (!$s->hasTable('nfse_recebidas')) {
            $s->create('nfse_recebidas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('nsu');
                $t->string('chave', 50)->unique();
                $t->string('papel', 10);                         // tomador | prestador | outro (em relacao a empresa)
                $t->string('numero', 20)->nullable();
                $t->string('prestador_cnpj', 14)->nullable()->index();
                $t->string('prestador_nome', 150)->nullable();
                $t->string('tomador_cnpj', 14)->nullable();
                $t->string('tomador_nome', 150)->nullable();
                $t->dateTime('dh_emissao')->nullable()->index();
                $t->date('competencia')->nullable();
                $t->string('municipio', 80)->nullable();
                $t->string('c_trib_nac', 10)->nullable();
                $t->text('descricao')->nullable();
                $t->decimal('valor_servico', 15, 2)->default(0);
                $t->decimal('valor_liquido', 15, 2)->default(0);
                $t->decimal('valor_cbs', 15, 2)->default(0);
                $t->boolean('cancelada')->default(false);
                $t->mediumText('xml');
                $t->timestamps();
            });
        }
        if (!$s->hasTable('nfse_recebidas_eventos')) {
            $s->create('nfse_recebidas_eventos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('nsu')->unique();
                $t->string('chave', 50)->index();
                $t->string('tipo', 80)->nullable();
                $t->mediumText('xml')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }
        if (!$s->hasTable('nfse_dist_controle')) {
            $s->create('nfse_dist_controle', function (Blueprint $t) {
                $t->increments('id');
                $t->string('cnpj', 14)->unique();
                $t->unsignedBigInteger('ultimo_nsu')->default(0);
                $t->dateTime('ultima_consulta')->nullable();
                $t->string('ultimo_status', 250)->nullable();
                $t->timestamps();
            });
        }
    }

    public function up()
    {
        foreach ($this->conexoes() as $nome) {
            try {
                $s = Schema::connection($nome);
                if ($s->hasTable('empresa')) {
                    self::criar($s);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
        // intencionalmente vazio: os XMLs recebidos nao devem ser descartados por rollback
    }
}

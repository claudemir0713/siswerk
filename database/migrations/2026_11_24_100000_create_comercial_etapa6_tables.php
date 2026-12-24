<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comercial e Vendas, etapa 6: permutas na venda (bens recebidos como parte do pagamento) com documentos, avaliação,
 * análise jurídica, aprovação por alçada, transferência, recebimento e liquidação da parcela. Só cria tabelas com_*
 * (InnoDB), onde existe a etapa 5. O bem recebido é registrado no cadastro legado `permutas` (patrimônio) pelo serviço
 * existente; nada legado é alterado ou excluído.
 */
class CreateComercialEtapa6Tables extends Migration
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

    public function up()
    {
        foreach ($this->conexoes() as $nome) {
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('com_reajuste_regras')) {
                    continue;
                }
                $this->criar($s);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function tabela($s, string $nome, callable $def): void
    {
        if (!$s->hasTable($nome)) {
            $s->create($nome, function (Blueprint $t) use ($def) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $def($t);
            });
        }
    }

    private function criar($s): void
    {
        $this->tabela($s, 'com_permutas', function (Blueprint $t) {
            $t->string('numero', 20)->unique();
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('proposta_id')->index();
            $t->unsignedInteger('contrato_id')->nullable()->index();
            $t->unsignedInteger('unidade_id');
            $t->string('situacao', 18)->default('OFERECIDO');
            $t->string('tipo_bem', 14);
            $t->string('descricao', 255);
            $t->string('proprietario', 150)->nullable();
            $t->string('identificacao', 120)->nullable();                     // matricula, placa, registro...
            $t->string('localizacao', 200)->nullable();
            $t->text('onus')->nullable();
            $t->decimal('valor_informado', 16, 2);                            // dito pelo cliente: nunca aceito automaticamente
            $t->string('avaliador', 120)->nullable();
            $t->date('data_avaliacao')->nullable();
            $t->decimal('valor_avaliado', 16, 2)->nullable();
            $t->decimal('valor_aprovado', 16, 2)->nullable();                 // unico valor usado na composicao do preco
            $t->decimal('diferenca', 16, 2)->nullable();                      // informado - aprovado
            $t->decimal('diferenca_pct', 9, 4)->nullable();
            $t->text('parecer_juridico')->nullable();
            $t->string('juridico_por', 100)->nullable();
            $t->dateTime('juridico_em')->nullable();
            $t->string('condicao_transferencia', 22)->default('NA_ASSINATURA');
            $t->text('condicao_suspensiva')->nullable();
            $t->tinyInteger('suspensiva_cumprida')->default(0);
            $t->date('prazo_transferencia')->nullable();
            $t->decimal('despesas', 16, 2)->default(0);
            $t->decimal('tributos', 16, 2)->default(0);
            $t->date('data_transferencia')->nullable();
            $t->date('data_recebimento')->nullable();
            $t->unsignedInteger('legado_permuta_id')->nullable();           // registro no cadastro legado `permutas`
            $t->text('motivo')->nullable();
            $t->string('decidido_por', 100)->nullable();
            $t->unsignedInteger('decidido_por_id')->nullable();
            $t->dateTime('decidido_em')->nullable();
            $t->unsignedInteger('criado_por_id')->nullable();
            $t->string('criado_por', 100)->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->timestamps();
        });
        $this->tabela($s, 'com_permuta_documentos', function (Blueprint $t) {
            $t->unsignedInteger('permuta_id')->index();
            $t->string('tipo', 16);
            $t->string('nome_arquivo', 200);
            $t->string('caminho', 255);
            $t->string('hash_sha256', 64);
            $t->unsignedInteger('tamanho')->default(0);
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down()
    {
        // Intencionalmente nao apaga dados (tabelas com_*).
    }
}

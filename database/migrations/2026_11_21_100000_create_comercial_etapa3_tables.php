<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comercial e Vendas, etapa 3: reservas (com sinal, documentos, prorrogações e liberação por vencimento). Só cria tabelas
 * com_* (InnoDB), onde existe a etapa 2. Reservas nunca são excluídas: o histórico é preservado.
 */
class CreateComercialEtapa3Tables extends Migration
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
                if (!$s->hasTable('com_propostas')) {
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
        $this->tabela($s, 'com_reservas', function (Blueprint $t) {
            $t->string('numero', 20)->unique();
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('unidade_id')->index();
            $t->unsignedInteger('proposta_id')->nullable()->index();
            $t->unsignedInteger('tabela_id')->nullable();
            $t->unsignedInteger('oportunidade_id')->nullable();
            $t->unsignedInteger('lead_id')->nullable();                       // comprador principal (reserva sem proposta)
            $t->string('situacao', 12)->default('ATIVA');
            $t->string('origem', 12)->default('PROPOSTA');                    // PROPOSTA | AUTORIZACAO
            $t->text('autorizacao')->nullable();                              // justificativa da reserva sem proposta
            $t->unsignedInteger('autorizada_por_id')->nullable();
            $t->string('corretor', 100)->nullable();
            $t->dateTime('inicio');
            $t->dateTime('vencimento');
            $t->decimal('sinal_previsto', 16, 2)->default(0);
            $t->decimal('sinal_recebido', 16, 2)->default(0);
            $t->string('sinal_destino', 10)->nullable();                      // destino do sinal no cancelamento
            $t->string('analise', 10)->default('PENDENTE');                   // PENDENTE | APROVADA | REPROVADA
            $t->text('analise_obs')->nullable();
            $t->unsignedInteger('analise_por_id')->nullable();
            $t->dateTime('analise_em')->nullable();
            $t->tinyInteger('bloqueia_liberacao')->default(0);                // excecao: nao liberar automaticamente
            $t->string('bloqueia_motivo', 255)->nullable();
            $t->tinyInteger('vencida_pendente')->default(0);                  // vencida, mas com excecao: decisao manual
            $t->unsignedSmallInteger('prorrogacoes')->default(0);
            $t->text('motivo')->nullable();                                   // cancelamento / vencimento
            $t->text('observacoes')->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'com_reserva_sinais', function (Blueprint $t) {
            $t->unsignedInteger('reserva_id')->index();
            $t->decimal('valor', 16, 2);
            $t->date('data_recebimento');
            $t->string('forma', 14);
            $t->string('documento', 60)->nullable();                          // comprovante / nosso numero
            $t->string('observacao', 255)->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        $this->tabela($s, 'com_reserva_documentos', function (Blueprint $t) {
            $t->unsignedInteger('reserva_id')->index();
            $t->string('tipo', 24);
            $t->string('situacao', 10)->default('PENDENTE');                  // PENDENTE | RECEBIDO
            $t->string('nome_arquivo', 200)->nullable();
            $t->string('caminho', 255)->nullable();
            $t->string('hash_sha256', 64)->nullable();
            $t->unsignedInteger('tamanho')->default(0);
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
            $t->unique(['reserva_id', 'tipo'], 'com_resdoc_tipo');
        });
        $this->tabela($s, 'com_reserva_prorrogacoes', function (Blueprint $t) {
            $t->unsignedInteger('reserva_id')->index();
            $t->dateTime('vencimento_anterior');
            $t->dateTime('vencimento_novo');
            $t->text('justificativa');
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

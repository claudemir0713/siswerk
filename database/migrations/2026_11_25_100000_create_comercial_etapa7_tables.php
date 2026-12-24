<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comercial e Vendas, etapa 7: renegociações do contrato ativo (reparcelamento, antecipação, carência e quitação com
 * desconto). Cria com_renegociacoes, com_reneg_parcelas (fotografia ANTES x DEPOIS) e com_reneg_documentos, e acrescenta
 * duas colunas NULAS a com_recebiveis (reneg_id e substituido_por) para ligar o recebível novo à renegociação e o antigo
 * (que nunca é apagado) ao que o substituiu. Nada legado é alterado ou excluído.
 */
class CreateComercialEtapa7Tables extends Migration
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
                if (!$s->hasTable('com_permutas')) {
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
        $this->tabela($s, 'com_renegociacoes', function (Blueprint $t) {
            $t->string('numero', 20)->unique();                                // RNG-{emp}-{seq}
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('contrato_id')->index();
            $t->string('tipo', 14);                                            // REPARCELAMENTO | ANTECIPACAO | CARENCIA | QUITACAO
            $t->string('situacao', 18)->default('SIMULADA')->index();          // SIMULADA | AGUARDA_APROVACAO | APROVADA | APLICADA | RECUSADA | CANCELADA
            $t->date('data_base');
            $t->text('motivo')->nullable();                                    // justificativa de quem propõe
            $t->longText('parametros');                                        // JSON dos parametros da simulacao
            $t->decimal('saldo_antes', 16, 2)->default(0);
            $t->decimal('saldo_depois', 16, 2)->default(0);
            $t->decimal('desconto', 16, 2)->default(0);
            $t->decimal('acrescimos', 16, 2)->default(0);                      // juros / encargos negociados
            $t->unsignedSmallInteger('qtd_antes')->default(0);
            $t->unsignedSmallInteger('qtd_depois')->default(0);
            $t->longText('comparativo')->nullable();                           // JSON antes x depois
            $t->string('hash_simulacao', 64)->nullable();
            $t->string('alcada_tipo', 20)->nullable();
            $t->decimal('alcada_valor', 16, 4)->nullable();                    // valor (R$ ou %) comparado com a alcada
            $t->unsignedInteger('termo_versao')->nullable();                   // versao do aditivo em com_contrato_versoes (tipo ADITIVO)
            $t->string('termo_hash', 64)->nullable();
            $t->dateTime('termo_em')->nullable();
            $t->string('chave_aplicacao', 24)->nullable()->unique();          // idempotencia da aplicacao
            $t->dateTime('aplicada_em')->nullable();
            $t->string('aplicada_por', 100)->nullable();
            $t->text('parecer')->nullable();                                   // justificativa da decisao
            $t->string('decidido_por', 100)->nullable();
            $t->unsignedInteger('decidido_por_id')->nullable();
            $t->dateTime('decidido_em')->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->unsignedInteger('criado_por_id')->nullable();
            $t->string('criado_por', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'com_reneg_parcelas', function (Blueprint $t) {
            $t->unsignedInteger('reneg_id')->index();
            $t->string('lado', 6);                                             // ANTES | DEPOIS
            $t->unsignedSmallInteger('ordem');
            $t->unsignedInteger('recebivel_id')->nullable();                   // ANTES: recebivel substituido; DEPOIS: recebivel criado
            $t->string('tipo', 14);
            $t->date('vencimento')->nullable();
            $t->decimal('valor', 16, 2);
            $t->unsignedInteger('fluxo_n')->nullable();
            $t->text('fluxo_anterior')->nullable();                            // ANTES: Valor/ValorVenc/Doc/Obs do titulo antes da substituicao (permite restaurar)
        });
        $this->tabela($s, 'com_reneg_documentos', function (Blueprint $t) {
            $t->unsignedInteger('reneg_id')->index();
            $t->string('tipo', 20);                                            // TERMO_ASSINADO | COMPROVANTE | OUTRO
            $t->string('nome_arquivo', 200);
            $t->string('caminho', 255);
            $t->string('hash_sha256', 64);
            $t->unsignedInteger('tamanho')->default(0);
            $t->date('assinado_em')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        if ($s->hasTable('com_recebiveis')) {
            foreach (['reneg_id', 'substituido_por'] as $col) {
                if (!$s->hasColumn('com_recebiveis', $col)) {
                    $s->table('com_recebiveis', function (Blueprint $t) use ($col) {
                        $t->unsignedInteger($col)->nullable()->index();
                    });
                }
            }
        }
    }

    public function down()
    {
        // Intencionalmente vazio: nao removemos dados comerciais.
    }
}

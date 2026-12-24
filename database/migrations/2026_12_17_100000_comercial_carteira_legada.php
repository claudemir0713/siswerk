<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comercial, etapa 5 da independência: carteira de vendas do cadastro antigo (reservas*) trazida para estrutura própria, JUNTÁVEL
 * por SQL com o restante do Comercial e SEM nenhum efeito financeiro:
 *  - com_leg_empreendimentos: um por centro de custo (ca) com unidades no cadastro antigo; liga a emp_empreendimentos quando existir;
 *  - com_leg_unidades: uma por linha de `reservas` (reserva_id único = id antigo), com situação normalizada, hash da origem para
 *    detectar mudança, e `extras` (JSON) com o que não virou coluna (arquiteto, designer, moeda...); nunca é excluída (ausente_em);
 *  - com_leg_movimentos: histórico de `reservas_movimentacao` (mov_id único);
 *  - com_leg_titulos: retrato dos títulos do fluxo com id_reserva (fluxo_n único), lido pela ponte financeira; o fluxo não é alterado;
 *  - com_leg_execucoes / com_leg_historicos: cada importação e cada mudança aplicada (antes/depois).
 * Contratos, propostas e recebíveis NÃO são inventados: o cadastro antigo não os tem. Só cria tabelas novas; nada legado é alterado.
 */
class ComercialCarteiraLegada extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('com_unidades') || !$s->hasTable('emp_empreendimentos') || !$s->hasTable('emp_unidades')) {
                    continue;
                }
                $this->aplicar($s);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function aplicar($s): void
    {
        if (!$s->hasTable('com_leg_empreendimentos')) {
            $s->create('com_leg_empreendimentos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('ca_cod')->unique();                         // reservas.centro_custo = ca.Cod
                $t->string('nome', 160);
                $t->string('cidade', 80)->nullable();
                $t->string('uf', 2)->nullable();
                $t->unsignedInteger('emp_id')->nullable()->index();             // emp_empreendimentos, quando o mesmo ca já foi constituído
                $t->timestamps();
                $t->foreign('emp_id', 'fk_com_legemp_emp_id')->references('id')->on('emp_empreendimentos')->onDelete('restrict')->onUpdate('restrict');
            });
        }
        if (!$s->hasTable('com_leg_unidades')) {
            $s->create('com_leg_unidades', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('leg_emp_id')->index();
                $t->unsignedInteger('reserva_id')->unique();                     // reservas.Id (cadastro antigo)
                $t->unsignedInteger('grupo_id')->nullable();
                $t->unsignedInteger('ca_cod')->index();
                $t->string('numero', 30);
                $t->text('descricao')->nullable();
                $t->unsignedSmallInteger('vagas')->default(0);
                $t->decimal('area_m2', 12, 2)->nullable();
                $t->decimal('area_total_m2', 12, 2)->nullable();
                $t->decimal('valor_negociado', 16, 2)->nullable();
                $t->decimal('valor_permuta', 16, 2)->nullable();
                $t->decimal('cubs', 16, 4)->nullable();
                $t->date('data_base')->nullable();
                $t->date('dt_reserva')->nullable();
                $t->date('entrega_data')->nullable();
                $t->decimal('comissao_valor', 16, 2)->nullable();
                $t->string('status_legado', 30)->nullable();                     // Vendido | Disponivel | Reservado
                $t->string('situacao', 12)->index();                              // DISPONIVEL | RESERVADA | VENDIDA | OUTRA
                $t->unsignedInteger('cli_cod')->nullable()->index();             // cli.Cod (legado, sem FK)
                $t->string('cliente_nome', 255)->nullable();
                $t->longText('extras')->nullable();                               // JSON com o restante da linha antiga
                $t->char('hash_origem', 64);
                $t->dateTime('origem_atualizada_em')->nullable();
                $t->dateTime('ausente_em')->nullable();                            // a linha sumiu do cadastro antigo (nunca apagamos aqui)
                $t->unsignedInteger('emp_unidade_id')->nullable()->index();      // emp_unidades, se a unidade também existir na Estruturação
                $t->unsignedInteger('versao')->default(1);
                $t->timestamps();
                $t->index(['ca_cod', 'numero'], 'com_legun_ca_num');
                $t->foreign('leg_emp_id', 'fk_com_legun_legemp_id')->references('id')->on('com_leg_empreendimentos')->onDelete('restrict')->onUpdate('restrict');
                $t->foreign('emp_unidade_id', 'fk_com_legun_empun_id')->references('id')->on('emp_unidades')->onDelete('restrict')->onUpdate('restrict');
            });
        }
        if (!$s->hasTable('com_leg_movimentos')) {
            $s->create('com_leg_movimentos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('leg_unidade_id')->index();
                $t->unsignedInteger('mov_id')->unique();                         // reservas_movimentacao.Id
                $t->string('indicador', 255)->nullable();
                $t->string('cliente_nome', 255)->nullable();
                $t->text('obs')->nullable();
                $t->date('dt_movimento')->nullable();
                $t->date('dt_reserva')->nullable();
                $t->string('status', 30)->nullable();
                $t->string('usuario', 100)->nullable();
                $t->dateTime('origem_criado_em')->nullable();
                $t->timestamps();
                $t->foreign('leg_unidade_id', 'fk_com_legmov_legun_id')->references('id')->on('com_leg_unidades')->onDelete('restrict')->onUpdate('restrict');
            });
        }
        if (!$s->hasTable('com_leg_titulos')) {
            $s->create('com_leg_titulos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('leg_unidade_id')->index();
                $t->unsignedInteger('fluxo_n')->unique();                        // fluxo.N (legado, sem FK)
                $t->string('doc', 30)->nullable();
                $t->string('tipo', 10)->nullable();
                $t->date('vencimento')->nullable();
                $t->decimal('valor', 16, 2)->default(0);
                $t->date('data_pagto')->nullable();
                $t->decimal('valor_pago', 16, 2)->nullable();
                $t->string('situacao', 10)->default('ABERTA');                  // ABERTA | PAGA
                $t->dateTime('ausente_em')->nullable();
                $t->dateTime('retrato_em');
                $t->timestamps();
                $t->foreign('leg_unidade_id', 'fk_com_legtit_legun_id')->references('id')->on('com_leg_unidades')->onDelete('restrict')->onUpdate('restrict');
            });
        }
        if (!$s->hasTable('com_leg_execucoes')) {
            $s->create('com_leg_execucoes', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('tipo', 12);                                           // IMPORTACAO | TITULOS | SIMULACAO
                $t->unsignedInteger('criadas')->default(0);
                $t->unsignedInteger('atualizadas')->default(0);
                $t->unsignedInteger('inalteradas')->default(0);
                $t->unsignedInteger('ausentes')->default(0);
                $t->unsignedInteger('movimentos')->default(0);
                $t->unsignedInteger('titulos')->default(0);
                $t->text('resumo')->nullable();
                $t->unsignedInteger('usuario_id')->nullable();
                $t->string('usuario', 100)->nullable();
                $t->timestamps();
            });
        }
        if (!$s->hasTable('com_leg_historicos')) {
            $s->create('com_leg_historicos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('execucao_id')->index();
                $t->unsignedInteger('leg_unidade_id')->nullable()->index();
                $t->string('acao', 20);                                           // CRIADA | ATUALIZADA | AUSENTE | REAPARECEU
                $t->longText('antes')->nullable();
                $t->longText('depois')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->foreign('execucao_id', 'fk_com_leghist_exec_id')->references('id')->on('com_leg_execucoes')->onDelete('restrict')->onUpdate('restrict');
            });
        }
    }

    public function down()
    {
    }
}

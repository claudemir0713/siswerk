<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suprimentos e Contratos, etapa 2: alçadas de compra, cotações a partir das solicitações, fornecedores convidados, propostas
 * (preços por item, com documento e SHA-256), mapa comparativo e adjudicação aprovada por alçada. Só cria tabelas sup_* (InnoDB).
 * As tabelas legadas cotacao* (2018, sem tela nem vínculo com empreendimento) NÃO são alteradas: servem só de referência de preço.
 */
class CreateSuprimentosEtapa2Tables extends Migration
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
                if (!$s->hasTable('sup_solicitacoes')) {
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
        $this->tabela($s, 'sup_alcadas', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->nullable()->index();                 // vazio = todos os empreendimentos
            $t->unsignedInteger('usuario_id')->index();
            $t->string('perfil', 60)->nullable();
            $t->string('tipo_operacao', 20);
            $t->decimal('limite', 16, 4);
            $t->tinyInteger('ativo')->default(1);
            $t->unsignedInteger('usuario_cad_id')->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'sup_cotacoes', function (Blueprint $t) {
            $t->string('numero', 24)->unique();                                // SUPC-{emp}-{seq}
            $t->unsignedInteger('emp_id')->index();
            $t->string('descricao', 150);
            $t->string('situacao', 18)->default('RASCUNHO')->index();
            $t->date('prazo_resposta')->nullable();
            $t->unsignedSmallInteger('min_propostas')->default(3);
            $t->text('dispensa_minimo')->nullable();                           // justificativa quando o minimo foi dispensado
            $t->decimal('valor_orcado', 16, 2)->default(0);
            $t->decimal('valor_adjudicado', 16, 2)->default(0);
            $t->decimal('acima_orcado_pct', 9, 4)->default(0);                 // maior excesso de preço unitário sobre o orçado
            $t->decimal('nao_menor_pct', 9, 4)->default(0);                    // maior excesso do vencedor sobre o menor preço
            $t->text('alcadas')->nullable();                                   // JSON: tipo/valor exigido
            $t->string('hash_adjudicacao', 64)->nullable();
            $t->text('motivo')->nullable();
            $t->unsignedInteger('adjudicada_por_id')->nullable();
            $t->string('adjudicada_por', 100)->nullable();
            $t->unsignedInteger('decidido_por_id')->nullable();
            $t->string('decidido_por', 100)->nullable();
            $t->dateTime('decidido_em')->nullable();
            $t->text('parecer')->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->unsignedInteger('criado_por_id')->nullable();
            $t->string('criado_por', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'sup_cotacao_itens', function (Blueprint $t) {
            $t->unsignedInteger('cotacao_id')->index();
            $t->unsignedInteger('sol_item_id')->index();                       // sup_solicitacao_itens.id
            $t->unsignedInteger('plano_item_id')->nullable();
            $t->unsignedInteger('prod_id')->nullable();
            $t->string('descricao', 200);
            $t->string('unidade', 10);
            $t->decimal('quantidade', 16, 4);
            $t->decimal('valor_orcado_unit', 16, 6)->default(0);               // valor estimado do plano / quantidade orçada
            $t->decimal('ref_legado_unit', 16, 4)->nullable();                 // último preço cotado no cadastro antigo (apenas referência)
            $t->date('ref_legado_data')->nullable();
            $t->unique(['cotacao_id', 'sol_item_id'], 'sup_cot_it_uq');
        });
        $this->tabela($s, 'sup_cotacao_fornecedores', function (Blueprint $t) {
            $t->unsignedInteger('cotacao_id')->index();
            $t->unsignedInteger('fornecedor_cli');                             // cli.Cod
            $t->string('nome', 150);
            $t->string('situacao', 10)->default('CONVIDADO');                  // CONVIDADO | RESPONDEU | DECLINOU
            $t->unsignedSmallInteger('prazo_entrega_dias')->nullable();
            $t->string('cond_pgto', 120)->nullable();
            $t->date('validade_proposta')->nullable();
            $t->decimal('frete_valor', 16, 2)->default(0);
            $t->text('obs')->nullable();
            $t->text('motivo_declinio')->nullable();
            $t->dateTime('respondida_em')->nullable();
            $t->unsignedInteger('revisao')->default(0);
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
            $t->unique(['cotacao_id', 'fornecedor_cli'], 'sup_cot_for_uq');
        });
        $this->tabela($s, 'sup_cotacao_precos', function (Blueprint $t) {
            $t->unsignedInteger('cotacao_item_id')->index();
            $t->unsignedInteger('cotacao_fornecedor_id')->index();
            $t->decimal('vlr_unit', 16, 4);
            $t->decimal('desconto_pct', 7, 4)->default(0);
            $t->decimal('ipi_pct', 7, 4)->default(0);
            $t->decimal('total', 16, 2);                                       // quantidade x unitário x (1-desc) x (1+ipi), em centavos exatos
            $t->string('obs', 200)->nullable();
            $t->unique(['cotacao_item_id', 'cotacao_fornecedor_id'], 'sup_cot_pr_uq');
        });
        $this->tabela($s, 'sup_cotacao_documentos', function (Blueprint $t) {
            $t->unsignedInteger('cotacao_fornecedor_id')->index();
            $t->string('nome_arquivo', 200);
            $t->string('caminho', 255);
            $t->string('hash_sha256', 64);
            $t->unsignedInteger('tamanho')->default(0);
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        $this->tabela($s, 'sup_cotacao_adjudicacoes', function (Blueprint $t) {
            $t->unsignedInteger('cotacao_id')->index();
            $t->unsignedInteger('cotacao_item_id');
            $t->unsignedInteger('cotacao_fornecedor_id');
            $t->decimal('quantidade', 16, 4);
            $t->decimal('vlr_unit', 16, 4);
            $t->decimal('valor_item', 16, 2);
            $t->decimal('frete_rateado', 16, 2)->default(0);
            $t->decimal('valor_total', 16, 2);
            $t->decimal('acima_orcado_pct', 9, 4)->default(0);
            $t->decimal('acima_menor_pct', 9, 4)->default(0);
            $t->text('justificativa')->nullable();
            $t->unique(['cotacao_id', 'cotacao_item_id'], 'sup_cot_adj_uq');
        });
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

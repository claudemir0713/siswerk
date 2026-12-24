<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suprimentos e Contratos, etapa 4: contratos de empreitada, serviço e fornecimento (itens ligados ao plano de compras, cronograma
 * físico-financeiro, retenção e garantias), minuta versionada e imutável, assinaturas registradas manualmente (arquivo com
 * SHA-256) e aditivos com aprovação por alçada. Só cria tabelas sup_* (InnoDB). Não gera títulos no financeiro (etapa 5).
 */
class CreateSuprimentosEtapa4Tables extends Migration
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
                if (!$s->hasTable('sup_pedidos')) {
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
        $this->tabela($s, 'sup_contratos', function (Blueprint $t) {
            $t->string('numero', 24)->unique();                                // SUPCT-{emp}-{seq}
            $t->unsignedInteger('emp_id')->index();
            $t->string('tipo', 14);                                            // EMPREITADA | SERVICO | FORNECIMENTO
            $t->string('situacao', 22)->default('RASCUNHO')->index();
            $t->unsignedInteger('fornecedor_cli');
            $t->string('fornecedor_nome', 150);
            $t->text('objeto');
            $t->decimal('valor', 16, 2)->default(0);
            $t->decimal('valor_original', 16, 2)->default(0);                  // antes dos aditivos
            $t->decimal('valor_orcado', 16, 2)->default(0);
            $t->decimal('retencao_pct', 7, 4)->default(0);
            $t->decimal('garantia_pct', 7, 4)->default(0);
            $t->text('garantias')->nullable();
            $t->date('prazo_inicio')->nullable();
            $t->date('prazo_fim')->nullable();
            $t->unsignedInteger('conta_id')->nullable();
            $t->decimal('estouro_valor', 16, 2)->default(0);
            $t->decimal('estouro_aprovado', 16, 2)->default(0);
            $t->text('alcadas')->nullable();                                   // JSON: tipo/valor exigido na aprovação
            $t->unsignedInteger('minuta_versao')->default(0);
            $t->string('hash_conteudo', 64)->nullable();
            $t->dateTime('enviado_assinatura_em')->nullable();
            $t->dateTime('ativado_em')->nullable();
            $t->string('ativado_por', 100)->nullable();
            $t->text('motivo')->nullable();
            $t->text('parecer')->nullable();
            $t->unsignedInteger('decidido_por_id')->nullable();
            $t->string('decidido_por', 100)->nullable();
            $t->dateTime('decidido_em')->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->unsignedInteger('criado_por_id')->nullable();
            $t->string('criado_por', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'sup_contrato_itens', function (Blueprint $t) {
            $t->unsignedInteger('contrato_id')->index();
            $t->unsignedInteger('plano_item_id')->nullable();
            $t->string('chave', 40)->index();                                  // item do plano (controle orçamentário)
            $t->string('descricao', 200);
            $t->string('unidade', 10);
            $t->decimal('quantidade', 16, 4);
            $t->decimal('vlr_unit', 16, 4);
            $t->decimal('valor_total', 16, 2);
            $t->decimal('orcado_valor', 16, 2)->default(0);                    // parte do orçado do plano correspondente à quantidade
        });
        $this->tabela($s, 'sup_contrato_parcelas', function (Blueprint $t) {
            $t->unsignedInteger('contrato_id')->index();
            $t->unsignedSmallInteger('ordem');
            $t->string('descricao', 150);
            $t->decimal('percentual', 9, 4);
            $t->decimal('valor', 16, 2);
            $t->date('vencimento')->nullable();
            $t->string('condicao', 150)->nullable();                           // marco físico / condição de liberação
            $t->unsignedInteger('aditivo_id')->nullable();                     // parcela criada por aditivo
            $t->unique(['contrato_id', 'ordem'], 'sup_ct_parc_uq');
        });
        $this->tabela($s, 'sup_contrato_versoes', function (Blueprint $t) {
            $t->unsignedInteger('contrato_id')->index();
            $t->unsignedInteger('versao');
            $t->string('tipo', 10)->default('MINUTA');                         // MINUTA | ADITIVO
            $t->longText('conteudo');
            $t->string('hash_sha256', 64);
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['contrato_id', 'versao', 'tipo'], 'sup_ct_ver_uq');
        });
        $this->tabela($s, 'sup_contrato_assinaturas', function (Blueprint $t) {
            $t->unsignedInteger('contrato_id')->index();
            $t->unsignedInteger('aditivo_id')->nullable();
            $t->string('papel', 14);                                           // CONTRATANTE | CONTRATADA
            $t->string('nome', 150);
            $t->string('situacao', 10)->default('PENDENTE');                   // PENDENTE | ASSINADO
            $t->date('assinado_em')->nullable();
            $t->string('nome_arquivo', 200)->nullable();
            $t->string('caminho', 255)->nullable();
            $t->string('hash_sha256', 64)->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'sup_aditivos', function (Blueprint $t) {
            $t->unsignedInteger('contrato_id')->index();
            $t->unsignedSmallInteger('numero');                                // sequencial por contrato
            $t->string('tipo', 12);                                            // VALOR | PRAZO | VALOR_PRAZO
            $t->string('situacao', 18)->default('RASCUNHO');                   // RASCUNHO | AGUARDA_APROVACAO | APROVADO | APLICADO | RECUSADO | CANCELADO
            $t->unsignedInteger('contrato_item_id')->nullable();               // item que recebe o acréscimo/redução
            $t->decimal('delta_valor', 16, 2)->default(0);
            $t->date('novo_prazo_fim')->nullable();
            $t->date('vencimento_parcela')->nullable();                        // acréscimo vira parcela nova nesta data
            $t->text('motivo');
            $t->decimal('estouro_valor', 16, 2)->default(0);
            $t->text('alcadas')->nullable();
            $t->unsignedInteger('termo_versao')->nullable();
            $t->string('termo_hash', 64)->nullable();
            $t->text('parecer')->nullable();
            $t->unsignedInteger('decidido_por_id')->nullable();
            $t->string('decidido_por', 100)->nullable();
            $t->dateTime('decidido_em')->nullable();
            $t->dateTime('aplicado_em')->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->unsignedInteger('criado_por_id')->nullable();
            $t->string('criado_por', 100)->nullable();
            $t->timestamps();
            $t->unique(['contrato_id', 'numero'], 'sup_adit_uq');
        });
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

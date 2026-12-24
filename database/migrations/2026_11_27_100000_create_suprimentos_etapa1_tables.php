<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suprimentos e Contratos, etapa 1: permissões/acessos/histórico do módulo, plano de compras (snapshot imutável do orçamento
 * aprovado) e solicitações de compra ligadas ao cadastro legado. Só cria tabelas sup_* (InnoDB) em bases que já têm o
 * Orçamento Executivo. Nada legado é alterado ou excluído.
 */
class CreateSuprimentosEtapa1Tables extends Migration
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
                if (!$s->hasTable('orc_compras') || !$s->hasTable('emp_empreendimentos')) {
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
        $this->tabela($s, 'sup_permissoes', function (Blueprint $t) {
            $t->unsignedInteger('usuario_id')->index();
            $t->string('acao', 30);
            $t->decimal('valor_limite', 16, 2)->nullable();
            $t->timestamps();
            $t->unique(['usuario_id', 'acao'], 'sup_perm_uq');
        });
        $this->tabela($s, 'sup_acessos', function (Blueprint $t) {
            $t->unsignedInteger('usuario_id')->index();
            $t->unsignedInteger('emp_id');
            $t->timestamps();
            $t->unique(['usuario_id', 'emp_id'], 'sup_acc_uq');
        });
        $this->tabela($s, 'sup_historicos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->string('entidade', 20)->nullable()->index();
            $t->unsignedInteger('entidade_id')->nullable();
            $t->string('acao', 80);
            $t->string('origem', 30)->nullable();
            $t->longText('dados_anteriores')->nullable();
            $t->longText('dados_novos')->nullable();
            $t->text('justificativa')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        $this->tabela($s, 'sup_planos', function (Blueprint $t) {
            $t->unsignedInteger('emp_id');
            $t->unsignedInteger('versao');
            $t->unsignedInteger('orc_id');
            $t->unsignedInteger('orc_versao');
            $t->string('situacao', 10)->default('VIGENTE');                    // VIGENTE | SUPERADO | CANCELADO
            $t->string('hash_conteudo', 64);
            $t->unsignedInteger('itens_qtd')->default(0);
            $t->unsignedInteger('itens_ignorados')->default(0);                // linhas sem quantidade líquida a comprar
            $t->decimal('total_estimado', 16, 2)->default(0);
            $t->text('motivo')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
            $t->unique(['emp_id', 'versao'], 'sup_plano_uq');
        });
        $this->tabela($s, 'sup_plano_itens', function (Blueprint $t) {
            $t->unsignedInteger('plano_id')->index();
            $t->unsignedInteger('orc_compra_id')->nullable();
            $t->string('chave', 40)->index();                                  // identifica o item entre versões do plano
            $t->string('tipo', 12);
            $t->unsignedInteger('prod_id')->nullable();                        // prod.Id do cadastro de produtos (legado)
            $t->string('descricao', 200);
            $t->string('unidade', 10);
            $t->string('mes', 7);                                              // AAAA-MM da necessidade
            $t->decimal('qtd_orcada', 16, 4);
            $t->decimal('valor_estimado', 16, 2)->default(0);
            $t->tinyInteger('sem_produto')->default(0);
        });
        $this->tabela($s, 'sup_solicitacoes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('plano_id')->index();
            $t->unsignedInteger('solicitacao_id')->unique();                   // solicitacao_compras.id (legado)
            $t->string('numero', 30);
            $t->string('situacao', 10)->default('ATIVA');                      // ATIVA | CANCELADA
            $t->tinyInteger('excedente')->default(0);
            $t->text('justificativa')->nullable();
            $t->text('motivo_cancelamento')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'sup_solicitacao_itens', function (Blueprint $t) {
            $t->unsignedInteger('sup_solicitacao_id')->index();
            $t->unsignedInteger('plano_item_id')->index();
            $t->string('chave', 40)->index();
            $t->unsignedInteger('solicitacao_item_id')->nullable();           // solicitacao_compra_items.id (legado)
            $t->decimal('quantidade', 16, 4);
            $t->decimal('valor_estimado', 16, 2)->default(0);
            $t->decimal('excedente_qtd', 16, 4)->default(0);
        });
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

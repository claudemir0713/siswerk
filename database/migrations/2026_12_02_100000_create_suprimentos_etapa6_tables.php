<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suprimentos e Contratos, etapa 6: fornecedores. Qualificação por empresa (a base ativa) sobre o cadastro existente (cli, Forn = -1),
 * documentos e certidões com validade (arquivo com SHA-256, versões que substituem sem apagar), avaliações de desempenho imutáveis
 * e bloqueio. Só cria tabelas sup_* (InnoDB). O cadastro de clientes/fornecedores NÃO é alterado.
 */
class CreateSuprimentosEtapa6Tables extends Migration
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
                if (!$s->hasTable('sup_retencoes')) {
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
        $this->tabela($s, 'sup_fornecedores', function (Blueprint $t) {
            $t->unsignedInteger('fornecedor_cli')->unique();                   // cli.Cod
            $t->string('nome', 150);
            $t->string('situacao', 12)->default('EM_ANALISE');                 // EM_ANALISE | QUALIFICADO | REPROVADO | BLOQUEADO
            $t->string('categorias', 255)->nullable();
            $t->text('observacoes')->nullable();
            $t->date('qualificado_em')->nullable();
            $t->date('validade_qualificacao')->nullable();
            $t->string('qualificado_por', 100)->nullable();
            $t->text('motivo')->nullable();                                    // motivo do último bloqueio/reprovação
            $t->decimal('nota_media', 5, 2)->nullable();
            $t->unsignedInteger('avaliacoes_qtd')->default(0);
            $t->unsignedInteger('versao')->default(1);
            $t->unsignedInteger('criado_por_id')->nullable();
            $t->string('criado_por', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'sup_forn_documentos', function (Blueprint $t) {
            $t->unsignedInteger('fornecedor_cli')->index();
            $t->string('tipo', 20);
            $t->string('numero', 60)->nullable();
            $t->date('emissao')->nullable();
            $t->date('validade')->nullable();
            $t->tinyInteger('substituido')->default(0);                        // 1 = há versão mais nova do mesmo tipo
            $t->string('nome_arquivo', 200);
            $t->string('caminho', 255);
            $t->string('hash_sha256', 64);
            $t->unsignedInteger('tamanho')->default(0);
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        $this->tabela($s, 'sup_forn_avaliacoes', function (Blueprint $t) {
            $t->unsignedInteger('fornecedor_cli')->index();
            $t->string('ref_tipo', 10);                                        // CONTRATO | PEDIDO
            $t->unsignedInteger('ref_id');
            $t->decimal('nota_prazo', 4, 1);
            $t->decimal('nota_qualidade', 4, 1);
            $t->decimal('nota_preco', 4, 1);
            $t->decimal('nota_atendimento', 4, 1);
            $t->decimal('nota', 5, 2);                                         // média ponderada
            $t->text('comentario')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['fornecedor_cli', 'ref_tipo', 'ref_id'], 'sup_aval_uq');
        });
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

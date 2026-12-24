<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comercial e Vendas, etapa 4: contratos (partes, parcelas, versões de minuta, assinaturas), recebíveis idempotentes e
 * previsão de comissão. Só cria tabelas com_* (InnoDB), onde existe a etapa 3. Nada legado é alterado nem excluído.
 */
class CreateComercialEtapa4Tables extends Migration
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
                if (!$s->hasTable('com_reservas')) {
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
        $this->tabela($s, 'com_contratos', function (Blueprint $t) {
            $t->string('numero', 20)->unique();
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('unidade_id')->index();
            $t->unsignedInteger('reserva_id')->unique();
            $t->unsignedInteger('proposta_id')->index();
            $t->unsignedInteger('tabela_id')->nullable();
            $t->unsignedInteger('oportunidade_id')->nullable();
            $t->string('situacao', 22)->default('RASCUNHO');                  // RASCUNHO | AGUARDANDO_ASSINATURA | ATIVO | CANCELADO
            $t->decimal('preco', 16, 2);
            $t->decimal('permuta_valor', 16, 2)->default(0);
            $t->decimal('saldo_financeiro', 16, 2)->default(0);
            $t->string('indice_ate', 30)->nullable();
            $t->string('indice_apos', 30)->nullable();
            $t->decimal('juros_apos_pct', 9, 4)->default(0);
            $t->string('evento_transicao', 30)->default('ENTREGA_CHAVES');   // evento contratual que encerra a 1a fase de reajuste (etapa 5)
            $t->date('data_chaves_prevista')->nullable();
            $t->decimal('comissao_pct', 9, 4)->default(0);
            $t->text('garantias')->nullable();
            $t->text('complementos_ids')->nullable();                         // vagas/depositos incluidos (JSON)
            $t->longText('quadro_resumo')->nullable();                        // JSON
            $t->unsignedInteger('minuta_versao')->default(0);
            $t->string('hash_conteudo', 64)->nullable();
            $t->dateTime('enviado_assinatura_em')->nullable();
            $t->dateTime('ativado_em')->nullable();
            $t->string('ativado_por', 100)->nullable();
            $t->text('motivo')->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'com_contrato_partes', function (Blueprint $t) {
            $t->unsignedInteger('contrato_id')->index();
            $t->unsignedInteger('lead_id');
            $t->string('papel', 14);
            $t->decimal('participacao_pct', 7, 4)->default(100);
            $t->unsignedInteger('cli_cod')->nullable();                       // cadastro legado (cli), criado/vinculado na ativacao
            $t->unique(['contrato_id', 'lead_id'], 'com_ctr_parte');
        });
        $this->tabela($s, 'com_contrato_parcelas', function (Blueprint $t) {
            $t->unsignedInteger('contrato_id')->index();
            $t->string('tipo', 14);
            $t->unsignedSmallInteger('ordem');
            $t->date('vencimento')->nullable();
            $t->decimal('valor', 16, 2);
            $t->string('indice', 30)->nullable();
            $t->unique(['contrato_id', 'ordem'], 'com_ctr_parc');
        });
        $this->tabela($s, 'com_contrato_versoes', function (Blueprint $t) {
            $t->unsignedInteger('contrato_id')->index();
            $t->unsignedInteger('versao');
            $t->string('tipo', 12)->default('MINUTA');
            $t->longText('conteudo');
            $t->string('hash_sha256', 64);
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['contrato_id', 'versao', 'tipo'], 'com_ctr_ver');
        });
        $this->tabela($s, 'com_contrato_assinaturas', function (Blueprint $t) {
            $t->unsignedInteger('contrato_id')->index();
            $t->unsignedInteger('lead_id')->nullable();                       // vazio = empresa vendedora
            $t->string('papel', 14);
            $t->string('nome', 150);
            $t->tinyInteger('obrigatoria')->default(1);
            $t->string('situacao', 10)->default('PENDENTE');                  // PENDENTE | ASSINADO
            $t->string('metodo', 12)->default('MANUAL');                      // registro manual do documento assinado (sem provedor eletronico nesta fase)
            $t->date('assinado_em')->nullable();
            $t->string('nome_arquivo', 200)->nullable();
            $t->string('caminho', 255)->nullable();
            $t->string('hash_sha256', 64)->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'com_recebiveis', function (Blueprint $t) {
            $t->string('chave', 40)->unique();                                // idempotencia: C{contrato}-{ordem}
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('contrato_id')->index();
            $t->unsignedInteger('unidade_id');
            $t->unsignedSmallInteger('ordem');
            $t->string('tipo', 14);
            $t->date('vencimento')->nullable();
            $t->decimal('valor_original', 16, 2);
            $t->decimal('valor_recebido', 16, 2)->default(0);
            $t->string('situacao', 20)->default('ABERTA');                    // ABERTA | RECEBIDA_NA_RESERVA | NAO_FINANCEIRA (permuta) | SUBSTITUIDA
            $t->unsignedInteger('cli_cod')->nullable();
            $t->unsignedInteger('fluxo_n')->nullable();                       // titulo gerado no fluxo legado
            $t->string('indice', 30)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'com_comissoes', function (Blueprint $t) {
            $t->unsignedInteger('contrato_id')->unique();
            $t->unsignedInteger('emp_id')->index();
            $t->string('corretor', 100)->nullable();
            $t->string('imobiliaria', 100)->nullable();
            $t->decimal('percentual', 9, 4)->default(0);
            $t->decimal('base_valor', 16, 2)->default(0);
            $t->decimal('valor_previsto', 16, 2)->default(0);
            $t->string('situacao', 12)->default('PREVISTA');
            $t->text('regra')->nullable();                                    // snapshot da regra no momento da previsao (JSON)
            $t->timestamps();
        });
    }

    public function down()
    {
        // Intencionalmente nao apaga dados (tabelas com_*).
    }
}

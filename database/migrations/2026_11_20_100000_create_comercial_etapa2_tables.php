<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comercial e Vendas, etapa 2: CRM (leads, oportunidades, contatos), alçadas, propostas (com fluxo de pagamento e
 * participantes) e aprovações. Só cria tabelas com_* (InnoDB), por base onde existe a etapa 1 (com_tabelas).
 * Não altera, exclui, renomeia ou sobrescreve nada legado.
 */
class CreateComercialEtapa2Tables extends Migration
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
                if (!$s->hasTable('com_tabelas')) {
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
        $this->tabela($s, 'com_leads', function (Blueprint $t) {
            $t->string('tipo_pessoa', 2)->default('PF');
            $t->string('nome', 150);
            $t->string('cpf_cnpj', 18)->nullable()->index();                  // somente digitos
            $t->string('telefone', 20)->nullable()->index();                  // somente digitos
            $t->string('email', 150)->nullable()->index();
            $t->string('origem', 15)->nullable();
            $t->string('canal', 15)->nullable();
            $t->string('campanha', 80)->nullable();
            $t->string('corretor', 100)->nullable();
            $t->unsignedInteger('corretor_usuario_id')->nullable();
            $t->string('imobiliaria', 100)->nullable();
            $t->unsignedInteger('emp_id')->nullable()->index();               // empreendimento de interesse
            $t->string('tipologia', 60)->nullable();
            $t->decimal('faixa_min', 16, 2)->nullable();
            $t->decimal('faixa_max', 16, 2)->nullable();
            $t->string('prazo_decisao', 40)->nullable();
            $t->tinyInteger('consentimento')->default(0);                     // LGPD
            $t->dateTime('consentimento_em')->nullable();
            $t->unsignedInteger('cli_cod')->nullable();                       // cadastro legado (cli), preenchido ao contratar
            $t->text('observacoes')->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'com_oportunidades', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('lead_id')->index();
            $t->string('etapa', 15)->default('NOVO');
            $t->string('temperatura', 6)->default('MORNA');
            $t->string('corretor', 100)->nullable();
            $t->unsignedInteger('unidade_id')->nullable();                    // unidade de interesse
            $t->string('motivo_perda', 15)->nullable();
            $t->string('perda_obs', 255)->nullable();
            $t->date('perda_data')->nullable();
            $t->string('concorrente', 100)->nullable();
            $t->unsignedInteger('proposta_id')->nullable();                   // proposta que originou a conversao
            $t->unsignedInteger('versao')->default(1);
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'com_contatos', function (Blueprint $t) {
            $t->unsignedInteger('oportunidade_id')->index();
            $t->string('tipo', 12);
            $t->dateTime('data_hora');
            $t->string('descricao', 500);
            $t->tinyInteger('concluida')->default(1);
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'com_alcadas', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->nullable()->index();               // vazio = todos os empreendimentos da empresa
            $t->unsignedInteger('usuario_id')->nullable()->index();
            $t->string('perfil', 60)->nullable();                             // rotulo do perfil (ex.: Gerência, Diretoria)
            $t->string('tipo_operacao', 20);
            $t->decimal('limite', 16, 4)->default(0);                         // maior valor/percentual que pode aprovar
            $t->tinyInteger('ativo')->default(1);
            $t->unsignedInteger('usuario_cad_id')->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'com_propostas', function (Blueprint $t) {
            $t->string('numero', 20)->unique();
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('unidade_id')->index();
            $t->unsignedInteger('tabela_id')->index();                        // versao da tabela usada na emissao (imutavel)
            $t->unsignedInteger('oportunidade_id')->nullable()->index();
            $t->string('situacao', 15)->default('RASCUNHO');
            $t->date('validade');
            $t->date('data_chaves')->nullable();
            $t->date('primeiro_vencimento')->nullable();
            $t->decimal('preco_tabela', 16, 2);
            $t->decimal('preco_proposto', 16, 2);
            $t->decimal('desconto_valor', 16, 2)->default(0);
            $t->decimal('desconto_pct', 9, 4)->default(0);
            $t->decimal('custo_estimado', 16, 2)->default(0);
            $t->decimal('margem_antes', 9, 4)->nullable();
            $t->decimal('margem_depois', 9, 4)->nullable();
            $t->decimal('entrada_pct', 9, 4)->default(0);
            $t->decimal('sinal_valor', 16, 2)->default(0);
            $t->unsignedSmallInteger('mensais_qtd')->default(0);
            $t->unsignedSmallInteger('reforcos_qtd')->default(0);
            $t->unsignedSmallInteger('reforco_periodo')->default(6);
            $t->decimal('reforcos_pct', 9, 4)->default(0);
            $t->decimal('chaves_pct', 9, 4)->default(0);
            $t->decimal('financiamento_valor', 16, 2)->default(0);
            $t->decimal('permuta_valor', 16, 2)->default(0);
            $t->decimal('saldo_financeiro', 16, 2)->default(0);
            $t->unsignedSmallInteger('carencia_meses')->default(0);
            $t->string('indice_ate', 30)->nullable();
            $t->string('indice_apos', 30)->nullable();
            $t->decimal('juros_apos_pct', 9, 4)->default(0);
            $t->decimal('comissao_pct', 9, 4)->default(0);
            $t->decimal('comissao_valor', 16, 2)->default(0);
            $t->text('observacoes')->nullable();
            $t->text('necessidades')->nullable();                             // alcadas exigidas (JSON)
            $t->text('validacoes')->nullable();                               // resultado das validacoes (JSON)
            $t->string('hash_conteudo', 64)->nullable();
            $t->text('motivo')->nullable();
            $t->unsignedInteger('criado_por_id')->nullable();
            $t->string('criado_por', 100)->nullable();
            $t->dateTime('enviada_em')->nullable();
            $t->dateTime('aprovada_em')->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->timestamps();
        });
        $this->tabela($s, 'com_proposta_parcelas', function (Blueprint $t) {
            $t->unsignedInteger('proposta_id')->index();
            $t->string('tipo', 14);
            $t->unsignedSmallInteger('ordem')->default(1);
            $t->date('vencimento')->nullable();
            $t->decimal('valor', 16, 2);
            $t->string('indice', 30)->nullable();
        });
        $this->tabela($s, 'com_proposta_participantes', function (Blueprint $t) {
            $t->unsignedInteger('proposta_id')->index();
            $t->unsignedInteger('lead_id');
            $t->string('papel', 14)->default('COMPRADOR');
            $t->decimal('participacao_pct', 7, 4)->default(100);
            $t->unique(['proposta_id', 'lead_id'], 'com_prop_part');
        });
        $this->tabela($s, 'com_aprovacoes', function (Blueprint $t) {
            $t->string('entidade', 15);                                       // PROPOSTA (etapas seguintes: RENEGOCIACAO, PERMUTA...)
            $t->unsignedInteger('entidade_id');
            $t->unsignedInteger('emp_id')->index();
            $t->string('tipo_operacao', 20);
            $t->decimal('valor_referencia', 16, 4)->nullable();               // limite normal (tabela ou padrao)
            $t->decimal('valor_proposto', 16, 4)->nullable();
            $t->decimal('excesso', 16, 4)->default(0);                        // quanto passa do limite: define a alcada exigida
            $t->string('situacao', 10)->default('PENDENTE');                  // PENDENTE | APROVADA | RECUSADA
            $t->unsignedInteger('aprovador_id')->nullable();
            $t->string('aprovador', 100)->nullable();
            $t->dateTime('decidida_em')->nullable();
            $t->text('justificativa')->nullable();
            $t->unsignedInteger('solicitante_id')->nullable();
            $t->string('solicitante', 100)->nullable();
            $t->timestamps();
            $t->index(['entidade', 'entidade_id'], 'com_aprov_ent');
        });
    }

    public function down()
    {
        // Intencionalmente nao apaga dados (tabelas com_*).
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Evolucao do Orcamento Executivo: EAP recursiva (natureza, nivel, totalizacao, inativacao), modelos de EAP e lotes de aplicacao,
 * quantitativos com perda/situacao/formula/importacao, matriz EAP x Local e mapa Familia SINAPI -> caminho da EAP.
 * Aditiva e idempotente, por base: so ALTERA tabelas orc_* criadas pela migration anterior (adiciona colunas) e cria tabelas novas.
 * Nada e removido ou renomeado; dados atuais sao preservados e receberam valores padrao compativeis.
 */
class EvoluiOrcamentoEapQuantitativos extends Migration
{
    private function conexoes(): array
    {
        $lista = [];
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') === 'mysql') { $lista[] = $nome; }
        }
        return $lista;
    }

    public function up()
    {
        foreach ($this->conexoes() as $nome) {
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('orc_eap') || !$s->hasTable('orc_quantitativos')) { continue; }
                $this->evoluir($s, $nome);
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

    private function colunas($s, string $tabela, callable $def, string $sentinela): void
    {
        if (!$s->hasColumn($tabela, $sentinela)) {
            $s->table($tabela, function (Blueprint $t) use ($def) { $def($t); });
        }
    }

    private function evoluir($s, string $con): void
    {
        // ---- EAP recursiva ----
        $this->colunas($s, 'orc_eap', function (Blueprint $t) {
            $t->string('natureza', 12)->default('AGRUPADOR');                 // AGRUPADOR | PACOTE | SERVICO | ATIVIDADE | ITEM
            $t->unsignedTinyInteger('nivel')->default(1);                     // 1 = raiz (empreendimento); maximo em config
            $t->string('totalizacao', 14)->default('SOMENTE_FILHOS');        // SOMENTE_FILHOS | PROPRIO | PROPRIO_FILHOS
            $t->boolean('ativo')->default(true);
            $t->string('inativado_just', 255)->nullable();
            $t->timestamp('inativado_em')->nullable();
            $t->unsignedInteger('lote_id')->nullable()->index();             // orc_eap_lotes (aplicacao de modelo)
            $t->unsignedInteger('modelo_item_id')->nullable();
        }, 'natureza');

        // ---- quantitativos ----
        $this->colunas($s, 'orc_quantitativos', function (Blueprint $t) {
            $t->decimal('qtd_base', 16, 4)->nullable();
            $t->decimal('perda_pct', 7, 2)->default(0);
            $t->string('situacao', 12)->default('ESTIMADO');                  // ESTIMADO | EM_REVISAO | VALIDADO | CONGELADO | SUBSTITUIDO
            $t->string('formula', 500)->nullable();
            $t->string('arquivo_origem', 255)->nullable();
            $t->string('revisao_doc', 30)->nullable();                        // revisao do projeto/planilha de origem
            $t->unsignedInteger('tipologia_id')->nullable();
            $t->unsignedInteger('local_id')->nullable();                      // orc_eap_local
            $t->unsignedInteger('importacao_id')->nullable()->index();
            $t->string('validado_por', 100)->nullable();
            $t->timestamp('validado_em')->nullable();
            $t->timestamp('congelado_em')->nullable();
        }, 'qtd_base');

        // ---- modelos de EAP ----
        $this->tabela($s, 'orc_eap_modelos', function (Blueprint $t) {
            $t->string('codigo', 40)->unique();
            $t->string('nome', 120);
            $t->string('descricao', 255)->nullable();
            $t->boolean('sistema')->default(false);                           // modelo padrao (nao editavel pela tela)
            $t->boolean('ativo')->default(true);
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });
        $this->tabela($s, 'orc_eap_modelo_itens', function (Blueprint $t) {
            $t->unsignedInteger('modelo_id')->index();
            $t->unsignedInteger('pai_id')->nullable()->index();
            $t->string('seg', 10);                                            // segmento do codigo sob o pai (ex.: 02)
            $t->string('nome', 150);
            $t->string('natureza', 12);
            $t->string('und', 10)->nullable();
            $t->string('familia', 60)->nullable();                            // sugestao de familia SINAPI
            $t->boolean('opcional')->default(false);
            $t->unsignedInteger('ordem')->default(0);
        });
        $this->tabela($s, 'orc_eap_lotes', function (Blueprint $t) {
            $t->unsignedInteger('orc_id')->index();
            $t->unsignedInteger('modelo_id');
            $t->unsignedInteger('pai_id');
            $t->unsignedInteger('criados')->default(0);
            $t->unsignedInteger('reutilizados')->default(0);
            $t->text('selecao')->nullable();                                  // ids opcionais incluidos (json)
            $t->string('usuario', 100)->nullable();
            $t->timestamp('desfeito_em')->nullable();
            $t->string('desfeito_just', 255)->nullable();
            $t->string('desfeito_por', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        // ---- matriz EAP x Local ----
        $this->tabela($s, 'orc_eap_local', function (Blueprint $t) {
            $t->unsignedInteger('orc_id')->index();
            $t->unsignedInteger('eap_id')->index();
            $t->string('tipo_local', 14);                                     // OBRA | BLOCO | PAVIMENTOS | TIPOLOGIA | UNIDADES | GARAGEM | AREAS_COMUNS | INFRA
            $t->unsignedInteger('estrutura_id')->nullable();                  // emp_estrutura (obra, bloco, garagem, area comum, infra, pavimento unico)
            $t->unsignedInteger('pav_ini_id')->nullable();                    // intervalo de pavimentos (emp_estrutura)
            $t->unsignedInteger('pav_fim_id')->nullable();
            $t->unsignedInteger('tipologia_id')->nullable();                  // emp_tipologias
            $t->text('unidades')->nullable();                                 // json com ids de emp_unidades
            $t->string('cobertura', 10)->default('INTEGRAL');                 // INTEGRAL | PARCIAL
            $t->string('observacao', 200)->nullable();
            $t->string('usuario', 100)->nullable();
            $t->timestamps();
        });

        // ---- importacao de quantitativos (previa e confirmacao) ----
        $this->tabela($s, 'orc_quant_importacoes', function (Blueprint $t) {
            $t->unsignedInteger('orc_id')->index();
            $t->string('origem', 20);
            $t->string('revisao_doc', 30)->nullable();
            $t->string('arquivo', 200);
            $t->string('hash_sha256', 64)->nullable();
            $t->unsignedInteger('linhas')->default(0);
            $t->unsignedInteger('aplicadas')->default(0);
            $t->string('usuario', 100)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        // ---- mapa Familia SINAPI -> caminho sugerido na EAP ----
        $this->tabela($s, 'orc_sinapi_familias', function (Blueprint $t) {
            $t->string('familia', 60)->unique();
            $t->string('caminho_eap', 200);
            $t->string('palavras', 300)->nullable();                          // termos que identificam a familia na descricao da composicao
            $t->boolean('ativo')->default(true);
            $t->timestamps();
        });

        // ---- compatibilidade com dados atuais ----
        $db = \Illuminate\Support\Facades\DB::connection($con);
        $db->table('orc_eap')->where('tipo', 'SERVICO')->where('natureza', 'AGRUPADOR')->update(['natureza' => 'SERVICO', 'totalizacao' => 'PROPRIO']);
        $nos = $db->table('orc_eap')->orderBy('id')->get(['id', 'pai_id']);
        $nivel = [];
        foreach ($nos as $n) {                                                // pais antes dos filhos (ids crescentes na criacao)
            $nivel[$n->id] = $n->pai_id && isset($nivel[$n->pai_id]) ? $nivel[$n->pai_id] + 1 : 1;
        }
        foreach ($nivel as $id => $nv) { $db->table('orc_eap')->where('id', $id)->update(['nivel' => min(255, $nv)]); }
        $db->table('orc_quantitativos')->whereNull('qtd_base')->update(['qtd_base' => \Illuminate\Support\Facades\DB::raw('quantidade')]);
    }

    public function down()
    {
        // Migration aditiva: nao remove colunas nem tabelas para preservar o historico.
    }
}

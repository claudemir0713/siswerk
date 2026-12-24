<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suprimentos e Contratos, etapa 5: financeiro dos contratos. A parcela do cronograma é LIBERADA (condição cumprida registrada,
 * por alçada) e só então vira título a pagar no `fluxo` (idempotente, chave única), já líquida da retenção; a retenção fica num
 * livro próprio (sup_retencoes) e sua liberação gera outro título. Acrescenta colunas a sup_contrato_parcelas (com padrão ou nulas)
 * e cria sup_retencoes. Nada legado é alterado ou excluído.
 */
class CreateSuprimentosEtapa5Tables extends Migration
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
                if (!$s->hasTable('sup_contrato_parcelas')) {
                    continue;
                }
                $this->criar($s);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function coluna($s, string $col, callable $def): void
    {
        if (!$s->hasColumn('sup_contrato_parcelas', $col)) {
            $s->table('sup_contrato_parcelas', function (Blueprint $t) use ($def) { $def($t); });
        }
    }

    private function criar($s): void
    {
        $this->coluna($s, 'chave', function (Blueprint $t) { $t->string('chave', 30)->nullable()->unique(); });                     // SC{contrato}-{ordem}: idempotência do título
        $this->coluna($s, 'situacao', function (Blueprint $t) { $t->string('situacao', 10)->default('PREVISTA')->index(); });       // PREVISTA | LIBERADA | PAGA
        $this->coluna($s, 'liberada_em', function (Blueprint $t) { $t->dateTime('liberada_em')->nullable(); });
        $this->coluna($s, 'liberada_por', function (Blueprint $t) { $t->string('liberada_por', 100)->nullable(); });
        $this->coluna($s, 'condicao_cumprida', function (Blueprint $t) { $t->text('condicao_cumprida')->nullable(); });
        $this->coluna($s, 'retencao_valor', function (Blueprint $t) { $t->decimal('retencao_valor', 16, 2)->default(0); });
        $this->coluna($s, 'valor_liquido', function (Blueprint $t) { $t->decimal('valor_liquido', 16, 2)->nullable(); });
        $this->coluna($s, 'fluxo_n', function (Blueprint $t) { $t->unsignedInteger('fluxo_n')->nullable(); });                      // título gerado no fluxo
        $this->coluna($s, 'pago_em', function (Blueprint $t) { $t->date('pago_em')->nullable(); });
        $this->coluna($s, 'valor_pago', function (Blueprint $t) { $t->decimal('valor_pago', 16, 2)->nullable(); });

        if (!$s->hasTable('sup_retencoes')) {
            $s->create('sup_retencoes', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('chave', 30)->unique();                             // RT{contrato}-{ordem} (retenção) | RL{contrato}-{n} (liberação)
                $t->unsignedInteger('emp_id')->index();
                $t->unsignedInteger('contrato_id')->index();
                $t->string('tipo', 10);                                        // RETENCAO | LIBERACAO
                $t->unsignedSmallInteger('parcela_ordem')->nullable();
                $t->decimal('valor', 16, 2);
                $t->date('vencimento')->nullable();
                $t->unsignedInteger('fluxo_n')->nullable();                    // título da liberação
                $t->text('motivo')->nullable();
                $t->unsignedInteger('usuario_id')->nullable();
                $t->string('usuario', 100)->nullable();
                $t->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados do módulo.
    }
}

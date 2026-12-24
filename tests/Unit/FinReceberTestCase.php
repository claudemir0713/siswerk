<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Comercial\ComPermissao;
use App\Services\Financeiro\FinReceberService;
use App\Services\Terreno\TerrenoException;
use App\Services\Terreno\TerrenoPermissao;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Esquema SQLite em memória do Financeiro (Contas a Receber) e helpers compartilhados pelos testes. Nunca toca os MySQL. */
abstract class FinReceberTestCase extends TestCase
{
    protected $db;

    protected function setUp(): void
    {
        parent::setUp();
        ComPermissao::limpar();
        TerrenoPermissao::limpar();
        Log::spy();
        config(['comercial.administradores' => [1], 'comercial.rota_menu' => 'com.index']);
        $this->db = DB::connection('sqlite');
        session(['base' => 'sqlite']);

        Schema::create('ca', function ($t) { $t->integer('Cod')->primary(); });
        Schema::create('emp_empreendimentos', function ($t) { $t->increments('id'); $t->integer('ca_cod')->default(0); $t->string('status')->default('LIBERADO'); $t->string('codigo')->nullable(); });
        Schema::create('com_contratos', function ($t) { $t->increments('id'); $t->string('numero'); $t->integer('emp_id'); $t->integer('unidade_id')->default(1); $t->string('situacao'); });
        Schema::create('com_recebiveis', function ($t) {
            $t->increments('id'); $t->string('chave')->nullable(); $t->integer('emp_id'); $t->integer('contrato_id'); $t->integer('unidade_id')->default(1);
            $t->integer('ordem'); $t->string('tipo')->default('PARCELA'); $t->date('vencimento')->nullable(); $t->decimal('valor_original', 16, 2); $t->decimal('valor_recebido', 16, 2)->default(0);
            $t->string('situacao')->default('ABERTA'); $t->integer('cli_cod')->nullable(); $t->integer('fluxo_n')->nullable(); $t->integer('reneg_id')->nullable(); $t->integer('substituido_por')->nullable();
            $t->date('data_baixa')->nullable(); $t->timestamp('updated_at')->nullable(); $t->string('indice')->nullable();
        });
        Schema::create('com_reajuste_calculos', function ($t) {
            $t->increments('id'); $t->string('chave', 64)->unique(); $t->integer('emp_id'); $t->integer('contrato_id'); $t->integer('recebivel_id'); $t->integer('ordem')->default(1); $t->date('data_referencia');
            $t->decimal('valor_original', 16, 2); $t->decimal('correcao', 16, 2)->default(0); $t->decimal('juros', 16, 2)->default(0); $t->decimal('multa', 16, 2)->default(0); $t->decimal('mora', 16, 2)->default(0);
            $t->decimal('abatimentos', 16, 2)->default(0); $t->decimal('valor_atualizado', 16, 2); $t->integer('vigente')->default(1);
        });
        Schema::create('fin_receber', function ($t) {
            $t->increments('id'); $t->string('origem_tipo'); $t->integer('origem_id'); $t->string('chave')->unique(); $t->integer('emp_id')->nullable(); $t->integer('contrato_id')->nullable()->unique();
            $t->integer('unidade_id')->nullable(); $t->integer('cli_cod')->nullable(); $t->string('situacao')->default('ATIVA'); $t->integer('versao')->default(1);
            $t->integer('usuario_id')->nullable(); $t->string('usuario')->nullable(); $t->timestamps();
        });
        Schema::create('fin_receber_parcelas', function ($t) {
            $t->increments('id'); $t->integer('receber_id'); $t->string('origem_tipo'); $t->integer('origem_id'); $t->string('chave')->unique(); $t->integer('recebivel_id')->nullable()->unique();
            $t->integer('ordem'); $t->string('tipo'); $t->date('vencimento')->nullable(); $t->decimal('valor_original', 16, 2); $t->decimal('valor_devido', 16, 2); $t->decimal('valor_quitado', 16, 2)->default(0);
            $t->decimal('saldo', 16, 2)->default(0); $t->integer('fluxo_n')->nullable()->unique(); $t->string('situacao')->default('ABERTA'); $t->integer('reneg_id')->nullable(); $t->integer('substituida_por')->nullable();
            $t->integer('versao')->default(1); $t->integer('usuario_id')->nullable(); $t->string('usuario')->nullable(); $t->timestamps();
            $t->integer('reajuste_calculo_id')->nullable(); $t->date('reajuste_ref')->nullable(); $t->decimal('valor_atualizado', 16, 2)->nullable(); $t->decimal('correcao', 16, 2)->nullable(); $t->decimal('juros', 16, 2)->nullable();
            $t->decimal('multa', 16, 2)->nullable(); $t->decimal('mora', 16, 2)->nullable(); $t->decimal('abatimentos', 16, 2)->nullable(); $t->decimal('saldo_atualizado', 16, 2)->nullable();
        });
        Schema::create('com_historicos', function ($t) {
            $t->increments('id'); $t->integer('emp_id'); $t->string('entidade')->nullable(); $t->integer('entidade_id')->nullable(); $t->string('acao'); $t->string('origem')->nullable();
            $t->text('dados_anteriores')->nullable(); $t->text('dados_novos')->nullable(); $t->text('justificativa')->nullable(); $t->integer('usuario_id')->nullable(); $t->string('usuario')->nullable(); $t->string('ip')->nullable(); $t->timestamp('created_at')->nullable();
        });
        Schema::create('com_permissoes', function ($t) { $t->increments('id'); $t->integer('usuario_id'); $t->string('acao'); $t->decimal('valor_limite', 16, 2)->nullable(); $t->timestamps(); });
        Schema::create('com_acessos', function ($t) { $t->increments('id'); $t->integer('usuario_id'); $t->integer('emp_id'); $t->timestamps(); });
        Schema::create('usuario_base', function ($t) { $t->increments('id'); $t->integer('usuario_id'); $t->integer('base_id'); });
        Schema::create('bases', function ($t) { $t->increments('id'); $t->string('base'); });
        Schema::create('menu', function ($t) { $t->increments('id'); $t->string('rota'); });
        Schema::create('menu_usuario', function ($t) { $t->increments('id'); $t->integer('usuarioId'); $t->integer('menuId'); $t->timestamp('deleted_at')->nullable(); });

        $this->db->table('ca')->insert(['Cod' => 1001]);
        $this->db->table('emp_empreendimentos')->insert(['id' => 152, 'ca_cod' => 1001, 'codigo' => 'EMP-1']);
        $this->db->table('com_contratos')->insert(['id' => 1, 'numero' => 'CT-1', 'emp_id' => 152, 'situacao' => 'ATIVO']);
        $this->db->table('bases')->insert(['id' => 1, 'base' => 'sqlite']);
        $this->db->table('usuario_base')->insert(['usuario_id' => 1, 'base_id' => 1]); // o administrador também precisa pertencer à empresa
        $this->db->table('menu')->insert(['id' => 1, 'rota' => 'com.index']);
        $this->entrar(1);
    }

    protected function entrar(int $id): void
    {
        ComPermissao::limpar();
        TerrenoPermissao::limpar();
        Auth::setUser((new User())->forceFill(['id' => $id, 'name' => 'Teste ' . $id]));
    }

    protected function usuarioComum(int $id, array $acoes, ?array $emps = null): void
    {
        $this->db->table('usuario_base')->insert(['usuario_id' => $id, 'base_id' => 1]);
        $this->db->table('menu_usuario')->insert(['usuarioId' => $id, 'menuId' => 1]);
        foreach ($acoes as $a) { $this->db->table('com_permissoes')->insert(['usuario_id' => $id, 'acao' => $a]); }
        foreach ((array) $emps as $e) { $this->db->table('com_acessos')->insert(['usuario_id' => $id, 'emp_id' => $e]); }
        $this->entrar($id);
    }

    protected function recebivel(int $ordem, float $valor, array $x = []): int
    {
        return (int) $this->db->table('com_recebiveis')->insertGetId($x + ['chave' => 'C1-' . $ordem, 'emp_id' => 152, 'contrato_id' => 1, 'ordem' => $ordem, 'vencimento' => '2027-0' . $ordem . '-10',
            'valor_original' => $valor, 'cli_cod' => 77, 'fluxo_n' => 5000 + $ordem]);
    }

    protected function svc(): FinReceberService
    {
        return new FinReceberService();
    }

    protected function contagens(): array
    {
        return ['rec' => $this->db->table('com_recebiveis')->get()->toArray(), 'ct' => $this->db->table('com_contratos')->get()->toArray()];
    }

}

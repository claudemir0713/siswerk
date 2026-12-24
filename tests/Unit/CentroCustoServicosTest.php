<?php

namespace Tests\Unit;

use App\Services\Comercial\ComRecebivelService;
use App\Services\Comercial\ComRenegociacaoService;
use App\Services\Suprimentos\SupFinanceiroService;
use App\Services\Terreno\TerrenoException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Os pontos do Comercial V2 e de Suprimentos que geram parcela, obrigação ou lançamento no fluxo recusam centro de custo
 * (ca_cod) nulo, zero, negativo ou inexistente em `ca` ANTES de qualquer gravação. SQLite em memória (phpunit.xml): o `db()`
 * dos serviços é trocado pela conexão de teste; nenhum MySQL é tocado e nenhum dado real é lido.
 */
class CentroCustoServicosTest extends TestCase
{
    private const MSG_SEM = 'O empreendimento não tem centro de custo (ca) definido.';

    private $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = DB::connection();
        Schema::create('ca', function ($t) { $t->integer('Cod')->primary(); $t->string('Ca')->nullable(); });
        Schema::create('conta', function ($t) { $t->integer('Cod')->primary(); });
        Schema::create('fluxo', function ($t) { $t->increments('N'); $t->double('Valor')->nullable(); });
        Schema::create('com_recebiveis', function ($t) { $t->increments('id'); $t->string('chave')->nullable(); });
        $this->db->table('ca')->insert(['Cod' => 1001, 'Ca' => 'Centro existente']);
        $this->db->table('conta')->insert(['Cod' => (int) config('comercial.conta_receita_venda')]);
        Log::spy();
    }

    private function emp($ca): object
    {
        return (object) ['id' => 152, 'codigo' => 'EMP-2026-001', 'ca_cod' => $ca];
    }

    private function servico(string $classe)
    {
        $db = $this->db;

        return new class($db, $classe) {
            public function __construct(public $db, public string $classe) {}
        };
    }

    private function com(string $classe): object
    {
        $db = $this->db;
        if ($classe === ComRecebivelService::class) {
            return new class($db) extends ComRecebivelService { public function __construct(private $c) {} protected function db() { return $this->c; } };
        }
        if ($classe === ComRenegociacaoService::class) {
            return new class($db) extends ComRenegociacaoService { public function __construct(private $c) {} protected function db() { return $this->c; } };
        }

        return new class($db) extends SupFinanceiroService { public function __construct(private $c) {} protected function db() { return $this->c; } };
    }

    private function chamar(string $classe, $ca)
    {
        $s = $this->com($classe);
        $nada = function () {};
        if ($classe === ComRecebivelService::class) {
            return $s->gerar((object) ['id' => 1, 'unidade_id' => 1, 'reserva_id' => 1, 'numero' => 'C-1'], $this->emp($ca), 10, $nada);
        }
        $m = new ReflectionMethod($classe, $classe === ComRenegociacaoService::class ? 'aplicar' : 'titulo');
        $m->setAccessible(true);
        if ($classe === ComRenegociacaoService::class) {
            return $m->invoke($s, (object) ['id' => 1], (object) ['id' => 1, 'unidade_id' => 1, 'numero' => 'C-1'], $this->emp($ca), $nada);
        }

        return $m->invoke($s, $this->emp($ca), (object) ['id' => 1, 'conta_id' => 0, 'fornecedor_cli' => 5], ['dpl' => 'SC1/1', 'valor' => 10, 'venc' => '2027-01-10', 'obs' => 'x'], $nada, 'SUP_TESTE', 'SC1-1');
    }

    public static function servicos(): array
    {
        return [
            'ComRecebivelService::gerar' => [ComRecebivelService::class],
            'ComRenegociacaoService::aplicar' => [ComRenegociacaoService::class],
            'SupFinanceiroService::titulo' => [SupFinanceiroService::class],
        ];
    }

    public static function invalidos(): array
    {
        return ['NULL' => [null], 'zero' => [0], 'zero texto' => ['0'], 'negativo' => [-3], 'inexistente' => [2905]];
    }

    #[DataProvider('servicos')]
    public function test_bloqueia_ca_cod_invalido_antes_de_qualquer_gravacao(string $classe)
    {
        foreach (self::invalidos() as $rot => [$ca]) {
            try {
                $this->chamar($classe, $ca);
                $this->fail("$classe deveria bloquear ca_cod $rot");
            } catch (TerrenoException $e) {
                $this->assertStringContainsString($ca === 2905 ? '(ca) 2905' : self::MSG_SEM, $e->getMessage(), "$classe / $rot");
            }
            $this->assertSame(0, $this->db->table('fluxo')->count(), "$classe / $rot: nada pode ir ao fluxo");
            $this->assertSame(0, $this->db->table('com_recebiveis')->count(), "$classe / $rot: nenhum recebível");
        }
        $this->assertSame(1, $this->db->table('ca')->count(), 'a guarda não cria centro de custo');
    }

    #[DataProvider('servicos')]
    public function test_ca_cod_valido_passa_pela_guarda_e_segue_o_fluxo_normal(string $classe)
    {
        try {
            $this->chamar($classe, 1001);
            $this->fail('o teste não monta dados para terminar a operação');
        } catch (TerrenoException $e) {
            // SupFinanceiroService para na conta do contrato; nunca na guarda
            $this->assertStringNotContainsString('centro de custo', $e->getMessage());
        } catch (QueryException $e) {
            // Comercial segue para as consultas seguintes (tabelas que este teste não cria): passou pela guarda
            $this->assertTrue(true);
        }
        $this->assertSame(0, $this->db->table('fluxo')->count());
    }

    /** Pontos sem como montar o cenário isolado: a guarda tem de vir antes da primeira gravação (ordem no código-fonte). */
    #[DataProvider('ordem')]
    public function test_a_guarda_vem_antes_da_primeira_gravacao_no_codigo(string $arquivo, string $metodo, string $guarda, array $gravacoes)
    {
        $src = file_get_contents(base_path($arquivo));
        $ini = strpos($src, 'function ' . $metodo);
        $this->assertNotFalse($ini, "$metodo não encontrado");
        $corpo = substr($src, $ini);
        $g = strpos($corpo, $guarda);
        $this->assertNotFalse($g, "guarda não encontrada em $metodo");
        foreach ($gravacoes as $w) {
            $p = strpos($corpo, $w);
            $this->assertNotFalse($p, "marca '$w' não encontrada em $metodo");
            $this->assertLessThan($p, $g, "em $metodo a guarda deve vir antes de '$w'");
        }
    }

    public static function ordem(): array
    {
        return [
            'ComContratoService::ativar' => ['app/Services/Comercial/ComContratoService.php', 'ativar(', "CentroCustoGuarda::exigir(\$db, \$e, 'ComContratoService::ativar')", ["transicao(\$empId", '->cliente($l', 'gerar($c, $e']],
            'PrjContratoService lançar etapa' => ['app/Services/Projetos/PrjContratoService.php', 'acaoEtapa(', "'PrjContratoService::acaoEtapa(lancar)'", ["FluxoPonte::de(\$db)->lancar('PRJ_ETAPA'"]],
            'PrjContratoService aprovar aditivo' => ['app/Services/Projetos/PrjContratoService.php', 'decidirAditivo(', "'PrjContratoService::decidirAditivo(aprovar)'", ["'situacao' => 'Aprovado'", "table('prj_contrato_etapas')->insert"]],
            'SupNotaService::lancar' => ['app/Services/Suprimentos/SupNotaService.php', 'lancar(', "CentroCustoGuarda::exigir(\$db, \$e, 'SupNotaService::lancar')", ["table('sup_notas')->insertGetId", 'espelharNota(', '$ponte->lancar(']],
        ];
    }
}

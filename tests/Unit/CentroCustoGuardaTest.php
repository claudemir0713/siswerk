<?php

namespace Tests\Unit;

use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Guarda de centro de custo (PrjContratoService e SupNotaService). Roda só em SQLite na memória (phpunit.xml):
 * nunca toca os MySQL das empresas.
 */
class CentroCustoGuardaTest extends TestCase
{
    private $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = DB::connection();
        Schema::create('ca', function ($t) {
            $t->integer('Cod')->primary();
            $t->string('Ca')->nullable();
        });
        $this->db->table('ca')->insert([['Cod' => 1001, 'Ca' => 'Centro existente']]);
    }

    private function emp($ca): object
    {
        return (object) ['id' => 152, 'codigo' => 'EMP-2026-001', 'ca_cod' => $ca];
    }

    public function test_ca_cod_valido_e_existente_passa_e_devolve_o_codigo()
    {
        Log::shouldReceive('warning')->never();
        $this->assertSame(1001, CentroCustoGuarda::exigir($this->db, $this->emp(1001), 'teste'));
        $this->assertSame(1001, CentroCustoGuarda::exigir($this->db, $this->emp('1001'), 'teste'));
    }

    #[DataProvider("semCentro")]
    public function test_ca_cod_nulo_zero_ou_negativo_e_bloqueado_com_mensagem_clara($ca)
    {
        Log::shouldReceive('warning')->once()->withArgs(function ($msg, $ctx) {
            return str_contains($msg, 'bloqueada') && $ctx['origem'] === 'teste' && $ctx['emp_id'] === 152;
        });
        try {
            CentroCustoGuarda::exigir($this->db, $this->emp($ca), 'teste');
            $this->fail('deveria bloquear');
        } catch (TerrenoException $e) {
            $this->assertSame('O empreendimento não tem centro de custo (ca) definido.', $e->getMessage());
            $this->assertSame(422, $e->getCode());
        }
    }

    public static function semCentro(): array
    {
        return [[null], [0], ['0'], [''], [-5]];
    }

    public function test_ca_cod_inexistente_na_tabela_ca_e_bloqueado_sem_criar_nada()
    {
        Log::shouldReceive('warning')->once()->withArgs(function ($msg, $ctx) {
            return str_contains($msg, 'inexistente') && $ctx['ca_cod'] === 2905;
        });
        try {
            CentroCustoGuarda::exigir($this->db, $this->emp(2905), 'teste');
            $this->fail('deveria bloquear');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('(ca) 2905', $e->getMessage());
            $this->assertStringContainsString('não existe no cadastro de centros de custo', $e->getMessage());
        }
        $this->assertSame(1, $this->db->table('ca')->count(), 'a guarda não pode criar centro de custo');
        $this->assertFalse($this->db->table('ca')->where('Cod', 2905)->exists());
    }
}

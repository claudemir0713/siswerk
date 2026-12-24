<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Empreendimento\EmpPermissao;
use App\Services\Empreendimento\EmpreendimentoService;
use App\Services\Empreendimento\EstruturaFisicaService;
use App\Services\Terreno\TerrenoException;
use App\Services\Terreno\TerrenoPermissao;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Estrutura física por intervalos (assistente). Roda só em SQLite na memória (phpunit.xml): nunca toca os MySQL.
 * Referência: LUGANO, 30 pavimentos, 48 unidades e 4 tipologias (a mesma da prévia aprovada).
 */
class EstruturaFisicaTest extends TestCase
{
    private $db;
    private $emp = 1;

    protected function setUp(): void
    {
        parent::setUp();
        TerrenoPermissao::limpar();
        EmpPermissao::limpar();
        Log::spy();
        config(['empreendimento.administradores' => [1], 'empreendimento.rota_menu' => 'emp.index', 'terreno.administradores' => [1]]);
        $this->db = DB::connection('sqlite');
        session(['base' => 'sqlite']);

        Schema::create('emp_empreendimentos', function ($t) { $t->increments('id'); $t->integer('ca_cod')->default(0); $t->string('codigo')->nullable(); $t->string('nome')->nullable(); $t->string('status')->default('ATIVO'); $t->timestamp('estrutura_validada_em')->nullable(); $t->string('estrutura_validada_por')->nullable(); $t->string('estrutura_validada_hash')->nullable(); $t->timestamp('updated_at')->nullable(); });
        Schema::create('emp_tipologias', function ($t) {
            $t->increments('id'); $t->integer('emp_id'); $t->string('codigo'); $t->string('descricao'); $t->decimal('area_privativa', 12, 2)->default(0);
            $t->integer('quartos')->default(0); $t->integer('suites')->default(0); $t->integer('vagas')->default(0); $t->decimal('preco', 16, 2)->default(0); $t->integer('quantidade')->default(0);
            $t->string('diferenciais')->nullable(); $t->timestamps();
        });
        Schema::create('emp_estrutura_lotes', function ($t) {
            $t->increments('id'); $t->integer('emp_id'); $t->string('bloco'); $t->string('situacao')->default('GERADO'); $t->text('configuracao'); $t->text('resumo')->nullable();
            $t->integer('usuario_id')->nullable(); $t->string('usuario')->nullable(); $t->string('ip')->nullable(); $t->timestamp('desfeito_em')->nullable(); $t->string('desfeito_por')->nullable();
            $t->text('desfeito_justificativa')->nullable(); $t->timestamps();
        });
        Schema::create('emp_estrutura', function ($t) {
            $t->increments('id'); $t->integer('emp_id'); $t->integer('pai_id')->nullable(); $t->string('tipo'); $t->string('nome'); $t->integer('ordem')->default(0);
            $t->decimal('area_construida', 14, 2)->default(0); $t->integer('computavel')->default(1); $t->decimal('area_computavel', 14, 2)->nullable(); $t->string('classe')->nullable(); $t->integer('nivel')->nullable(); $t->integer('lote_id')->nullable(); $t->timestamps();
        });
        Schema::create('emp_unidades', function ($t) {
            $t->increments('id'); $t->integer('emp_id'); $t->integer('estrutura_id')->nullable(); $t->integer('estrutura_sup_id')->nullable(); $t->integer('tipologia_id')->nullable(); $t->string('numero');
            $t->decimal('area_privativa', 12, 2)->default(0); $t->decimal('area_comum', 12, 2)->default(0); $t->decimal('area_total', 12, 2)->default(0);
            $t->integer('quartos')->default(0); $t->integer('suites')->default(0); $t->integer('vagas')->default(0); $t->decimal('fracao_ideal', 10, 6)->default(0);
            $t->string('situacao')->default('Planejada'); $t->integer('lote_id')->nullable(); $t->timestamps();
        });
        Schema::create('emp_historicos', function ($t) {
            $t->increments('id'); $t->integer('emp_id'); $t->string('acao'); $t->string('etapa_anterior')->nullable(); $t->string('etapa_nova')->nullable(); $t->text('dados_anteriores')->nullable();
            $t->text('dados_novos')->nullable(); $t->text('justificativa')->nullable(); $t->integer('usuario_id')->nullable(); $t->string('usuario')->nullable(); $t->string('ip')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('emp_areas', function ($t) { $t->increments('id'); $t->integer('emp_id'); $t->string('vinculo')->nullable(); $t->decimal('area_privativa', 14, 2)->default(0); $t->decimal('area_construida', 14, 2)->default(0); });
        Schema::create('com_unidades', function ($t) { $t->increments('id'); $t->integer('unidade_id'); $t->string('situacao')->default('DISPONIVEL'); });
        Schema::create('orc_eap', function ($t) { $t->increments('id'); $t->integer('estrutura_id')->nullable(); $t->integer('unidade_id')->nullable(); });
        Schema::create('emp_permissoes', function ($t) { $t->increments('id'); $t->integer('usuario_id'); $t->string('acao'); $t->decimal('valor_limite', 16, 2)->nullable(); });
        Schema::create('usuario_base', function ($t) { $t->increments('id'); $t->integer('usuario_id'); $t->integer('base_id'); });
        Schema::create('bases', function ($t) { $t->increments('id'); $t->string('base'); });
        Schema::create('menu', function ($t) { $t->increments('id'); $t->string('rota'); });
        Schema::create('menu_usuario', function ($t) { $t->increments('id'); $t->integer('usuarioId'); $t->integer('menuId'); $t->timestamp('deleted_at')->nullable(); });

        $this->db->table('bases')->insert(['id' => 1, 'base' => 'sqlite']);
        $this->db->table('usuario_base')->insert([['usuario_id' => 1, 'base_id' => 1], ['usuario_id' => 2, 'base_id' => 1]]);
        $this->db->table('menu')->insert(['id' => 1, 'rota' => 'emp.index']);
        $this->db->table('menu_usuario')->insert(['usuarioId' => 2, 'menuId' => 1]);
        $this->db->table('emp_permissoes')->insert([['usuario_id' => 2, 'acao' => 'visualizar'], ['usuario_id' => 2, 'acao' => 'estruturar']]); // sem 'excluir'
        $this->db->table('emp_empreendimentos')->insert(['id' => 1, 'ca_cod' => 2014, 'codigo' => 'EMP-2026-001', 'nome' => 'LUGANO']);
        foreach ([['TIP-160', 'Apartamento Tipo 160', 166.36, 3, 3, 2, 18], ['TIP-175', 'Apartamento Tipo 175', 177.02, 3, 3, 2, 16], ['TIP-DUP', 'Duplex', 287.21, 4, 4, 3, 8], ['TIP-SALA', 'Sala comercial', 55.81, 0, 0, 1, 6]] as $t) {
            $this->db->table('emp_tipologias')->insert(['emp_id' => 1, 'codigo' => $t[0], 'descricao' => $t[1], 'area_privativa' => $t[2], 'quartos' => $t[3], 'suites' => $t[4], 'vagas' => $t[5], 'quantidade' => $t[6]]);
        }
        $this->entrar(1);
    }

    private function entrar(int $id): void
    {
        TerrenoPermissao::limpar();
        EmpPermissao::limpar();
        Auth::setUser((new User())->forceFill(['id' => $id, 'name' => 'Teste ' . $id]));
    }

    private function svc(): EstruturaFisicaService { return new EstruturaFisicaService(); }

    private function tid(string $codigo): int { return (int) $this->db->table('emp_tipologias')->where('codigo', $codigo)->value('id'); }

    /** A configuração da prévia aprovada: térreo 1, garagem 2-4, lazer 5, residencial 6-28, técnico 29-30. */
    private function lugano(array $troca = []): array
    {
        return $troca + [
            'obra' => 'Obra principal - LUGANO', 'bloco' => 'A', 'pavimentos' => 30, 'vagas_total' => 126, 'prefixo_bloco' => 1,
            'faixas' => [['classe' => 'TERREO', 'de' => 1, 'ate' => 1], ['classe' => 'GARAGEM', 'de' => 2, 'ate' => 4], ['classe' => 'LAZER', 'de' => 5, 'ate' => 5],
                ['classe' => 'RESIDENCIAL', 'de' => 6, 'ate' => 28], ['classe' => 'TECNICO', 'de' => 29, 'ate' => 30]],
            'regras' => [
                ['tipologia_id' => $this->tid('TIP-SALA'), 'de' => 1, 'ate' => 1, 'por' => 6, 'niveis' => 1],
                ['tipologia_id' => $this->tid('TIP-160'), 'de' => 6, 'ate' => 14, 'por' => 2, 'niveis' => 1],
                ['tipologia_id' => $this->tid('TIP-175'), 'de' => 15, 'ate' => 22, 'por' => 2, 'niveis' => 1],
                ['tipologia_id' => $this->tid('TIP-DUP'), 'de' => 23, 'ate' => 26, 'por' => 4, 'niveis' => 2],
            ],
        ];
    }

    private function msgs(array $r): string { return implode(' | ', array_map(function ($e) { return $e['m']; }, $r['erros'])); }

    /** Tabelas que receberam escrita durante a execução. */
    private function escritas(callable $f): array
    {
        $tabelas = [];
        DB::listen(function ($q) use (&$tabelas) {
            if (preg_match('/^\s*(?:insert\s+into|update|delete\s+from)\s+[`"]?([a-z_0-9]+)[`"]?/i', $q->sql, $m)) {
                $tabelas[strtolower($m[1])] = true;
            }
        });
        $f();
        return array_keys($tabelas);
    }

    /* ------------------------------------------------------------ prévia: o caso LUGANO */

    public function testPreviaDoLuganoFechaEm48UnidadesSemGravarNada()
    {
        $antes = [$this->db->table('emp_estrutura')->count(), $this->db->table('emp_unidades')->count(), $this->db->table('emp_estrutura_lotes')->count()];
        $esc = $this->escritas(function () use (&$r) { $r = $this->svc()->previa(1, $this->lugano()); });
        $this->assertSame([], $esc, 'a prévia não grava em nenhuma tabela');
        $this->assertTrue($r['valido'], $this->msgs($r));
        $this->assertTrue($r['instalado']);
        $this->assertSame(48, $r['kpis']['unidades']);
        $this->assertSame(48, $r['kpis']['previstas']);
        $this->assertSame(30, $r['kpis']['pavimentos']);
        $this->assertSame(98, $r['kpis']['vagas']);                                        // 18×2 + 16×2 + 8×3 + 6×1
        $this->assertEqualsWithDelta(18 * 166.36 + 16 * 177.02 + 8 * 287.21 + 6 * 55.81, $r['kpis']['area_privativa'], 0.01);
        $this->assertCount(30, $r['andares']);
        $this->assertSame('Garagem', $r['andares'][2]['rotulo']);                          // pavimento 3
        $this->assertCount(6, $r['andares'][0]['unidades']);                               // 6 salas no térreo
        $this->assertCount(4, $r['andares'][22]['unidades']);                              // 4 duplex começam no 23
        $this->assertSame(24, $r['andares'][22]['unidades'][0]['sup']);                    // ocupam 23 e 24
        $this->assertSame($antes, [$this->db->table('emp_estrutura')->count(), $this->db->table('emp_unidades')->count(), $this->db->table('emp_estrutura_lotes')->count()]);
        $avisos = implode(' | ', $r['avisos']);
        $this->assertStringContainsString('27 e 28', $avisos);                              // residenciais 27 e 28 sem unidade
        $this->assertStringContainsString('28 vaga(s)', $avisos);                           // 126 − 98
    }

    public function testGerarGravaEstruturaUnidadesLoteEAuditoria()
    {
        $esc = $this->escritas(function () use (&$r) { $r = $this->svc()->gerar(1, $this->lugano()); });
        $this->assertEqualsCanonicalizing(['emp_estrutura', 'emp_unidades', 'emp_estrutura_lotes', 'emp_historicos'], $esc, 'só as tabelas do módulo recebem escrita');
        $this->assertSame(48, $r['criadas']);
        $this->assertSame(30, $r['pavimentos_novos']);
        $this->assertSame(48, $this->db->table('emp_unidades')->where('lote_id', $r['lote'])->count());
        $this->assertSame(32, $this->db->table('emp_estrutura')->where('lote_id', $r['lote'])->count());            // obra + bloco + 30 pavimentos
        $this->assertSame(18, $this->db->table('emp_unidades')->where('tipologia_id', $this->tid('TIP-160'))->count());

        $p2 = $this->db->table('emp_estrutura')->where('nivel', 2)->first();
        $this->assertSame('GARAGEM', $p2->tipo);
        $this->assertSame('GARAGEM', $p2->classe);
        $this->assertSame('Pavimento 02 · Garagem', $p2->nome);
        $this->assertSame('AREA_COMUM', $this->db->table('emp_estrutura')->where('nivel', 5)->value('tipo'));     // lazer sem unidade
        $this->assertSame('AREA_COMUM', $this->db->table('emp_estrutura')->where('nivel', 30)->value('tipo'));    // técnico
        $this->assertSame('PAVIMENTO', $this->db->table('emp_estrutura')->where('nivel', 1)->value('tipo'));      // térreo com salas
        $this->assertSame('PAVIMENTO', $this->db->table('emp_estrutura')->where('nivel', 10)->value('tipo'));

        $numeros = $this->db->table('emp_unidades')->pluck('numero')->all();
        $this->assertCount(48, array_unique($numeros));
        $this->assertContains('A-101', $numeros);
        $this->assertContains('A-2301', $numeros);
        $sala = $this->db->table('emp_unidades')->where('numero', 'A-101')->first();
        $this->assertSame($this->tid('TIP-SALA'), (int) $sala->tipologia_id);
        $this->assertEqualsWithDelta(55.81, (float) $sala->area_privativa, 0.001);
        $this->assertSame('Planejada', $sala->situacao);

        // duplex em dois níveis: pavimento de baixo em estrutura_id, o de cima em estrutura_sup_id
        $dup = $this->db->table('emp_unidades')->where('numero', 'A-2301')->first();
        $baixo = $this->db->table('emp_estrutura')->where('id', $dup->estrutura_id)->first();
        $cima = $this->db->table('emp_estrutura')->where('id', $dup->estrutura_sup_id)->first();
        $this->assertSame([23, 24], [(int) $baixo->nivel, (int) $cima->nivel]);
        $this->assertSame(0, $this->db->table('emp_unidades')->where('numero', 'like', 'A-24%')->count(), 'o pavimento 24 não tem unidade própria: é o nível de cima do duplex');
        $this->assertSame(4, $this->db->table('emp_unidades')->where('estrutura_id', $dup->estrutura_id)->count());

        $lote = $this->db->table('emp_estrutura_lotes')->where('id', $r['lote'])->first();
        $this->assertSame('GERADO', $lote->situacao);
        $this->assertSame('Teste 1', $lote->usuario);
        $this->assertSame(48, json_decode($lote->resumo, true)['unidades']);
        $this->assertSame(30, json_decode($lote->configuracao, true)['pavimentos']);
        $h = $this->db->table('emp_historicos')->where('acao', 'like', 'ESTRUTURA FÍSICA GERADA%')->first();
        $this->assertNotNull($h);
        $this->assertSame('Teste 1', $h->usuario);
    }

    public function testRepetirAGeracaoNaoDuplicaNada()
    {
        $this->svc()->gerar(1, $this->lugano());
        try {
            $this->svc()->gerar(1, $this->lugano());
            $this->fail('a segunda geração igual deveria ser recusada');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('já tem', implode(' ', $e->erros()));
        }
        $this->assertSame(48, $this->db->table('emp_unidades')->count());
        $this->assertSame(1, $this->db->table('emp_estrutura_lotes')->count());
        $this->assertSame(32, $this->db->table('emp_estrutura')->count());
    }

    /* ------------------------------------------------------------ validações */

    public function testValidaClassificacaoDosPavimentos()
    {
        $c = $this->lugano(['faixas' => [['classe' => 'TERREO', 'de' => 1, 'ate' => 3], ['classe' => 'GARAGEM', 'de' => 3, 'ate' => 4], ['classe' => 'RESIDENCIAL', 'de' => 8, 'ate' => 30]]]);
        $r = $this->svc()->previa(1, $c);
        $this->assertFalse($r['valido']);
        $m = $this->msgs($r);
        $this->assertStringContainsString('sem classificação: 5 a 7', $m);
        $this->assertStringContainsString('mais de uma vez (sobreposição): 3', $m);
        foreach ($r['erros'] as $e) {
            if (strpos($e['m'], 'classifica') !== false) {
                $this->assertSame(2, $e['p'], 'o erro de classificação aponta o passo Pavimentos');
            }
        }
        $r = $this->svc()->previa(1, $this->lugano(['faixas' => [['classe' => 'RESIDENCIAL', 'de' => 1, 'ate' => 35]]]));
        $this->assertStringContainsString('passa dos 30 pavimentos', $this->msgs($r));
        $r = $this->svc()->previa(1, $this->lugano(['faixas' => [['classe' => 'RESIDENCIAL', 'de' => 9, 'ate' => 4]]]));
        $this->assertStringContainsString('inicial (9) deve ser menor ou igual ao final (4)', $this->msgs($r));
    }

    public function testNaoDistribuiUnidadeEmGaragemNemTecnico()
    {
        $c = $this->lugano();
        $c['regras'][1] = ['tipologia_id' => $this->tid('TIP-160'), 'de' => 2, 'ate' => 10, 'por' => 2, 'niveis' => 1];   // 2-4 é garagem
        $r = $this->svc()->previa(1, $c);
        $this->assertFalse($r['valido']);
        $this->assertStringContainsString('TIP-160: o intervalo 2 a 10 inclui o(s) pavimento(s) 2 a 4 (Garagem), que não recebe(m) unidade. Sugestão: use De 5 e Até 10', $this->msgs($r));
        $c['regras'][1] = ['tipologia_id' => $this->tid('TIP-160'), 'de' => 28, 'ate' => 30, 'por' => 2, 'niveis' => 1];   // 29-30 é técnico
        $this->assertStringContainsString('Técnico', $this->msgs($this->svc()->previa(1, $c)));
    }

    public function testQuantidadeDistribuidaPrecisaFecharComAsTipologias()
    {
        $c = $this->lugano();
        $c['regras'][2]['ate'] = 21;                       // 175 só ocupa 15-21: 14 de 16
        $r = $this->svc()->previa(1, $c);
        $this->assertFalse($r['valido']);
        $this->assertStringContainsString('TIP-175: 14 distribuída(s) de 16 previstas.', $this->msgs($r));
        $this->assertSame(3, $r['erros'][0]['p']);
        $c['regras'][2]['ate'] = 23;                       // 18 de 16
        $this->assertStringContainsString('TIP-175: 18 distribuída(s) de 16 previstas.', $this->msgs($this->svc()->previa(1, $c)));
        $r = $this->svc()->previa(1, $this->lugano(['regras' => []]));
        $this->assertFalse($r['valido']);
        $this->assertStringContainsString('TIP-160: 0 distribuída(s) de 18 previstas.', $this->msgs($r));
    }

    public function testTipologiasDiferentesNoMesmoPavimentoEMesmaTipologiaDuasVezesNao()
    {
        // 160 e 175 no mesmo intervalo, uma de cada por andar: permitido (tipologias diferentes no mesmo pavimento)
        $this->db->table('emp_tipologias')->where('codigo', 'TIP-160')->update(['quantidade' => 9]);
        $this->db->table('emp_tipologias')->where('codigo', 'TIP-175')->update(['quantidade' => 9]);
        $c = $this->lugano(['regras' => [
            ['tipologia_id' => $this->tid('TIP-160'), 'de' => 6, 'ate' => 14, 'por' => 1, 'niveis' => 1],
            ['tipologia_id' => $this->tid('TIP-175'), 'de' => 6, 'ate' => 14, 'por' => 1, 'niveis' => 1],
            ['tipologia_id' => $this->tid('TIP-DUP'), 'de' => 23, 'ate' => 26, 'por' => 4, 'niveis' => 2],
            ['tipologia_id' => $this->tid('TIP-SALA'), 'de' => 1, 'ate' => 1, 'por' => 6, 'niveis' => 1],
        ]]);
        $this->db->table('emp_tipologias')->where('codigo', 'TIP-175')->update(['quantidade' => 9]);
        $r = $this->svc()->previa(1, $c);
        $this->assertTrue($r['valido'], $this->msgs($r));
        $this->assertSame(['TIP-160', 'TIP-175'], array_column($r['andares'][5]['unidades'], 'codigo'));         // pavimento 6
        $this->assertSame(['A-601', 'A-602'], array_column($r['andares'][5]['unidades'], 'numero'));

        // mesma tipologia em duas linhas que se cruzam: sobreposição
        $c['regras'][] = ['tipologia_id' => $this->tid('TIP-160'), 'de' => 10, 'ate' => 12, 'por' => 1, 'niveis' => 1];
        $r = $this->svc()->previa(1, $c);
        $this->assertFalse($r['valido']);
        $this->assertStringContainsString('TIP-160: já está distribuída em outra linha no(s) pavimento(s) 10 a 12 (sobreposição)', $this->msgs($r));
    }

    public function testDuplexPrecisaDePavimentosParesEAlinhados()
    {
        $c = $this->lugano();
        $c['regras'][3] = ['tipologia_id' => $this->tid('TIP-DUP'), 'de' => 23, 'ate' => 25, 'por' => 4, 'niveis' => 2];
        $this->assertStringContainsString('o duplex ocupa 2 pavimentos por unidade', $this->msgs($this->svc()->previa(1, $c)));
        // dois duplex que dividem pavimentos, mas formam pares diferentes (23-24 e 24-25)
        $this->db->table('emp_tipologias')->insert(['emp_id' => 1, 'codigo' => 'TIP-DUP2', 'descricao' => 'Duplex 2', 'area_privativa' => 250, 'vagas' => 2, 'quantidade' => 2]);
        $c = $this->lugano();
        $c['regras'][3] = ['tipologia_id' => $this->tid('TIP-DUP'), 'de' => 23, 'ate' => 26, 'por' => 4, 'niveis' => 2];
        $c['regras'][] = ['tipologia_id' => $this->tid('TIP-DUP2'), 'de' => 24, 'ate' => 25, 'por' => 2, 'niveis' => 2];
        $this->assertStringContainsString('não alinha com outro duplex', $this->msgs($this->svc()->previa(1, $c)));
        $c['regras'][4] = ['tipologia_id' => $this->tid('TIP-DUP2'), 'de' => 25, 'ate' => 26, 'por' => 2, 'niveis' => 2];   // alinhado com o par 25-26
        $r = $this->svc()->previa(1, $c);
        $this->assertStringNotContainsString('não alinha', $this->msgs($r));
    }

    public function testVagasDaGaragemNaoPodemSerMenoresQueAsDasUnidades()
    {
        $r = $this->svc()->previa(1, $this->lugano(['vagas_total' => 90]));
        $this->assertFalse($r['valido']);
        $this->assertStringContainsString('As unidades usam 98 vaga(s), mas a garagem informada tem 90', $this->msgs($r));
        $this->assertSame(1, $r['erros'][0]['p']);
        $r = $this->svc()->previa(1, $this->lugano(['vagas_total' => null]));
        $this->assertTrue($r['valido']);
    }

    public function testAreaPrivativaContraOQuadroDaArquitetura()
    {
        $this->db->table('emp_areas')->insert(['emp_id' => 1, 'vinculo' => 'UNIDADES', 'area_privativa' => 9000]);
        $r = $this->svc()->previa(1, $this->lugano());
        $this->assertTrue($r['valido']);                                                   // área é aviso, não bloqueia
        $this->assertStringContainsString('difere da informada pela arquitetura (9.000,00 m²)', implode(' | ', $r['avisos']));
    }

    public function testEdificioInvalido()
    {
        $this->assertStringContainsString('Informe o bloco', $this->msgs($this->svc()->previa(1, $this->lugano(['bloco' => '']))));
        $this->assertStringContainsString('Informe o bloco', $this->msgs($this->svc()->previa(1, $this->lugano(['bloco' => 'BLOCO MUITO LONGO']))));
        $r = $this->svc()->previa(1, $this->lugano(['pavimentos' => 0]));
        $this->assertStringContainsString('total de pavimentos', $this->msgs($r));
        $this->assertSame(1, $r['erros'][0]['p']);
        $this->assertStringContainsString('de 1 a 120', $this->msgs($this->svc()->previa(1, $this->lugano(['pavimentos' => 200]))));
    }

    /* ------------------------------------------------------------ preservação do que já existe */

    public function testNumeroExistenteNaoERepetidoEEstruturaAntigaEReaproveitada()
    {
        $obra = $this->db->table('emp_estrutura')->insertGetId(['emp_id' => 1, 'tipo' => 'OBRA', 'nome' => 'Obra antiga', 'ordem' => 0]);
        $bloco = $this->db->table('emp_estrutura')->insertGetId(['emp_id' => 1, 'pai_id' => $obra, 'tipo' => 'BLOCO', 'nome' => 'Bloco A', 'ordem' => 1]);
        $pav6 = $this->db->table('emp_estrutura')->insertGetId(['emp_id' => 1, 'pai_id' => $bloco, 'tipo' => 'PAVIMENTO', 'nome' => 'Pavimento 06', 'ordem' => 6]);   // do gerador antigo
        $this->db->table('emp_unidades')->insert(['emp_id' => 1, 'estrutura_id' => $pav6, 'numero' => 'A-601', 'tipologia_id' => null, 'situacao' => 'Configurada', 'created_at' => now(), 'updated_at' => now()]);
        $r = $this->svc()->previa(1, $this->lugano());
        $this->assertTrue($r['valido'], $this->msgs($r));
        $this->assertContains('A-602', array_column($r['andares'][5]['unidades'], 'numero'));           // pulou A-601
        $this->assertStringContainsString('ajustados porque já existiam', implode(' | ', $r['avisos']));
        $res = $this->svc()->gerar(1, $this->lugano());
        $this->assertSame(29, $res['pavimentos_novos']);
        $this->assertSame(1, $res['pavimentos_reaproveitados']);
        $this->assertSame(1, $this->db->table('emp_estrutura')->where('tipo', 'OBRA')->count());
        $this->assertSame(1, $this->db->table('emp_estrutura')->where('tipo', 'BLOCO')->count());
        $this->assertSame(1, $this->db->table('emp_estrutura')->where('nome', 'like', 'Pavimento 06%')->count());
        $this->assertNull($this->db->table('emp_estrutura')->where('id', $pav6)->value('lote_id'), 'o item antigo não passa a pertencer ao lote');
        $this->assertSame('Configurada', $this->db->table('emp_unidades')->where('numero', 'A-601')->value('situacao'));
        $this->assertSame(49, $this->db->table('emp_unidades')->count());
        $this->assertSame(0, (int) $this->db->table('emp_unidades')->where('numero', 'A-601')->value('lote_id') ?: 0);
    }

    /* ------------------------------------------------------------ desfazer, com auditoria */

    public function testDesfazerRemoveSoOLoteEExigeJustificativa()
    {
        $manual = $this->db->table('emp_unidades')->insertGetId(['emp_id' => 1, 'numero' => 'EXTRA-1', 'situacao' => 'Planejada', 'created_at' => now(), 'updated_at' => now()]);
        $r = $this->svc()->gerar(1, $this->lugano());
        try {
            $this->svc()->desfazer(1, $r['lote'], 'curta');
            $this->fail('justificativa curta deveria ser recusada');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('mínimo de 10 caracteres', $e->getMessage());
        }
        $this->assertSame(49, $this->db->table('emp_unidades')->count());

        $res = $this->svc()->desfazer(1, $r['lote'], 'Pavimentos conferidos errados com a arquitetura');
        $this->assertSame(48, $res['unidades']);
        $this->assertSame(32, $res['itens']);
        $this->assertSame(0, $res['mantidos']);
        $this->assertSame(1, $this->db->table('emp_unidades')->count());
        $this->assertSame($manual, (int) $this->db->table('emp_unidades')->value('id'));
        $this->assertSame(0, $this->db->table('emp_estrutura')->count());
        $l = $this->db->table('emp_estrutura_lotes')->where('id', $r['lote'])->first();
        $this->assertSame('DESFEITO', $l->situacao);
        $this->assertSame('Teste 1', $l->desfeito_por);
        $this->assertSame('Pavimentos conferidos errados com a arquitetura', $l->desfeito_justificativa);
        $this->assertNotNull($l->desfeito_em);
        $h = $this->db->table('emp_historicos')->where('acao', 'like', 'ESTRUTURA FÍSICA DESFEITA%')->first();
        $this->assertSame('Pavimentos conferidos errados com a arquitetura', $h->justificativa);
        $this->assertSame(48, json_decode($h->dados_novos, true)['unidades_removidas']);

        try {
            $this->svc()->desfazer(1, $r['lote'], 'Tentando desfazer outra vez');
            $this->fail('o lote já desfeito não pode ser desfeito de novo');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('já foi desfeito', $e->getMessage());
        }
        // depois de desfeito dá para gerar de novo, e o lote novo é outro
        $novo = $this->svc()->gerar(1, $this->lugano());
        $this->assertNotSame($r['lote'], $novo['lote']);
        $this->assertSame(49, $this->db->table('emp_unidades')->count());
    }

    public function testDesfazerMantemItensComConteudoCadastradoDepois()
    {
        $r = $this->svc()->gerar(1, $this->lugano());
        $pav10 = (int) $this->db->table('emp_estrutura')->where('nivel', 10)->value('id');
        $this->db->table('emp_unidades')->insert(['emp_id' => 1, 'estrutura_id' => $pav10, 'numero' => 'A-1099', 'situacao' => 'Planejada', 'created_at' => now(), 'updated_at' => now()]);   // à mão
        $res = $this->svc()->desfazer(1, $r['lote'], 'Refazer a distribuição do bloco A');
        $this->assertSame(48, $res['unidades']);
        $this->assertSame(3, $res['mantidos']);                                           // pavimento 10, bloco e obra (têm o que foi cadastrado à mão)
        $this->assertSame(1, $this->db->table('emp_unidades')->count());
        $this->assertSame(3, $this->db->table('emp_estrutura')->count());
        $this->assertSame($pav10, (int) $this->db->table('emp_unidades')->value('estrutura_id'));
    }

    public function testDesfazerBarraSeHaVinculoOuReserva()
    {
        $r = $this->svc()->gerar(1, $this->lugano());
        $uid = (int) $this->db->table('emp_unidades')->where('numero', 'A-601')->value('id');
        $this->db->table('orc_eap')->insert(['unidade_id' => $uid]);
        try {
            $this->svc()->desfazer(1, $r['lote'], 'Quero desfazer o lote inteiro');
            $this->fail('o vínculo com o orçamento deveria barrar');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('item(ns) de EAP de orçamento', implode(' ', $e->erros()));
        }
        $this->assertSame(48, $this->db->table('emp_unidades')->count());
        $this->db->table('orc_eap')->delete();
        $this->db->table('emp_unidades')->where('id', $uid)->update(['situacao' => 'Reservada']);
        try {
            $this->svc()->desfazer(1, $r['lote'], 'Quero desfazer o lote inteiro');
            $this->fail('a reserva deveria barrar');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('reserva comercial ativa (A-601)', $e->getMessage());
        }
        $this->assertSame('GERADO', $this->db->table('emp_estrutura_lotes')->where('id', $r['lote'])->value('situacao'));
        $this->assertSame(32, $this->db->table('emp_estrutura')->count());
        // espelho comercial só sai junto quando está disponível
        $this->db->table('emp_unidades')->where('id', $uid)->update(['situacao' => 'Planejada']);
        $this->db->table('com_unidades')->insert(['unidade_id' => $uid, 'situacao' => 'VENDIDA']);
        try {
            $this->svc()->desfazer(1, $r['lote'], 'Quero desfazer o lote inteiro');
            $this->fail('a situação comercial deveria barrar');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('situação comercial diferente de disponível', $e->getMessage());
        }
        $this->assertSame(48, $this->db->table('emp_unidades')->count());
    }

    public function testExcluirEstruturaLevaOduplexCujoNivelDeCimaFoiExcluido()
    {
        $this->svc()->gerar(1, $this->lugano());
        $cima = (int) $this->db->table('emp_estrutura')->where('nivel', 24)->value('id');
        $res = (new EmpreendimentoService())->excluirEstrutura(1, $cima);
        $this->assertSame(1, $res['itens']);
        $this->assertSame(4, $res['unidades'], 'os 4 duplex que usam o pavimento 24 saem junto, sem erro de chave');
        $this->assertSame(44, $this->db->table('emp_unidades')->count());
    }

    /* ------------------------------------------------------------ permissão, estado e instalação */

    public function testDesfazerExigeAPermissaoExcluir()
    {
        $r = $this->svc()->gerar(1, $this->lugano());
        $this->entrar(2);                                                                  // tem estruturar, não tem excluir
        $this->assertTrue($this->svc()->previa(1, $this->lugano())['aberto']);
        try {
            $this->svc()->desfazer(1, $r['lote'], 'Sem permissão para isto');
            $this->fail('sem a ação excluir não pode desfazer');
        } catch (TerrenoException $e) {
            $this->assertSame(403, $e->getCode());
        }
        $this->assertSame(48, $this->db->table('emp_unidades')->count());
        $this->db->table('emp_permissoes')->where('usuario_id', 2)->delete();
        $this->entrar(2);
        $this->expectException(TerrenoException::class);
        $this->svc()->previa(1, $this->lugano());                                          // sem 'estruturar' nem a prévia é aberta
    }

    public function testEmpreendimentoLiberadoNaoAceitaGeracao()
    {
        $this->db->table('emp_empreendimentos')->where('id', 1)->update(['status' => 'LIBERADO']);
        $this->assertFalse($this->svc()->previa(1, $this->lugano())['aberto']);
        try {
            $this->svc()->gerar(1, $this->lugano());
            $this->fail('empreendimento liberado não aceita geração');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('liberado', $e->getMessage());
        }
        $this->assertSame(0, $this->db->table('emp_unidades')->count());
    }

    public function testSemAMigrationAPreviaFuncionaMasGerarExplicaOQueFalta()
    {
        Schema::drop('emp_estrutura_lotes');
        $r = $this->svc()->previa(1, $this->lugano());
        $this->assertFalse($r['instalado']);
        $this->assertTrue($r['valido']);
        try {
            $this->svc()->gerar(1, $this->lugano());
            $this->fail('sem a migration não deve gerar');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('2026_12_31_110000_create_estrutura_fisica_lotes', $e->getMessage());
        }
        $this->assertSame(0, $this->db->table('emp_unidades')->count());
        $this->assertSame([], (new EmpreendimentoService())->lotesEstrutura(1));
    }

    public function testFalhaNoMeioDaGeracaoNaoDeixaResiduo()
    {
        // falta uma coluna que a gravação das unidades usa: o insert quebra depois dos pavimentos e do lote já gravados
        Schema::table('emp_unidades', function ($t) { $t->dropColumn('suites'); });
        try {
            $this->svc()->gerar(1, $this->lugano());
            $this->fail('deveria falhar');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('nada foi gravado', $e->getMessage());
        }
        $this->assertSame(0, $this->db->table('emp_unidades')->count());
        $this->assertSame(0, $this->db->table('emp_estrutura')->count());
        $this->assertSame(0, $this->db->table('emp_estrutura_lotes')->count());
        $this->assertSame(0, $this->db->table('emp_historicos')->count());
    }

    public function testListaDeLotesTrazAQuantidadeAtual()
    {
        $r = $this->svc()->gerar(1, $this->lugano());
        $this->db->table('emp_unidades')->where('numero', 'A-601')->delete();
        $l = (new EmpreendimentoService())->lotesEstrutura(1);
        $this->assertCount(1, $l);
        $this->assertSame($r['lote'], (int) $l[0]->id);
        $this->assertSame(47, $l[0]->unidades_atuais);
        $this->assertSame(48, $l[0]->resumo['unidades']);
        $this->assertObjectNotHasProperty('configuracao', $l[0]);
    }
    /* ------------------------------------------------ validação da estrutura */
    private function val(): \App\Services\Empreendimento\EstruturaValidacaoService { return new \App\Services\Empreendimento\EstruturaValidacaoService(); }

    private function geradoComFracoes(): void
    {
        $this->svc()->gerar(1, $this->lugano());
        $un = $this->db->table('emp_unidades')->get();
        $total = (float) $un->sum('area_privativa'); $resto = 100.0; $ult = $un->last()->id;
        foreach ($un as $u) {
            $f = $u->id === $ult ? round($resto, 6) : round($u->area_privativa / $total * 100, 6);
            $resto -= $f;
            $this->db->table('emp_unidades')->where('id', $u->id)->update(['fracao_ideal' => $f]);
        }
    }

    private function preencherAreas(): float
    {
        $linhas = [];
        foreach ($this->db->table('emp_estrutura')->whereNotNull('nivel')->get() as $n) {
            $linhas[] = ['pai_id' => $n->pai_id, 'de' => $n->nivel, 'ate' => $n->nivel, 'area_construida' => '900,00', 'area_computavel' => $n->classe === 'GARAGEM' ? '0' : '500,00'];
        }
        $this->val()->salvarAreas(1, $linhas);
        return 900.0 * count($linhas);
    }

    public function testFracoesEmCemNaoConcluemComAreasZeradas()
    {
        $this->geradoComFracoes();
        $v = $this->val()->validar(1);
        $this->assertSame('GERADA_COM_PENDENCIAS', $v['situacao']);
        $motivos = implode(' | ', $this->val()->textos($v['pendencias']));
        $this->assertStringContainsString('Área construída zerada (Garagem). Pavimento(s): 2 a 4.', $motivos);
        $this->assertStringContainsString('Quadro de áreas da arquitetura não informado', $motivos);
        $this->assertStringNotContainsString('Frações ideais', $motivos);
        $this->expectException(\App\Services\Terreno\TerrenoException::class);
        $this->val()->concluirEstrutura(1);
    }

    public function testAreasEmLoteQuadroEConclusaoSemTocarUnidades()
    {
        $this->geradoComFracoes();
        $antes = $this->db->table('emp_unidades')->orderBy('id')->get()->toArray();
        $total = $this->preencherAreas();
        $this->db->table('emp_areas')->insert(['emp_id' => 1, 'area_construida' => round($total * 1.006, 2)]);   // 0,6%: fora da tolerância
        $this->assertStringContainsString('difere do quadro', implode(' | ', $this->val()->textos($this->val()->validar(1)['pendencias'])));
        $this->db->table('emp_areas')->update(['area_construida' => round($total * 1.004, 2)]);                   // 0,4%: dentro
        $v = $this->val()->validar(1);
        $this->assertSame([], $v['pendencias']);
        $this->assertSame('GERADA_PRONTA', $v['situacao']);
        $this->val()->concluirEstrutura(1);
        $this->assertSame('VALIDADA', $this->val()->validar(1)['situacao']);
        $this->assertEquals($antes, $this->db->table('emp_unidades')->orderBy('id')->get()->toArray());
        // qualquer mudança posterior volta a "gerada"
        $this->db->table('emp_estrutura')->where('nivel', 6)->update(['area_construida' => 901]);
        $this->assertSame('GERADA_PRONTA', $this->val()->validar(1)['situacao']);
    }

}

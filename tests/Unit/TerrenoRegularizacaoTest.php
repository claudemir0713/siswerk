<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Terreno\TerrenoException;
use App\Services\Terreno\TerrenoFechamentoService;
use App\Services\Terreno\TerrenoPermissao;
use App\Services\Terreno\TerrenoRegularizacaoService;
use App\Services\Terreno\TerrenoService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Aquisição de Terreno, modalidade "Terreno já adquirido". Roda só em SQLite na memória (phpunit.xml): nunca toca os MySQL.
 * Prova principal: o modo não escreve no fluxo, em cli, ca, reservas nem rec_*; só em terreno_*.
 */
class TerrenoRegularizacaoTest extends TestCase
{
    private $db;

    protected function setUp(): void
    {
        parent::setUp();
        TerrenoPermissao::limpar();
        Log::spy();
        config(['terreno.administradores' => [1], 'terreno.rota_menu' => 'terrenos.index']);
        $this->db = DB::connection('sqlite');
        session(['base' => 'sqlite']);

        Schema::create('ca', function ($t) {
            $t->integer('Cod')->primary(); $t->string('Ca')->nullable(); $t->string('tipo_ca', 1)->nullable();
            $t->string('cidade')->nullable(); $t->string('uf', 2)->nullable(); $t->string('endereco')->nullable(); $t->string('bairro')->nullable();
        });
        Schema::create('cli', function ($t) {
            $t->integer('Cod')->primary(); $t->string('Razao')->nullable(); $t->string('Nome')->nullable(); $t->string('Cnpj')->nullable();
            $t->string('Fone')->nullable(); $t->string('Email')->nullable();
        });
        Schema::create('fluxo', function ($t) {
            $t->integer('N')->primary(); $t->string('Tipo', 1)->nullable(); $t->integer('Desp')->nullable(); $t->integer('Fornecedor')->nullable(); $t->string('Dpl')->nullable();
            $t->string('DataVenc')->nullable(); $t->string('DataPagto')->nullable(); $t->decimal('Valor', 16, 2)->default(0); $t->string('Obs')->nullable(); $t->integer('CodCa')->nullable();
        });
        Schema::create('emp_empreendimentos', function ($t) { $t->increments('id'); $t->integer('ca_cod')->default(0); $t->string('codigo')->nullable(); });
        Schema::create('terreno_oportunidades', function ($t) {
            $t->increments('id'); $t->string('codigo')->unique(); $t->string('nome'); $t->string('origem')->nullable(); $t->string('responsavel')->nullable(); $t->integer('corretor_cli')->nullable();
            $t->string('prioridade')->nullable(); $t->text('descricao')->nullable(); $t->string('etapa')->default('OPORTUNIDADE'); $t->string('status')->default('ATIVA'); $t->string('modalidade', 12)->default('NOVA');
            $t->string('endereco')->nullable(); $t->string('bairro')->nullable(); $t->string('municipio')->nullable(); $t->string('uf', 2)->nullable();
            $t->decimal('area_total', 14, 2)->default(0); $t->decimal('area_aproveitavel', 14, 2)->nullable(); $t->decimal('frente', 10, 2)->nullable();
            $t->string('matricula')->nullable(); $t->string('cartorio')->nullable(); $t->string('mapa_url')->nullable(); $t->decimal('valor_pedido', 16, 2)->default(0);
            $t->string('tipo_negocio')->nullable(); $t->decimal('entrada_proposta', 16, 2)->nullable(); $t->string('parcelamento')->nullable(); $t->date('validade_oferta')->nullable();
            $t->integer('score')->nullable(); $t->integer('ca_cod')->nullable(); $t->string('motivo_encerramento')->nullable();
            $t->decimal('reg_valor_aquisicao', 16, 2)->nullable(); $t->decimal('reg_despesas', 16, 2)->nullable(); $t->date('reg_data_aquisicao')->nullable(); $t->string('reg_valor_fonte')->nullable();
            $t->string('usuario')->nullable(); $t->timestamps();
        });
        Schema::create('terreno_proprietarios', function ($t) {
            $t->increments('id'); $t->integer('oportunidade_id'); $t->integer('cli_cod')->nullable(); $t->string('nome'); $t->string('cpf_cnpj')->nullable(); $t->string('telefone')->nullable();
            $t->string('email')->nullable(); $t->string('representante')->nullable(); $t->decimal('percentual', 6, 2)->nullable(); $t->integer('principal')->default(0); $t->timestamps();
        });
        Schema::create('terreno_documentos', function ($t) {
            $t->increments('id'); $t->integer('oportunidade_id'); $t->string('tipo'); $t->integer('obrigatorio')->default(0); $t->integer('bloqueador')->default(0); $t->string('situacao')->default('Pendente');
            $t->integer('versao')->default(0); $t->date('validade')->nullable(); $t->string('responsavel')->nullable(); $t->string('nome_arquivo')->nullable(); $t->string('caminho')->nullable();
            $t->string('observacao')->nullable(); $t->string('usuario')->nullable(); $t->timestamps();
        });
        Schema::create('terreno_historicos', function ($t) {
            $t->increments('id'); $t->integer('oportunidade_id'); $t->string('acao'); $t->string('etapa_anterior')->nullable(); $t->string('etapa_nova')->nullable(); $t->text('dados_anteriores')->nullable();
            $t->text('dados_novos')->nullable(); $t->text('justificativa')->nullable(); $t->integer('usuario_id')->nullable(); $t->string('usuario')->nullable(); $t->string('ip')->nullable(); $t->timestamps();
        });
        Schema::create('terreno_ativos', function ($t) {
            $t->increments('id'); $t->integer('oportunidade_id')->unique(); $t->string('descricao'); $t->string('matricula')->nullable(); $t->decimal('area_total', 14, 2)->nullable();
            $t->decimal('valor_aquisicao', 16, 2)->nullable(); $t->decimal('despesas_acessorias', 16, 2)->nullable(); $t->decimal('valor_total', 16, 2)->nullable(); $t->date('data_aquisicao')->nullable();
            $t->integer('ca_cod')->nullable(); $t->string('status')->nullable(); $t->string('usuario')->nullable(); $t->timestamps();
        });
        Schema::create('terreno_analises', function ($t) { $t->increments('id'); $t->integer('oportunidade_id'); $t->string('situacao')->nullable(); });
        Schema::create('terreno_viabilidades', function ($t) { $t->increments('id'); $t->integer('oportunidade_id'); $t->integer('versao')->default(1); $t->decimal('margem', 8, 2)->nullable(); });
        Schema::create('terreno_permissoes', function ($t) { $t->increments('id'); $t->integer('usuario_id'); $t->string('acao'); $t->decimal('valor_limite', 16, 2)->nullable(); });
        Schema::create('usuario_base', function ($t) { $t->increments('id'); $t->integer('usuario_id'); $t->integer('base_id'); });
        Schema::create('bases', function ($t) { $t->increments('id'); $t->string('base'); });
        Schema::create('menu', function ($t) { $t->increments('id'); $t->string('rota'); });
        Schema::create('menu_usuario', function ($t) { $t->increments('id'); $t->integer('usuarioId'); $t->integer('menuId'); $t->timestamp('deleted_at')->nullable(); });

        $this->db->table('bases')->insert(['id' => 1, 'base' => 'sqlite']);
        $this->db->table('usuario_base')->insert(['usuario_id' => 1, 'base_id' => 1]);
        $this->db->table('menu')->insert(['id' => 1, 'rota' => 'terrenos.index']);
        $this->db->table('ca')->insert([
            ['Cod' => 2014, 'Ca' => 'OBRA TESTE', 'tipo_ca' => 'D', 'cidade' => 'Rio do Sul', 'uf' => 'SC', 'endereco' => 'Rua A', 'bairro' => 'Centro'],
            ['Cod' => 2015, 'Ca' => 'OBRA DOIS', 'tipo_ca' => 'D', 'cidade' => 'Ibirama', 'uf' => 'SC', 'endereco' => null, 'bairro' => null],
            ['Cod' => 9000, 'Ca' => 'ADMINISTRATIVO', 'tipo_ca' => 'A', 'cidade' => null, 'uf' => null, 'endereco' => null, 'bairro' => null],
        ]);
        $this->db->table('cli')->insert(['Cod' => 5001, 'Razao' => 'PROPRIETARIO TESTE LTDA', 'Nome' => null, 'Cnpj' => '11.444.777/0001-61', 'Fone' => null, 'Email' => null]);
        $this->entrar(1);
    }

    private function entrar(int $id): void
    {
        TerrenoPermissao::limpar();
        Auth::setUser((new User())->forceFill(['id' => $id, 'name' => 'Teste ' . $id]));
    }

    private function reg(): TerrenoRegularizacaoService { return new TerrenoRegularizacaoService(); }
    private function ts(): TerrenoService { return new TerrenoService(); }

    private function vincular(int $ca = 2014): int
    {
        return $this->reg()->vincular(['ca_cod' => $ca])['id'];
    }

    private function opp(int $id)
    {
        return $this->db->table('terreno_oportunidades')->where('id', $id)->first();
    }

    private function doc(int $id, string $tipo, string $sit, ?string $obs = null): void
    {
        $did = $this->db->table('terreno_documentos')->where('oportunidade_id', $id)->where('tipo', $tipo)->value('id');
        $this->ts()->atualizarDocumento($id, $did, ['situacao' => $sit, 'observacao' => $obs]);
    }

    /** O conjunto completo que a tela envia (o serviço troca todos os campos, então a tela sempre manda tudo). */
    private function dados(array $extra = []): array
    {
        return $extra + [
            'nome' => 'Terreno Teste', 'endereco' => 'Rua A', 'bairro' => 'Centro', 'municipio' => 'Rio do Sul', 'uf' => 'SC', 'matricula' => '1234', 'cartorio' => '1º RI',
            'area_total' => '1.769,25', 'reg_valor_aquisicao' => '8.150.000,00', 'reg_despesas' => '0', 'reg_data_aquisicao' => '2025-03-27', 'reg_valor_fonte' => 'financeiro',
        ];
    }

    /** Preenche tudo o que a regularização exige, deixando só o que o teste quiser quebrar. */
    private function completar(int $id): void
    {
        $this->reg()->salvar($id, $this->dados());
        $this->ts()->salvarProprietario($id, ['cli_cod' => 5001, 'percentual' => '100,00', 'principal' => 1]);
        foreach (config('terreno.regularizacao.documentos_bloqueadores') as $tipo) {
            $this->doc($id, $tipo, 'Recebido');
        }
    }

    /** Tabelas que receberam escrita durante a execução (insert/update/delete/alter...). */
    private function tabelasEscritas(callable $f): array
    {
        $escritas = [];
        $this->db->listen(function ($q) use (&$escritas) {
            if (preg_match('/^\s*(insert\s+into|update|delete\s+from|replace\s+into|alter\s+table|drop\s+table|create\s+table)\s+["`\[]?(\w+)/i', $q->sql, $m)) {
                $escritas[] = strtolower($m[2]);
            }
        });
        $f();
        return array_values(array_unique($escritas));
    }

    private function legadoIntacto(callable $f): void
    {
        $antes = [];
        foreach (['fluxo', 'cli', 'ca'] as $t) {
            $antes[$t] = $this->db->table($t)->orderBy($t === 'fluxo' ? 'N' : 'Cod')->get()->toArray();
        }
        $escritas = $this->tabelasEscritas($f);
        foreach (['fluxo', 'cli', 'ca'] as $t) {
            $this->assertEquals($antes[$t], $this->db->table($t)->orderBy($t === 'fluxo' ? 'N' : 'Cod')->get()->toArray(), "$t não pode mudar");
        }
        foreach ($escritas as $t) {
            $this->assertStringStartsWith('terreno_', $t, "escrita fora de terreno_*: $t");
        }
    }

    // ------------------------------------------------------------------ vínculo

    public function test_vincular_cria_a_oportunidade_existente_na_regularizacao_com_documentos_e_historico()
    {
        $id = $this->vincular();
        $o = $this->opp($id);
        $this->assertSame(['EXISTENTE', 'REGULARIZACAO', 'ATIVA', 2014], [$o->modalidade, $o->etapa, $o->status, (int) $o->ca_cod]);
        $this->assertSame('OBRA TESTE', $o->nome);
        $this->assertSame('Rio do Sul', $o->municipio);
        $this->assertMatchesRegularExpression('/^TR-\d{4}-0001$/', $o->codigo);
        $docs = $this->db->table('terreno_documentos')->where('oportunidade_id', $id)->get();
        $this->assertCount(count(config('terreno.documentos_padrao')), $docs);
        $this->assertEqualsCanonicalizing(config('terreno.regularizacao.documentos_bloqueadores'), $docs->where('bloqueador', 1)->pluck('tipo')->all());
        $h = $this->db->table('terreno_historicos')->where('oportunidade_id', $id)->get();
        $this->assertCount(1, $h);
        $this->assertSame('VÍNCULO COM CENTRO DE CUSTO', $h[0]->acao);
        $this->assertSame(1, (int) $h[0]->usuario_id);
    }

    public function test_vincular_nao_escreve_no_fluxo_cli_ou_ca_e_so_em_tabelas_terreno()
    {
        $this->db->table('fluxo')->insert(['N' => 1, 'Tipo' => 'D', 'Desp' => 221, 'Fornecedor' => 5001, 'Valor' => 100, 'CodCa' => 2014]);
        $this->legadoIntacto(function () { $this->vincular(); });
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('semCentro')]
    public function test_vincular_bloqueia_centro_nulo_zero_negativo_ou_inexistente($ca)
    {
        try {
            $this->reg()->vincular(['ca_cod' => $ca]);
            $this->fail('deveria bloquear');
        } catch (TerrenoException $e) {
            $this->assertSame(422, $e->getCode());
        }
        $this->assertSame(0, $this->db->table('terreno_oportunidades')->count());
        $this->assertSame(0, $this->db->table('terreno_documentos')->count());
    }

    public static function semCentro(): array
    {
        return [[null], [0], [-3], [777777]];
    }

    public function test_vincular_exige_centro_de_obra_tipo_d()
    {
        $this->expectException(TerrenoException::class);
        $this->expectExceptionMessage('não é um centro de custo de obra');
        $this->reg()->vincular(['ca_cod' => 9000]);
    }

    public function test_o_mesmo_centro_nao_e_vinculado_duas_vezes_e_nada_e_duplicado()
    {
        $this->vincular();
        try {
            $this->reg()->vincular(['ca_cod' => 2014]);
            $this->fail('deveria barrar');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('já está vinculado ao terreno', $e->getMessage());
        }
        $this->assertSame(1, $this->db->table('terreno_oportunidades')->count());
        $this->assertSame(count(config('terreno.documentos_padrao')), $this->db->table('terreno_documentos')->count());
    }

    public function test_centro_de_um_empreendimento_existente_nao_pode_ser_vinculado()
    {
        $this->db->table('emp_empreendimentos')->insert(['ca_cod' => 2015, 'codigo' => 'EMP-2026-009']);
        $this->expectException(TerrenoException::class);
        $this->expectExceptionMessage('empreendimento EMP-2026-009');
        $this->reg()->vincular(['ca_cod' => 2015]);
    }

    public function test_centros_marca_os_que_ja_estao_em_uso()
    {
        $this->vincular(2014);
        $r = collect($this->reg()->centros())->keyBy('id');
        $this->assertSame(2, $r->count(), 'só tipo D');
        $this->assertStringStartsWith('terreno TR-', $r[2014]['em_uso']);
        $this->assertNull($r[2015]['em_uso']);
    }

    public function test_codigos_sequenciais_e_oportunidade_cancelada_libera_o_centro()
    {
        $a = $this->vincular(2014);
        $this->db->table('terreno_oportunidades')->where('id', $a)->update(['status' => 'CANCELADA']);
        $b = $this->vincular(2014);
        $this->assertNotSame($this->opp($a)->codigo, $this->opp($b)->codigo);
    }

    // ------------------------------------------------------------------ cadastro e valores

    public function test_salvar_valida_data_futura_percentuais_e_uf_e_nao_grava_nada_quando_falha()
    {
        $id = $this->vincular();
        $antes = $this->opp($id);
        foreach ([['reg_data_aquisicao' => date('Y-m-d', strtotime('+2 days'))], ['uf' => 'SCX'], ['reg_valor_aquisicao' => '-5'], ['area_total' => '100', 'area_aproveitavel' => '200']] as $ruim) {
            try {
                $this->reg()->salvar($id, $ruim + ['nome' => 'Terreno Teste']);
                $this->fail('deveria recusar ' . json_encode($ruim));
            } catch (TerrenoException $e) {
                $this->assertNotEmpty($e->erros());
            }
        }
        $this->assertEquals($antes, $this->opp($id));
        $this->assertSame(1, $this->db->table('terreno_historicos')->where('oportunidade_id', $id)->count());
    }

    public function test_salvar_grava_valores_declarados_registra_so_o_que_mudou_e_e_idempotente()
    {
        $id = $this->vincular();
        $dados = ['nome' => 'Terreno Teste', 'municipio' => 'Rio do Sul', 'uf' => 'SC', 'matricula' => '1234', 'area_total' => '1.769,25', 'reg_valor_aquisicao' => '8.150.000,00', 'reg_data_aquisicao' => '2025-03-27'];
        $this->reg()->salvar($id, $dados);
        $o = $this->opp($id);
        $this->assertEquals(8150000.00, $o->reg_valor_aquisicao);
        $this->assertEquals(1769.25, $o->area_total);
        $n = $this->db->table('terreno_historicos')->where('oportunidade_id', $id)->count();
        $this->reg()->salvar($id, $dados);
        $this->assertSame($n, $this->db->table('terreno_historicos')->where('oportunidade_id', $id)->count(), 'sem mudança, sem novo histórico');
        $ult = $this->db->table('terreno_historicos')->where('oportunidade_id', $id)->orderByDesc('id')->first();
        $this->assertSame('REGULARIZAÇÃO ATUALIZADA', $ult->acao);
        $this->assertStringContainsString('reg_valor_aquisicao', $ult->dados_novos);
    }

    public function test_salvar_nao_muda_o_centro_de_custo_nem_a_modalidade()
    {
        $id = $this->vincular();
        $this->reg()->salvar($id, ['nome' => 'Outro nome', 'ca_cod' => 2015, 'modalidade' => 'NOVA', 'etapa' => 'CONCLUIDA', 'status' => 'CONCLUIDA']);
        $o = $this->opp($id);
        $this->assertSame([2014, 'EXISTENTE', 'REGULARIZACAO', 'ATIVA'], [(int) $o->ca_cod, $o->modalidade, $o->etapa, $o->status]);
    }

    // ------------------------------------------------------------------ pendências e conclusão

    public function test_pendencias_iniciais_listam_o_que_falta()
    {
        $id = $this->vincular();
        $p = implode(' | ', $this->reg()->pendencias($this->opp($id)));
        foreach (['matrícula', 'área total', 'proprietário', 'valor de aquisição', 'data da aquisição', 'Matrícula atualizada', 'Certidão de ônus reais', 'Certidões dos proprietários'] as $trecho) {
            $this->assertStringContainsStringIgnoringCase($trecho, $p);
        }
    }

    public function test_concluir_e_bloqueado_com_pendencias_e_nao_grava_nada()
    {
        $id = $this->vincular();
        $antes = $this->opp($id);
        try {
            $this->reg()->concluir($id);
            $this->fail('deveria bloquear');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('Resolva as pendências', $e->getMessage());
        }
        $this->assertEquals($antes, $this->opp($id));
        $this->assertSame(0, $this->db->table('terreno_ativos')->count());
    }

    public function test_dispensa_sem_justificativa_nao_libera_o_documento()
    {
        $id = $this->vincular();
        $this->completar($id);
        $this->doc($id, 'Matrícula atualizada', 'Dispensado', 'curto');
        $this->assertStringContainsString('dispensa sem justificativa', implode(' ', $this->reg()->pendencias($this->opp($id))));
        $this->doc($id, 'Matrícula atualizada', 'Dispensado', 'Matrícula já arquivada na escritura registrada');
        $this->assertSame([], $this->reg()->pendencias($this->opp($id)));
    }

    public function test_documento_vencido_volta_a_ser_pendencia()
    {
        $id = $this->vincular();
        $this->completar($id);
        $this->db->table('terreno_documentos')->where('oportunidade_id', $id)->where('tipo', 'Certidão de ônus reais')->update(['validade' => '2020-01-01']);
        $this->assertStringContainsString('Certidão de ônus reais', implode(' ', $this->reg()->pendencias($this->opp($id))));
    }

    public function test_proprietarios_precisam_somar_100_e_o_principal_precisa_de_cadastro_em_cli()
    {
        $id = $this->vincular();
        $this->completar($id);
        $this->db->table('terreno_proprietarios')->insert(['oportunidade_id' => $id, 'nome' => 'Sócio sem cadastro', 'percentual' => 10, 'principal' => 0]); // dado inconsistente vindo de fora
        $this->assertStringContainsString('somar 100%', implode(' ', $this->reg()->pendencias($this->opp($id))), 'passou de 100');
        $this->db->table('terreno_proprietarios')->where('oportunidade_id', $id)->where('cli_cod', 5001)->update(['percentual' => 90, 'cli_cod' => null]);
        $this->assertStringContainsString('vinculado ao cadastro de clientes', implode(' ', $this->reg()->pendencias($this->opp($id))));
    }

    public function test_concluir_cria_o_ativo_marca_concluida_fixa_o_centro_e_nao_toca_o_legado()
    {
        $this->db->table('fluxo')->insert(['N' => 7, 'Tipo' => 'D', 'Desp' => 221, 'Fornecedor' => 5001, 'Valor' => 8150000, 'CodCa' => 2014]);
        $id = $this->vincular();
        $this->completar($id);
        $this->legadoIntacto(function () use ($id) { $this->reg()->concluir($id); });
        $o = $this->opp($id);
        $this->assertSame(['CONCLUIDA', 'CONCLUIDA', 'EXISTENTE', 2014], [$o->etapa, $o->status, $o->modalidade, (int) $o->ca_cod]);
        $a = $this->db->table('terreno_ativos')->where('oportunidade_id', $id)->first();
        $this->assertEquals([8150000.00, 0.00, 8150000.00, 2014, 'ATIVO'], [$a->valor_aquisicao, $a->despesas_acessorias, $a->valor_total, (int) $a->ca_cod, $a->status]);
        $this->assertSame('2025-03-27', substr((string) $a->data_aquisicao, 0, 10));
        $h = $this->db->table('terreno_historicos')->where('oportunidade_id', $id)->orderByDesc('id')->first();
        $this->assertSame('REGULARIZAÇÃO CONCLUÍDA', $h->acao);
        $this->assertSame('CONCLUIDA', $h->etapa_nova);
        $this->assertStringContainsString('"lancamentos_no_financeiro":0', $h->dados_novos);
    }

    public function test_concluir_duas_vezes_nao_duplica_o_ativo()
    {
        $id = $this->vincular();
        $this->completar($id);
        $this->reg()->concluir($id);
        try {
            $this->reg()->concluir($id);
            $this->fail('deveria recusar');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('não aceita alterações', $e->getMessage());
        }
        $this->assertSame(1, $this->db->table('terreno_ativos')->count());
    }

    public function test_depois_de_concluida_a_regularizacao_nao_pode_ser_editada()
    {
        $id = $this->vincular();
        $this->completar($id);
        $this->reg()->concluir($id);
        $this->expectException(TerrenoException::class);
        $this->reg()->salvar($id, ['nome' => 'Mudou depois']);
    }

    public function test_um_ativo_pre_existente_barra_a_conclusao_sem_duplicar()
    {
        $id = $this->vincular();
        $this->completar($id);
        $this->db->table('terreno_ativos')->insert(['oportunidade_id' => $id, 'descricao' => 'x', 'ca_cod' => 2014]);
        try {
            $this->reg()->concluir($id);
            $this->fail('deveria recusar');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('já foi concluída', $e->getMessage());
        }
        $this->assertSame('REGULARIZACAO', $this->opp($id)->etapa);
        $this->assertSame(1, $this->db->table('terreno_ativos')->count());
    }

    // ------------------------------------------------------------------ leitura do financeiro

    public function test_legado_le_os_lancamentos_de_aquisicao_sem_gravar_e_trata_datas_zeradas()
    {
        config(['terreno.regularizacao.contas_aquisicao' => [221]]);
        $this->db->table('fluxo')->insert([
            ['N' => 1, 'Tipo' => 'D', 'Desp' => 221, 'Fornecedor' => 5001, 'Dpl' => 'A', 'DataVenc' => '2025-04-04', 'DataPagto' => '2025-04-04', 'Valor' => -1000, 'CodCa' => 2014],
            ['N' => 2, 'Tipo' => 'D', 'Desp' => 221, 'Fornecedor' => 5001, 'Dpl' => 'B', 'DataVenc' => '2031-12-31', 'DataPagto' => '0000-00-00', 'Valor' => -2500.5, 'CodCa' => 2014],
            ['N' => 3, 'Tipo' => 'D', 'Desp' => 500, 'Fornecedor' => 5001, 'Dpl' => 'C', 'DataVenc' => '2025-05-05', 'DataPagto' => null, 'Valor' => 99, 'CodCa' => 2014],
            ['N' => 4, 'Tipo' => 'D', 'Desp' => 221, 'Fornecedor' => 5001, 'Dpl' => 'D', 'DataVenc' => '2025-05-05', 'DataPagto' => null, 'Valor' => 77, 'CodCa' => 2015],
        ]);
        $r = null;
        $this->legadoIntacto(function () use (&$r) { $r = $this->reg()->legado(2014); });
        $this->assertSame([1, 2], array_column($r['lancamentos'], 'n'), 'só a conta de aquisição e só o centro pedido');
        $this->assertEquals(['total' => 3500.5, 'pago' => 1000.0, 'aberto' => 2500.5], $r['totais']);
        $this->assertNull($r['lancamentos'][1]['pagamento'], 'data zerada vira vazio');
        $this->assertFalse($r['lancamentos'][1]['paga']);
        $this->assertSame([5001], array_column($r['fornecedores'], 'cod'));
    }

    public function test_legado_de_centro_inexistente_da_404()
    {
        try {
            $this->reg()->legado(12345);
            $this->fail('deveria falhar');
        } catch (TerrenoException $e) {
            $this->assertSame(404, $e->getCode());
        }
    }

    // ------------------------------------------------------------------ o fluxo de aquisição nova continua igual

    public function test_oportunidade_nova_continua_com_o_comportamento_atual()
    {
        $id = $this->db->table('terreno_oportunidades')->insertGetId(['codigo' => 'TR-2026-0099', 'nome' => 'Nova', 'etapa' => 'OPORTUNIDADE', 'status' => 'ATIVA', 'municipio' => 'X', 'uf' => 'SC', 'area_total' => 100, 'valor_pedido' => 1000]);
        $this->assertSame('NOVA', $this->opp($id)->modalidade, 'padrão da migration');
        $this->ts()->atualizar($id, ['nome' => 'Nova editada', 'municipio' => 'X', 'uf' => 'SC', 'area_total' => '100', 'valor_pedido' => '1000']);
        $this->assertSame('Nova editada', $this->opp($id)->nome);
        $r = $this->ts()->avancar($id);
        $this->assertSame('TRIAGEM', $r['etapa']);
    }

    public function test_regularizacao_recusa_oportunidade_de_aquisicao_nova()
    {
        $id = $this->db->table('terreno_oportunidades')->insertGetId(['codigo' => 'TR-2026-0098', 'nome' => 'Nova', 'etapa' => 'REGULARIZACAO', 'status' => 'ATIVA', 'ca_cod' => 2014]);
        foreach ([function () use ($id) { $this->reg()->salvar($id, ['nome' => 'abc']); }, function () use ($id) { $this->reg()->concluir($id); }] as $f) {
            try {
                $f();
                $this->fail('deveria recusar');
            } catch (TerrenoException $e) {
                $this->assertStringContainsString('não é de um terreno já adquirido', $e->getMessage() . implode(' ', $e->erros()));
            }
        }
    }

    public function test_terreno_ja_adquirido_nao_percorre_avancar_retornar_nem_a_edicao_da_aquisicao_nova()
    {
        $id = $this->vincular();
        $antes = $this->opp($id);
        foreach ([
            function () use ($id) { $this->ts()->avancar($id); },
            function () use ($id) { $this->ts()->retornar($id, 'OPORTUNIDADE', 'justificativa longa o bastante'); },
            function () use ($id) { $this->ts()->atualizar($id, ['nome' => 'Tentativa']); },
        ] as $f) {
            try {
                $f();
                $this->fail('deveria recusar');
            } catch (TerrenoException $e) {
                $this->assertStringContainsString('Terreno já adquirido não usa', $e->getMessage());
            }
        }
        $this->assertEquals($antes, $this->opp($id));
    }

    public function test_converter_recusa_terreno_ja_adquirido_e_nao_cria_centro_de_custo_nem_toca_o_fluxo()
    {
        $id = $this->vincular();
        $this->completar($id);
        $this->reg()->concluir($id);
        $cas = $this->db->table('ca')->count();
        $escritas = $this->tabelasEscritas(function () use ($id) {
            try {
                (new TerrenoFechamentoService())->converter($id, 'Outro');
                $this->fail('deveria recusar');
            } catch (TerrenoException $e) {
                $this->assertStringContainsString('Constituir empreendimento', $e->getMessage());
            }
        });
        $this->assertSame($cas, $this->db->table('ca')->count());
        $this->assertSame([], array_diff($escritas, []), 'nenhuma escrita');
        $this->assertSame(2014, (int) $this->opp($id)->ca_cod);
    }

    // ------------------------------------------------------------------ permissões

    public function test_usuario_sem_permissao_nao_vincula_nem_conclui()
    {
        $id = $this->vincular();
        $this->completar($id);
        $this->db->table('usuario_base')->insert(['usuario_id' => 5, 'base_id' => 1]);
        $this->db->table('menu_usuario')->insert(['usuarioId' => 5, 'menuId' => 1]);
        $this->entrar(5);
        foreach ([function () { $this->reg()->vincular(['ca_cod' => 2015]); }, function () use ($id) { $this->reg()->salvar($id, ['nome' => 'abc']); }, function () use ($id) { $this->reg()->concluir($id); }, function () { $this->reg()->centros(); }] as $f) {
            try {
                $f();
                $this->fail('deveria negar');
            } catch (TerrenoException $e) {
                $this->assertSame(403, $e->getCode());
            }
        }
        $this->assertSame('REGULARIZACAO', $this->opp($id)->etapa);
    }

    public function test_permissoes_separadas_criar_vincula_e_so_fechar_conclui()
    {
        $id = $this->vincular();
        $this->completar($id);
        $this->db->table('usuario_base')->insert(['usuario_id' => 6, 'base_id' => 1]);
        $this->db->table('menu_usuario')->insert(['usuarioId' => 6, 'menuId' => 1]);
        $this->db->table('terreno_permissoes')->insert(['usuario_id' => 6, 'acao' => 'criar']);
        $this->entrar(6);
        $this->reg()->salvar($id, $this->dados(['nome' => 'Editado por quem só cria']));
        $this->assertSame('Editado por quem só cria', $this->opp($id)->nome);
        try {
            $this->reg()->concluir($id);
            $this->fail('quem só cria não conclui');
        } catch (TerrenoException $e) {
            $this->assertSame(403, $e->getCode());
        }
        $this->db->table('terreno_permissoes')->insert(['usuario_id' => 6, 'acao' => 'fechar']);
        $this->entrar(6);
        $this->reg()->concluir($id);
        $this->assertSame('CONCLUIDA', $this->opp($id)->status);
    }
}

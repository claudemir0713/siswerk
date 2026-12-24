<?php

namespace Tests\Feature\Nfse;

use App\Services\Nfse\NfseEntradaService;
use App\Services\Nfse\NfseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

require_once __DIR__.'/../../../database/migrations/2026_12_20_100000_create_nfse_recebidas_tables.php';
require_once __DIR__.'/../../../database/migrations/2026_12_21_100000_add_id_nfc_nfse_recebidas.php';

/** Entrada da NFS-e recebida: fornecedor, parcelas com retencao, payload da tela de nota e bloqueio de duplicidade. */
class NfseEntradaTest extends TestCase
{
    private int $id;

    private NfseEntradaService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $s = Schema::connection('sqlite');
        \CreateNfseRecebidasTables::criar($s);
        \AddIdNfcNfseRecebidas::criar($s);
        $cria = function (string $t, array $inteiros, array $textos) use ($s) {
            $s->create($t, function ($b) use ($inteiros, $textos) {
                foreach ($inteiros as $c) {
                    $c === 'Id' || $c === 'N' ? $b->increments($c) : $b->integer($c)->nullable();
                }
                foreach ($textos as $c) {
                    $b->string($c)->nullable();
                }
            });
        };
        $cria('cli', ['N', 'Cod', 'Forn'], ['Razao', 'Nome', 'Cnpj', 'Ender', 'Bairro', 'Mun', 'Uf', 'Cep', 'Fone', 'Email']);
        $cria('nfc', ['Id', 'id_fornecedor', 'id_conta', 'id_centro_custo'], ['nr_nota', 'dt_emissao']);
        $cria('nfc_itens', ['Id', 'id_nfc', 'id_prod'], []);
        $cria('fluxo', ['N', 'Fornecedor', 'NF'], ['DataCom']);
        $cria('prod', ['Id'], ['descricao', 'und', 'tipo']);
        $cria('produto_fornecedor', ['Id', 'fornecedor_id', 'produto_id'], ['codigo_fornecedor']);
        $cria('conta', ['Cod'], ['Conta']);
        $cria('ca', ['Cod'], ['Ca']);
        DB::table('prod')->insert(['Id' => 5, 'descricao' => 'Servico de terraplanagem', 'und' => 'SV', 'tipo' => 'Servico']);
        DB::table('conta')->insert(['Cod' => 3, 'Conta' => 'Servicos']);
        DB::table('ca')->insert(['Cod' => 4, 'Ca' => 'Obra']);
        $this->id = (int) DB::table('nfse_recebidas')->insertGetId(['nsu' => 1, 'chave' => str_repeat('1', 50), 'papel' => 'tomador', 'numero' => '38',
            'prestador_cnpj' => '99888777000166', 'prestador_nome' => 'Terraplanagem Teste', 'dh_emissao' => '2026-12-01 10:00:00', 'valor_servico' => 4130,
            'valor_liquido' => 3855.36, 'cancelada' => 0, 'c_trib_nac' => '070201', 'xml' => '<NFSe/>']);
        $this->svc = new NfseEntradaService('sqlite');
    }

    private function escolhas(array $m = []): array
    {
        return $m + ['produto' => 5, 'conta' => 3, 'ca' => 4, 'cadastrar_fornecedor' => 1,
            'parcelas' => [['dpl' => '38/1', 'vencimento' => '2026-12-31', 'valor' => 3855.36], ['dpl' => '38/RET', 'vencimento' => '2027-01-20', 'valor' => 274.64]]];
    }

    public function test_sugere_parcela_de_retencao_e_monta_o_payload_sem_gravar_nota(): void
    {
        $p = $this->svc->preparar($this->id);
        $this->assertNull($p['fornecedor']);
        $this->assertSame([3855.36, 274.64], array_column($p['parcelas'], 'valor'));

        $m = $this->svc->montar($this->id, $this->escolhas());

        $this->assertMatchesRegularExpression('/^\d{50}-[a-f0-9]{12}$/', $m['token']);
        $forn = DB::table('cli')->first();
        $this->assertSame(['99.888.777/0001-66', -1], [$forn->Cnpj, (int) $forn->Forn]);
        $this->assertSame([(int) $forn->Cod, '38', 4130.0, 4130.0], [$m['payload']['fornecedor'], $m['payload']['nrNota'], (float) $m['payload']['vlrTotalNf'], (float) $m['payload']['itens'][0]['total']]);
        $this->assertSame(0, DB::table('nfc')->count());
        $this->assertSame(0, DB::table('fluxo')->count());
        $this->assertSame(5, $this->svc->preparar($this->id)['sugestao']['produto'], 'lembra o produto do fornecedor');
    }

    public function test_parcelas_precisam_fechar_e_fornecedor_precisa_ser_autorizado(): void
    {
        try {
            $this->svc->montar($this->id, $this->escolhas(['parcelas' => [['vencimento' => '2026-12-31', 'valor' => 100]]]));
            $this->fail('Deveria exigir a soma.');
        } catch (NfseException $e) {
            $this->assertStringContainsString('somar', $e->getMessage());
        }
        $this->expectException(NfseException::class);
        $this->expectExceptionMessage('não está cadastrado');
        $this->svc->montar($this->id, $this->escolhas(['cadastrar_fornecedor' => 0]));
    }

    public function test_bloqueia_nota_ja_lancada_no_financeiro_e_cancelada(): void
    {
        DB::table('cli')->insert(['Cod' => 9, 'Cnpj' => '99.888.777/0001-66', 'Forn' => -1, 'Razao' => 'X']);
        DB::table('fluxo')->insert(['Fornecedor' => 9, 'NF' => 38, 'DataCom' => '2026-12-01']);
        $this->assertSame('financeiro', $this->svc->preparar($this->id)['lancamento']['onde']);
        try {
            $this->svc->montar($this->id, $this->escolhas());
            $this->fail('Deveria bloquear.');
        } catch (NfseException $e) {
            $this->assertStringContainsString('Já existe lançamento', $e->getMessage());
        }
        DB::table('nfse_recebidas')->where('id', $this->id)->update(['cancelada' => 1]);
        $this->expectExceptionMessage('cancelada');
        $this->svc->montar($this->id, $this->escolhas());
    }
}

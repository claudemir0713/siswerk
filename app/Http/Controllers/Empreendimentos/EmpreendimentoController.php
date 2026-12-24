<?php

namespace App\Http\Controllers\Empreendimentos;

use App\Http\Controllers\Controller;
use App\Services\Empreendimento\EmpPermissao;
use App\Services\Empreendimento\EmpreendimentoService;
use App\Services\Empreendimento\EstruturaFisicaService;
use App\Services\Empreendimento\EstruturaValidacaoService;
use App\Services\Empreendimento\EmpViabilidadeService;
use App\Services\Terreno\TerrenoException;
use App\Support\BaseEmpresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Estruturacao do Empreendimento. Toda gravacao e AJAX (JSON); regras em app/Services/Empreendimento.
 * Acesso: item de menu liberado (menu_usuario) + empresa do usuario + permissao por acao (emp_permissoes).
 */
class EmpreendimentoController extends Controller
{
    private function executar(callable $acao)
    {
        try {
            if (!EmpPermissao::empresaValida()) {
                throw new TerrenoException('Empresa não autorizada para este usuário.', 403);
            }
            return response()->json(['ok' => true] + (array) $acao());
        } catch (TerrenoException $e) {
            return response()->json(['ok' => false, 'erros' => $e->erros()], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422);
        }
    }

    private function exigirTela(string $rota): void
    {
        abort_unless(BaseEmpresa::valida((string) session('base')) && EmpPermissao::empresaValida() && EmpPermissao::menuLiberado($rota), 403, 'Você não tem permissão para acessar esta tela nesta empresa.');
    }

    private function tela(EmpreendimentoService $svc, bool $permissoes)
    {
        $c = 'empreendimento';
        $vazio = !EmpPermissao::pode('visualizar');
        return view('empreendimentos.index', [
            'lista'      => $vazio ? [] : $svc->listar(),
            'ind'        => $vazio ? ['em_estruturacao' => 0, 'liberados' => 0, 'unidades' => 0, 'projetos_pend' => 0, 'licencas_crit' => 0] : $svc->indicadores(),
            'candidatos' => $vazio ? [] : $svc->candidatos(),
            'cfg'        => [
                'etapas' => config($c . '.etapas'), 'tipos' => config($c . '.tipos'), 'padroes' => config($c . '.padroes'), 'indices' => config($c . '.indices'),
                'tiposEstrutura' => config($c . '.tipos_estrutura'), 'situacoesUnidade' => config($c . '.situacoes_unidade'), 'posicoesSolares' => config($c . '.posicoes_solares'),
                'situacoesProjeto' => config($c . '.situacoes_projeto'), 'situacoesArt' => config($c . '.situacoes_art'), 'situacoesLicenca' => config($c . '.situacoes_licenca'),
                'bloqueadores' => config($c . '.bloqueadores'), 'destinos' => config($c . '.destinos'), 'cenarios' => array_map(function ($x) { return $x[0]; }, config($c . '.cenarios')),
                'acoes' => config($c . '.acoes'),
                'classesPavimento' => array_map(function ($x) { return $x['rotulo']; }, config($c . '.estrutura_fisica.classes')),
                'classesPavimentoUnidades' => array_keys(array_filter(config($c . '.estrutura_fisica.classes'), function ($x) { return !empty($x['unidades']); })),
            ],
            'permissoes' => EmpPermissao::todas(),
            'admin'      => EmpPermissao::podeAdministrar(),
            'abrirPermissoes' => $permissoes,
        ]);
    }

    public function index(EmpreendimentoService $svc)
    {
        $this->exigirTela(config('empreendimento.rota_menu'));
        abort_unless(EmpPermissao::pode('visualizar'), 403, 'Você não tem permissão para visualizar empreendimentos.');
        return $this->tela($svc, false);
    }

    public function permissoes(EmpreendimentoService $svc)
    {
        $this->exigirTela(config('empreendimento.rota_permissoes'));
        return $this->tela($svc, true);
    }

    /* ----------------------------------------------------------------- leitura */

    public function dados(EmpreendimentoService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            return $svc->detalhe((int) $id);
        });
    }

    public function arquivo(EmpreendimentoService $svc, $id, $tipo, $aid)
    {
        try {
            abort_unless(EmpPermissao::empresaValida(), 403);
            $a = $tipo === 'origem' ? $svc->arquivoOrigem((int) $id, (int) $aid) : $svc->arquivo((int) $id, (string) $tipo, (int) $aid);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        $mimes = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
        $mime = $mimes[strtolower(pathinfo($a->caminho, PATHINFO_EXTENSION))] ?? null;
        if (!$mime) {
            return Storage::disk('local')->download($a->caminho, $a->nome);
        }
        return response()->file(Storage::disk('local')->path($a->caminho), [
            'Content-Type'           => $mime,
            'Content-Disposition'    => 'inline; filename="' . str_replace(['"', "\r", "\n"], '', $a->nome) . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /* ----------------------------------------------------------------- empreendimento */

    public function constituir(Request $r, EmpreendimentoService $svc)
    {
        return $this->executar(function () use ($r, $svc) {
            $res = $svc->constituir((int) $r->input('oportunidade_id'));
            return $res + ['message' => 'Empreendimento constituído a partir do terreno adquirido.'];
        });
    }

    public function salvarDados(Request $r, EmpreendimentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->salvarDados((int) $id, $r->all());
            return ['message' => 'Dados do empreendimento salvos.'];
        });
    }

    public function etapa(Request $r, EmpreendimentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->mudarEtapa((int) $id, (string) $r->input('acao'), $r->input('justificativa'));
            return ['message' => 'Etapa atualizada.'];
        });
    }

    public function cancelar(Request $r, EmpreendimentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->cancelar((int) $id, (string) $r->input('justificativa'));
            return ['message' => 'Empreendimento cancelado.'];
        });
    }

    /* ----------------------------------------------------------------- cadastros, estrutura, arquivos */

    public function itemSalvar(Request $r, EmpreendimentoService $svc, $id, $ent)
    {
        return $this->executar(function () use ($r, $svc, $id, $ent) {
            $iid = $svc->salvarItem((int) $id, (string) $ent, $r->all());
            return ['message' => 'Registro salvo.', 'item_id' => $iid];
        });
    }

    public function itemExcluir(EmpreendimentoService $svc, $id, $ent, $iid)
    {
        return $this->executar(function () use ($svc, $id, $ent, $iid) {
            $svc->excluirItem((int) $id, (string) $ent, (int) $iid);
            return ['message' => 'Registro excluído.'];
        });
    }

    /* ----------------------------------------------------------------- estrutura física por intervalos (assistente) */

    /** A configuração do assistente viaja num único campo JSON (cfg): evita o limite de variáveis do PHP e mantém os tipos. */
    private function cfgFisica(Request $r): array
    {
        $cfg = json_decode((string) $r->input('cfg', ''), true);
        if (!is_array($cfg)) {
            throw new TerrenoException('Configuração da estrutura física inválida. Reabra o assistente.');
        }
        return $cfg;
    }

    public function fisicaPrevia(Request $r, EstruturaFisicaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return $svc->previa((int) $id, $this->cfgFisica($r));
        });
    }

    public function fisicaGerar(Request $r, EstruturaFisicaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $res = $svc->gerar((int) $id, $this->cfgFisica($r));
            return $res + ['message' => $res['criadas'] . ' unidade(s) gerada(s) no lote #' . $res['lote'] . '. Ajuste áreas e frações ideais conforme necessário; o lote pode ser desfeito em "Lotes gerados".'];
        });
    }

    public function fisicaDesfazer(Request $r, EstruturaFisicaService $svc, $id, $lote)
    {
        return $this->executar(function () use ($r, $svc, $id, $lote) {
            $res = $svc->desfazer((int) $id, (int) $lote, (string) $r->input('justificativa', ''));
            return $res + ['message' => 'Lote #' . (int) $lote . ' desfeito: ' . $res['unidades'] . ' unidade(s) e ' . $res['itens'] . ' item(ns) da estrutura removidos' . ($res['mantidos'] ? '; ' . $res['mantidos'] . ' item(ns) mantido(s) por terem conteúdo cadastrado depois.' : '.')];
        });
    }

    public function estruturaAreas(Request $r, EstruturaValidacaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $linhas = json_decode((string) $r->input('linhas', ''), true);
            if (!is_array($linhas)) {
                throw new TerrenoException('Dados de áreas inválidos.');
            }
            $q = $svc->salvarAreas((int) $id, $linhas);
            return ['message' => $q ? $q . ' pavimento(s) atualizado(s).' : 'Nada mudou.'];
        });
    }

    public function estruturaConcluir(EstruturaValidacaoService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            $svc->concluirEstrutura((int) $id);
            return ['message' => 'Estrutura física validada e concluída.'];
        });
    }

    public function calcularFracoes(EmpreendimentoService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            $res = $svc->calcularFracoes((int) $id);
            return ['message' => 'Frações ideais calculadas para ' . $res['unidades'] . ' unidade(s).'];
        });
    }

    public function ratearAreas(Request $r, EmpreendimentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $res = $svc->ratearAreasComuns((int) $id, (array) $r->input('grupos', []));
            return $res + ['message' => number_format($res['total'], 2, ',', '.') . ' m² de área comum rateados entre ' . $res['unidades'] . ' unidade(s); frações ideais recalculadas.'];
        });
    }

    public function estruturaExcluir(Request $r, EmpreendimentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $res = $svc->excluirEstrutura((int) $id, $r->filled('no_id') ? (int) $r->input('no_id') : null);
            return $res + ['message' => $res['itens'] . ' item(ns) da estrutura e ' . $res['unidades'] . ' unidade(s) excluído(s).'];
        });
    }

    public function planta(Request $r, EmpreendimentoService $svc, $id, $uid)
    {
        return $this->executar(function () use ($r, $svc, $id, $uid) {
            if (!$r->hasFile('arquivo')) {
                throw new TerrenoException('Selecione o arquivo da planta.');
            }
            $svc->anexarPlanta((int) $id, (int) $uid, $r->file('arquivo'));
            return ['message' => 'Planta anexada.'];
        });
    }

    public function versaoProjeto(Request $r, EmpreendimentoService $svc, $id, $pid)
    {
        return $this->executar(function () use ($r, $svc, $id, $pid) {
            $svc->anexarVersaoProjeto((int) $id, (int) $pid, $r->except('arquivo'), $r->hasFile('arquivo') ? $r->file('arquivo') : null);
            return ['message' => 'Versão do projeto registrada. As versões anteriores foram preservadas.'];
        });
    }

    public function documentoLicenca(Request $r, EmpreendimentoService $svc, $id, $lid)
    {
        return $this->executar(function () use ($r, $svc, $id, $lid) {
            if (!$r->hasFile('arquivo')) {
                throw new TerrenoException('Selecione o arquivo a anexar.');
            }
            $svc->anexarDocumentoLicenca((int) $id, (int) $lid, $r->input('tipo'), $r->file('arquivo'));
            return ['message' => 'Documento anexado à licença.'];
        });
    }

    public function bloqueadores(Request $r, EmpreendimentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->salvarBloqueadores((int) $id, (array) $r->input('ativos', []), (string) $r->input('justificativa'));
            return ['message' => 'Bloqueadores atualizados.'];
        });
    }

    /* ----------------------------------------------------------------- viabilidade, aprovacao e liberacao */

    public function viabilidadeNova(EmpViabilidadeService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            $res = $svc->novaVersao((int) $id);
            return $res + ['message' => 'Versão V' . $res['versao'] . ' criada.'];
        });
    }

    public function viabilidadeSalvar(Request $r, EmpViabilidadeService $svc, $id, $vid)
    {
        return $this->executar(function () use ($r, $svc, $id, $vid) {
            $svc->salvarViabilidade((int) $id, (int) $vid, $r->all());
            return ['message' => 'Viabilidade salva e cenários recalculados.'];
        });
    }

    public function viabilidadeCongelar(EmpViabilidadeService $svc, $id, $vid)
    {
        return $this->executar(function () use ($svc, $id, $vid) {
            $svc->congelar((int) $id, (int) $vid);
            return ['message' => 'Versão congelada.'];
        });
    }

    public function viabilidadeReabrir(Request $r, EmpViabilidadeService $svc, $id, $vid)
    {
        return $this->executar(function () use ($r, $svc, $id, $vid) {
            $svc->reabrir((int) $id, (int) $vid, (string) $r->input('justificativa', ''));
            return ['message' => 'Versão reaberta para edição.'];
        });
    }

    public function viabilidadeCompraRetificar(Request $r, EmpViabilidadeService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->retificarCompra((int) $id, $r->input('custo_terreno'), (string) $r->input('justificativa', ''));
            return ['message' => 'Viabilidade da compra retificada.'];
        });
    }

    public function aprovacaoSolicitar(Request $r, EmpViabilidadeService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->solicitarAprovacao((int) $id, $r->all());
            return ['message' => 'Solicitação encaminhada para aprovação final.'];
        });
    }

    public function aprovacaoDecidir(Request $r, EmpViabilidadeService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $res = $svc->decidir((int) $id, $r->all());
            return $res + ['message' => ['APROVADA' => 'Aprovação final registrada.', 'RETORNADA' => 'Solicitação retornada para ajustes.', 'RECUSADA' => 'Solicitação recusada.'][$res['status']]];
        });
    }

    public function condicao(Request $r, EmpViabilidadeService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            $svc->atenderCondicao((int) $id, (int) $cid, (string) $r->input('evidencia'));
            return ['message' => 'Condição marcada como atendida.'];
        });
    }

    public function liberar(EmpViabilidadeService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            $res = $svc->liberar((int) $id);
            return $res + ['message' => 'Empreendimento liberado para ' . $res['destinos'] . ' áreas.'];
        });
    }

    /* ----------------------------------------------------------------- permissoes por acao (administracao) */

    public function permissoesDados(Request $r)
    {
        return $this->executar(function () use ($r) {
            abort_unless(EmpPermissao::podeAdministrar(), 403);
            $base = (string) session('base');
            $usuarios = DB::connection(config('database.default'))->table('users')
                ->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('bases.base', $base)->orderBy('users.name')->get(['users.id', 'users.name'])->all();
            $uid = (int) $r->query('usuario_id');
            $atuais = $uid ? DB::connection($base)->table('emp_permissoes')->where('usuario_id', $uid)->get(['acao', 'valor_limite'])->all() : [];
            $resumo = [];
            foreach (DB::connection($base)->table('emp_permissoes')->selectRaw('usuario_id, COUNT(*) as n, MAX(valor_limite) as lim')->groupBy('usuario_id')->get() as $l) {
                $resumo[$l->usuario_id] = ['n' => (int) $l->n, 'lim' => $l->lim];
            }
            return ['usuarios' => $usuarios, 'acoes' => config('empreendimento.acoes'), 'atuais' => $atuais, 'resumo' => $resumo];
        });
    }

    public function permissoesSalvar(Request $r)
    {
        return $this->executar(function () use ($r) {
            abort_unless(EmpPermissao::podeAdministrar(), 403);
            $base = (string) session('base');
            $uid = (int) $r->input('usuario_id');
            $pertence = DB::connection(config('database.default'))->table('usuario_base')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('bases.base', $base)->where('usuario_base.usuario_id', $uid)->exists();
            if (!$pertence) {
                throw new TerrenoException('O usuário não pertence a esta empresa.');
            }
            $marcadas = array_values(array_intersect(array_keys(config('empreendimento.acoes')), (array) $r->input('acoes', [])));
            $limite = $r->input('valor_limite');
            $limite = ($limite === null || $limite === '') ? null : round((float) str_replace(',', '.', str_replace('.', '', (string) $limite)), 2);
            if ($limite !== null && $limite <= 0) {
                throw new TerrenoException('A alçada deve ser maior que zero (ou deixe em branco para sem limite).');
            }
            $db = DB::connection($base);
            $db->transaction(function () use ($db, $uid, $marcadas, $limite) {
                $antes = $db->table('emp_permissoes')->where('usuario_id', $uid)->get(['acao', 'valor_limite'])->all();
                $db->table('emp_permissoes')->where('usuario_id', $uid)->delete();
                foreach ($marcadas as $a) {
                    $db->table('emp_permissoes')->insert(['usuario_id' => $uid, 'acao' => $a, 'valor_limite' => $a === 'aprovar' ? $limite : null, 'created_at' => now(), 'updated_at' => now()]);
                }
                $db->table('emp_historicos')->insert([
                    'emp_id' => 0, 'acao' => 'PERMISSÕES ALTERADAS', 'dados_anteriores' => json_encode(['usuario_id' => $uid, 'permissoes' => $antes], JSON_UNESCAPED_UNICODE),
                    'dados_novos' => json_encode(['usuario_id' => $uid, 'permissoes' => $marcadas, 'alcada' => $limite], JSON_UNESCAPED_UNICODE),
                    'usuario_id' => auth()->id(), 'usuario' => auth()->user()->usuario ?? auth()->user()->name, 'ip' => request()->ip(),
                ]);
            });
            // libera o menu junto: quem recebe ao menos uma acao precisa abrir a tela
            if ($marcadas) {
                \App\Support\MenuAcesso::liberar($uid, config('empreendimento.rota_menu')); // libera o item e o grupo (titulo) do menu
            }
            EmpPermissao::limpar();
            return ['message' => 'Permissões salvas.'];
        });
    }
}

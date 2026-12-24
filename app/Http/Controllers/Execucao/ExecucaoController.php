<?php

namespace App\Http\Controllers\Execucao;

use App\Http\Controllers\Controller;
use App\Services\Execucao\ExeAtividadeService;
use App\Services\Execucao\ExeAlteracaoService;
use App\Services\Execucao\ExeAuditoriaService;
use App\Services\Execucao\ExeAvancoService;
use App\Services\Execucao\ExeReprogramacaoService;
use App\Services\Execucao\ExeRelatorioService;
use App\Services\Execucao\ExeFotoService;
use App\Services\Execucao\ExeImpedimentoService;
use App\Services\Execucao\ExeConsultaService;
use App\Services\Execucao\ExeDiarioService;
use App\Services\Execucao\ExeLinhaBaseService;
use App\Services\Execucao\ExeAlocacaoService;
use App\Services\Execucao\ExePermissao;
use App\Services\Execucao\ExeRecursoService;
use App\Services\Execucao\ExeRestricaoService;
use App\Services\Execucao\ExeSemanaService;
use App\Services\Terreno\TerrenoException;
use App\Support\BaseEmpresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Execução e Diário de Obra. Toda gravação é AJAX (JSON); regras em app/Services/Execucao.
 * Acesso: item de menu liberado (menu_usuario) + empresa do usuário + permissão por ação (exe_permissoes) + empreendimento (exe_acessos).
 */
class ExecucaoController extends Controller
{
    private function executar(callable $acao)
    {
        try {
            if (!ExePermissao::empresaValida()) {
                throw new TerrenoException('Empresa não autorizada para este usuário.', 403);
            }
            return response()->json(['ok' => true] + (array) $acao());
        } catch (TerrenoException $e) {
            return response()->json(['ok' => false, 'erros' => $e->erros()], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422);
        }
    }

    private function exigirTela(string $rota): void
    {
        abort_unless(BaseEmpresa::valida((string) session('base')) && ExePermissao::empresaValida() && ExePermissao::menuLiberado($rota), 403, 'Você não tem permissão para acessar esta tela nesta empresa.');
    }

    private function tela(bool $permissoes)
    {
        $c = 'execucao';
        $svc = app(ExeConsultaService::class);
        $lista = (!ExePermissao::pode('visualizar') || $permissoes) ? [] : $svc->painel();
        return view('execucao.index', [
            'lista' => $lista, 'ind' => $svc->indicadores($lista),
            'cfg' => ['situacoesLinhaBase' => config($c . '.situacoes_linha_base'), 'situacoesAtividade' => config($c . '.situacoes_atividade'), 'tiposLocal' => config($c . '.tipos_local'), 'acoes' => config($c . '.acoes'), 'projetoObrigatorio' => config($c . '.projeto_obrigatorio'), 'tiposRestricao' => config($c . '.tipos_restricao'), 'situacoesRestricao' => config($c . '.situacoes_restricao'), 'situacoesSemana' => config($c . '.situacoes_semana'), 'tiposEquipe' => config($c . '.tipos_equipe'), 'posses' => config($c . '.posses_equipamento'), 'tiposIndisp' => config($c . '.tipos_indisponibilidade'), 'situacoesAlocacao' => config($c . '.situacoes_alocacao'), 'climas' => config($c . '.climas'), 'situacoesDiario' => config($c . '.situacoes_diario'), 'tiposOcorrencia' => config($c . '.tipos_ocorrencia'), 'situacoesImpedimento' => config($c . '.situacoes_impedimento'), 'prioridades' => config($c . '.prioridades'), 'origensAlteracao' => config($c . '.origens_alteracao'), 'cobrancas' => config($c . '.cobrancas'), 'situacoesAlteracao' => config($c . '.situacoes_alteracao'), 'situacoesReprogramacao' => config($c . '.situacoes_reprogramacao'), 'causasReprogramacao' => config($c . '.causas_reprogramacao'), 'relatorios' => config($c . '.relatorios')],
            'permissoes' => ExePermissao::todas(), 'admin' => ExePermissao::podeAdministrar(), 'abrirPermissoes' => $permissoes,
        ]);
    }

    public function index()
    {
        $this->exigirTela(config('execucao.rota_menu'));
        abort_unless(ExePermissao::pode('visualizar'), 403, 'Você não tem permissão para visualizar a execução de obra.');
        return $this->tela(false);
    }

    public function permissoes()
    {
        $this->exigirTela(config('execucao.rota_permissoes'));
        return $this->tela(true);
    }

    public function dados(ExeConsultaService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            return $svc->detalhe((int) $id);
        });
    }

    public function linhaBaseGerar(Request $r, ExeLinhaBaseService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Linha de base gerada a partir do orçamento aprovado.', 'id' => $svc->gerar((int) $id, (string) $r->input('motivo', ''))];
        });
    }

    public function atividadeSalvar(Request $r, ExeAtividadeService $svc, $id, $aid)
    {
        return $this->executar(function () use ($r, $svc, $id, $aid) {
            $svc->salvar((int) $id, (int) $aid, $r->all());
            return ['message' => 'Atividade atualizada.'];
        });
    }

    public function atividadeAcao(Request $r, ExeAtividadeService $svc, $id, $aid)
    {
        return $this->executar(function () use ($r, $svc, $id, $aid) {
            return $svc->acao((int) $id, (int) $aid, (string) $r->input('acao'), $r->all());
        });
    }

    /* ----------------------------------------------------------------- etapa 2: restricoes e planejamento semanal */

    public function restricaoCriar(Request $r, ExeRestricaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Restrição registrada.', 'id' => $svc->criar((int) $id, $r->all())];
        });
    }

    public function restricaoAcao(Request $r, ExeRestricaoService $svc, $id, $rid)
    {
        return $this->executar(function () use ($r, $svc, $id, $rid) {
            return $svc->acao((int) $id, (int) $rid, (string) $r->input('acao'), $r->all());
        });
    }

    public function semanaCriar(Request $r, ExeSemanaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Semana criada.', 'id' => $svc->criar((int) $id, (string) $r->input('inicio'))];
        });
    }

    public function semanaItem(Request $r, ExeSemanaService $svc, $id, $sid)
    {
        return $this->executar(function () use ($r, $svc, $id, $sid) {
            return $svc->salvarItem((int) $id, (int) $sid, $r->all());
        });
    }

    public function semanaAcao(Request $r, ExeSemanaService $svc, $id, $sid)
    {
        return $this->executar(function () use ($r, $svc, $id, $sid) {
            return $svc->acao((int) $id, (int) $sid, (string) $r->input('acao'), $r->all());
        });
    }

    /* ----------------------------------------------------------------- etapa 3: equipes, equipamentos e alocacoes */

    public function fornecedores(Request $r, ExeConsultaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return $svc->fornecedores((int) $id, (string) $r->query('q'));
        });
    }

    public function equipeSalvar(Request $r, ExeRecursoService $svc, $id, $eid = null)
    {
        return $this->executar(function () use ($r, $svc, $id, $eid) {
            return ['message' => $eid ? 'Equipe atualizada.' : 'Equipe cadastrada.', 'id' => $svc->salvarEquipe((int) $id, $eid ? (int) $eid : null, $r->all())];
        });
    }

    public function equipamentoSalvar(Request $r, ExeRecursoService $svc, $id, $eid = null)
    {
        return $this->executar(function () use ($r, $svc, $id, $eid) {
            return ['message' => $eid ? 'Equipamento atualizado.' : 'Equipamento cadastrado.', 'id' => $svc->salvarEquipamento((int) $id, $eid ? (int) $eid : null, $r->all())];
        });
    }

    public function recursoAtivacao(Request $r, ExeRecursoService $svc, $id, $tipo, $rid)
    {
        return $this->executar(function () use ($r, $svc, $id, $tipo, $rid) {
            return $svc->ativacao((int) $id, (string) $tipo, (int) $rid, (string) $r->input('acao'), $r->all());
        });
    }

    public function indisponibilidade(Request $r, ExeRecursoService $svc, $id, $eid)
    {
        return $this->executar(function () use ($r, $svc, $id, $eid) {
            return ['message' => 'Indisponibilidade registrada.', 'id' => $svc->indisponibilidade((int) $id, (int) $eid, $r->all())];
        });
    }

    public function indisponibilidadeEncerrar(Request $r, ExeRecursoService $svc, $id, $iid)
    {
        return $this->executar(function () use ($r, $svc, $id, $iid) {
            $svc->encerrarIndisponibilidade((int) $id, (int) $iid, (string) $r->input('fim'));
            return ['message' => 'Indisponibilidade encerrada.'];
        });
    }

    public function alocar(Request $r, ExeAlocacaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Recurso alocado.', 'id' => $svc->alocar((int) $id, $r->all())];
        });
    }

    public function alocacaoAcao(Request $r, ExeAlocacaoService $svc, $id, $aid)
    {
        return $this->executar(function () use ($r, $svc, $id, $aid) {
            return $svc->acao((int) $id, (int) $aid, (string) $r->input('acao'), $r->all());
        });
    }

    /* ----------------------------------------------------------------- etapa 4: diario de obra e apontamentos */

    public function diarioCriar(Request $r, ExeDiarioService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Diário criado.', 'id' => $svc->criar((int) $id, (string) $r->input('data'))];
        });
    }

    public function diarioSalvar(Request $r, ExeDiarioService $svc, $id, $did)
    {
        return $this->executar(function () use ($r, $svc, $id, $did) {
            $svc->salvar((int) $id, (int) $did, $r->all());
            return ['message' => 'Diário atualizado.'];
        });
    }

    public function apontamentoSalvar(Request $r, ExeDiarioService $svc, $id, $did)
    {
        return $this->executar(function () use ($r, $svc, $id, $did) {
            return ['message' => 'Apontamento registrado.', 'id' => $svc->salvarApontamento((int) $id, (int) $did, $r->all())];
        });
    }

    public function diarioRemover(ExeDiarioService $svc, $id, $did, $tipo, $iid)
    {
        return $this->executar(function () use ($svc, $id, $did, $tipo, $iid) {
            $svc->remover((int) $id, (int) $did, (string) $tipo, (int) $iid);
            return ['message' => 'Removido.'];
        });
    }

    public function diarioVisita(Request $r, ExeDiarioService $svc, $id, $did)
    {
        return $this->executar(function () use ($r, $svc, $id, $did) {
            return ['message' => 'Visita registrada.', 'id' => $svc->visita((int) $id, (int) $did, $r->all())];
        });
    }

    public function diarioOcorrencia(Request $r, ExeDiarioService $svc, $id, $did)
    {
        return $this->executar(function () use ($r, $svc, $id, $did) {
            return ['message' => 'Ocorrência registrada.', 'id' => $svc->ocorrencia((int) $id, (int) $did, $r->all())];
        });
    }

    public function diarioAcao(Request $r, ExeDiarioService $svc, $id, $did)
    {
        return $this->executar(function () use ($r, $svc, $id, $did) {
            return $svc->acao((int) $id, (int) $did, (string) $r->input('acao'), $r->all());
        });
    }

    /* ----------------------------------------------------------------- etapa 5: avanco fisico, PPC e produtividade */

    public function avancoFechar(Request $r, ExeAvancoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Avanço da competência fechado.', 'id' => $svc->fechar((int) $id, (string) $r->input('competencia'), (string) $r->input('justificativa', ''))];
        });
    }

    public function avancoItens(ExeAvancoService $svc, $id, $aid)
    {
        return $this->executar(function () use ($id, $aid) {
            abort_unless(\App\Services\Execucao\ExePermissao::pode('visualizar'), 403);
            $db = DB::connection((string) session('base'));
            $a = $db->table('exe_avancos')->where('id', (int) $aid)->where('emp_id', (int) $id)->first();
            abort_unless($a && \App\Services\Execucao\ExePermissao::podeEmp((int) $id), 404);
            return ['avanco' => $a, 'itens' => $db->table('exe_avanco_itens')->where('avanco_id', $a->id)->orderBy('codigo')->get()->all()];
        });
    }

    public function metaProdutividade(Request $r, ExeAvancoService $svc, $id, $aid)
    {
        return $this->executar(function () use ($r, $svc, $id, $aid) {
            $svc->definirMeta((int) $id, (int) $aid, $r->input('meta'));
            return ['message' => 'Meta de produtividade atualizada.'];
        });
    }

    /* ----------------------------------------------------------------- etapa 6: impedimentos, fotos e alteracoes de projeto */

    public function impedimentoCriar(Request $r, ExeImpedimentoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Impedimento registrado.', 'id' => $svc->criar((int) $id, $r->all())];
        });
    }

    public function impedimentoAcao(Request $r, ExeImpedimentoService $svc, $id, $iid)
    {
        return $this->executar(function () use ($r, $svc, $id, $iid) {
            return $svc->acao((int) $id, (int) $iid, (string) $r->input('acao'), $r->all());
        });
    }

    public function fotoEnviar(Request $r, ExeFotoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Foto enviada.', 'id' => $svc->enviar((int) $id, $r->file('foto'), $r->all())];
        });
    }

    public function fotoArquivo(ExeFotoService $svc, $id, $fid)
    {
        try {
            abort_unless(ExePermissao::empresaValida(), 403);
            $f = $svc->arquivo((int) $id, (int) $fid);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        return response()->file(\Illuminate\Support\Facades\Storage::disk('local')->path($f->caminho), ['Content-Type' => $f->mime, 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function fotoRemover(Request $r, ExeFotoService $svc, $id, $fid)
    {
        return $this->executar(function () use ($r, $svc, $id, $fid) {
            $svc->remover((int) $id, (int) $fid, (string) $r->input('justificativa'));
            return ['message' => 'Foto removida.'];
        });
    }

    public function alteracaoCriar(Request $r, ExeAlteracaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Alteração solicitada.', 'id' => $svc->criar((int) $id, $r->all())];
        });
    }

    public function alteracaoAcao(Request $r, ExeAlteracaoService $svc, $id, $aid)
    {
        return $this->executar(function () use ($r, $svc, $id, $aid) {
            return $svc->acao((int) $id, (int) $aid, (string) $r->input('acao'), $r->all());
        });
    }

    /* ----------------------------------------------------------------- etapa 7: reprogramacao, relatorios e auditoria */

    public function reprogramacaoSalvar(Request $r, ExeReprogramacaoService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return ['message' => 'Reprogramação registrada.', 'id' => $svc->salvar((int) $id, $r->all())];
        });
    }

    public function reprogramacaoAcao(Request $r, ExeReprogramacaoService $svc, $id, $rid)
    {
        return $this->executar(function () use ($r, $svc, $id, $rid) {
            return $svc->acao((int) $id, (int) $rid, (string) $r->input('acao'), $r->all());
        });
    }

    public function relatorio(Request $r, ExeRelatorioService $svc, $id, $tipo)
    {
        return $this->executar(function () use ($r, $svc, $id, $tipo) {
            return ['relatorio' => $svc->gerar((int) $id, (string) $tipo, $r->only(['de', 'ate', 'usuario', 'entidade', 'acao']), 'TELA')];
        });
    }

    public function relatorioCsv(Request $r, ExeRelatorioService $svc, $id, $tipo)
    {
        try {
            abort_unless(ExePermissao::empresaValida(), 403);
            $rel = $svc->gerar((int) $id, (string) $tipo, $r->only(['de', 'ate', 'usuario', 'entidade', 'acao']), 'CSV');
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422, $e->getMessage());
        }
        return response($svc->csv($rel), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="execucao_' . strtolower((string) $tipo) . '_' . date('Ymd_His') . '.csv"']);
    }

    public function auditoriaConsultar(Request $r, ExeAuditoriaService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            return $svc->consultar((int) $id, $r->only(['de', 'ate', 'usuario', 'entidade', 'acao']));
        });
    }

    public function auditoriaConferir(ExeAuditoriaService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            return ['conferencia' => $svc->conferir((int) $id)];
        });
    }

    /* ----------------------------------------------------------------- permissoes */

    public function permissoesDados(Request $r)
    {
        return $this->executar(function () use ($r) {
            abort_unless(ExePermissao::podeAdministrar(), 403);
            $base = (string) session('base');
            $usuarios = DB::connection(config('database.default'))->table('users')
                ->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('bases.base', $base)->orderBy('users.name')->get(['users.id', 'users.name'])->all();
            $uid = (int) $r->query('usuario_id');
            $db = DB::connection($base);
            $atuais = $uid ? $db->table('exe_permissoes')->where('usuario_id', $uid)->get(['acao', 'valor_limite'])->all() : [];
            $resumo = [];
            foreach ($db->table('exe_permissoes')->selectRaw('usuario_id, COUNT(*) as n, MAX(valor_limite) as lim')->groupBy('usuario_id')->get() as $l) {
                $resumo[$l->usuario_id] = ['n' => (int) $l->n, 'lim' => $l->lim];
            }
            return ['usuarios' => $usuarios, 'acoes' => config('execucao.acoes'), 'atuais' => $atuais, 'resumo' => $resumo,
                'empreendimentos' => $db->table('emp_empreendimentos')->orderBy('codigo')->get(['id', 'codigo', 'nome'])->all(),
                'acessos' => $uid ? $db->table('exe_acessos')->where('usuario_id', $uid)->pluck('emp_id')->all() : []];
        });
    }

    public function permissoesSalvar(Request $r)
    {
        return $this->executar(function () use ($r) {
            abort_unless(ExePermissao::podeAdministrar(), 403);
            $base = (string) session('base');
            $uid = (int) $r->input('usuario_id');
            $pertence = DB::connection(config('database.default'))->table('usuario_base')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('bases.base', $base)->where('usuario_base.usuario_id', $uid)->exists();
            if (!$pertence) {
                throw new TerrenoException('O usuário não pertence a esta empresa.');
            }
            $marcadas = array_values(array_intersect(array_keys(config('execucao.acoes')), (array) $r->input('acoes', [])));
            $limite = $r->input('valor_limite');
            $limite = ($limite === null || $limite === '') ? null : round((float) str_replace(',', '.', str_replace('.', '', (string) $limite)), 2);
            if ($limite !== null && $limite <= 0) {
                throw new TerrenoException('O limite deve ser maior que zero (ou deixe em branco para sem limite).');
            }
            $db = DB::connection($base);
            $emps = array_values(array_intersect($db->table('emp_empreendimentos')->pluck('id')->map(function ($x) { return (int) $x; })->all(), array_map('intval', (array) $r->input('empreendimentos', []))));
            $db->transaction(function () use ($db, $uid, $marcadas, $limite, $emps) {
                $antes = ['permissoes' => $db->table('exe_permissoes')->where('usuario_id', $uid)->get(['acao', 'valor_limite'])->all(), 'empreendimentos' => $db->table('exe_acessos')->where('usuario_id', $uid)->pluck('emp_id')->all()];
                $db->table('exe_permissoes')->where('usuario_id', $uid)->delete();
                foreach ($marcadas as $a) {
                    $db->table('exe_permissoes')->insert(['usuario_id' => $uid, 'acao' => $a, 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]);
                }
                $db->table('exe_acessos')->where('usuario_id', $uid)->delete();
                foreach ($emps as $e) {
                    $db->table('exe_acessos')->insert(['usuario_id' => $uid, 'emp_id' => $e, 'created_at' => now(), 'updated_at' => now()]);
                }
                $db->table('exe_historicos')->insert([
                    'emp_id' => 0, 'acao' => 'PERMISSÕES ALTERADAS', 'dados_anteriores' => json_encode(['usuario_id' => $uid] + $antes, JSON_UNESCAPED_UNICODE),
                    'dados_novos' => json_encode(['usuario_id' => $uid, 'permissoes' => $marcadas, 'empreendimentos' => $emps], JSON_UNESCAPED_UNICODE),
                    'usuario_id' => auth()->id(), 'usuario' => auth()->user()->usuario ?? auth()->user()->name, 'ip' => request()->ip(),
                ]);
            });
            if ($marcadas) {
                \App\Support\MenuAcesso::liberar($uid, config('execucao.rota_menu'));
            }
            ExePermissao::limpar();
            return ['message' => 'Permissões salvas.'];
        });
    }
}

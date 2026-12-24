<?php

namespace App\Http\Controllers\Projetos;

use App\Http\Controllers\Controller;
use App\Services\Projetos\PrjBloqueioService;
use App\Services\Projetos\PrjCompatService;
use App\Services\Projetos\PrjContratoService;
use App\Services\Projetos\PrjPermissao;
use App\Services\Projetos\PrjService;
use App\Services\Projetos\PrjVersaoService;
use App\Services\Terreno\TerrenoException;
use App\Support\BaseEmpresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Projetos, Compatibilizacao e Licencas. Toda gravacao e AJAX (JSON); regras em app/Services/Projetos.
 * Acesso: item de menu liberado (menu_usuario) + empresa do usuario + permissao por acao (prj_permissoes) + empreendimento (prj_acessos).
 */
class ProjetosController extends Controller
{
    private function executar(callable $acao)
    {
        try {
            if (!PrjPermissao::empresaValida()) {
                throw new TerrenoException('Empresa não autorizada para este usuário.', 403);
            }
            return response()->json(['ok' => true] + (array) $acao());
        } catch (TerrenoException $e) {
            return response()->json(['ok' => false, 'erros' => $e->erros()], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422);
        }
    }

    private function exigirTela(string $rota): void
    {
        abort_unless(BaseEmpresa::valida((string) session('base')) && PrjPermissao::empresaValida() && PrjPermissao::menuLiberado($rota), 403, 'Você não tem permissão para acessar esta tela nesta empresa.');
    }

    private function tela(PrjService $svc, bool $permissoes)
    {
        $c = 'projetos';
        $vazio = !PrjPermissao::pode('visualizar');
        $lista = $vazio ? [] : $svc->painel();
        return view('projetos.index', [
            'lista' => $lista,
            'ind'   => $svc->indicadores($lista),
            'cfg'   => [
                'fases' => config($c . '.fases'), 'prioridades' => config($c . '.prioridades'), 'etapasCompat' => config($c . '.etapas_compat'), 'tiposArquivo' => config($c . '.tipos_arquivo'),
                'conselhos' => config($c . '.conselhos'), 'tiposArt' => config($c . '.tipos_art'), 'situacoesLicenca' => config($c . '.situacoes_licenca'), 'situacoesExigencia' => config($c . '.situacoes_exigencia'),
                'bloqueia' => config($c . '.bloqueia'), 'bloqueadores' => config($c . '.bloqueadores'), 'acoes' => config($c . '.acoes'),
            ],
            'permissoes' => PrjPermissao::todas(),
            'admin' => PrjPermissao::podeAdministrar(),
            'abrirPermissoes' => $permissoes,
        ]);
    }

    public function index(PrjService $svc)
    {
        $this->exigirTela(config('projetos.rota_menu'));
        abort_unless(PrjPermissao::pode('visualizar'), 403, 'Você não tem permissão para visualizar projetos e licenças.');
        return $this->tela($svc, false);
    }

    public function permissoes(PrjService $svc)
    {
        $this->exigirTela(config('projetos.rota_permissoes'));
        return $this->tela($svc, true);
    }

    public function dados(PrjService $svc, $id)
    {
        return $this->executar(function () use ($svc, $id) {
            return $svc->detalhe((int) $id);
        });
    }

    public function arquivo(PrjService $svc, $id, $tipo, $aid)
    {
        try {
            abort_unless(PrjPermissao::empresaValida(), 403);
            $a = $svc->arquivo((int) $id, (string) $tipo, (int) $aid);
        } catch (TerrenoException $e) {
            abort($e->getCode() >= 400 ? $e->getCode() : 404);
        }
        $mimes = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
        $mime = $mimes[strtolower(pathinfo($a->caminho, PATHINFO_EXTENSION))] ?? null;
        if (!$mime) {
            return Storage::disk('local')->download($a->caminho, $a->nome);
        }
        return response()->file(Storage::disk('local')->path($a->caminho), [
            'Content-Type' => $mime, 'Content-Disposition' => 'inline; filename="' . str_replace(['"', "\r", "\n"], '', $a->nome) . '"', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /* ----------------------------------------------------------------- cadastros genericos */

    public function itemSalvar(Request $r, PrjService $svc, $id, $ent)
    {
        return $this->executar(function () use ($r, $svc, $id, $ent) {
            $iid = $svc->salvarItem((int) $id, (string) $ent, $r->all());
            return ['message' => 'Registro salvo.', 'item_id' => $iid];
        });
    }

    public function itemExcluir(PrjService $svc, $id, $ent, $iid)
    {
        return $this->executar(function () use ($svc, $id, $ent, $iid) {
            $svc->excluirItem((int) $id, (string) $ent, (int) $iid);
            return ['message' => 'Registro excluído.'];
        });
    }

    public function dependencias(Request $r, PrjService $svc, $id, $pid)
    {
        return $this->executar(function () use ($r, $svc, $id, $pid) {
            $svc->definirDependencias((int) $id, (int) $pid, (array) $r->input('ids', []));
            return ['message' => 'Dependências salvas.'];
        });
    }

    public function reordenar(Request $r, PrjService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $svc->reordenarProjetos((int) $id, (array) $r->input('ids', []));
            return ['message' => 'Ordem salva.'];
        });
    }

    public function reprogramar(Request $r, PrjService $svc, $id, $pid)
    {
        return $this->executar(function () use ($r, $svc, $id, $pid) {
            $svc->reprogramar((int) $id, (int) $pid, $r->all());
            return ['message' => 'Cronograma reprogramado.'];
        });
    }

    /* ----------------------------------------------------------------- versoes, ciencia, memorial */

    public function versaoNova(Request $r, PrjVersaoService $svc, $id, $pid)
    {
        return $this->executar(function () use ($r, $svc, $id, $pid) {
            $arquivos = [];
            $tipos = (array) $r->input('tipos', []);
            foreach ((array) $r->file('arquivos', []) as $i => $f) {
                if ($f) {
                    $arquivos[] = ['file' => $f, 'tipo' => $tipos[$i] ?? 'PROJETO'];
                }
            }
            $res = $svc->novaVersao((int) $id, (int) $pid, $r->except(['arquivos', 'tipos']), $arquivos);
            return $res + ['message' => 'Versão V' . $res['versao'] . ' registrada' . ($res['ciencias'] ? ' e ' . $res['ciencias'] . ' ciência(s) solicitada(s)' : '') . '. As versões anteriores foram preservadas.'];
        });
    }

    public function versaoDecidir(Request $r, PrjVersaoService $svc, $id, $vid)
    {
        return $this->executar(function () use ($r, $svc, $id, $vid) {
            $svc->decidirVersao((int) $id, (int) $vid, (string) $r->input('decisao'), $r->input('justificativa'));
            return ['message' => $r->input('decisao') === 'aprovar' ? 'Versão aprovada internamente.' : 'Versão rejeitada.'];
        });
    }

    public function ciente(Request $r, PrjVersaoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            $svc->ciente((int) $id, (int) $cid, $r->input('observacao'));
            return ['message' => 'Ciência registrada.'];
        });
    }

    public function memorial(Request $r, PrjVersaoService $svc, $id, $aid)
    {
        return $this->executar(function () use ($r, $svc, $id, $aid) {
            $svc->marcarMemorial((int) $id, (int) $aid, (string) $r->input('compat'), $r->input('justificativa'));
            return ['message' => 'Parecer do memorial registrado.'];
        });
    }

    /* ----------------------------------------------------------------- compatibilizacao */

    public function compatMover(Request $r, PrjCompatService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            $svc->mover((int) $id, (int) $cid, (string) $r->input('etapa'), $r->except('etapa'));
            return ['message' => 'Conflito movido.'];
        });
    }

    public function compatEvidencia(Request $r, PrjCompatService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            if (!$r->hasFile('arquivo')) {
                throw new TerrenoException('Selecione o arquivo da evidência.');
            }
            $svc->anexarEvidencia((int) $id, (int) $cid, $r->input('descricao'), $r->file('arquivo'));
            return ['message' => 'Evidência anexada.'];
        });
    }

    /* ----------------------------------------------------------------- contratacao */

    public function propostaEscolher(PrjContratoService $svc, $id, $pid)
    {
        return $this->executar(function () use ($svc, $id, $pid) {
            $cid = $svc->escolherProposta((int) $id, (int) $pid);
            return ['contrato_id' => $cid, 'message' => 'Proposta escolhida: contrato criado em rascunho. Cadastre a conta e as etapas de pagamento.'];
        });
    }

    public function contratoAcao(Request $r, PrjContratoService $svc, $id, $cid)
    {
        return $this->executar(function () use ($r, $svc, $id, $cid) {
            $svc->acaoContrato((int) $id, (int) $cid, (string) $r->input('acao'), $r->all());
            return ['message' => ['aprovar' => 'Contrato aprovado.', 'assinar' => 'Assinatura registrada.', 'concluir' => 'Contrato concluído.', 'cancelar' => 'Contrato cancelado.'][$r->input('acao')] ?? 'Contrato atualizado.'];
        });
    }

    public function aditivoDecidir(Request $r, PrjContratoService $svc, $id, $aid)
    {
        return $this->executar(function () use ($r, $svc, $id, $aid) {
            $svc->decidirAditivo((int) $id, (int) $aid, (string) $r->input('decisao'), $r->input('justificativa'));
            return ['message' => $r->input('decisao') === 'aprovar' ? 'Aditivo aprovado.' : 'Aditivo recusado.'];
        });
    }

    public function etapaAcao(Request $r, PrjContratoService $svc, $id, $eid)
    {
        return $this->executar(function () use ($r, $svc, $id, $eid) {
            $svc->acaoEtapa((int) $id, (int) $eid, (string) $r->input('acao'), $r->all());
            return ['message' => ['liberar' => 'Etapa liberada.', 'lancar' => 'Pagamento lançado no financeiro.', 'cancelar' => 'Etapa cancelada.'][$r->input('acao')] ?? 'Etapa atualizada.'];
        });
    }

    /* ----------------------------------------------------------------- licencas, exigencias, ART */

    public function exigenciaResponder(Request $r, PrjService $svc, $id, $xid)
    {
        return $this->executar(function () use ($r, $svc, $id, $xid) {
            $svc->responderExigencia((int) $id, (int) $xid, $r->all());
            return ['message' => 'Exigência atualizada.'];
        });
    }

    public function licencasAplicar(Request $r, PrjService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $res = $svc->aplicarModelos((int) $id, $r->all());
            return ['message' => $res['criadas'] . ' licença(s) criada(s) a partir do catálogo.'] + $res;
        });
    }

    public function fornecedores(Request $r, PrjService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc) {
            return ['itens' => $svc->buscarFornecedores((string) $r->query('q'))];
        });
    }

    public function licencaDocumento(Request $r, PrjService $svc, $id, $lid)
    {
        return $this->executar(function () use ($r, $svc, $id, $lid) {
            if (!$r->hasFile('arquivo')) {
                throw new TerrenoException('Selecione o arquivo a anexar.');
            }
            $svc->anexarDocumentoLicenca((int) $id, (int) $lid, $r->input('tipo'), $r->file('arquivo'));
            return ['message' => 'Documento anexado à licença.'];
        });
    }

    public function artArquivo(Request $r, PrjService $svc, $id, $aid)
    {
        return $this->executar(function () use ($r, $svc, $id, $aid) {
            if (!$r->hasFile('arquivo')) {
                throw new TerrenoException('Selecione o arquivo da ART/RRT.');
            }
            $svc->anexarArt((int) $id, (int) $aid, $r->file('arquivo'));
            return ['message' => 'Arquivo anexado.'];
        });
    }

    /* ----------------------------------------------------------------- pacote */

    public function pacoteGerar(Request $r, PrjBloqueioService $svc, $id)
    {
        return $this->executar(function () use ($r, $svc, $id) {
            $res = $svc->gerarPacote((int) $id, $r->all());
            return $res + ['message' => 'Pacote V' . $res['versao'] . ' gerado como ' . ($res['bloqueadores'] ? 'rascunho bloqueado (' . $res['bloqueadores'] . ' bloqueador(es))' : 'rascunho sem bloqueadores') . '.'];
        });
    }

    public function pacoteLiberar(PrjBloqueioService $svc, $id, $pid)
    {
        return $this->executar(function () use ($svc, $id, $pid) {
            $n = $svc->liberarPacote((int) $id, (int) $pid);
            return ['message' => $n ? 'Pacote liberado para o Orçamento Executivo com ' . $n . ' ressalva(s) registrada(s).' : 'Pacote liberado para o Orçamento Executivo.'];
        });
    }

    public function pacoteReabrir(Request $r, PrjBloqueioService $svc, $id, $pid)
    {
        return $this->executar(function () use ($r, $svc, $id, $pid) {
            $svc->reabrirPacote((int) $id, (int) $pid, (string) $r->input('justificativa', ''));
            return ['message' => 'Pacote reaberto como rascunho.'];
        });
    }

    /* ----------------------------------------------------------------- permissoes (administracao) */

    public function permissoesDados(Request $r)
    {
        return $this->executar(function () use ($r) {
            abort_unless(PrjPermissao::podeAdministrar(), 403);
            $base = (string) session('base');
            $usuarios = DB::connection(config('database.default'))->table('users')
                ->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('bases.base', $base)->orderBy('users.name')->get(['users.id', 'users.name'])->all();
            $uid = (int) $r->query('usuario_id');
            $db = DB::connection($base);
            $atuais = $uid ? $db->table('prj_permissoes')->where('usuario_id', $uid)->get(['acao', 'valor_limite'])->all() : [];
            $resumo = [];
            foreach ($db->table('prj_permissoes')->selectRaw('usuario_id, COUNT(*) as n, MAX(valor_limite) as lim')->groupBy('usuario_id')->get() as $l) {
                $resumo[$l->usuario_id] = ['n' => (int) $l->n, 'lim' => $l->lim];
            }
            return ['usuarios' => $usuarios, 'acoes' => config('projetos.acoes'), 'atuais' => $atuais, 'resumo' => $resumo,
                'empreendimentos' => $db->table('emp_empreendimentos')->orderBy('codigo')->get(['id', 'codigo', 'nome'])->all(),
                'acessos' => $uid ? $db->table('prj_acessos')->where('usuario_id', $uid)->pluck('emp_id')->all() : []];
        });
    }

    public function permissoesSalvar(Request $r)
    {
        return $this->executar(function () use ($r) {
            abort_unless(PrjPermissao::podeAdministrar(), 403);
            $base = (string) session('base');
            $uid = (int) $r->input('usuario_id');
            $pertence = DB::connection(config('database.default'))->table('usuario_base')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('bases.base', $base)->where('usuario_base.usuario_id', $uid)->exists();
            if (!$pertence) {
                throw new TerrenoException('O usuário não pertence a esta empresa.');
            }
            $marcadas = array_values(array_intersect(array_keys(config('projetos.acoes')), (array) $r->input('acoes', [])));
            $limite = $r->input('valor_limite');
            $limite = ($limite === null || $limite === '') ? null : round((float) str_replace(',', '.', str_replace('.', '', (string) $limite)), 2);
            if ($limite !== null && $limite <= 0) {
                throw new TerrenoException('A alçada deve ser maior que zero (ou deixe em branco para sem limite).');
            }
            $db = DB::connection($base);
            $emps = array_values(array_intersect($db->table('emp_empreendimentos')->pluck('id')->map(function ($x) { return (int) $x; })->all(), array_map('intval', (array) $r->input('empreendimentos', []))));
            $db->transaction(function () use ($db, $uid, $marcadas, $limite, $emps) {
                $antes = ['permissoes' => $db->table('prj_permissoes')->where('usuario_id', $uid)->get(['acao', 'valor_limite'])->all(), 'empreendimentos' => $db->table('prj_acessos')->where('usuario_id', $uid)->pluck('emp_id')->all()];
                $db->table('prj_permissoes')->where('usuario_id', $uid)->delete();
                foreach ($marcadas as $a) {
                    $db->table('prj_permissoes')->insert(['usuario_id' => $uid, 'acao' => $a, 'valor_limite' => $a === 'aprovar' ? $limite : null, 'created_at' => now(), 'updated_at' => now()]);
                }
                $db->table('prj_acessos')->where('usuario_id', $uid)->delete();
                foreach ($emps as $e) {
                    $db->table('prj_acessos')->insert(['usuario_id' => $uid, 'emp_id' => $e, 'created_at' => now(), 'updated_at' => now()]);
                }
                $db->table('prj_historicos')->insert([
                    'emp_id' => 0, 'acao' => 'PERMISSÕES ALTERADAS', 'dados_anteriores' => json_encode(['usuario_id' => $uid] + $antes, JSON_UNESCAPED_UNICODE),
                    'dados_novos' => json_encode(['usuario_id' => $uid, 'permissoes' => $marcadas, 'alcada' => $limite, 'empreendimentos' => $emps], JSON_UNESCAPED_UNICODE),
                    'usuario_id' => auth()->id(), 'usuario' => auth()->user()->usuario ?? auth()->user()->name, 'ip' => request()->ip(),
                ]);
            });
            if ($marcadas) {
                \App\Support\MenuAcesso::liberar($uid, config('projetos.rota_menu')); // libera o item e o grupo (titulo) do menu
            }
            PrjPermissao::limpar();
            return ['message' => 'Permissões salvas.'];
        });
    }
}

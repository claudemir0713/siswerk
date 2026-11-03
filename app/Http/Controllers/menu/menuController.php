<?php

namespace App\Http\Controllers\menu;

use App\Http\Controllers\Controller;
use App\Models\menu;
use App\Models\menuUsuario;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class menuController extends Controller
{
    public function listAllmenu(Request $request)
    {
        $menus = menu::orderBy('ordem', 'ASC')->get();
        return view('menu.listAllMenu', compact('menus'));
    }

    public function formAddmenu()
    {
        return view('menu.addMenu');
    }

    public function stroremenu(Request $request)
    {
        $dados = $request->validate([
            'descricao' => ['required', 'string', 'max:255'],
            'ordem' => ['required', 'string'],
            'tipo' => ['required', 'string', 'max:50'],
            'rota' => ['nullable', 'string', 'max:255'],
            'icone' => ['nullable', 'string', 'max:255'],
        ]);

        $registro = new menu($dados);
        $registro->save();

        return response()->json(['success' => true, 'message' => 'Menu cadastrado com sucesso.']);
    }

    public function formEditmenu($id)
    {
        $menu = menu::where('id', '=', $id)->firstOrFail();
        return view('menu.editMenu', compact('menu'));
    }

    public function edit($id, Request $request)
    {
        $dados = $request->validate([
            'descricao' => ['required', 'string', 'max:255'],
            'ordem' => ['required', 'string'],
            'tipo' => ['required', 'string', 'max:50'],
            'rota' => ['nullable', 'string', 'max:255'],
            'icone' => ['nullable', 'string', 'max:255'],
        ]);

        $registro = menu::findOrFail($id);
        $registro->fill($dados);
        $registro->save();

        return response()->json(['success' => true, 'message' => 'Menu atualizado com sucesso.']);
    }

    public function menuUsuario(Request $request)
    {
        $usuarios = User::orderBy('name')->get(['id', 'name']);
        return view('menu.menuUsuario', compact('usuarios'));
    }

    public function consultarPermissoes(Request $request)
    {
        $dados = $request->validate([
            'usuario_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $usuarioId = (int) $dados['usuario_id'];
        $menus = DB::table('menu')
            ->leftJoin('menu_usuario', function ($join) use ($usuarioId) {
                $join->on('menu_usuario.menuId', '=', 'menu.id')
                    ->where('menu_usuario.usuarioId', '=', $usuarioId);
            })
            ->orderBy('menu.ordem')
            ->orderBy('menu.id')
            ->get([
                'menu.id',
                'menu.ordem',
                'menu.descricao',
                'menu.tipo',
                'menu.rota',
                'menu.icone',
                DB::raw('CASE WHEN menu_usuario.id IS NULL THEN 0 ELSE 1 END AS liberado'),
            ]);

        return response()->json([
            'success' => true,
            'usuario_id' => $usuarioId,
            'total' => $menus->count(),
            'liberados' => $menus->where('liberado', 1)->count(),
            'menus' => $menus,
        ]);
    }

    public function salvarPermissoes(Request $request)
    {
        $dados = $request->validate([
            'usuario_id' => ['required', 'integer', 'exists:users,id'],
            'menus' => ['nullable', 'array'],
            'menus.*' => ['integer', 'distinct', 'exists:menu,id'],
        ]);

        $usuarioId = (int) $dados['usuario_id'];
        $menusSelecionados = array_values(array_unique(array_map('intval', $dados['menus'] ?? [])));

        $estruturaMenus = DB::table('menu')
            ->orderBy('ordem')
            ->orderBy('id')
            ->get(['id', 'tipo']);

        $tituloAtual = null;
        $titulosNecessarios = [];
        $selecionadosMap = array_fill_keys($menusSelecionados, true);

        foreach ($estruturaMenus as $item) {
            if ($item->tipo === 'Título') {
                $tituloAtual = (int) $item->id;
                continue;
            }

            if (isset($selecionadosMap[(int) $item->id]) && $tituloAtual !== null) {
                $titulosNecessarios[$tituloAtual] = true;
            }
        }

        $menusParaSalvar = array_values(array_unique(array_merge(
            $menusSelecionados,
            array_map('intval', array_keys($titulosNecessarios))
        )));

        DB::transaction(function () use ($usuarioId, $menusParaSalvar) {
            DB::table('menu_usuario')->where('usuarioId', $usuarioId)->delete();

            if (!empty($menusParaSalvar)) {
                $registros = [];
                foreach ($menusParaSalvar as $menuId) {
                    $registros[] = [
                        'usuarioId' => $usuarioId,
                        'menuId' => $menuId,
                    ];
                }
                DB::table('menu_usuario')->insert($registros);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Permissões e agrupamentos atualizados com sucesso.',
            'total_links' => count($menusSelecionados),
            'total_titulos' => count($titulosNecessarios),
            'total_registros' => count($menusParaSalvar),
        ]);
    }

    public function disponivel(Request $request)
    {
        $request->merge(['usuario_id' => $request->input('usuario')]);
        return $this->consultarPermissoes($request);
    }

    public function menuLiberado(Request $request)
    {
        $dados = $request->validate(['usuario' => ['required', 'integer', 'exists:users,id']]);
        $itens = DB::table('menu_usuario')
            ->join('menu', 'menu.id', '=', 'menu_usuario.menuId')
            ->where('menu_usuario.usuarioId', (int) $dados['usuario'])
            ->orderBy('menu.ordem')
            ->get(['menu.ordem', 'menu.descricao', 'menu.tipo', 'menu_usuario.id as liberadoId']);
        return response()->json($itens);
    }

    public function addMenuUsuario(Request $request)
    {
        $dados = $request->validate([
            'usuario' => ['required', 'integer', 'exists:users,id'],
            'disponivelId' => ['required', 'integer', 'exists:menu,id'],
        ]);
        DB::table('menu_usuario')->updateOrInsert([
            'usuarioId' => (int) $dados['usuario'],
            'menuId' => (int) $dados['disponivelId'],
        ], []);
        return response()->json(['success' => true, 'message' => 'Menu liberado.']);
    }

    public function removeMenuUsuario(Request $request)
    {
        $dados = $request->validate([
            'usuario' => ['required', 'integer', 'exists:users,id'],
            'menuId' => ['required', 'integer', 'exists:menu,id'],
        ]);
        DB::table('menu_usuario')
            ->where('usuarioId', (int) $dados['usuario'])
            ->where('menuId', (int) $dados['menuId'])
            ->delete();
        return response()->json(['success' => true, 'message' => 'Menu removido.']);
    }
}

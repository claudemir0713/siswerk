<?php

namespace Database\Seeders;

use App\Support\MenuAcesso;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Reorganiza o menu lateral sem apagar nem renomear nada:
 *  - cria os grupos "Incorporação" (apos Cadastros) e "Administração" (ao final);
 *  - muda apenas a coluna `ordem` dos itens movidos (a descricao, rota e icone continuam como estao);
 *  - garante o Titulo do grupo para quem ja tem os itens e remove grupos que ficaram vazios para o usuario.
 * Idempotente. Reverter: restaurar a coluna `ordem` a partir do backup em backups/menu_*.json.
 *
 * php artisan db:seed --class=MenuReorganizarSeeder
 */
class MenuReorganizarSeeder extends Seeder
{
    // rota => nova ordem
    const MOVER = [
        'terrenos.index'      => '01.501',
        'emp.index'           => '01.502',
        'prj.index'           => '01.503',
        'menu.listAll'        => '09.001',
        'menu.menuUsuario'    => '09.002',
        'baseNova.index'      => '09.003',
        'empresa.edit'        => '09.004',
        'terrenos.permissoes' => '09.005',
        'emp.permissoes'      => '09.006',
        'prj.permissoes'      => '09.007',
        'orc.index'           => '01.504',
        'orc.permissoes'      => '09.008',
        // Comercial/Suprimentos/Execucao sairam de Cadastros: modulos vao para o grupo do seu assunto, permissoes para Administracao
        'com.index'           => '02.010',
        'sup.index'           => '03.0002',
        'exe.index'           => '01.506',
        'com.permissoes'      => '09.009',
        'sup.permissoes'      => '09.010',
        'exe.permissoes'      => '09.011',
        'auditoriaSincronizacao.index' => '09.012',
        'cbs.index'           => '04.020',
        'nfse.recebidas'      => '03.0041',
        'solicitacaoCompra.almoxarifado' => '03.0001',
        'sup.autorizacoes'    => '03.0003',
        'prod.grupoConta' => '01.0029',
    ];

    public function run()
    {
        $c = DB::connection(config('database.default'));
        $c->transaction(function () use ($c) {
            $this->titulo($c, 'Incorporação', '01.500', 'fas fa-city');
            $this->titulo($c, 'Administração', '09.000', 'fas fa-cogs');

            $usuarios = [];
            foreach (self::MOVER as $rota => $ordem) {
                $m = $c->table('menu')->where('rota', $rota)->first(['id']);
                if (!$m) {
                    continue;
                }
                $c->table('menu')->where('id', $m->id)->update(['ordem' => $ordem, 'updated_at' => now()]);
                foreach ($c->table('menu_usuario')->where('menuId', $m->id)->whereNull('deleted_at')->pluck('usuarioId') as $u) {
                    $usuarios[(int) $u][] = $rota;
                }
            }
            foreach ($usuarios as $u => $rotas) {
                foreach ($rotas as $rota) {
                    MenuAcesso::liberar($u, $rota);
                }
                $this->limparGruposVazios($c, $u);
            }
        });
    }

    private function titulo($c, string $nome, string $ordem, string $icone): void
    {
        $t = $c->table('menu')->where('descricao', $nome)->whereIn('tipo', ['Título', 'TÃ­tulo'])->first();
        if ($t) {
            $c->table('menu')->where('id', $t->id)->update(['ordem' => $ordem, 'updated_at' => now()]);
            return;
        }
        $c->table('menu')->insert(['ordem' => $ordem, 'descricao' => $nome, 'tipo' => 'Título', 'rota' => '', 'icone' => $icone, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Remove (soft delete) o Titulo liberado ao usuario quando nenhum link dele vem depois, antes do proximo Titulo. */
    private function limparGruposVazios($c, int $usuarioId): void
    {
        $linhas = $c->table('menu_usuario')->join('menu', 'menu.id', '=', 'menu_usuario.menuId')
            ->where('menu_usuario.usuarioId', $usuarioId)->whereNull('menu_usuario.deleted_at')->whereNull('menu.deleted_at')
            ->orderBy('menu.ordem')->get(['menu_usuario.id as mu', 'menu.tipo', 'menu.descricao'])->all();
        $n = count($linhas);
        for ($i = 0; $i < $n; $i++) {
            if (!in_array($linhas[$i]->tipo, ['Título', 'TÃ­tulo'], true)) {
                continue;
            }
            $temLink = isset($linhas[$i + 1]) && !in_array($linhas[$i + 1]->tipo, ['Título', 'TÃ­tulo'], true);
            if (!$temLink) {
                $c->table('menu_usuario')->where('id', $linhas[$i]->mu)->update(['deleted_at' => now(), 'updated_at' => now()]);
            }
        }
    }
}

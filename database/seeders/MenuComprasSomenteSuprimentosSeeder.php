<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Grupo Compras: Suprimentos e Contratos vai para o inicio e os demais itens ficam ocultos (deleted_at; nada é apagado,
 * as permissões dos usuários continuam e as telas seguem acessíveis pelo endereço). Idempotente.
 * Para voltar a exibir um item: menu.deleted_at = NULL.
 *
 * php artisan db:seed --class=MenuComprasSomenteSuprimentosSeeder
 */
class MenuComprasSomenteSuprimentosSeeder extends Seeder
{
    const OCULTAR = [
        'solicitacaoCompra.index', 'pedido.listAll', 'pedidoEntradaNota.index', 'nfc.listAll', 'nfse.recebidas',
        'nfc.listAllNfcItem', 'requisicao.listAll', 'nfc.listaNfContabilidade', 'nfc.nfcDevolucao',
    ];

    public function run()
    {
        $c = DB::connection(config('database.default'));
        $c->table('menu')->where('rota', 'sup.index')->update(['ordem' => '03.0002', 'updated_at' => now()]);
        $c->table('menu')->whereIn('rota', self::OCULTAR)->whereNull('deleted_at')->update(['deleted_at' => now(), 'updated_at' => now()]);
    }
}

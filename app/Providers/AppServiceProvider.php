<?php

namespace App\Providers;

use App\Models\num;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Qual IA le os pedidos do bot de compras (config/bot_compras.php).
        $this->app->bind(\App\Services\BotCompras\Extrator::class, function () {
            return config('bot_compras.ia') === 'gemini'
                ? new \App\Services\BotCompras\ExtratorGemini()
                : new \App\Services\BotCompras\ExtratorClaude();
        });
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // Bases criadas pela rotina "Criar nova base" nao estao em config/database.php.
        \App\Support\ConexoesBases::registrar();

        // NÃO execute durante comandos de console (migrate, queue, tinker etc.)
        if (app()->runningInConsole()) {
            return;
        }

        view()->composer('layouts.model', function ($view) {
            $menu = User::montarMenu();
            $view->with([
                "menu"=>$menu
            ]);
        });

        // Só consulta se a tabela existir
        if (Schema::hasTable('num')) {
            $fechamento = num::first()->DataFechamento;
            session()->put('fechamento', $fechamento);
        }
    }
}

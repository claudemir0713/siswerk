<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ForcarTrocaSenha
{
    public function handle(Request $request, Closure $next)
    {
        $usuario = $request->user();

        if(!$usuario){
            return $next($request);
        }

        if(Hash::check('schmmit@123', $usuario->password)
            && !$request->routeIs('senha.inicial.form')
            && !$request->routeIs('senha.inicial.update')
            && !$request->routeIs('logout')){
            return redirect()->route('senha.inicial.form')->with('warning', 'Cadastre uma nova senha para continuar.');
        }

        return $next($request);
    }
}

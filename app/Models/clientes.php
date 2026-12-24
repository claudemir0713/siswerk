<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class clientes extends Model
{
    use HasFactory;
    public $timestamps = false;
    protected $primaryKey = 'N';
    protected $table = 'cli';

    protected $fillable = [
        'N'
        , 'Cod'
        , 'Razao'
        , 'Nome'
        , 'Ender'
        , 'numero'
        , 'complemento'
        , 'contribuinte_ibs'
        , 'Bairro'
        , 'Mun'
        , 'Uf'
        , 'Cep'
        , 'Cnpj'
        , 'Ie'
        , 'Fone'
        , 'Fax'
        , 'Email'
        , 'Cont'
        , 'Transp'
        , 'Banc'
        , 'Cab'
        , 'Obs'
        , 'Cli'
        , 'Forn'
        , 'Limite'
        , 'Bloq'
        , 'preferencia'
        , 'profissao_empresa'
        , 'tipo_cli'
    ];
    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class cub extends Model
{
    use HasFactory;
    protected $primaryKey = 'Id';
    protected $table = 'cub';

    protected $fillable= [
        'ano'
        , 'mes'
        , 'valor_cub'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

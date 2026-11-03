<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class und_medida extends Model
{
    use HasFactory;
    protected $primaryKey = 'Id';
    protected $table = 'und_medida';

    protected $fillable= [
        'Id'
        , 'und'
        , 'descricao'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }

}

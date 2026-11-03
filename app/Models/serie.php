<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class serie extends Model
{
    use HasFactory;
    protected $primaryKey   = 'Cod';
    protected $table        = 'serie';
    public $timestamps      = false;

    protected $fillable= [
        'Cod'
        , 'Serie'
        , 'NumNf'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

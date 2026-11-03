<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class produto_fornecedor extends Model
{
    use HasFactory;
    protected $primaryKey = 'id';
    protected $table = 'produto_fornecedor';
    public $timestamps = false;
    protected $fillable= [
        'id'
        , 'fornecedor_id'
        , 'produto_id'
        , 'codigo_fornecedor'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

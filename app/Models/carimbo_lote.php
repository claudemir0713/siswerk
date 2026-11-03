<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class carimbo_lote extends Model
{
    protected $table = 'carimbo_lotes';

    protected $fillable = ['usuario_id'];

    public function notas()
    {
        return $this->hasMany(carimbo_nota::class, 'lote_id');
    }

    public function getConnectionName()
    {
        return session()->has('base') ? session('base') : config('database.default');
    }
}

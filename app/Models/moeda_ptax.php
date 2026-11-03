<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class moeda_ptax extends Model
{
    use HasFactory;
    protected $primaryKey = 'id';
    protected $table = 'moeda_ptax';
    public $timestamps = false;

    protected $fillable= [
        'id'
        ,'moeda_id'
        ,'data'
        ,'ano'
        ,'mes'
        ,'valor'
    ];

    public function fromDateTime($value)
    {
        return Carbon::parse(parent::fromDateTime($value))->format('Y-d-m H:i:s');
    }

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }
}

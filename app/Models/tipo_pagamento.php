<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class tipo_pagamento extends Model
{
    use HasFactory;
    protected $primaryKey='id';
    protected $table='tipo_pagamento';
    public $timestamps=false;
    protected $fillable=['id','descricao','tipo','banco_id'];
    protected $casts=['id'=>'integer','banco_id'=>'integer'];
    public function getConnectionName(){return session()->has('base')?session('base'):config('database.default');}
}

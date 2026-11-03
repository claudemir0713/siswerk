<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class usuario_base extends Model
{
    use HasFactory;
    protected $primaryKey = 'id';
    protected $table = 'usuario_base';

    protected $fillable= [
        'id'
        , 'usuario_id'
        , 'base_id'
        , 'base'
    ];

}

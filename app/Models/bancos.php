<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class bancos extends Model
{
    use HasFactory;
    public $timestamps=false;
    protected $primaryKey='N';
    protected $table='bancos';
    protected $fillable=['N','Cod','Banco','ConsSaldo','ContCheque','cod_ca','MonitoraAplicacao','tipoConta'];
    protected $casts=['N'=>'integer','cod_ca'=>'integer','ContCheque'=>'integer'];
    public function getConnectionName(){return session()->has('base')?session('base'):config('database.default');}
}

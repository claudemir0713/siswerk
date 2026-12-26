<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class conta extends Model
{
    use HasFactory;
    protected $primaryKey = 'N';
    protected $table = 'conta';
    public $timestamps = false;
    protected $fillable = ['N', 'Cod', 'Conta', 'Credito', 'Debito', 'adiantamento', 'cupom_celular'];
    protected $casts = ['N'=>'integer','Debito'=>'integer','Credito'=>'integer'];
    public function getConnectionName(){ return session()->has('base') ? session('base') : config('database.default'); }
}

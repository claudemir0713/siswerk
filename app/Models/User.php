<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Route;
class User extends Authenticatable
{
    use HasFactory, Notifiable;
    protected $fillable=['id','name','senha','email','password','ativo'];
    protected $hidden=['password','remember_token'];
    protected $casts=['email_verified_at'=>'datetime'];
    protected $primaryKey='id';
    protected $table='users';
    public function menus(): BelongsToMany { return $this->belongsToMany(menu::class,'menu_usuario','usuarioId','menuId')->orderBy('menu.ordem'); }
    public static function montarMenu()
    {
        $html='<nav class="schmitt-nav" aria-label="Menu principal"><div class="schmitt-nav-label">VISÃO GERAL</div><ul class="schmitt-nav-list">';
        $html.='<li class="schmitt-nav-item"><a href="'.route('home').'" class="schmitt-nav-link" data-route="home"><span class="schmitt-nav-icon"><i class="fas fa-tachometer-alt"></i></span><span class="schmitt-nav-text">Dashboard</span></a></li>';
        $grupoAberto=false;
        foreach(auth()->user()->menus as $item){
            if($item->tipo==='Título' || $item->tipo==='TÃ­tulo'){
                if($grupoAberto){$html.='</ul></li>';}
                $titulo=e($item->descricao);
                $html.='<li class="schmitt-nav-group"><button type="button" class="schmitt-nav-group-button" aria-expanded="false"><span class="schmitt-nav-icon"><i class="fas fa-layer-group"></i></span><span class="schmitt-nav-text">'.$titulo.'</span><span class="schmitt-nav-arrow"><i class="fas fa-chevron-right"></i></span></button><ul class="schmitt-nav-submenu">';
                $grupoAberto=true;
            }elseif($item->tipo==='Link' && $item->rota && Route::has($item->rota)){
                if(!$grupoAberto){$html.='<li class="schmitt-nav-group schmitt-nav-group-ungrouped"><ul class="schmitt-nav-submenu">';$grupoAberto=true;}
                $icone=trim((string)$item->icone);if($icone===''){$icone='fas fa-circle';}
                $html.='<li class="schmitt-nav-subitem"><a href="'.route($item->rota).'" class="schmitt-nav-sublink"><span class="schmitt-nav-subicon"><i class="'.e($icone).'"></i></span><span class="schmitt-nav-text">'.e($item->descricao).'</span></a></li>';
            }
        }
        if($grupoAberto){$html.='</ul></li>';}
        $html.='</ul></nav>';
        return $html;
    }
}

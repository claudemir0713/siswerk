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
    public function menus(): BelongsToMany { return $this->belongsToMany(menu::class,'menu_usuario','usuarioId','menuId')->whereNull('menu.deleted_at')->whereNull('menu_usuario.deleted_at')->orderBy('menu.ordem'); }
    private static function iconeGrupo(string $titulo): string
    {
        $t=strtolower(\Illuminate\Support\Str::ascii($titulo));
        $mapa=['cadastro'=>'fas fa-address-book','incorpora'=>'fas fa-city','comercial'=>'fas fa-handshake','compra'=>'fas fa-shopping-cart','suprimento'=>'fas fa-boxes','financ'=>'fas fa-dollar-sign','administra'=>'fas fa-user-cog','obra'=>'fas fa-hard-hat','execu'=>'fas fa-hard-hat','relat'=>'fas fa-chart-bar','fiscal'=>'fas fa-file-invoice','contabil'=>'fas fa-calculator','rh'=>'fas fa-users','projeto'=>'fas fa-drafting-compass'];
        foreach($mapa as $chave=>$icone){if(str_contains($t,$chave)){return $icone;}}
        return 'fas fa-layer-group';
    }
    public static function montarMenu()
    {
        $html='<nav class="schmitt-nav" aria-label="Menu principal"><div class="schmitt-nav-label">VISÃO GERAL</div><ul class="schmitt-nav-list">';
        $html.='<li class="schmitt-nav-item"><a href="'.route('home').'" class="schmitt-nav-link" data-route="home" title="Dashboard"><span class="schmitt-nav-icon"><i class="fas fa-tachometer-alt"></i></span><span class="schmitt-nav-text">Dashboard</span></a></li>';
        $grupoAberto=false;
        foreach(auth()->user()->menus as $item){
            if($item->tipo==='Título' || $item->tipo==='TÃ­tulo'){
                if($grupoAberto){$html.='</ul></li>';}
                $titulo=e($item->descricao);
                $iconeGrupo=self::iconeGrupo((string)$item->descricao);
                $html.='<li class="schmitt-nav-group"><button type="button" class="schmitt-nav-group-button" aria-expanded="false" title="'.$titulo.'"><span class="schmitt-nav-icon"><i class="'.$iconeGrupo.'"></i></span><span class="schmitt-nav-text">'.$titulo.'</span><span class="schmitt-nav-arrow"><i class="fas fa-chevron-right"></i></span></button><ul class="schmitt-nav-submenu">';
                $grupoAberto=true;
            }elseif($item->tipo==='Link' && $item->rota && Route::has($item->rota)){
                if(!$grupoAberto){$html.='<li class="schmitt-nav-group schmitt-nav-group-ungrouped"><ul class="schmitt-nav-submenu">';$grupoAberto=true;}
                $icone=trim((string)$item->icone);if($icone===''){$icone='fas fa-circle';}
                $html.='<li class="schmitt-nav-subitem"><a href="'.route($item->rota).'" class="schmitt-nav-sublink" title="'.e($item->descricao).'"><span class="schmitt-nav-subicon"><i class="'.e($icone).'"></i></span><span class="schmitt-nav-text">'.e($item->descricao).'</span></a></li>';
            }
        }
        if($grupoAberto){$html.='</ul></li>';}
        $html.='</ul></nav>';
        return $html;
    }
}

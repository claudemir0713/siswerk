<button type="button" class="schmitt-company-trigger js-schmitt-company-open" aria-label="Trocar empresa">
    <span class="schmitt-company-icon"><i class="fas fa-building"></i></span>
    <span class="schmitt-company-copy"><small>Empresa ativa</small><strong class="js-schmitt-company-name">{{ session('empresa_nome') ?: session('base', 'Selecionar empresa') }}</strong></span>
    <i class="fas fa-chevron-down schmitt-company-chevron"></i>
</button>
<div id="schmittCompanyModal" class="schmitt-company-modal" data-lock="0" aria-hidden="true">
    <div class="schmitt-company-dialog" role="dialog" aria-modal="true" aria-labelledby="schmittCompanyTitle">
        <div class="schmitt-company-head"><div><h2 id="schmittCompanyTitle">Trocar empresa</h2><p>Selecione a empresa que deseja acessar. Não é necessário sair do sistema.</p></div><button type="button" class="schmitt-company-close js-schmitt-company-close" aria-label="Fechar">×</button></div>
        <div class="schmitt-company-body"><div class="schmitt-company-search-wrap"><i class="fas fa-search"></i><input id="schmittCompanySearch" class="schmitt-company-search" type="search" placeholder="Pesquisar empresa..."></div><div id="schmittCompanyList" class="schmitt-company-list"></div><p class="schmitt-company-note"><i class="fas fa-lock"></i> Somente empresas vinculadas ao usuário são exibidas. Os filtros da empresa anterior serão limpos por segurança.</p></div>
    </div>
</div>
<script>window.SchmittEmpresa={opcoes:@json(route('empresa.opcoes')),trocar:@json(route('empresa.trocar')),home:@json(route('home')),csrf:@json(csrf_token())};</script>

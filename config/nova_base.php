<?php

/**
 * Rotina "Criar nova base": clona somente a ESTRUTURA de uma base modelo.
 *
 * Tudo que a rotina pode ler/copiar esta numa lista fechada aqui. Nada e
 * deduzido em tempo de execucao: tabela fora de `dados_padrao`/`cadastros_basicos`
 * nunca tem linha copiada.
 */
return [
    // Bases que podem servir de modelo (conexoes de config/database.php).
    'modelos' => ['schmitt', 'dma', 'dsz'],

    // Banco central de acesso (conexao padrao): recebe bases, usuario_base e auditoria.
    'conexao_central' => env('DB_CONNECTION', 'mysql'),

    // Nomes que jamais podem ser o banco novo, alem das bases cadastradas.
    'nomes_reservados' => ['mysql', 'information_schema', 'performance_schema', 'sys', 'test', 'schmitt_acesso'],

    // Dados-padrao essenciais (copiados sempre). Tabela => motivo.
    'dados_padrao' => [
        'migrations' => 'Controle de migrations: precisa refletir a estrutura clonada.',
        'und_medida' => 'Unidades de medida (identica nas tres bases).',
        'moedas' => 'Moedas/indices de referencia (CUB e INCC).',
    ],

    // Cadastros basicos (copiados somente se o administrador marcar a opcao).
    'cadastros_basicos' => [
        'conta' => 'Plano de contas.',
        'prod_grupo' => 'Grupos de produto.',
        'prod_sub_grupo' => 'Subgrupos de produto.',
        'documento_modelo_tags' => 'Tags dos modelos de documento.',
    ],

    // Backups: pasta protegida, fora de public. Nada e apagado nesta versao.
    'backup_dir' => storage_path('app/backups/nova_base'),
    'retencao_dias' => (int) env('NOVA_BASE_RETENCAO_DIAS', 365),
    'aplicar_retencao' => false,

    // Binarios nativos do MySQL (o servidor local e MySQL 5.1; ajuste via .env).
    'mysqldump' => env('NOVA_BASE_MYSQLDUMP', PHP_OS_FAMILY === 'Windows' ? 'C:/Program Files/MySQL/MySQL Server 5.1/bin/mysqldump.exe' : 'mysqldump'),
    'mysql' => env('NOVA_BASE_MYSQL', PHP_OS_FAMILY === 'Windows' ? 'C:/Program Files/MySQL/MySQL Server 5.1/bin/mysql.exe' : 'mysql'),

    // Acesso e centralizado no banco central: estas tabelas NUNCA sao criadas nem copiadas na base operacional.
    'tabelas_acesso' => ['users', 'menu', 'menu_usuario', 'usuario_base', 'bases'],

    // Rota do menu que autoriza usar a rotina.
    'rota_menu' => 'baseNova.index',
];

<?php

/**
 * Modelos de EAP (cadastro reutilizavel). O modelo e so ESTRUTURA: etapas (agrupadores), subetapas (pacotes de trabalho) e servicos
 * com unidade de medida. NAO traz quantidades, composicoes nem precos. O banco (orc_eap_modelos*) e populado a partir daqui na
 * primeira leitura; depois disso o cadastro do banco e a fonte da verdade.
 * Formato do servico: 'Nome|UND' ou 'Nome|UND|opc' (opcional: so entra se o usuario marcar na previa) .
 */
return [
    'EDIFICIO_VERTICAL' => [
        'nome' => 'Edifício residencial vertical',
        'descricao' => '16 etapas padrão de obra vertical, com subetapas e serviços. Aplicação complementar: reutiliza o que já existe.',
        'etapas' => [
            ['Serviços preliminares', 'Serviços preliminares', [
                ['Canteiro de obras', ['Mobilização e instalação do canteiro|SV', 'Tapume e fechamento|M', 'Ligações provisórias de água e energia|VB', 'Desmobilização do canteiro|SV']],
                ['Projetos e controle técnico', ['Sondagem e ensaios de solo|VB', 'Locação da obra|M2', 'Controle tecnológico de materiais|VB']],
            ]],
            ['Infraestrutura e fundações', 'Fundações', [
                ['Movimento de terra', ['Escavação mecanizada|M3', 'Reaterro compactado|M3', 'Bota-fora de material excedente|M3']],
                ['Fundações profundas', ['Estaca escavada|M', 'Arrasamento de estacas|UN', 'Bloco de coroamento|M3']],
                ['Contenções', ['Cortina de contenção|M2|opc', 'Drenagem de contenção|M']],
            ]],
            ['Estrutura', 'Estruturas de concreto', [
                ['Formas', ['Forma de madeira para estrutura|M2', 'Escoramento|M3']],
                ['Armaduras', ['Armadura CA-50|KG', 'Armadura CA-60|KG']],
                ['Concretagem', ['Concreto estrutural usinado|M3', 'Lançamento e adensamento|M3', 'Cura do concreto|M2']],
                ['Lajes e escadas', ['Laje maciça|M3', 'Escada em concreto armado|M3']],
            ]],
            ['Alvenarias e vedações', 'Alvenaria', [
                ['Alvenaria de vedação', ['Alvenaria interna|M2', 'Alvenaria externa|M2', 'Vergas e contravergas|M']],
                ['Divisórias', ['Parede em drywall|M2|opc', 'Shaft e enchimentos|M2']],
            ]],
            ['Cobertura e impermeabilização', 'Impermeabilização', [
                ['Cobertura', ['Estrutura do telhado|M2', 'Telhamento|M2', 'Rufos e calhas|M']],
                ['Impermeabilização', ['Impermeabilização de lajes|M2', 'Impermeabilização de áreas molhadas|M2', 'Proteção mecânica|M2']],
            ]],
            ['Instalações hidrossanitárias', 'Instalações hidráulicas', [
                ['Água fria e quente', ['Tubulação de água fria|M', 'Tubulação de água quente|M|opc', 'Reservatórios|UN']],
                ['Esgoto e águas pluviais', ['Tubulação de esgoto|M', 'Tubulação de águas pluviais|M', 'Caixas de inspeção|UN']],
                ['Louças e metais', ['Louças sanitárias|UN', 'Metais sanitários|UN']],
            ]],
            ['Instalações elétricas e telecomunicações', 'Instalações elétricas', [
                ['Instalações elétricas das unidades', ['Eletrodutos|M', 'Fiação e cabos|M', 'Quadros de distribuição|UN', 'Pontos de tomada e interruptor|UN']],
                ['Instalações elétricas das áreas comuns', ['Iluminação das áreas comuns|UN', 'Entrada de energia e medição|VB']],
                ['Telecomunicações e automação', ['Infraestrutura de telecomunicações|VB', 'Interfonia e CFTV|VB|opc', 'SPDA|VB']],
            ]],
            ['Preventivo contra incêndio', 'Prevenção contra incêndio', [
                ['Sistemas fixos', ['Hidrantes e mangotinhos|UN', 'Tubulação de incêndio|M', 'Sprinklers|UN|opc']],
                ['Sinalização e extintores', ['Extintores|UN', 'Sinalização de emergência|UN', 'Iluminação de emergência|UN']],
            ]],
            ['Climatização', 'Ar condicionado', [
                ['Infraestrutura de climatização', ['Pontos de ar-condicionado split|UN|opc', 'Drenos e tubulação frigorígena|M|opc']],
                ['Exaustão e ventilação', ['Exaustão mecânica|VB', 'Ventilação de garagem|VB|opc']],
            ]],
            ['Revestimentos e acabamentos', 'Revestimentos', [
                ['Revestimentos de parede', ['Chapisco|M2', 'Emboço e reboco|M2', 'Revestimento cerâmico de parede|M2']],
                ['Pisos', ['Contrapiso|M2', 'Piso cerâmico|M2', 'Rodapé|M']],
                ['Forros', ['Forro de gesso|M2']],
                ['Pintura', ['Pintura interna|M2', 'Pintura externa|M2', 'Textura de fachada|M2|opc']],
            ]],
            ['Esquadrias', 'Esquadrias', [
                ['Esquadrias de alumínio', ['Janelas de alumínio|UN', 'Portas de alumínio|UN']],
                ['Esquadrias de madeira e ferro', ['Portas de madeira|UN', 'Guarda-corpos e corrimãos|M', 'Portão e grades|M2']],
            ]],
            ['Áreas comuns e lazer', 'Áreas comuns', [
                ['Hall e circulações', ['Piso e revestimento do hall|M2', 'Elevadores|UN']],
                ['Lazer', ['Salão de festas|M2', 'Piscina|UN|opc', 'Playground e academia|VB|opc']],
            ]],
            ['Garagens', 'Garagem', [
                ['Pisos e sinalização', ['Piso industrial de garagem|M2', 'Sinalização horizontal e vertical|VB']],
                ['Portões e controle de acesso', ['Portão automatizado|UN', 'Controle de acesso|VB|opc']],
            ]],
            ['Infraestrutura externa e paisagismo', 'Urbanização', [
                ['Urbanização', ['Pavimentação externa|M2', 'Calçadas|M2', 'Drenagem externa|M']],
                ['Paisagismo', ['Plantio e jardinagem|M2', 'Irrigação|VB|opc']],
            ]],
            ['Administração da obra', 'Administração', [
                ['Equipe e gestão', ['Administração local|MES', 'Equipamentos de apoio|MES', 'Segurança do trabalho|MES']],
                ['Despesas indiretas', ['Seguros e taxas|VB', 'Consumos de obra|MES']],
            ]],
            ['Entrega e encerramento', 'Entrega', [
                ['Limpeza e entrega', ['Limpeza final|M2', 'Vistoria e assistência de entrega|VB']],
                ['Documentação final', ['As built e manuais|VB', 'Habite-se e averbação|VB']],
            ]],
        ],
    ],
];

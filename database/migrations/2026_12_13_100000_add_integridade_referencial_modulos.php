<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Integridade referencial dos módulos novos (Terreno, Estruturação, Projetos, Orçamento, SINAPI, Comercial, Suprimentos e Execução).
 * Até aqui nenhuma tabela tinha chave estrangeira: a integridade dependia só do código. Esta migration adiciona FKs
 * (ON DELETE RESTRICT, ON UPDATE RESTRICT) entre as tabelas dos próprios módulos. Regras de segurança:
 *  - só toca tabelas dos módulos novos; nenhuma tabela legada (fluxo, cli, ca, reservas, pedido...) é alterada;
 *  - só cria a FK se as duas tabelas existem e são InnoDB, os tipos das colunas coincidem e NÃO há linhas órfãs (nunca apaga dado);
 *  - o que for pulado fica no log (storage/logs) com o motivo: é a lista de limpeza de dados a decidir;
 *  - idempotente: se a FK já existe, não faz nada. down() é vazio de propósito.
 * Fora desta lista, de propósito: usuário/aprovador (a tabela users está na base central), históricos/auditorias (devem sobreviver ao
 * registro auditado), referências polimórficas (entidade_id, ref_id), auto-referências (pai_id: a exclusão em lote falha pela ordem das
 * linhas) e ids do legado (fluxo, solicitacao_compras, pedido, prod).
 * Atenção: nas tabelas com_*, "unidade_id" guarda o id de emp_unidades (com_unidades.id é outro número).
 */
class AddIntegridadeReferencialModulos extends Migration
{
    private $fks = [
        ['com_acessos', 'emp_id', 'emp_empreendimentos'],
        ['com_alcadas', 'emp_id', 'emp_empreendimentos'],
        ['com_aprovacoes', 'emp_id', 'emp_empreendimentos'],
        ['com_comissao_beneficiarios', 'comissao_id', 'com_comissoes'],
        ['com_comissao_pagamentos', 'comissao_id', 'com_comissoes'],
        ['com_comissao_pagamentos', 'emp_id', 'emp_empreendimentos'],
        ['com_comissoes', 'contrato_id', 'com_contratos'],
        ['com_comissoes', 'emp_id', 'emp_empreendimentos'],
        ['com_complementos', 'emp_id', 'emp_empreendimentos'],
        ['com_complementos', 'estrutura_id', 'emp_estrutura'],
        ['com_complementos', 'unidade_id', 'emp_unidades'],
        ['com_contatos', 'oportunidade_id', 'com_oportunidades'],
        ['com_contrato_assinaturas', 'contrato_id', 'com_contratos'],
        ['com_contrato_assinaturas', 'lead_id', 'com_leads'],
        ['com_contrato_parcelas', 'contrato_id', 'com_contratos'],
        ['com_contrato_partes', 'contrato_id', 'com_contratos'],
        ['com_contrato_partes', 'lead_id', 'com_leads'],
        ['com_contrato_versoes', 'contrato_id', 'com_contratos'],
        ['com_contratos', 'emp_id', 'emp_empreendimentos'],
        ['com_contratos', 'oportunidade_id', 'com_oportunidades'],
        ['com_contratos', 'proposta_id', 'com_propostas'],
        ['com_contratos', 'reserva_id', 'com_reservas'],
        ['com_contratos', 'tabela_id', 'com_tabelas'],
        ['com_contratos', 'unidade_id', 'emp_unidades'],
        ['com_indice_valores', 'indice_id', 'com_indices'],
        ['com_leads', 'emp_id', 'emp_empreendimentos'],
        ['com_oportunidades', 'emp_id', 'emp_empreendimentos'],
        ['com_oportunidades', 'lead_id', 'com_leads'],
        ['com_oportunidades', 'proposta_id', 'com_propostas'],
        ['com_oportunidades', 'unidade_id', 'emp_unidades'],
        ['com_permuta_documentos', 'permuta_id', 'com_permutas'],
        ['com_permutas', 'contrato_id', 'com_contratos'],
        ['com_permutas', 'emp_id', 'emp_empreendimentos'],
        ['com_permutas', 'proposta_id', 'com_propostas'],
        ['com_permutas', 'unidade_id', 'emp_unidades'],
        ['com_proposta_parcelas', 'proposta_id', 'com_propostas'],
        ['com_proposta_participantes', 'lead_id', 'com_leads'],
        ['com_proposta_participantes', 'proposta_id', 'com_propostas'],
        ['com_propostas', 'emp_id', 'emp_empreendimentos'],
        ['com_propostas', 'oportunidade_id', 'com_oportunidades'],
        ['com_propostas', 'tabela_id', 'com_tabelas'],
        ['com_propostas', 'unidade_id', 'emp_unidades'],
        ['com_reajuste_calculos', 'contrato_id', 'com_contratos'],
        ['com_reajuste_calculos', 'emp_id', 'emp_empreendimentos'],
        ['com_reajuste_calculos', 'recebivel_id', 'com_recebiveis'],
        ['com_reajuste_eventos', 'contrato_id', 'com_contratos'],
        ['com_reajuste_regras', 'contrato_id', 'com_contratos'],
        ['com_recebiveis', 'contrato_id', 'com_contratos'],
        ['com_recebiveis', 'emp_id', 'emp_empreendimentos'],
        ['com_recebiveis', 'reneg_id', 'com_renegociacoes'],
        ['com_recebiveis', 'unidade_id', 'emp_unidades'],
        ['com_relatorio_execucoes', 'emp_id', 'emp_empreendimentos'],
        ['com_reneg_documentos', 'reneg_id', 'com_renegociacoes'],
        ['com_reneg_parcelas', 'recebivel_id', 'com_recebiveis'],
        ['com_reneg_parcelas', 'reneg_id', 'com_renegociacoes'],
        ['com_renegociacoes', 'contrato_id', 'com_contratos'],
        ['com_renegociacoes', 'emp_id', 'emp_empreendimentos'],
        ['com_reserva_documentos', 'reserva_id', 'com_reservas'],
        ['com_reserva_prorrogacoes', 'reserva_id', 'com_reservas'],
        ['com_reserva_sinais', 'reserva_id', 'com_reservas'],
        ['com_reservas', 'emp_id', 'emp_empreendimentos'],
        ['com_reservas', 'lead_id', 'com_leads'],
        ['com_reservas', 'oportunidade_id', 'com_oportunidades'],
        ['com_reservas', 'proposta_id', 'com_propostas'],
        ['com_reservas', 'tabela_id', 'com_tabelas'],
        ['com_reservas', 'unidade_id', 'emp_unidades'],
        ['com_tabela_itens', 'tabela_id', 'com_tabelas'],
        ['com_tabela_itens', 'unidade_id', 'emp_unidades'],
        ['com_tabela_regras', 'tabela_id', 'com_tabelas'],
        ['com_tabelas', 'emp_id', 'emp_empreendimentos'],
        ['com_unidades', 'emp_id', 'emp_empreendimentos'],
        ['com_unidades', 'unidade_id', 'emp_unidades'],
        ['emp_aprovacoes', 'emp_id', 'emp_empreendimentos'],
        ['emp_aprovacoes', 'viabilidade_id', 'emp_viabilidades'],
        ['emp_areas', 'emp_id', 'emp_empreendimentos'],
        ['emp_compatibilizacoes', 'emp_id', 'emp_empreendimentos'],
        ['emp_compatibilizacoes', 'estrutura_id', 'emp_estrutura'],
        ['emp_compatibilizacoes', 'projeto_id', 'emp_projetos'],
        ['emp_compatibilizacoes', 'projeto_origem_id', 'emp_projetos'],
        ['emp_compatibilizacoes', 'unidade_id', 'emp_unidades'],
        ['emp_compatibilizacoes', 'versao_corretiva_id', 'emp_projeto_versoes'],
        ['emp_condicoes', 'aprovacao_id', 'emp_aprovacoes'],
        ['emp_condicoes', 'emp_id', 'emp_empreendimentos'],
        ['emp_diferenciais', 'emp_id', 'emp_empreendimentos'],
        ['emp_empreendimentos', 'oportunidade_id', 'terreno_oportunidades'],
        ['emp_estrutura', 'emp_id', 'emp_empreendimentos'],
        ['emp_licenca_documentos', 'emp_id', 'emp_empreendimentos'],
        ['emp_licenca_documentos', 'licenca_id', 'emp_licencas'],
        ['emp_projeto_versoes', 'base_versao_id', 'emp_projeto_versoes'],
        ['emp_projeto_versoes', 'emp_id', 'emp_empreendimentos'],
        ['emp_projeto_versoes', 'projeto_id', 'emp_projetos'],
        ['emp_projetos', 'contrato_id', 'prj_contratos'],
        ['emp_responsaveis', 'emp_id', 'emp_empreendimentos'],
        ['emp_tipologias', 'emp_id', 'emp_empreendimentos'],
        ['emp_unidades', 'emp_id', 'emp_empreendimentos'],
        ['emp_unidades', 'estrutura_id', 'emp_estrutura'],
        ['emp_unidades', 'tipologia_id', 'emp_tipologias'],
        ['emp_viabilidades', 'emp_id', 'emp_empreendimentos'],
        ['exe_acessos', 'emp_id', 'emp_empreendimentos'],
        ['exe_alocacoes', 'atividade_id', 'exe_atividades'],
        ['exe_alocacoes', 'emp_id', 'emp_empreendimentos'],
        ['exe_alocacoes', 'equipamento_id', 'exe_equipamentos'],
        ['exe_alocacoes', 'equipe_id', 'exe_equipes'],
        ['exe_alteracoes', 'atividade_id', 'exe_atividades'],
        ['exe_alteracoes', 'emp_id', 'emp_empreendimentos'],
        ['exe_alteracoes', 'projeto_id', 'emp_projetos'],
        ['exe_alteracoes', 'projeto_versao_base_id', 'emp_projeto_versoes'],
        ['exe_alteracoes', 'projeto_versao_nova_id', 'emp_projeto_versoes'],
        ['exe_alteracoes', 'unidade_id', 'emp_unidades'],
        ['exe_apontamentos', 'atividade_id', 'exe_atividades'],
        ['exe_apontamentos', 'diario_id', 'exe_diarios'],
        ['exe_apontamentos', 'emp_id', 'emp_empreendimentos'],
        ['exe_apontamentos', 'equipamento_id', 'exe_equipamentos'],
        ['exe_apontamentos', 'equipe_id', 'exe_equipes'],
        ['exe_atividades', 'eap_id', 'orc_eap'],
        ['exe_atividades', 'emp_id', 'emp_empreendimentos'],
        ['exe_atividades', 'estrutura_id', 'emp_estrutura'],
        ['exe_atividades', 'linha_base_id', 'exe_linhas_base'],
        ['exe_atividades', 'projeto_id', 'emp_projetos'],
        ['exe_atividades', 'projeto_versao_id', 'emp_projeto_versoes'],
        ['exe_atividades', 'unidade_id', 'emp_unidades'],
        ['exe_avanco_itens', 'atividade_id', 'exe_atividades'],
        ['exe_avanco_itens', 'avanco_id', 'exe_avancos'],
        ['exe_avancos', 'emp_id', 'emp_empreendimentos'],
        ['exe_avancos', 'linha_base_id', 'exe_linhas_base'],
        ['exe_diario_ocorrencias', 'atividade_id', 'exe_atividades'],
        ['exe_diario_ocorrencias', 'diario_id', 'exe_diarios'],
        ['exe_diario_ocorrencias', 'emp_id', 'emp_empreendimentos'],
        ['exe_diario_visitas', 'diario_id', 'exe_diarios'],
        ['exe_diario_visitas', 'emp_id', 'emp_empreendimentos'],
        ['exe_diarios', 'emp_id', 'emp_empreendimentos'],
        ['exe_equip_indisponibilidades', 'emp_id', 'emp_empreendimentos'],
        ['exe_equip_indisponibilidades', 'equipamento_id', 'exe_equipamentos'],
        ['exe_equipamentos', 'contrato_id', 'sup_contratos'],
        ['exe_equipamentos', 'emp_id', 'emp_empreendimentos'],
        ['exe_equipes', 'contrato_id', 'sup_contratos'],
        ['exe_equipes', 'emp_id', 'emp_empreendimentos'],
        ['exe_fotos', 'atividade_id', 'exe_atividades'],
        ['exe_fotos', 'diario_id', 'exe_diarios'],
        ['exe_fotos', 'emp_id', 'emp_empreendimentos'],
        ['exe_fotos', 'estrutura_id', 'emp_estrutura'],
        ['exe_fotos', 'impedimento_id', 'exe_impedimentos'],
        ['exe_fotos', 'unidade_id', 'emp_unidades'],
        ['exe_impedimentos', 'atividade_id', 'exe_atividades'],
        ['exe_impedimentos', 'diario_id', 'exe_diarios'],
        ['exe_impedimentos', 'emp_id', 'emp_empreendimentos'],
        ['exe_linhas_base', 'emp_id', 'emp_empreendimentos'],
        ['exe_linhas_base', 'orc_id', 'orc_orcamentos'],
        ['exe_plano_mensal', 'atividade_id', 'exe_atividades'],
        ['exe_plano_mensal', 'emp_id', 'emp_empreendimentos'],
        ['exe_plano_mensal', 'linha_base_id', 'exe_linhas_base'],
        ['exe_relatorio_execucoes', 'emp_id', 'emp_empreendimentos'],
        ['exe_reprogramacao_itens', 'atividade_id', 'exe_atividades'],
        ['exe_reprogramacao_itens', 'reprogramacao_id', 'exe_reprogramacoes'],
        ['exe_reprogramacoes', 'emp_id', 'emp_empreendimentos'],
        ['exe_reprogramacoes', 'linha_base_id', 'exe_linhas_base'],
        ['exe_restricoes', 'atividade_id', 'exe_atividades'],
        ['exe_restricoes', 'emp_id', 'emp_empreendimentos'],
        ['exe_semana_itens', 'atividade_id', 'exe_atividades'],
        ['exe_semana_itens', 'emp_id', 'emp_empreendimentos'],
        ['exe_semana_itens', 'semana_id', 'exe_semanas'],
        ['exe_semanas', 'emp_id', 'emp_empreendimentos'],
        ['exe_semanas', 'linha_base_id', 'exe_linhas_base'],
        ['orc_acessos', 'emp_id', 'emp_empreendimentos'],
        ['orc_aprovacoes', 'orc_id', 'orc_orcamentos'],
        ['orc_composicao_itens', 'composicao_id', 'orc_composicoes'],
        ['orc_compras', 'orc_id', 'orc_orcamentos'],
        ['orc_cron_financeiro', 'orc_id', 'orc_orcamentos'],
        ['orc_cron_fisico', 'eap_id', 'orc_eap'],
        ['orc_cron_fisico', 'orc_id', 'orc_orcamentos'],
        ['orc_eap_local', 'eap_id', 'orc_eap'],
        ['orc_eap_local', 'estrutura_id', 'emp_estrutura'],
        ['orc_eap_local', 'orc_id', 'orc_orcamentos'],
        ['orc_eap_local', 'pav_fim_id', 'emp_estrutura'],
        ['orc_eap_local', 'pav_ini_id', 'emp_estrutura'],
        ['orc_eap_local', 'tipologia_id', 'emp_tipologias'],
        ['orc_eap_lotes', 'modelo_id', 'orc_eap_modelos'],
        ['orc_eap_lotes', 'orc_id', 'orc_orcamentos'],
        ['orc_eap_modelo_itens', 'modelo_id', 'orc_eap_modelos'],
        ['orc_eap', 'estrutura_id', 'emp_estrutura'],
        ['orc_eap', 'lote_id', 'orc_eap_lotes'],
        ['orc_eap', 'modelo_item_id', 'orc_eap_modelo_itens'],
        ['orc_eap', 'orc_id', 'orc_orcamentos'],
        ['orc_eap', 'unidade_id', 'emp_unidades'],
        ['orc_itens', 'composicao_id', 'orc_composicoes'],
        ['orc_itens', 'eap_id', 'orc_eap'],
        ['orc_itens', 'orc_id', 'orc_orcamentos'],
        ['orc_orcamentos', 'emp_id', 'emp_empreendimentos'],
        ['orc_orcamentos', 'pacote_id', 'prj_pacotes'],
        ['orc_quant_importacoes', 'orc_id', 'orc_orcamentos'],
        ['orc_quantitativos', 'eap_id', 'orc_eap'],
        ['orc_quantitativos', 'importacao_id', 'orc_quant_importacoes'],
        ['orc_quantitativos', 'local_id', 'orc_eap_local'],
        ['orc_quantitativos', 'orc_id', 'orc_orcamentos'],
        ['orc_quantitativos', 'projeto_id', 'emp_projetos'],
        ['orc_quantitativos', 'tipologia_id', 'emp_tipologias'],
        ['orc_quantitativos', 'versao_id', 'emp_projeto_versoes'],
        ['orc_sinapi_coef', 'importacao_id', 'orc_sinapi_importacoes'],
        ['orc_sinapi_importacoes', 'publicacao_id', 'sinapi_publicacoes'],
        ['orc_sinapi_itens', 'importacao_id', 'orc_sinapi_importacoes'],
        ['prj_acessos', 'emp_id', 'emp_empreendimentos'],
        ['prj_aditivos', 'contrato_id', 'prj_contratos'],
        ['prj_aditivos', 'emp_id', 'emp_empreendimentos'],
        ['prj_art', 'contrato_id', 'prj_contratos'],
        ['prj_art', 'emp_id', 'emp_empreendimentos'],
        ['prj_art', 'projeto_id', 'emp_projetos'],
        ['prj_ciencias', 'emp_id', 'emp_empreendimentos'],
        ['prj_ciencias', 'projeto_id', 'emp_projetos'],
        ['prj_ciencias', 'versao_id', 'emp_projeto_versoes'],
        ['prj_contrato_etapas', 'contrato_id', 'prj_contratos'],
        ['prj_contrato_etapas', 'emp_id', 'emp_empreendimentos'],
        ['prj_contrato_etapas', 'versao_id', 'emp_projeto_versoes'],
        ['prj_contratos', 'emp_id', 'emp_empreendimentos'],
        ['prj_contratos', 'projeto_id', 'emp_projetos'],
        ['prj_contratos', 'proposta_id', 'prj_propostas'],
        ['prj_dependencias', 'depende_id', 'emp_projetos'],
        ['prj_dependencias', 'emp_id', 'emp_empreendimentos'],
        ['prj_dependencias', 'projeto_id', 'emp_projetos'],
        ['prj_evidencias', 'compat_id', 'emp_compatibilizacoes'],
        ['prj_evidencias', 'emp_id', 'emp_empreendimentos'],
        ['prj_exigencias', 'emp_id', 'emp_empreendimentos'],
        ['prj_exigencias', 'licenca_id', 'emp_licencas'],
        ['prj_exigencias', 'projeto_id', 'emp_projetos'],
        ['prj_exigencias', 'versao_resposta_id', 'emp_projeto_versoes'],
        ['prj_pacote_itens', 'emp_id', 'emp_empreendimentos'],
        ['prj_pacote_itens', 'pacote_id', 'prj_pacotes'],
        ['prj_pacote_itens', 'projeto_id', 'emp_projetos'],
        ['prj_pacote_itens', 'versao_id', 'emp_projeto_versoes'],
        ['prj_pacotes', 'emp_id', 'emp_empreendimentos'],
        ['prj_propostas', 'emp_id', 'emp_empreendimentos'],
        ['prj_propostas', 'projeto_id', 'emp_projetos'],
        ['prj_reprogramacoes', 'emp_id', 'emp_empreendimentos'],
        ['prj_reprogramacoes', 'projeto_id', 'emp_projetos'],
        ['prj_versao_arquivos', 'emp_id', 'emp_empreendimentos'],
        ['prj_versao_arquivos', 'versao_id', 'emp_projeto_versoes'],
        ['sinapi_aprovacoes', 'publicacao_id', 'sinapi_publicacoes'],
        ['sinapi_diferencas', 'publicacao_id', 'sinapi_publicacoes'],
        ['sinapi_execucoes', 'publicacao_id', 'sinapi_publicacoes'],
        ['sinapi_logs', 'publicacao_id', 'sinapi_publicacoes'],
        ['sinapi_stg_coef', 'publicacao_id', 'sinapi_publicacoes'],
        ['sinapi_stg_itens', 'publicacao_id', 'sinapi_publicacoes'],
        ['sinapi_validacoes', 'publicacao_id', 'sinapi_publicacoes'],
        ['sup_acessos', 'emp_id', 'emp_empreendimentos'],
        ['sup_aditivos', 'contrato_id', 'sup_contratos'],
        ['sup_aditivos', 'contrato_item_id', 'sup_contrato_itens'],
        ['sup_alcadas', 'emp_id', 'emp_empreendimentos'],
        ['sup_contrato_assinaturas', 'aditivo_id', 'sup_aditivos'],
        ['sup_contrato_assinaturas', 'contrato_id', 'sup_contratos'],
        ['sup_contrato_itens', 'contrato_id', 'sup_contratos'],
        ['sup_contrato_itens', 'plano_item_id', 'sup_plano_itens'],
        ['sup_contrato_parcelas', 'aditivo_id', 'sup_aditivos'],
        ['sup_contrato_parcelas', 'contrato_id', 'sup_contratos'],
        ['sup_contrato_versoes', 'contrato_id', 'sup_contratos'],
        ['sup_contratos', 'emp_id', 'emp_empreendimentos'],
        ['sup_cotacao_adjudicacoes', 'cotacao_fornecedor_id', 'sup_cotacao_fornecedores'],
        ['sup_cotacao_adjudicacoes', 'cotacao_id', 'sup_cotacoes'],
        ['sup_cotacao_adjudicacoes', 'cotacao_item_id', 'sup_cotacao_itens'],
        ['sup_cotacao_documentos', 'cotacao_fornecedor_id', 'sup_cotacao_fornecedores'],
        ['sup_cotacao_fornecedores', 'cotacao_id', 'sup_cotacoes'],
        ['sup_cotacao_itens', 'cotacao_id', 'sup_cotacoes'],
        ['sup_cotacao_itens', 'plano_item_id', 'sup_plano_itens'],
        ['sup_cotacao_itens', 'sol_item_id', 'sup_solicitacao_itens'],
        ['sup_cotacao_precos', 'cotacao_fornecedor_id', 'sup_cotacao_fornecedores'],
        ['sup_cotacao_precos', 'cotacao_item_id', 'sup_cotacao_itens'],
        ['sup_cotacoes', 'emp_id', 'emp_empreendimentos'],
        ['sup_pedido_itens', 'cotacao_item_id', 'sup_cotacao_itens'],
        ['sup_pedido_itens', 'pedido_id', 'sup_pedidos'],
        ['sup_pedido_itens', 'sol_item_id', 'sup_solicitacao_itens'],
        ['sup_pedidos', 'cotacao_fornecedor_id', 'sup_cotacao_fornecedores'],
        ['sup_pedidos', 'cotacao_id', 'sup_cotacoes'],
        ['sup_pedidos', 'emp_id', 'emp_empreendimentos'],
        ['sup_pedidos', 'sup_solicitacao_id', 'sup_solicitacoes'],
        ['sup_plano_itens', 'orc_compra_id', 'orc_compras'],
        ['sup_plano_itens', 'plano_id', 'sup_planos'],
        ['sup_planos', 'emp_id', 'emp_empreendimentos'],
        ['sup_planos', 'orc_id', 'orc_orcamentos'],
        ['sup_relatorio_execucoes', 'emp_id', 'emp_empreendimentos'],
        ['sup_retencoes', 'contrato_id', 'sup_contratos'],
        ['sup_retencoes', 'emp_id', 'emp_empreendimentos'],
        ['sup_solicitacao_itens', 'plano_item_id', 'sup_plano_itens'],
        ['sup_solicitacao_itens', 'sup_solicitacao_id', 'sup_solicitacoes'],
        ['sup_solicitacoes', 'emp_id', 'emp_empreendimentos'],
        ['sup_solicitacoes', 'plano_id', 'sup_planos'],
        ['terreno_analises', 'oportunidade_id', 'terreno_oportunidades'],
        ['terreno_aprovacao_condicoes', 'aprovacao_id', 'terreno_aprovacoes'],
        ['terreno_aprovacao_condicoes', 'oportunidade_id', 'terreno_oportunidades'],
        ['terreno_aprovacoes', 'oportunidade_id', 'terreno_oportunidades'],
        ['terreno_aprovacoes', 'viabilidade_id', 'terreno_viabilidades'],
        ['terreno_ativos', 'oportunidade_id', 'terreno_oportunidades'],
        ['terreno_contratos', 'oportunidade_id', 'terreno_oportunidades'],
        ['terreno_contratos', 'proposta_id', 'terreno_propostas'],
        ['terreno_documentos', 'oportunidade_id', 'terreno_oportunidades'],
        ['terreno_fechamento', 'oportunidade_id', 'terreno_oportunidades'],
        ['terreno_pagamentos', 'oportunidade_id', 'terreno_oportunidades'],
        ['terreno_pareceres', 'oportunidade_id', 'terreno_oportunidades'],
        ['terreno_propostas', 'oportunidade_id', 'terreno_oportunidades'],
        ['terreno_proprietarios', 'oportunidade_id', 'terreno_oportunidades'],
        ['terreno_viabilidades', 'oportunidade_id', 'terreno_oportunidades'],
        // pendentes de limpeza de dados: há linhas órfãs (empreendimentos excluídos sem as filhas). Só é aplicada quando não houver órfãs.
        ['emp_bloqueadores', 'emp_id', 'emp_empreendimentos'],
        ['emp_liberacoes', 'emp_id', 'emp_empreendimentos'],
        ['emp_licencas', 'emp_id', 'emp_empreendimentos'],
        ['emp_projetos', 'emp_id', 'emp_empreendimentos'],
        ['emp_viab_cenarios', 'viabilidade_id', 'emp_viabilidades'],
    ];

    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('emp_empreendimentos')) {
                    continue;
                }
                $this->aplicar(DB::connection($nome), $s);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function aplicar($db, $s): void
    {
        $banco = $db->getDatabaseName();
        $criadas = 0;
        $existentes = 0;
        $puladas = [];
        foreach ($this->fks as [$t, $c, $r]) {
            if (!$s->hasTable($t) || !$s->hasTable($r)) {
                continue;
            }
            $nome = $this->nome($t, $c);
            $ja = $db->selectOne("SELECT COUNT(*) n FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND CONSTRAINT_NAME = ?", [$banco, $t, $nome]);
            if ((int) $ja->n > 0) {
                $existentes++;
                continue;
            }
            foreach ($db->select('SELECT TABLE_NAME n, ENGINE e FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN (?, ?)', [$banco, $t, $r]) as $e) {
                if (strtoupper((string) $e->e) !== 'INNODB') {
                    $puladas[] = $t . '.' . $c . ' -> ' . $r . ': ' . $e->n . ' não é InnoDB';
                    continue 2;
                }
            }
            $ty = $db->select("SELECT TABLE_NAME n, COLUMN_TYPE ty FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND ((TABLE_NAME = ? AND COLUMN_NAME = ?) OR (TABLE_NAME = ? AND COLUMN_NAME = 'id'))", [$banco, $t, $c, $r]);
            if (count($ty) !== 2 || $ty[0]->ty !== $ty[1]->ty) {
                $puladas[] = $t . '.' . $c . ' -> ' . $r . ': tipos de coluna diferentes ou coluna inexistente';
                continue;
            }
            $orf = (int) $db->selectOne("SELECT COUNT(*) n FROM `{$t}` a LEFT JOIN `{$r}` b ON b.id = a.`{$c}` WHERE a.`{$c}` IS NOT NULL AND b.id IS NULL")->n;
            if ($orf > 0) {
                $puladas[] = $t . '.' . $c . ' -> ' . $r . ': ' . $orf . ' linha(s) órfã(s); corrija os dados e rode de novo';
                continue;
            }
            $db->statement("ALTER TABLE `{$t}` ADD CONSTRAINT `{$nome}` FOREIGN KEY (`{$c}`) REFERENCES `{$r}` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT");
            $criadas++;
        }
        Log::info('Integridade referencial (' . $banco . '): ' . $criadas . ' criada(s), ' . $existentes . ' já existente(s), ' . count($puladas) . ' pulada(s).');
        foreach ($puladas as $p) {
            Log::warning('Integridade referencial (' . $banco . ') pulada: ' . $p);
        }
    }

    private function nome(string $t, string $c): string
    {
        $n = 'fk_' . $t . '_' . $c;
        return strlen($n) <= 64 ? $n : 'fk_' . substr($t, 0, 30) . '_' . substr($c, 0, 18) . '_' . substr(md5($t . '.' . $c), 0, 8);
    }

    public function down()
    {
    }
}

# NF-e ABI (modelo 77) — desenho para emissão

Base: Manual on-line oficial, atualizado até a NT 2026.001 v1.00, lido em 14/12/2026.
https://moc.sped.fazenda.pr.gov.br/NFe_ABI/VisaoGeral.html (Leiaute, Regras de Validação, Eventos, Tabelas)
Não foram lidos: schemas XSD (ainda não baixados), DANFE-ABI, endereços dos web services.

## 1. O que vale para venda na planta (incorporação)

| Regra | Conteúdo |
|---|---|
| indIncorpLote | 1 |
| CST / cClassTrib | obrigatoriamente 820 / 820005 (regras U07-10 e U08-10) |
| Nota | sem destaque de IBS/CBS; grupo de totais proibido (W01-10) |
| Obra | obrigatório CIB da obra **ou** CNO (H10b-20) |
| Redutor de ajuste na nota | proibido (H11-50); entra nos eventos de pagamento |
| Pagamento previsto | grupo detPagIncorpLote (tipo e quantidade de parcelas) (Y06-20) |
| Cada recebimento | evento 112310 (Pagamento de Parcela), com IBS/CBS |

**Um imóvel por nota:** o grupo `imovel` não se repete. Apartamento e vaga com matrículas próprias
pedem notas separadas, cada uma com o seu valor. (Leitura do leiaute; confirmar com o contador.)

Eventos: 110111 cancelamento, 112310 pagamento de parcela, 112320 desfazimento (distrato),
211310 apropriação de crédito (feito pelo comprador).

## 2. Campos: de onde vem cada dado

Situação: **OK** = já existe · **DERIVA** = o sistema calcula · **FALTA** = criar.

### Emitente (grupo C01)
| Campo | Origem | Situação |
|---|---|---|
| CNPJ, razão, fantasia, logradouro, bairro, cidade, UF, CEP, fone | `empresa` | OK |
| Número e complemento do endereço | — | FALTA |
| Código IBGE do município | siswerk: `nfse_municipios` (por nome + UF); werk: não tem | DERIVA / FALTA no werk |
| Certificado A1 | siswerk: `empresa_certificado` | OK no siswerk |

Se cada empreendimento vender por SPE própria, o emitente é a SPE e precisa de cadastro próprio.

### Comprador (grupo F01)
| Campo | Origem | Situação |
|---|---|---|
| CPF/CNPJ, nome | `cli.Cnpj`, `cli.Razao` | OK |
| Percentual de aquisição | `reservas_comprador` | OK |
| Logradouro, bairro, cidade, UF, CEP | `cli.Ender`, `Bairro`, `Mun`, `Uf`, `Cep` | OK |
| Número e complemento | hoje dentro de `cli.Ender` | FALTA `cli.numero`, `cli.complemento` |
| Código IBGE | por nome + UF | DERIVA |
| Contribuinte do regime regular (indContrib) | — | FALTA (padrão: Não) |

### Imóvel (grupo G01)
| Campo | Origem | Situação |
|---|---|---|
| Urbano/rural | — | DERIVA (Urbano) |
| Espécie | tipo do registro: 01 Terreno/Lote, 02 Casa, 03 Apartamento, 04 Vaga, 06 Sala, 99 Outros | DERIVA |
| Enquadramento | uso + tipo: 01 residencial novo, 03 lote residencial, 04 não residencial | DERIVA |
| Endereço | `ca` (endereco, end_numero, bairro, cep, cidade, uf, cod_municipio_ibge); complemento = `no_apto` | OK |
| CIB, matrícula, inscrição (IPTU), cartório | `reservas_registro`, `ca.cartorio_ri` | OK |
| CIB da obra / CNO | `ca.cib`, `ca.cno` | OK |
| CNPJ do empreendimento | `ca.cnpj_ca` | OK |

### Operação (grupos B10, H01, Y01)
| Campo | Origem | Situação |
|---|---|---|
| Tipo de documento (tpNF) | padrão 1 Completo (0 Simplificado e 2 Transição têm condições próprias) | FALTA (na tela de emissão) |
| Modalidade / natureza | padrão 01 Alienação em geral / 01 Compra e venda | FALTA (na tela de emissão) |
| Detalhamento | 01 Promessa (planta) ou 02 Compra e venda definitiva | FALTA |
| Tipo de instrumento | 01 Particular, 02 Banco, 03 Escritura | FALTA |
| Data do contrato | `dt_reserva` não serve como data do contrato | FALTA |
| Valor da operação | `reservas.vl_negociado` | OK |
| Valor de cada imóvel (notas separadas) | — | FALTA `reservas_registro.valor` |
| Indicador de incorporação | 1 enquanto na planta | FALTA (por empreendimento) |
| Parcelas previstas: Sinal, Entrada, Mensal, Semestral, Anual, Chaves/entrega... e quantidade | títulos da unidade no `fluxo` | DERIVA, com conferência |
| Corretagem (opcional) | só o nome do indicador e a comissão | fora da 1ª fase |

### Configuração fiscal
Tela própria em `/nfeabi/configuracao` (botão "Configuração" na lista de notas), com a conferência de empresa, certificado A1 e responsável técnico. Série, próximo número, ambiente (homologação/produção), alíquotas IBS estadual, IBS municipal e CBS,
percentual de redução, responsável técnico (CNPJ, contato, e-mail, fone).

### Evento de pagamento (112310), um por recebimento
| Campo | Origem |
|---|---|
| Valor da parcela | valor principal do título baixado |
| Acréscimos (correção, multa, juros) | baixa |
| Data do pagamento | baixa |
| Redutor de ajuste e redutor social da parcela | FALTA: valor total por contrato, rateado |
| Base, alíquotas e valores de IBS/CBS | DERIVA |

## 3. O que criar no banco

- `ca`: `indicador_incorporacao`.
- `reservas`: `dt_contrato`, `tp_instrumento`, `det_operacao`, `redutor_ajuste`, `redutor_social`.
- `reservas_registro`: `valor`.
- `cli`: `numero`, `complemento`, `contribuinte_ibs`.
- `empresa`: `numero`, `complemento`, `cod_municipio_ibge`.
- `nfeabi_config`, `nfeabi_notas` (chave, número, série, unidade, registro, situação, XML, protocolo),
  `nfeabi_eventos` (nota, tipo, título do fluxo, valores, situação, XML, protocolo).

## 4. Etapas

| Etapa | Situação (14/12/2026) |
|---|---|
| 1. Campos e telas de cadastro | feito no siswerk |
| 2. Tela de emissão, conferência e XML | feito: rascunho do XML com QR-Code |
| 3. Assinatura e transmissão em homologação | feito: assinatura RSA-SHA1, validação no XSD 1.07, envio e consulta; 1ª nota autorizada em homologação em 14/12/2026 (100, protocolo 3422600000000405) |
| 4. Evento de pagamento ligado à baixa da parcela (inclui a tabela `nfeabi_eventos`) | feito em 14/12/2026: aba "Recebimentos" da nota, envio manual por título, sem lançamentos de CAIXA; migration 2026_12_24_110000 só na base local; CST/cClassTrib na configuração, a confirmar com o contador |
| 5. Cancelamento, distrato e produção | cancelamento feito; distrato e produção faltam |

Só o siswerk. O werk não será feito agora.

Feito: migration `2026_12_23_100000_create_nfeabi`, `MenuNfeAbiSeeder`, `app/Services/Nfeabi/NfeAbiService.php`,
`fiscal/NfeAbiController`, telas em `resources/views/fiscal/nfeabi/`, rotas `nfeabi.*`.
Só gera nota de venda por incorporação (indIncorpLote=1), modalidade 01/01, documento completo.

Descoberto na construção:

- O percentual de cada comprador (pAquisicao) **não vai** no XML da alienação em geral (regra F18-20).
- A unidade se liga ao empreendimento por `reservas.centro_custo = ca.Cod`.
- A conferir no XSD: nomes dos tipos de parcela, casas decimais dos percentuais, enquadramento com cClassTrib 820005.

### Web services (homologação)

Lista em https://dfe-portal.svrs.rs.gov.br/NFABI/Servicos (produção ainda sem endereços de envio). SOAP 1.2 com certificado A1;
corpo em `nfeabiDadosMsg`, namespace `.../nfeabi/wsdl/<Servico>` (o WSDL sai em `<url>?wsdl`).
Na consulta de status a raiz é `consStatServNFeABI` (o manual on-line diz `consStatServ` e a SEFAZ responde 243 com esse nome).

Schemas oficiais (PL_NFeABI_1.00_v1.07, baixados em 14/12/2026 do portal SVRS) em `resources/nfeabi/xsd/1.00`.
O primeiro envio aceitou o QR-Code com o endereço de produção e os nomes dos tipos de parcela. A SEFAZ exige o texto de homologação também no nome do emitente (rejeição 858). DANFE-ABI em retrato pronto (`NfeAbiDanfe`, rota `nfeabi.danfe`), gerado do XML autorizado; falta a quebra em várias folhas. Cancelamento (110111) pronto: botão "Cancelar nota", evento validado nos XSD e guardado em `nfeabi_eventos` (migration 2026_12_24, rodada só na base local); o manual não fixa o prazo (rejeição 501). Nota cancelada libera o imóvel para nota nova, com outro número. As páginas públicas https://www.fazenda.pr.gov.br/nfeabi e /qrcode respondiam 404 em 14/12/2026.

### Emissão pelo contrato do Comercial (26/12/2026)

Contrato ATIVO (`com_contratos`) emite a nota na própria aba Contratos: botão "Emitir NF-e ABI" na linha abre a tela
`/nfeabi/contrato/{id}` num modal. Compradores = partes COMPRADOR do contrato (`cli_cod` da ativação), valor = preço,
data = última assinatura, parcelas = `com_contrato_parcelas` (reforço pela periodicidade; permuta como "Isolada").
Tipo do imóvel, uso, matrícula, inscrição, CIB, instrumento e redutores ficam em `nfeabi_contratos`; a nota grava
`nfeabi_notas.contrato_id` (sem `id_reserva`). Recebimentos da nota = títulos de `com_recebiveis.fluxo_n`.
Serviço `NfeAbiContrato`; migration `2026_12_30_100000_nfeabi_contrato` (rodada só na base local).
A permuta não gera evento de pagamento (não há título no fluxo ligado ao recebível).

## 5. Perguntas em aberto

6. Contrato com permuta: a nota de compra e venda (modalidade 01) com a permuta entre as parcelas serve, ou é modalidade 04?


1. Quem vende: a Werk ou uma SPE por empreendimento?
2. Vaga e box têm matrícula própria? Se sim, qual o valor de cada um no contrato?
3. Na unidade sem CIB nem IPTU próprio, pode informar o IPTU do terreno?
4. Há vendas com permuta? (modalidade 04, fica para depois.)
5. Contratos assinados antes de 2027: a empresa opta pelo regime de transição?

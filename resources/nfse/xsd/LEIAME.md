# XSD oficiais da NFS-e Nacional

Origem: `esquemas-xsd-v1.01-20260209.zip` (gov.br/nfse, documentação técnica). Usados só para validar o XML localmente antes de assinar e enviar.

Ajuste local (única diferença em relação ao original): em `1.01/tiposSimples_v1.01.xsd`, o padrão de `TSSerieDPS`
vinha como `^0{0,4}\d{1,5}$`. Em XSD, `^` e `$` são caracteres literais (não âncoras), então nenhuma série numérica passava.
Foi removido o `^` e o `$`. Ao trocar os XSD por uma versão nova, reaplique esse ajuste se o problema continuar.

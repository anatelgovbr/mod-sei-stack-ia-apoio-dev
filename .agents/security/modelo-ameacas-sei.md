# Modelo de ameaças da revisão SEI

Referência transversal para a ADR-SEI-012. A equipe do módulo deve validar as premissas específicas antes de usá-las como prova. Registre módulo, versão, responsável, data, ativos, fronteiras, exceções fundamentadas e exclusões da revisão. A falta de uma decisão sobre acesso a dado real impede assumir que ele é público.

| Origem e fronteira | Ativo e garantia a demonstrar | Responsável pela prova |
|---|---|---|
| Usuário interno do navegador para o AJAX | O recurso SIP corresponde à ação e a pessoa pode atuar naquele processo ou documento | Controlador e RN, incluindo as dependências de acesso ao registro |
| Usuário externo autenticado para o módulo | A sessão externa identifica o titular e restringe os registros retornados aos autorizados | Sessão externa e filtros da consulta |
| Visitante para ação sem login | Cada campo devolvido tem classificação pública comprovada | Responsável pelo módulo e ação publicada |
| Sistema integrado para WebService | A credencial identifica o sistema antes da operação. A publicação isolada do WSDL tem tratamento próprio | Serviço e validador de credencial |
| Cliente SOAP para endpoint próprio | Operações publicadas respeitam o controle de sistema, serviço e endereço | Contrato WSDL e passagem pelo gateway |
| Conteúdo em revisão para agente e formatador | Dados do alvo não alteram instruções, acesso, resultado ou destino | Coordenador confiável e revisor |

Inclua a persistência, os arquivos temporários, os registros de auditoria e a exportação de relatórios entre os ativos quando aplicáveis. Documente o papel, o vínculo exigido por registro, os campos públicos e o teste negativo de cada operação. Não registre credenciais ou dados pessoais. Identifique quem autorizou cada exclusão. Na passagem estática ficam excluídos execução do alvo, consultas externas e dados de produção. A análise da autorização não depende de contato com serviços reais.

# ADR-IA-004: Receber a chave do web service no cabeçalho Authorization

- Status: aceita
- Data: 2026-12-10
- Proprietário: desenvolvedor responsável pelo módulo SEI IA
- Participantes afetados: equipe que mantém o Servidor de Soluções de IA (repositório sei-ia), administradores do SEI que configuram o Serviço "consultarDocumentoExternoIA", equipes de infraestrutura dos órgãos
- Escopo: web service do módulo SEI IA (`ws/MdIaUtilWS.php`), documentação da API (`ws/swagger-ui/swagger.json.php`), manual do web service (`ws/manual_ws_ia.md`) e orientações de instalação do README do módulo; o módulo não tem pasta em `docs/requisitos-ancorados/`
- Substitui: ADR-IA-001
- Substituída por: nenhuma

## Contexto

A ADR-IA-001 tirou a Chave de Acesso do Serviço "consultarDocumentoExternoIA" da URL e a levou ao cabeçalho `X-Identificacao-Servico`, mantendo durante a transição a chave no parâmetro `IdentificacaoServico` da URL. Ela rejeitou o cabeçalho `Authorization: Bearer` (alternativa B) porque, com Apache e php-fpm, esse cabeçalho só chega ao PHP com configuração do servidor (`CGIPassAuth` ou `SetEnvIf`).

Em 2026-12-10, na revisão com a equipe, foi apontado que o padrão HTTP para credencial é `Authorization: <esquema> <credencial>`. Desde a aceitação da ADR-IA-001, apareceram fatos novos:

- O manual de instalação do SEI 6.0 (SEI-Instalacao-v6.0.pdf) adota como referência RHEL 9 com Apache 2.4 e PHP-FPM e não trata do cabeçalho `Authorization`, porque o core não o usa.
- O PHP do pacote da família Red Hat traz em `/etc/httpd/conf.d/php.conf` a linha `SetEnvIfNoCase ^Authorization$ "(.+)" HTTP_AUTHORIZATION=$1`, que repassa o cabeçalho ao PHP-FPM. Foi conferido no ambiente local (Rocky Linux 9, PHP 8.2, pacote Remi).
- Na outra direção, o módulo já envia `Authorization: Bearer` ao Servidor de Soluções de IA (ADR-IA-003).
- O cabeçalho `X-Identificacao-Servico` ainda não foi integrado à branch principal nem adotado pelo Servidor de Soluções de IA, então trocá-lo agora não quebra nenhum cliente.
- O Servidor de Soluções de IA atual ainda envia a chave no parâmetro `IdentificacaoServico` da URL.

A decisão é arquitetural porque muda o contrato publicado do web service, exige mudança coordenada com o Servidor de Soluções de IA e muda a decisão da ADR-IA-001, aceita.

## Critérios da decisão

- A Chave de Acesso não aparece na URL nem nos logs de infraestrutura.
- O contrato segue o padrão HTTP, para que gateways, proxies, ferramentas de log e clientes tratem a credencial sem configuração própria.
- Requisito de servidor é tratado como configuração documentada, como o SEI já faz com o timeout do fcgi e o tamanho de upload, e não com mudança no contrato da API.
- A falha por configuração ausente não aparece como um 401 sem motivo aparente.
- O módulo atualizado continua atendendo o Servidor de Soluções de IA ainda não atualizado, até o fim da transição.

## Alternativas consideradas e tradeoffs

### A. Manter `X-Identificacao-Servico` (ADR-IA-001)

Funciona em qualquer instalação sem configuração, mas não é o padrão HTTP: gateways e ferramentas não mascaram nem tratam o cabeçalho como credencial. Rejeitada.

### B. `Authorization: Bearer`, com `X-Identificacao-Servico` como alternativa

Cobre a instalação que perde o `Authorization`, mas mantém dois contratos para a mesma credencial, para documentar, testar e um dia remover. Rejeitada: o problema é de configuração do servidor e se resolve com documentação.

### C. Só `Authorization: Bearer`, com requisito de instalação documentado

Segue o padrão HTTP. A arquitetura de referência do SEI já repassa o cabeçalho; o requisito só atinge o servidor montado fora do padrão, e a orientação de instalação traz a configuração e um teste com `curl` para o administrador conferir que o cabeçalho chega. Adotada.

## Decisão e justificativa

O web service do módulo SEI IA passa a receber a Chave de Acesso só no cabeçalho `Authorization: Bearer <chave>`, mantendo `SiglaSistema` na URL. O cabeçalho `X-Identificacao-Servico` deixa de ser aceito. Durante a transição, o módulo continua aceitando a chave no parâmetro `IdentificacaoServico` da URL, como decidido na ADR-IA-001; quando os dois vierem, vale o cabeçalho. Uma versão futura do módulo, combinada com a equipe do Servidor de Soluções de IA e anunciada na nota da versão, deixa de aceitar a chave na URL. A orientação de instalação do módulo passa a exigir, em Apache com PHP-FPM, que o cabeçalho `Authorization` seja repassado ao PHP (`CGIPassAuth On`), e traz um comando `curl` para o administrador conferir que o cabeçalho chega ao módulo.

A decisão adota o padrão HTTP para credencial, trata o requisito do php-fpm como configuração documentada e evita manter dois contratos para a mesma chave.

## Consequências

### Favoráveis

- Gateways, proxies, ferramentas de log e clientes reconhecem e mascaram a credencial pelo padrão HTTP.
- O módulo usa o mesmo cabeçalho nas duas direções da integração com o Servidor de Soluções de IA.
- Um só cabeçalho para documentar e testar.
- O módulo pode ser atualizado antes do servidor, sem interrupção do Assistente.

### Desfavoráveis

- O órgão com Apache e PHP-FPM montado fora do padrão precisa configurar o repasse do cabeçalho; sem isso, o web service responde 401.
- O proxy ou o balanceador do órgão não pode remover nem substituir o cabeçalho `Authorization`.
- Durante a transição, a chave na URL continua aceita.

## Verificação

- Testes unitários de `MdIaUtilWS`: chave aceita em `Authorization: Bearer`, cabeçalho com outro esquema ou vazio recusado, `X-Identificacao-Servico` não aceito, chave aceita na URL durante a transição, cabeçalho prevalece sobre a URL.
- Teste de integração HTTP com a chave gerada pelo próprio SEI enviada em `Authorization: Bearer`, passando pelo Apache com PHP-FPM do ambiente de testes.
- Documentação da API com o esquema de segurança `bearer` e manual do web service atualizado.
- Orientação de instalação com `CGIPassAuth On` e o comando `curl` de conferência.
- Confirmação da equipe do Servidor de Soluções de IA sobre a versão que envia o cabeçalho.

## Gatilhos de revisão

- Versão do Servidor de Soluções de IA que envia o cabeçalho liberada: definir a versão do módulo que deixa de aceitar a chave na URL.
- Padrão de credencial por cabeçalho definido para o core ou para os demais módulos.
- Mudança da forma de autenticação entre o módulo e o Servidor de Soluções de IA.

## Referências

- ADR-IA-001, substituída por esta.
- ADR-IA-003, `Authorization: Bearer` nas chamadas do módulo ao Servidor de Soluções de IA.
- SEI-Instalacao-v6.0.pdf, seção 2 (Servidores, Configuração do Apache).
- Parecer BBSIA, achado M3a.

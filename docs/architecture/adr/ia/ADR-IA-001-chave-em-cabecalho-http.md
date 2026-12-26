# ADR-IA-001: Receber a chave do web service em cabeçalho

- Status: descontinuada
- Data: 2026-12-03
- Proprietário: desenvolvedor responsável pelo módulo SEI IA
- Participantes afetados: equipe que mantém o Servidor de Soluções de IA (repositório sei-ia), administradores do SEI que configuram o Serviço "consultarDocumentoExternoIA", equipes de infraestrutura dos órgãos
- Escopo: web service do módulo SEI IA (`ws/MdIaUtilWS.php`, `ws/MdIaControladorWS.php`, `IaIntegracao::processarControladorWebServices`), documentação da API (`ws/swagger-ui/swagger.json.php`) e manual do web service (`ws/manual_ws_ia.md`); o módulo não tem pasta em `docs/requisitos-ancorados/`
- Substitui: nenhuma
- Substituída por: ADR-IA-004

## Contexto

O Servidor de Soluções de IA chama o web service do módulo com a Chave de Acesso do Serviço "consultarDocumentoExternoIA" na URL, no parâmetro `IdentificacaoServico`, junto com `SiglaSistema`. O `MdIaUtilWS` lê os dois parâmetros de `$_POST` ou `$_GET`, e a documentação da API publica `IdentificacaoServico` como parâmetro de consulta.

Na URL, a chave fica gravada nos logs de acesso do Apache, do proxy reverso e do balanceador do SEI, em ferramentas de monitoramento e em mensagens de erro. O log do próprio módulo já mascara a chave, mas os logs de infraestrutura não passam por ele. O Parecer BBSIA (achado M3a) aponta esse risco. O relatório da Prefeitura de São Paulo/AWS também registra a chave na query string no achado M3, cujo foco é a verificação TLS desligada nas chamadas do Servidor de Soluções de IA ao SEI.

No core e nos demais módulos não há leitura de credencial por cabeçalho HTTP. O web service SOAP do core e o do Peticionamento recebem `SiglaSistema` e `IdentificacaoServico` no corpo da mensagem. O Centraliza Módulos, que é REST, junta `$_GET`, `$_POST` e corpo JSON e também aceita a chave na URL.

A decisão é arquitetural porque muda o contrato publicado do web service, exige mudança coordenada com o Servidor de Soluções de IA, que é mantido por outra equipe, responde a achado de segurança e introduz no projeto a leitura de credencial por cabeçalho.

## Critérios da decisão

- A Chave de Acesso deixa de aparecer na URL das chamadas do Servidor de Soluções de IA.
- O administrador continua configurando o acesso em Administração > Sistemas, com os mesmos nomes do core.
- A leitura funciona nas instalações do SEI com Apache e mod_php ou php-fpm, sem configuração extra.
- O módulo atualizado continua atendendo o Servidor de Soluções de IA ainda não atualizado, até o fim da transição.
- O Infra > Log não recebe uma linha por chamada do web service.

## Alternativas consideradas e tradeoffs

### A. Cabeçalho `X-Identificacao-Servico`

A chave vai no cabeçalho com o nome do parâmetro do core. `SiglaSistema` continua na URL, porque não é segredo. O cabeçalho chega ao PHP como `$_SERVER['HTTP_X_IDENTIFICACAO_SERVICO']` em qualquer forma de instalação e funciona nos métodos GET, PUT e DELETE. Não é o cabeçalho padrão do HTTP para credencial. Adotada.

### B. Cabeçalho `Authorization: Bearer <chave>`

É o padrão HTTP. Com php-fpm, o Apache só repassa esse cabeçalho ao PHP com configuração adicional (`CGIPassAuth` ou `SetEnvIf`), o que vira requisito de instalação em cada órgão e causa falha difícil de diagnosticar quando esquecido. Rejeitada.

### C. Cabeçalho `X-SEI-IA-Chave`

Mesma forma técnica da alternativa A, com um nome novo que o administrador não encontra em Administração > Sistemas. Rejeitada por não seguir o vocabulário do core.

### D. Chave no corpo da requisição, como no SOAP do core

Segue o padrão do core, mas o web service usa GET e DELETE, em que corpo de mensagem não é usual e pode ser descartado por proxies. Rejeitada.

### E. Corte imediato, só com o cabeçalho

Fecha a URL na primeira versão, mas exige liberar o módulo e o Servidor de Soluções de IA juntos; o órgão que atualizar só um dos dois perde o Assistente. Rejeitada.

### F. Aviso no Infra > Log quando a chave vier na URL

Mostraria ao administrador que o servidor ainda usa a URL, mas o Servidor de Soluções de IA faz milhares de chamadas por dia e o log ficaria tomado por linhas sem informação nova. Rejeitada, assim como a variante de um aviso por dia, que acrescenta controle em cache sem ganho proporcional.

### G. Parâmetro do módulo para recusar a chave na URL

Permitiria ao órgão fechar a URL assim que atualizasse o servidor, mas acrescenta um parâmetro a configurar, documentar e testar em cada instalação. Rejeitada em favor do fim da transição por versão.

## Decisão e justificativa

O web service do módulo SEI IA passa a receber a Chave de Acesso no cabeçalho HTTP `X-Identificacao-Servico`, mantendo `SiglaSistema` na URL. Durante a transição, o módulo também aceita a chave no parâmetro `IdentificacaoServico` da URL, sem registrar aviso no log; quando os dois vierem, vale o cabeçalho. A documentação da API e o manual do web service marcam a chave na URL como obsoleta, e uma versão futura do módulo, combinada com a equipe do Servidor de Soluções de IA e anunciada na nota da versão, deixa de aceitá-la.

A decisão tira a chave dos logs de infraestrutura assim que o Servidor de Soluções de IA for atualizado, mantém o nome que o administrador já conhece, funciona em qualquer instalação do Apache e não quebra o órgão que atualizar os dois componentes em momentos diferentes.

## Consequências

### Favoráveis

- A chave deixa de aparecer nas URLs registradas pela infraestrutura do SEI depois da atualização do Servidor de Soluções de IA.
- O módulo pode ser atualizado antes do servidor, sem interrupção do Assistente.
- O nome da credencial continua o mesmo do core.

### Desfavoráveis

- Durante a transição, a chave na URL continua aceita, e o administrador não tem aviso de que o servidor ainda a usa.
- O fim da transição depende da versão do Servidor de Soluções de IA que envia o cabeçalho, fora do controle deste repositório.
- O proxy ou o balanceador do órgão não pode remover cabeçalhos `X-` desconhecidos; essa exigência entra no manual do web service.

## Verificação

- Testes unitários de `MdIaUtilWS`: chave aceita no cabeçalho, chave aceita na URL durante a transição, cabeçalho prevalece sobre a URL, chave inválida no cabeçalho recusada com 401.
- Teste de integração com a chave gerada pelo próprio SEI enviada no cabeçalho.
- Teste e2e de uma chamada real ao web service com o cabeçalho e sem a chave na URL.
- Documentação da API e manual do web service atualizados com o cabeçalho e a chave na URL marcada como obsoleta.
- Confirmação da equipe do Servidor de Soluções de IA sobre a versão que passa a enviar o cabeçalho.

## Gatilhos de revisão

- Versão do Servidor de Soluções de IA que envia o cabeçalho liberada: definir a versão do módulo que deixa de aceitar a chave na URL.
- Adoção de outro mecanismo de autenticação entre o módulo e o Servidor de Soluções de IA, previsto no item 9 do plano de segurança (Parecer BBSIA M6 e relatório AWS A1, A2, M2 e M8).
- Padrão de credencial por cabeçalho definido para o core ou para os demais módulos.

## Referências

- Parecer BBSIA, achado M3a.
- Relatório Executivo da Prefeitura de São Paulo/AWS, achado M3 (chave na query string, no contexto da verificação TLS do Servidor de Soluções de IA).
- `fontes/sei/src/main/php/sei/web/modulos/ia/ws/MdIaUtilWS.php`, método `validarPermissao`.
- `fontes/sei/src/main/php/sei/web/modulos/ia/ws/manual_ws_ia.md`.

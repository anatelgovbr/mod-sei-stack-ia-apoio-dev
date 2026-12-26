# ADR-PET-013: Autenticar o REST também por token no corpo

- Status: aceita
- Data: 2026-11-24
- Proprietário: desenvolvedor responsável pela demanda de REST no Mapeamento das Integrações
- Participantes afetados: área gestora do Peticionamento, administradores do SEI que configuram o Mapeamento das Integrações, equipe que mantém a `Receita_API` e o gateway WSO2, equipe que mantém o módulo Utilidades
- Escopo: Administração > Peticionamento Eletrônico > Mapeamento das Integrações, só no Tipo de Integração REST (`md_pet_integracao_cadastro.php` e o JavaScript da tela, `MdPetIntegracaoRN`, `MdPetIntegracaoINT`, `MdPetIntegFabricaRN`, `MdPetIntegRestRN`), tabelas `md_pet_adm_integracao` e `md_pet_adm_integ_param`; requisitos afetados RF-PET-056 e RT-PET-037
- Substitui: ADR-PET-012
- Substituída por: nenhuma

## Contexto

A ADR-PET-012 deu ao Tipo de Integração REST o campo "Método de Autenticação", no padrão do Utilidades, com as opções "Sem Autenticação" e "Header Authentication by Token". Ela rejeitou a terceira opção do Utilidades, "Body Authentication by Token" (alternativa E), por não haver serviço que a usasse, e deixou como gatilho de revisão o serviço que exija token no corpo.

Em 2026-11-24 o desenvolvedor pediu a opção "Body Authentication by Token", igual à do Utilidades. Com ela, a tabela de dados de entrada mostra a linha "Authorization", abaixo da linha do cache, e exige o campo do serviço que recebe o token e o conteúdo dele. O conteúdo é guardado ofuscado e exibido com máscara. O desenvolvedor decidiu que não é preciso um serviço real para testar: basta garantir que o conteúdo vai no corpo da chamada.

No Utilidades, esse método tem a linha "Token", com o campo do corpo que recebe o valor, e a linha "Conteúdo de Autenticação", com o valor gravado na coluna `token_autenticacao` com a mesma ofuscação dos headers (`MdUtlAdmIntegracaoINT::gerenciaDadosRestritos`). Na chamada, o valor desfeito entra no campo escolhido.

A decisão é arquitetural porque guarda mais uma credencial no banco, o que toca segurança e auditoria, e muda uma decisão da ADR-PET-012, que está aceita.

## O que continua valendo da ADR-PET-012

- Tudo o que a ADR-PET-012 repete da ADR-PET-011: `Receita_API` interna com o valor "R" em `sta_tp_cliente_ws`, registros SOAP "S" sem alteração, contrato de consulta com o adaptador sobre `MdPetSoapClienteRN` sem alteração, ponto único de escolha do cliente, descoberta por OpenAPI 2.0 ou 3.x e cliente REST com certificado verificado, tempo limite e falha na resposta com `erro` preenchido.
- O método "Header Authentication by Token", com header confidencial marcado na própria `md_pet_adm_integ_param`, `Authorization`, `Proxy-Authorization` e `Cookie` aceitos só como confidenciais, a mesma ofuscação do Utilidades numa função do Peticionamento, `*****` na tela e salvar com `*****` mantendo o valor gravado.
- As alternativas A, C e D da ADR-PET-012 continuam rejeitadas pelos mesmos motivos; a B continua adotada. A alternativa C, criptografia de verdade, segue como gatilho de revisão.

## Critérios da decisão

- O administrador configura o token no corpo da mesma forma que já faz no Utilidades.
- O conteúdo do token vai no corpo da chamada, no campo escolhido.
- O conteúdo do token não volta ao navegador, não é gravado em texto aberto no banco, na auditoria nem no log do SEI, e salvar sem redigitá-lo mantém o valor gravado.
- O SOAP e as integrações REST "Sem Autenticação" ou "Header Authentication by Token" continuam com o mesmo comportamento.
- O Peticionamento não passa a depender do Utilidades instalado.

## Alternativas consideradas e tradeoffs

### E1. Manter sem token no corpo, como na ADR-PET-012

Nada muda e não há credencial nova no banco. O REST continuaria diferente do Utilidades e não atenderia serviço que receba o token no corpo. Rejeitada pelo pedido do desenvolvedor.

### E2. Token no corpo guardado numa linha de entrada de `md_pet_adm_integ_param`

A linha "Authorization" é gravada como os demais dados de entrada, com o campo do serviço escolhido, o conteúdo ofuscado no valor padrão e a marcação de dado confidencial que já existe para os headers. Não cria coluna e segue o mesmo caminho de leitura, gravação e auditoria já testado nos headers. Adotada.

### E3. Token no corpo guardado numa coluna nova de `md_pet_adm_integracao`

Igual ao modelo do Utilidades (`token_autenticacao`). Exige coluna nova nos scripts de release e nos bancos já em 5.0.0, e o campo do serviço continuaria numa linha de entrada, com o dado da mesma configuração em duas tabelas. Rejeitada.

### E4. Token no local que o documento OpenAPI declara para o campo

O valor seguiria o local do campo, como os demais dados de entrada: query, caminho, header ou corpo. Em operação GET o token iria na URL, que fica em log de servidor e de gateway, e o método deixaria de ser "no corpo". Rejeitada; o token vai sempre no corpo.

## Decisão e justificativa

O campo "Método de Autenticação" do Tipo de Integração REST passa a ter também a opção "Body Authentication by Token", como no Utilidades. Com ela, a tabela de dados de entrada mostra a linha "Authorization", logo abaixo da linha do cache, e exige o campo do serviço que recebe o token e o conteúdo do token. Com os outros métodos, a linha fica oculta e não é gravada.

O conteúdo é gravado numa linha de dado de entrada de `md_pet_adm_integ_param`, marcada como dado confidencial e com a mesma ofuscação dos headers, e só é desfeito na montagem da chamada, dentro do cliente REST, que põe o valor sempre no corpo JSON, no campo escolhido. Por isso o método só é aceito em operação que envia corpo; em operação GET, a gravação é recusada. A tela mostra `*****` no lugar do conteúdo gravado, salvar com `*****` mantém o valor, e o conteúdo sai da requisição gravada na auditoria antes da gravação, como já acontece com os headers. As integrações já gravadas e todas as SOAP ficam como estão.

A decisão atende aos critérios porque reproduz a configuração do Utilidades sem depender do módulo instalado, usa o mesmo caminho já verificado para os headers confidenciais e não muda o SOAP nem os outros métodos. Valores, limites e o nome da linha gravada ficam nos requisitos técnicos do módulo.

## Consequências

### Favoráveis

- Serviço que recebe o token no corpo passa a ser atendido sem código novo.
- O administrador configura os três métodos do mesmo jeito nos dois módulos.
- Sem coluna nova nem mudança nos scripts de release.

### Desfavoráveis

- A credencial fica recuperável por quem lê o banco, um dump ou a auditoria e conhece a função de ofuscação, como no Utilidades e nos headers confidenciais.
- O método "no corpo" não serve para operação GET, como a `Receita_API`.
- RF-PET-056 e RT-PET-037 mudam.

## Verificação

Testes PHPUnit em `tests/unit/sei/web/modulos/peticionamento/`, vistos falhando com uma cópia quebrada e passando com o código real: método por corpo sem campo ou sem conteúdo recusado; método por corpo em operação GET recusado; conteúdo gravado ofuscado e marcado como confidencial; salvar com `*****` mantém o valor; tela sem o conteúdo gravado; cliente REST envia o valor original no corpo JSON, no campo escolhido, ao servidor de simulação, mesmo quando o documento declara outro local; auditoria e log sem o valor. Testes das ADR-PET-011 e ADR-PET-012 continuam verdes sem mudança de asserção, inclusive a caracterização do SOAP. Conferência no banco local de que a linha gravada e a auditoria não guardam o valor em texto aberto e de que os registros SOAP ficam idênticos. Detalhes no plano de ação.

## Gatilhos de revisão

- Os gatilhos da ADR-PET-012 que continuam valendo: pedido de criptografia de verdade, achado de segurança sobre a ofuscação ou mudança do padrão no Utilidades; serviço que exija outro esquema, como OAuth2; mudança no contrato da `Receita_API` ou descontinuação do SOAP `receita/AcessoDadosService`; pedido de integração com serviço externo, como o Conecta gov.br; pedido de cache próprio no módulo.
- Serviço que exija o token no corpo de operação GET ou fora do primeiro nível do corpo JSON.

## Referências

- [ADR-PET-012](ADR-PET-012-autenticacao-rest-utilidades.md), substituída por esta.
- Plano de ação: [`docs/planos/peticionamento/plano-integracao-rest.md`](../../../planos/peticionamento/plano-integracao-rest.md), decisão D10 e fase 8.
- Padrão de referência no Utilidades: `md_utl_adm_integracao_cadastro_js.php` (`hideShowToken`), `MdUtlAdmIntegracaoINT::geraDadosEntrada` e `montaParametrosEntrada`, `MdUtlAdmIntegracaoRN::$AUT_BODY_TOKEN`.

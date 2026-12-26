# ADR-PET-012: Autenticar a integração REST no padrão do Utilidades

- Status: descontinuada
- Data: 2026-11-18
- Proprietário: desenvolvedor responsável pela demanda de REST no Mapeamento das Integrações
- Participantes afetados: área gestora do Peticionamento, administradores do SEI que configuram o Mapeamento das Integrações, equipe que mantém a `Receita_API` e o gateway WSO2, equipe que mantém o módulo Utilidades
- Escopo: Administração > Peticionamento Eletrônico > Mapeamento das Integrações, só no Tipo de Integração REST (`md_pet_integracao_cadastro.php` e o JavaScript da tela, `MdPetIntegracaoRN`, `MdPetIntegracaoINT`, `MdPetIntegFabricaRN`, `MdPetIntegRestRN`), tabelas `md_pet_adm_integracao` e `md_pet_adm_integ_param` e scripts da versão 5.1.0; requisitos afetados RF-PET-056 e RT-PET-037
- Substitui: ADR-PET-011
- Substituída por: ADR-PET-013

## Contexto

A ADR-PET-011 incluiu o Tipo de Integração REST no Mapeamento das Integrações, pela `Receita_API` interna, e decidiu não guardar credencial nesta versão (alternativa G): só headers fixos não confidenciais, com os headers `Authorization`, `Proxy-Authorization` e `Cookie` recusados na gravação. O primeiro gatilho de revisão dela é a `Receita_API` exigir credencial em HM ou produção, inclusive pelo gateway WSO2.

Em 2026-11-18 a `Receita_API` de HM (`appsnethm.anatel.gov.br/Receita_API/rest/receita/`) foi alcançada da rede local, pelo host e pelo contêiner `httpd`, sem túnel. O `swagger.json` de HM é Swagger 2.0, com as mesmas quatro operações GET de DS e sem `securityDefinitions`. Uma chamada a `obterPessoaJuridica` sem `cpfUsuario` respondeu HTTP 200 com o erro `E01`, sem pedir credencial. O gatilho não disparou em HM; produção não foi verificada.

O desenvolvedor decidiu em 2026-11-18 que a autenticação do REST deve seguir o padrão do módulo Utilidades, que já está em uso na casa para serviços pelo gateway WSO2. Nesse padrão, a tela tem o campo "Método de Autenticação", os headers têm a marcação de dado confidencial, o valor confidencial é gravado com `base64` e inversão da string (`MdUtlAdmIntegracaoINT::gerenciaDadosRestritos`) e a tela mostra `*****` no lugar dele.

A decisão é arquitetural porque passa a guardar credencial de acesso no banco, o que toca segurança e auditoria, e muda uma decisão da ADR-PET-011, que está aceita.

## O que continua valendo da ADR-PET-011

- O Tipo de Integração REST usa a `Receita_API` interna, com o valor "R" em `sta_tp_cliente_ws`; os registros SOAP "S" e o mapeamento deles não são alterados.
- Os cinco pontos que consultam a Receita dependem do contrato de consulta; o SOAP cumpre o contrato por um adaptador sobre `MdPetSoapClienteRN`, que fica sem alteração; um ponto único escolhe a implementação pelo tipo gravado.
- A tela descobre as operações e os campos pelo documento OpenAPI 2.0 ou 3.x, grava o endereço do documento e o de execução separados, e o cliente REST verifica o certificado, usa tempo limite e trata como falha a resposta com `erro` preenchido, mesmo com HTTP 200.
- As alternativas A, C, D e F da ADR-PET-011 continuam rejeitadas pelos mesmos motivos; a B e a E continuam adotadas. A alternativa C rejeitou o código REST do Utilidades como base; esta ADR adota só o padrão de autenticação dele.

## Critérios da decisão

- O administrador configura a autenticação do REST da mesma forma que já faz no Utilidades.
- O valor confidencial não volta ao navegador, e salvar sem redigitá-lo mantém o valor gravado.
- O valor confidencial não é gravado em texto aberto no banco nem no log do SEI.
- O SOAP e as integrações REST sem autenticação continuam com o mesmo comportamento.
- O Peticionamento não passa a depender do Utilidades instalado.

## Alternativas consideradas e tradeoffs

### A. Manter sem credencial, como na ADR-PET-011

Mais simples, e HM não exige credencial. O REST ficaria diferente do Utilidades e o caminho pelo gateway WSO2 com `Authorization` continuaria sem funcionar. Rejeitada pela decisão do desenvolvedor de seguir o Utilidades.

### B. Padrão do Utilidades, com a mesma ofuscação

Mesmo campo de método, mesma marcação de confidencial, mesma máscara e a mesma função de ofuscação, replicada no Peticionamento. Configuração igual para o administrador e sem rotina nova de segurança. A ofuscação não é criptografia: quem lê o banco, um dump ou a auditoria e conhece o código recupera o valor. Adotada.

### C. Padrão do Utilidades na tela, com criptografia de verdade

Mesma tela e mesmos dados da alternativa B, com o valor cifrado por OpenSSL e a chave fora do banco, em configuração de implantação. Protege o valor contra leitura do banco. O Infra e os módulos não têm rotina de criptografia, a chave exige configuração nova em cada ambiente e o Peticionamento passaria a guardar de forma diferente do Utilidades. Rejeitada nesta versão; volta como gatilho de revisão.

### D. Tabela própria de headers, como `md_utl_adm_integ_header`

Igual ao modelo de dados do Utilidades. Exigiria migrar os headers fixos já gravados em `md_pet_adm_integ_param` com `tp_parametro = 'H'` (ADR-PET-011, plano D9) e mudar a leitura que já está testada. Rejeitada; a marcação de confidencial entra na tabela que já guarda os headers.

### E. Método "Body Authentication by Token"

Existe no Utilidades, para serviço POST que recebe o token num campo do corpo. A `Receita_API` é GET com parâmetros na query, sem corpo, e o mapeamento do Peticionamento não tem campo de token. Rejeitada por não ter serviço que a use; volta como gatilho de revisão.

## Decisão e justificativa

O Tipo de Integração REST passa a ter o campo "Método de Autenticação", com as opções "Sem Autenticação" e "Header Authentication by Token", como no Utilidades. No método por header, o administrador informa o header de credencial, como `Authorization`, marcado como dado confidencial, e a gravação exige pelo menos um header confidencial. Os headers `Authorization`, `Proxy-Authorization` e `Cookie` passam a ser aceitos quando marcados como confidenciais e continuam recusados sem a marcação.

O valor do header confidencial é gravado com a mesma ofuscação do Utilidades, numa função própria do Peticionamento, e só é desfeito no momento da chamada, dentro do cliente REST. A tela mostra `*****` no lugar do valor, e salvar com `*****` mantém o valor gravado. O valor confidencial não vai para o log do SEI. As integrações REST já gravadas e todas as SOAP ficam com "Sem Autenticação".

A decisão atende aos critérios porque reproduz para o administrador a configuração do Utilidades, sem depender do módulo instalado, não devolve o valor ao navegador e mantém sem alteração o SOAP e o REST sem autenticação. O nome e o tipo das colunas ficam no plano de ação e nos requisitos técnicos do módulo.

## Consequências

### Favoráveis

- O caminho pelo gateway WSO2 com `Authorization` passa a funcionar, se produção exigir.
- O administrador configura a autenticação do mesmo jeito nos dois módulos.
- O valor confidencial não aparece na tela nem no log.

### Desfavoráveis

- A credencial fica recuperável por quem lê o banco, um dump ou a auditoria e conhece a função de ofuscação, como no Utilidades.
- A auditoria do InfraPHP grava o DTO da alteração; o valor ofuscado entra nela, e isso precisa ser conferido na implementação.
- A função de ofuscação fica repetida no Peticionamento e no Utilidades.
- RF-PET-056 e RT-PET-037 mudam: o header de credencial deixa de ser sempre recusado.

## Verificação

Testes PHPUnit em `tests/unit/sei/web/modulos/peticionamento/`, vistos falhando com uma cópia quebrada e passando com o código real: ida e volta da ofuscação com o mesmo resultado da função do Utilidades; header confidencial recusado sem a marcação e aceito com ela; método por header sem header confidencial recusado; tela sem o valor gravado; salvar com `*****` mantém o valor; cliente REST envia o valor original ao servidor de simulação; log sem o valor. Testes da ADR-PET-011 continuam verdes, com os registros SOAP do banco local idênticos antes e depois do script 5.1.0. Conferência no banco local de que a coluna e a auditoria não guardam o valor em texto aberto. Consulta real em HM com "Sem Autenticação". Detalhes no plano de ação.

## Gatilhos de revisão

- Pedido de criptografia de verdade para a credencial, achado de segurança sobre a ofuscação ou mudança do padrão no Utilidades.
- Serviço que exija token no corpo ou outro esquema, como OAuth2.
- Os gatilhos da ADR-PET-011 que continuam valendo: mudança no contrato da `Receita_API` ou descontinuação do SOAP `receita/AcessoDadosService`, pedido de integração com serviço externo, como o Conecta gov.br, e pedido de cache próprio no módulo.

## Referências

- [ADR-PET-011](ADR-PET-011-integracao-rest.md), substituída por esta.
- Plano de ação: [`docs/planos/peticionamento/plano-integracao-rest.md`](../../../planos/peticionamento/plano-integracao-rest.md), decisões D4 e D7.
- Padrão de referência no Utilidades: `md_utl_adm_integracao_cadastro.php`, `MdUtlAdmIntegracaoRN` (métodos de autenticação e `$INFO_RESTRITO`), `MdUtlAdmIntegHeaderRN` e `MdUtlAdmIntegracaoINT::gerenciaDadosRestritos`.

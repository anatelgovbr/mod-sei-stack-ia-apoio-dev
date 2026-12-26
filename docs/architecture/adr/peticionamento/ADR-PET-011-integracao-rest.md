# ADR-PET-011: Consultar a Receita Federal também por REST, pela Receita_API interna, sem alterar o SOAP

- Status: descontinuada
- Data: 2026-11-17
- Proprietário: desenvolvedor responsável pela demanda de REST no Mapeamento das Integrações
- Participantes afetados: área gestora do Peticionamento, administradores do SEI que configuram o Mapeamento das Integrações, equipe que mantém a `Receita_API` e o webservice `receita/AcessoDadosService`, usuários externos na Vinculação de Responsável Legal e o agendamento da suspensão automática
- Escopo: Administração > Peticionamento Eletrônico > Mapeamento das Integrações (`md_pet_integracao_lista.php`, `md_pet_integracao_cadastro.php` e o JavaScript da tela), `MdPetIntegracaoRN`, `MdPetIntegracaoINT`, `md_pet_vinc_responsavel_cadastro.php`, tabelas `md_pet_adm_integracao` e `md_pet_adm_integ_param` e scripts da versão 5.1.0; requisitos novos previstos em `docs/requisitos-ancorados/peticionamento/` (um RF e dois RT, com números definidos na entrega)
- Substitui: nenhuma
- Substituída por: ADR-PET-012

## Contexto

O Peticionamento consulta a Receita Federal para validar o responsável legal de pessoa jurídica (funcionalidade "Consultar Dados CNPJ Receita Federal") e para a suspensão automática de usuários externos (funcionalidade "Consultar Dados CPF Receita Federal"). Hoje a consulta é só SOAP, pelo webservice interno `receita/AcessoDadosService`, configurado no Mapeamento das Integrações. A tela lê o WSDL, lista as operações e os campos e grava o mapeamento entre os campos do SEI e os do serviço, com campos obrigatórios fixos. Cinco pontos do módulo chamam `MdPetSoapClienteRN` direto: três métodos de `MdPetIntegracaoRN`, `md_pet_vinc_responsavel_cadastro.php` e a descoberta de operações em `MdPetIntegracaoINT`.

A orientação recebida em 2026-11-17 pede o Tipo de Integração REST na mesma tela, com a tela do Utilidades como referência visual, o mesmo mapeamento e os mesmos obrigatórios, e sem nenhum impacto no SOAP. O desenvolvedor acrescentou dois requisitos: nada que roda em SOAP pode quebrar, e o código novo segue SOLID, em especial o princípio Aberto/Fechado.

Em 2026-11-17 foi encontrada em DS a `Receita_API`, versão REST do mesmo serviço interno, documentada em Swagger 2.0. Ela tem `GET /obterPessoaFisica` e `GET /obterPessoaJuridica`, com os mesmos parâmetros do SOAP na query (`cpf` ou `cnpj`, `cpfUsuario`, `origem`, `mesesExpiraCache`). Uma consulta de teste com o CNPJ da Anatel devolveu pelo REST os mesmos valores do SOAP. As diferenças são de forma: o REST não tem o nível raiz `PessoaJuridica`, devolve textos sem espaços de preenchimento e datas curtas, e informa erro com HTTP 200, nos campos `erro` e `resultado`. Os ambientes HM e produção não são alcançáveis da rede local; em HM, o desenvolvedor confirma se a chamada é direta ou passa pelo gateway WSO2, que no Utilidades exige o header `Authorization`.

A decisão é arquitetural porque introduz o primeiro cliente REST do módulo, muda os cinco pontos que consultam a Receita, depende de um serviço mantido por outra equipe e trafega dados de CPF e CNPJ.

## Critérios da decisão

- O SOAP continua com o mesmo comportamento: mesmos parâmetros enviados, mesmos dados lidos, mesmos registros de configuração e `MdPetSoapClienteRN` sem alteração.
- O REST usa o mesmo mapeamento de entrada e saída e os mesmos obrigatórios do SOAP.
- Incluir outro tipo de integração no futuro não exige mudar os pontos de chamada (Aberto/Fechado).
- A configuração REST não depende de digitar à mão os caminhos dos campos.
- Nenhum dado pessoal real é necessário para configurar a integração.
- O erro do serviço não passa despercebido, mesmo vindo com HTTP 200.
- Sem alteração no core e sem abstração além das duas implementações reais (AGENTS.md, "Simplicidade primeiro").

## Alternativas consideradas e tradeoffs

### A. Conecta gov.br direto

APIs oficiais da Receita para órgãos públicos (CNPJ em OpenAPI 3.0.1 e CPF Light em Swagger 2.0), com OAuth2 e custo estimado por transação. Não tem cache nem origem, não traz descrição da situação cadastral, UF nem campo "responsável" no CNPJ, e usa código de município da Receita. Exigiria adesão do órgão, guarda de credencial OAuth2 e mudança na regra de validação do responsável legal. Rejeitada, porque a `Receita_API` interna atende sem mudar regra de negócio.

### B. `Receita_API` interna

Mesmo serviço do SOAP, com os mesmos parâmetros e os mesmos campos. Cache, origem e responsável legal continuam valendo. Depende de a equipe mantenedora publicá-la em HM e produção. Adotada.

### C. Reaproveitar o código REST do Utilidades

Já existe e tem a tela que serve de referência. O leitor só entende Swagger 2.0 com POST, o conteúdo confidencial é guardado com base64 e inversão da string, que não é criptografia, o SSL não é verificado e a mensagem de erro cita outro sistema. Rejeitada como base de código; mantida como referência visual.

### D. Condicionais `if SOAP / else REST` nos cinco pontos de chamada

Menor número de classes. Cada tipo novo exigiria mexer de novo nos cinco pontos, e o SOAP ficaria exposto a cada mudança. Rejeitada pelo critério Aberto/Fechado e pelo risco ao SOAP.

### E. Contrato comum de cliente, com adaptador para o SOAP

Os pontos de chamada dependem de um contrato de consulta; o SOAP entra por um adaptador que repassa as chamadas a `MdPetSoapClienteRN` sem alterá-lo; o REST é uma implementação nova; um ponto único escolhe a implementação pelo tipo gravado. Mais classes, e a primeira interface PHP do módulo. Adotada.

### F. Descoberta dos campos por chamada de exemplo ou por digitação

A chamada de exemplo exige CPF ou CNPJ real e só mostra os campos que vieram preenchidos. A digitação é sujeita a erro. Rejeitadas em favor da leitura do documento OpenAPI.

### G. Guardar credencial cifrada já nesta versão

Prepararia o caminho pelo gateway com `Authorization`. O Infra e os módulos não têm rotina de criptografia, e a chave precisaria ficar fora do banco, em configuração de implantação. Em DS, a `Receita_API` não exige credencial, e a necessidade em HM ainda não foi confirmada. Rejeitada nesta versão; volta como gatilho de revisão.

## Decisão e justificativa

O Mapeamento das Integrações passa a aceitar o Tipo de Integração REST, além do SOAP, e a consulta REST usa a `Receita_API` interna. O valor "R" em `sta_tp_cliente_ws` identifica o REST; os registros "S" e o mapeamento deles não são alterados.

Os cinco pontos que consultam a Receita passam a depender de um contrato de consulta, e a tela de cadastro, de um contrato separado de descoberta de operações e campos. O SOAP cumpre os dois contratos por um adaptador sobre `MdPetSoapClienteRN`, que fica sem alteração e devolve o mesmo resultado de hoje, inclusive a leitura fixa do responsável em `md_pet_vinc_responsavel_cadastro.php`. O REST cumpre os dois contratos com classes novas do módulo: transporte HTTP com SSL verificado e tempo limite, leitura do documento OpenAPI 2.0 e 3.x, e leitura do dado na resposta pelo caminho mapeado, com suporte a lista. Um ponto único escolhe a implementação pelo tipo gravado. A montagem dos parâmetros de entrada a partir do mapeamento fica num lugar só.

A tela descobre as operações e os campos do REST pelo documento OpenAPI do serviço, no mesmo fluxo do WSDL, e grava o caminho no mesmo formato do SOAP, com o endereço do documento e o endereço de execução separados. O cliente REST trata como falha a resposta com `erro` preenchido. Headers fixos não confidenciais são configuráveis; credencial não é guardada nesta versão.

A decisão atende aos critérios porque deixa o SOAP sem alteração e protegido por testes escritos antes da refatoração, reaproveita o mapeamento e os obrigatórios, isola cada tipo numa implementação do contrato e usa o serviço que já entrega os campos exigidos, sem mudar regra de negócio nem o core. Os valores e o formato da configuração ficam nos requisitos técnicos do módulo.

## Consequências

### Favoráveis

- O REST entra sem mudar a regra de validação do responsável legal, o cache e a origem.
- O SOAP fica isolado atrás do adaptador, e um tipo novo é uma classe nova.
- A dependência dos pontos de chamada no contrato permite testar a RN com o cliente dublado.
- A configuração REST não usa dado pessoal nem caminho digitado.
- O código de montagem dos parâmetros, hoje repetido em três métodos, fica num lugar só.

### Desfavoráveis

- Mais classes no módulo, e a primeira interface PHP dele.
- O módulo passa a depender também da disponibilidade e do contrato da `Receita_API`, mantida por outra equipe.
- O caminho pelo gateway WSO2 com `Authorization` não funciona nesta versão, por não guardar credencial.
- Um cadastro SOAP não vira REST trocando o tipo: o mapeamento REST é feito a partir do documento REST, porque os caminhos não têm o nível raiz.
- O leitor de OpenAPI só resolve referências internas do documento.

## Verificação

Testes PHPUnit em `tests/unit/sei/web/modulos/peticionamento/`, vistos falhando com uma cópia quebrada e passando com o código real: caracterização dos cinco pontos SOAP escrita antes da refatoração e sem alteração depois dela; cliente REST contra servidor de simulação (consulta por query, erro `E01` em resposta HTTP 200, header fixo enviado, certificado inválido recusado, tempo limite); leitor de OpenAPI com um Swagger 2.0 sintético no formato da `Receita_API` e com o documento CNPJ público do Conecta (OpenAPI 3.0.1). `MdPetSoapClienteRN.php` fora do diff e registros SOAP do banco local idênticos antes e depois do script 5.1.0. Teste e2e da tela com cadastro e alteração nos dois tipos e edição dos registros SOAP existentes sem perda de mapeamento. Consulta real REST x SOAP em DS com os mesmos valores nos campos mapeados. Teste do desenvolvedor em HM antes de subir. Detalhes no plano de ação.

## Gatilhos de revisão

- A `Receita_API` exigir credencial em HM ou produção, inclusive pelo gateway WSO2 com `Authorization`.
- Mudança no contrato da `Receita_API` ou descontinuação do SOAP `receita/AcessoDadosService`.
- Pedido de integração com serviço externo, como o Conecta gov.br.
- Pedido de cache próprio no módulo.

## Referências

- Plano de ação: [`docs/planos/peticionamento/plano-integracao-rest.md`](../../../planos/peticionamento/plano-integracao-rest.md).
- Tela de referência: `md_utl_adm_integracao_alterar`, módulo Utilidades.
- [Conecta gov.br: Consulta CNPJ](https://www.gov.br/conecta/catalogo/apis/consulta-cnpj) e [CPF, Cadastro Base do Cidadão](https://www.gov.br/conecta/catalogo/apis/cadastro-base-do-cidadao-cbc-cpf).
- [ADR-PET-002](ADR-PET-002-transacoes-por-etapa.md), sobre as transações da Vinculação, que usa a consulta ao CNPJ.

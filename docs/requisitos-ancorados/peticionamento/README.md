# Peticionamento e Intimação Eletrônicos (sigla PET)

O módulo permite que usuários externos peticionem pelo acesso externo do SEI e recebam intimações eletrônicas expedidas pelas unidades, e que usuários internos abram processos pelo Peticionamento Interno.

- Requisitos técnicos: [requisitos-tecnicos.md](requisitos-tecnicos.md)
- Dicionário de dados: [docs/dicionario_dados/peticionamento/](../../dicionario_dados/peticionamento/)
- Instalação e operação: [README do módulo](../../../fontes/sei/src/main/php/sei/web/modulos/peticionamento/README.md)
- Como manter esta documentação: [docs/requisitos-ancorados/README.md](../README.md)

## Regras de negócio

O texto de cada regra está em [regras-de-negocio.md](regras-de-negocio.md).

- Suspensão automática de vínculos
  - RN-PET-001: CPF ou CNPJ excepcionado fica fora da suspensão automática
  - RN-PET-002: A exceção vale para o documento
  - RN-PET-003: Contato elegível para a lista de exceções
  - RN-PET-004: Situação cadastral que suspende os vínculos da pessoa jurídica
  - RN-PET-005: Responsável legal divergente da Receita Federal

## Requisitos funcionais

- [Peticionamento Interno](requisitos-funcionais/peticionamento-interno.md): recusa de conteúdo não permitido no Documento Principal, no envio de arquivo e na conclusão, e recusa do complemento com caractere fora da codificação do SEI e do arquivo vazio.
- [Peticionamento de Processo Novo](requisitos-funcionais/peticionamento-de-processo-novo.md): recusa de conteúdo não permitido no editor, no formulário do Documento Principal e na conclusão, abertura do processo e recibo na conclusão assinada pelo usuário externo, e recusa de CPF ou CNPJ incompleto na indicação de interessado.
- [Documentos do Peticionamento Externo](requisitos-funcionais/peticionamento-externo-documentos.md): recusa de arquivo com conteúdo ou nome não permitido, complemento não permitido ou com caractere fora da codificação do SEI e arquivo vazio antes da inclusão do documento, descarte da hipótese legal ao trocar o nível de acesso na Resposta a Intimação e recusa da conclusão com arquivo que não está mais disponível.
- [Tipos para Peticionamento](requisitos-funcionais/tipos-para-peticionamento.md): cadastro, consulta, alteração e exclusão dos tipos de processo do Peticionamento de Processo Novo.
- [Vinculações e Procurações Eletrônicas](requisitos-funcionais/vinculacoes-e-procuracoes-eletronicas.md): lista em Relatórios, em Administração e no acesso externo e recusa de dados ou motivos não permitidos no acesso externo.
- [Extensão de Arquivos Permitidos](requisitos-funcionais/extensao-de-arquivos-permitidos.md): escolha das extensões de arquivo que o usuário externo pode anexar.
- [Exceções de Suspensão Automática](requisitos-funcionais/excecoes-de-suspensao-automatica.md): listagem, inclusão e remoção de CPF e CNPJ na lista de exceções, com confirmação e tratamento de validações.
- [Suspensão automática de vínculos](requisitos-funcionais/suspensao-automatica-de-vinculos.md): filas dos agendamentos de CPF e CNPJ, consulta do CNPJ, registro da situação, suspensão da autorrepresentação e do responsável legal e aviso do resultado ao administrador.
- [Critérios para Intercorrente](requisitos-funcionais/criterios-para-intercorrente.md): recusa do tipo de processo que já tem outro critério e troca do critério padrão.
- [Intimação Eletrônica no acesso externo](requisitos-funcionais/intimacao-eletronica-no-acesso-externo.md): ícone único por processo no Controle de Acessos Externos, em tons vermelhos enquanto houver intimação pendente de cumprimento.
- [Mapeamento das Integrações](requisitos-funcionais/mapeamento-das-integracoes.md): Tipo de Integração SOAP ou REST, descoberta pelo WSDL ou pelo documento OpenAPI e gravação do local dos campos e dos headers fixos do REST.
- Gerar Intimação Eletrônica (`requisitos-funcionais/gerar-intimacao-eletronica.md`): opção Integral do Tipo de Acesso Externo oculta e desabilitada pelo parâmetro do módulo.

## Glossário

| Termo | Definição |
|---|---|
| Usuário interno | Usuário do SEI que abre processo pelo Peticionamento Interno, na unidade em que está. |
| Administrador do módulo | Usuário interno com acesso a Administração > Peticionamento Eletrônico. |
| Usuário externo | Pessoa com cadastro liberado no acesso externo do SEI, que peticiona pelo Peticionamento Externo. |
| Peticionamento Interno | Abertura de processo pelo usuário interno, com Documento Principal e anexos, concluída com assinatura. |
| Peticionamento Externo | Peticionamento de Processo Novo, Peticionamento Intercorrente, Resposta a Intimação, Vinculação de Responsável Legal e procurações eletrônicas, feitos pelo usuário externo. |
| Critério próprio | Critério para Intercorrente associado a um tipo de processo. |
| Critério padrão | Critério para Intercorrente que vale para os tipos de processo sem critério próprio. |
| Tipo para peticionamento | Tipo de processo que o administrador do módulo libera para o Peticionamento de Processo Novo, com orientações, unidade de abertura, indicação de interessado e Documento Principal. |
| Responsável legal | Usuário externo vinculado a uma pessoa jurídica como representante dela, pela Vinculação de Responsável Legal. |
| Contato principal de uma vinculação | Pessoa física ou jurídica titular da vinculação, e não quem a representa. |
| Autorrepresentação | Representação em que o usuário externo atua em nome próprio. |
| Lista de exceções de suspensão automática | Lista de CPF e CNPJ mantida pela administração que os agendamentos não consultam nem suspendem, conforme a RN-PET-001. |
| Contato elegível | Contato que pode entrar na lista de exceções, conforme a RN-PET-003. |
| Usuário técnico | Usuário do tipo sistema configurado no módulo, sob o qual os agendamentos de CPF e CNPJ rodam. |
| Documento Principal | Documento obrigatório do peticionamento, escrito no editor, preenchido em formulário ou enviado como arquivo, conforme o tipo de processo. |
| Lista de documentos | Lista da tela de peticionamento com os documentos já adicionados, antes da conclusão. |
| Arquivo HTML | Arquivo cujo conteúdo o servidor identifica como HTML, qualquer que seja a extensão do nome. |
| PDF legível | PDF que o leitor de PDF do módulo consegue ler. O PDF protegido ou fora do padrão não é legível. |
| Nível de verificação XSS | Configuração do SEI que define o filtro de conteúdo: A (avançado), B (básico) ou N (nenhum). |
| Intimação pendente de cumprimento | Intimação eletrônica dirigida ao usuário externo com a situação Pendente ou sem situação gravada. As situações Cumprida por Decurso do Prazo Tácito, Cumprida por Consulta Direta, Respondida e Pendente de Resposta com Prazo Externo Vencido contam como cumpridas. |
| Conteúdo não permitido | Conteúdo que o filtro XSS do SEI acusa no nível de verificação configurado, conforme a RT-PET-001 e a RT-PET-003, e, no PDF legível, também o conteúdo ativo da RT-PET-004. |
| Acesso Externo Integral | Tipo de Acesso Externo da intimação que disponibiliza ao destinatário cada protocolo do processo, qualquer que seja o nível de acesso, inclusive os protocolos adicionados depois. |
| Acesso Externo Parcial | Tipo de Acesso Externo da intimação que disponibiliza ao destinatário só o Documento Principal, os anexos da intimação e os protocolos indicados na geração. |

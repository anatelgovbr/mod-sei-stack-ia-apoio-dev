# Mapeamento das Integrações

Configuração, pelo administrador do SEI, do serviço que consulta a Receita Federal para a Vinculação de Responsável Legal (CNPJ) e para a suspensão automática de usuários externos (CPF), com o Tipo de Integração SOAP ou REST e o mapeamento entre os campos do SEI e os do serviço.

Fora do escopo: o uso da consulta na Vinculação e no agendamento ([Vinculações e Procurações Eletrônicas](vinculacoes-e-procuracoes-eletronicas.md) e [Suspensão automática de vínculos](suspensao-automatica-de-vinculos.md)); o funcionamento do cliente de cada tipo ([requisitos-tecnicos.md](../requisitos-tecnicos.md), RT-PET-037 e RT-PET-038).

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Cadastrar e alterar

### RF-PET-055: Escolher o Tipo de Integração e mapear pelo documento do serviço

Quando o administrador escolhe o Tipo de Integração e valida o endereço, o sistema deve listar as operações e os campos do serviço pelo WSDL, no SOAP, ou pelo documento OpenAPI 2.0 ou 3.x, no REST, e exigir no mapeamento de entrada e de saída os mesmos campos obrigatórios nos dois tipos. A cada clique em Validar, a tela deve limpar a grade de Headers, a operação e os campos de destino do mapeamento, sem voltar a selecionar o que estava gravado, e manter o Endereço de Execução e o Método de Autenticação.

- Verificação: teste automatizado - `tests/unit/sei/web/modulos/peticionamento/int/MdPetIntegracaoINTTest.php` (descoberta SOAP e REST, sugestão do endereço de execução e local de cada campo de entrada), `rn/MdPetIntegOpenApiRNTest.php` (leitura do documento OpenAPI), `rn/MdPetIntegracaoRNTest.php` (obrigatórios do REST na gravação) e e2e `tests/e2e/sei/web/modulos/peticionamento/test_mapeamento_integracoes_validar_e_token.py` (limpeza no Validar).
- Cenário: RF-PET-055.C1 integração REST da consulta de CNPJ
  - Dado o documento OpenAPI do serviço publicado
  - Quando o administrador escolhe REST, valida o endereço do documento e escolhe a operação
  - Então a tela lista as operações como método e caminho, sugere o endereço de execução declarado no documento e oferece os campos de entrada e de saída da operação
- Cenário: RF-PET-055.C2 integração SOAP existente
  - Dado uma integração SOAP gravada antes do Tipo de Integração
  - Quando o administrador abre a alteração e salva
  - Então a tela mostra SOAP, o mesmo endereço, a mesma operação e o mesmo mapeamento, e a gravação mantém esses valores
- Cenário: RF-PET-055.C3 novo Validar na alteração
  - Dado uma integração REST com headers e mapeamento preenchidos na tela
  - Quando o administrador clica em Validar
  - Então a grade de Headers, a operação e os campos de destino ficam vazios, os blocos de mapeamento ficam ocultos até a escolha da operação, e o Endereço de Execução e o Método de Autenticação continuam como estavam

### RF-PET-056: Gravar o local dos campos e os headers fixos do REST

Quando o administrador salva uma integração REST, o sistema deve gravar o endereço do documento OpenAPI, o endereço de execução, o método e o caminho da operação, o local de cada campo de entrada na chamada, o Método de Autenticação ("Sem Autenticação", "Header Authentication by Token" ou "Body Authentication by Token") e os headers informados na grade, com Atributo, Conteúdo e Dado Restrito. O header de credencial (Authorization, Proxy-Authorization ou Cookie) só é aceito marcado como Dado Restrito, o método "Header Authentication by Token" exige ao menos um header marcado como Dado Restrito, e o Conteúdo do Dado Restrito gravado aparece como `*****` na tela; salvar com `*****` mantém o valor gravado. No método "Body Authentication by Token", a tabela de dados de entrada mostra a linha "Authorization", abaixo da linha do cache, e a gravação exige operação que envia corpo (POST, PUT ou PATCH), o campo do serviço que recebe o token e o conteúdo do token, com até 100 caracteres; o conteúdo gravado aparece como `*****`, e salvar com `*****` mantém o valor gravado (ADR-PET-013). Nos outros métodos e no SOAP, a linha fica oculta e não é gravada.

- Verificação: teste automatizado - `tests/unit/sei/web/modulos/peticionamento/rn/MdPetIntegracaoRNTest.php` (local e headers gravados, header de credencial sem Dado Restrito, atributo fora do formato, máscara sem valor gravado e método por header sem Dado Restrito recusados, máscara mantendo o valor na alteração, endereços validados pelo tipo, token do corpo gravado, recusado e mantido, linha Authorization ignorada no SOAP e nos outros métodos), `int/MdPetIntegracaoINTTest.php` (dados do REST, Método de Autenticação e token do corpo levados às colunas próprias e ao DTO, opções do método e headers exibidos na grade, com a máscara no Dado Restrito) e e2e `tests/e2e/sei/web/modulos/peticionamento/test_mapeamento_integracoes_validar_e_token.py` (linha Authorization só no token no corpo e exigida ao salvar).
- Cenário: RF-PET-056.C1 header de credencial sem Dado Restrito
  - Dado uma integração REST com o mapeamento completo
  - Quando o administrador inclui o header Authorization na grade sem marcar Dado Restrito e salva
  - Então o sistema recusa a gravação com a mensagem de que o header leva credencial e só é aceito marcado como Dado Restrito
- Cenário: RF-PET-056.C2 Dado Restrito mantido na alteração
  - Dado uma integração REST com o header Authorization gravado como Dado Restrito
  - Quando o administrador abre a alteração, vê `*****` no Conteúdo e salva sem alterar o header
  - Então o sistema mantém o valor gravado do header
- Cenário: RF-PET-056.C3 método por header sem Dado Restrito
  - Dado uma integração REST com o Método de Autenticação "Header Authentication by Token"
  - Quando o administrador salva sem nenhum header marcado como Dado Restrito
  - Então o sistema recusa a gravação com a mensagem de que o método exige ao menos um header marcado como Dado Restrito
- Cenário: RF-PET-056.C4 token no corpo mantido na alteração
  - Dado uma integração REST com o Método de Autenticação "Body Authentication by Token" e o token gravado
  - Quando o administrador abre a alteração, vê `*****` no conteúdo da linha Authorization e salva sem alterá-lo
  - Então o sistema mantém o token gravado
- Cenário: RF-PET-056.C5 token no corpo em operação GET
  - Dado uma integração REST com uma operação GET escolhida
  - Quando o administrador escolhe "Body Authentication by Token", preenche a linha Authorization e salva
  - Então o sistema recusa a gravação com a mensagem de que o método exige operação que envia corpo

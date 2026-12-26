# Regras de negócio: Peticionamento e Intimação Eletrônicos (PET)

Regras do módulo, agrupadas por assunto.

## Suspensão automática de vínculos

### RN-PET-001: CPF ou CNPJ excepcionado fica fora da suspensão automática

O CPF ou CNPJ que está na lista de exceções de suspensão automática não passa pela consulta cadastral nem pela suspensão automática que os agendamentos fazem.

### RN-PET-002: A exceção vale para o documento

A exceção alcança cada contato que tem o mesmo CPF ou CNPJ, enquanto pelo menos um contato com esse documento estiver na lista de exceções.

### RN-PET-003: Contato elegível para a lista de exceções

Só é elegível para a lista de exceções o contato principal de uma vinculação, ativo ou desativado, e, quando o documento é CPF, o contato também precisa ser do tipo de contato dos usuários externos do órgão do sistema.

### RN-PET-004: Situação cadastral que suspende os vínculos da pessoa jurídica

Quando a situação cadastral do CNPJ na Receita Federal está entre os códigos de suspensão automática da integração de consulta de CNPJ, todos os vínculos ativos da pessoa jurídica, de responsável legal e de procuração, são suspensos.

### RN-PET-005: Responsável legal divergente da Receita Federal

Quando a situação cadastral do CNPJ não é de suspensão e o CPF do responsável pela pessoa jurídica na Receita Federal difere do CPF do responsável legal ativo da vinculação, só esse responsável legal é suspenso, sem as procurações. Sem o CPF do responsável no retorno da Receita Federal, nada é suspenso.

## Desativação de unidades

### RN-PET-006: Intimações em curso impedem a desativação da unidade no SEI

O módulo impede a desativação da unidade que expediu a intimação enquanto algum destinatário ativo ainda não a tiver cumprido ou puder apresentar uma resposta obrigatória ou facultativa de um tipo disponível que ainda não tenha respondido. A resposta de um destinatário não encerra a pendência de outro nem a de outro tipo de resposta.

O prazo inclui o dia do vencimento. A prorrogação substitui o prazo original. Sem data limite nem prorrogação, a resposta pendente continua a impedir a desativação. Na desativação em lote, a pendência de uma unidade impede a operação inteira e o aviso identifica apenas as unidades com pendências.

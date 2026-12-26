# Requisitos técnicos: SEI IA (IA)

## RT-IA-001: Manter as gravações do Assistente IA fora da auditoria

O módulo deve manter cada gravação do Assistente IA fora da trilha de auditoria do SIP (RN-IA-001).

- Categoria: Rastreabilidade.
- Critério de aceitação: o recurso de uso do Assistente IA fica fora da regra de auditoria do SIP no script de atualização do módulo, e uma interação com o Assistente IA não gera registro na auditoria do SEI (leitura do código e teste manual).
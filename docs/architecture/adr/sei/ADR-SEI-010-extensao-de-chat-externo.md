# ADR-SEI-010: Extensão de chat externo

- Status: proposta
- Data: 2026-11-11
- Proprietário: Equipe SEI
- Participantes afetados: mantenedores do core, equipes de módulos e homologação
- Escopo: contrato de apresentação do Acesso Externo autenticado; nenhum ID de requisitos ancorados afetado
- Substitui: nenhuma
- Substituída por: nenhuma

## Contexto

O SEI oferece um ponto de extensão de chat na interface interna. Os módulos precisam de um contrato próprio para apresentar um botão no Acesso Externo após o login, pois a sessão, o público e as páginas que podem executar a integração são diferentes.

## Critérios da decisão

- A disponibilidade do ponto de extensão depende da sessão autenticada de Usuário Externo e do tipo de página.
- A instalação funciona sem módulos que implementem o ponto de extensão.
- Os módulos podem usar o mesmo ponto nas telas do core e nas telas principais que eles próprios fornecem.

## Alternativas consideradas e tradeoffs

### Reutilizar o ponto de extensão interno

Evita acrescentar um método à API, mas passaria a executar no Acesso Externo implementações que pressupõem uma sessão interna.

### Expor um ponto de extensão próprio na montagem externa

Acrescenta um método opcional à API e mantém o contrato interno. Uma chamada na montagem externa atende às telas principais do core e dos módulos sem duplicação por ação.

## Decisão e justificativa

Oferecer um ponto de extensão independente e opcional na apresentação externa autenticada. O core decide quando pode chamar o ponto de extensão, e o módulo decide se fornece o botão e como o apresenta.

## Consequências

### Favoráveis

- Módulos existentes herdam o comportamento sem botão e mantêm o contrato interno.
- Um módulo pode adotar a extensão externa sem depender de um módulo de IA específico.

### Desfavoráveis

- O módulo que adotar a extensão passa a depender de uma versão do SEI que ofereça o método e é responsável por compor seu botão com os controles da tela.

## Verificação

Validar as telas principais com e sem um módulo implementador e comprovar a ausência de chamada fora do Acesso Externo autenticado. O procedimento consta na proposta técnica para o TRF4 (`docs/architecture/proposta-trf4-chat-ia-externo.md`).

## Gatilhos de revisão

- Mudança no conjunto de telas elegíveis ou na responsabilidade pela composição dos controles da interface.

## Referências

- Proposta técnica para o TRF4: `docs/architecture/proposta-trf4-chat-ia-externo.md`.

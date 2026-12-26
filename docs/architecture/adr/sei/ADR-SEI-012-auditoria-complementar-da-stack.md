# ADR-SEI-012: Auditoria complementar da stack

- Status: aceita
- Data: 2026-12-12
- Proprietário: Equipe SEI
- Participantes afetados: desenvolvimento de módulos, revisão técnica, infraestrutura e mantenedores da stack de IA
- Escopo: revisão técnica, evidências de segurança e apresentação do resultado, sem alteração de requisitos ancorados de módulos
- Substitui: nenhuma
- Substituída por: nenhuma

## Contexto

Uma alteração em uma dependência pode mudar as garantias de uma ação mesmo quando o controlador permanece idêntico. A equipe quer uma segunda leitura dessas garantias sem perder a cobertura dos procedimentos OWASP, a autorização por porta de entrada tratada na ADR-SEI-011 e o parecer único do SEI. A integração de um método externo afeta a distribuição da stack, o acesso ao código e a interpretação das evidências.

## Critérios da decisão

- Reproduzir o alvo e a base da revisão e preservar controles e exceções locais.
- Distinguir lacunas de cobertura, bloqueios de controle e vulnerabilidades comprovadas.
- Controlar custos, permissões e divulgação de dados. Manter o mesmo parecer em todas as saídas.

## Alternativas consideradas e tradeoffs

### Manter apenas os controles atuais

Evita outra dependência, mas deixa de comparar as garantias da mudança com um método complementar.

### Transferir o parecer ao auditor externo

Reduz o trabalho de conciliação, mas perde a autoridade dos critérios de autorização do SEI e vincula a rotina a recursos de execução específicos.

### Integrar evidências à revisão existente

Exige manter e homologar o adaptador e a versão de origem. Preserva a decisão local, permite comparação controlada e separa as modalidades que dependem de isolamento e orçamento.

## Decisão e justificativa

A equipe adota a terceira alternativa. A skill `sei-revisao-tecnica` conserva o inventário, a segunda passada, a decisão e o relatório. Na etapa de Segurança, a contribuição da Cloudflare complementa o OWASP sob a mesma base. Durante a homologação, a comparação ocorre em paralelo e preserva o parecer vigente. A equipe decide a promoção após avaliar o piloto. Cada execução autônoma depende de autorização própria e isolamento comprovado. A formatação usa somente o resultado validado.

## Consequências

### Favoráveis

- O revisor pode confrontar evidências das três fontes e manter um identificador por desvio e arquivo.
- A equipe pode suspender a integração sem interromper os controles existentes.

### Desfavoráveis

- A equipe assume a verificação da origem e da compatibilidade dos ambientes, a gestão dos arquivos privados e a reconciliação das evidências.

## Verificação

Os mantenedores registram na documentação da stack a matriz de homologação, as limitações por ambiente e a comparação com a revisão anterior. Os testes devem provar integridade, preservação de escopo, identidade de saídas e reversão. A aceitação desta decisão não libera a execução autônoma nem substitui a homologação.

## Gatilhos de revisão

- Mudança da autoridade do parecer, do isolamento, da política de envio de dados ou da forma de distribuição da origem.

## Referências

- Plano de implementação da skill `cloudflare-security-audit`, versão 2 de 12 de dezembro de 2026, seções 2 a 9.
- [ADR-SEI-011 sobre autorização de controladores](ADR-SEI-011-autorizacao-controladores-integracao.md), em proposta na data desta decisão.
- [Revisão da Cloudflare aprovada para a integração](https://github.com/cloudflare/security-audit-skill/tree/b76cf16b6b6b9d386f37ca15dbc8b4d292c9a7f6).

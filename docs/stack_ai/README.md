# Stack de IA Apoiando Desenvolvimento

Repositório de apoio com a stack de IA usada no desenvolvimento de módulos SEI.

Aqui ficam concentrados os artefatos que dão suporte ao uso de agentes, prompts, skills e fluxo SDD com SpecKit. Este repositório não contém o código-fonte da aplicação SEI, módulos da aplicação nem scripts de release da aplicação; ele existe como skeleton da camada de IA.

---

## Sumário

- [Para quem é este documento](#para-quem-é-este-documento)
- [Stack de IA](#stack-de-ia)
  - [Introdução](#introdução)
  - [Filosofia e origem da stack](#filosofia-e-origem-da-stack)
  - [O que são modelos de IA](#o-que-são-modelos-de-ia)
  - [O que são agentes de IA](#o-que-são-agentes-de-ia)
    - [Skills Disponíveis](#skills-disponíveis)
  - [O que é SDD](#o-que-é-sdd)
  - [Ferramentas de IA suportadas](#ferramentas-de-ia-suportadas)
  - [O que é o SpecKit](#o-que-é-o-speckit)
    - [Quando usar o SpecKit](#quando-usar-o-speckit)
    - [Fases do SpecKit](#fases-do-speckit)
    - [Como invocar as fases](#como-invocar-as-fases)
    - [Como cada ferramenta encontra as fases](#como-cada-ferramenta-encontra-as-fases)
    - [Onde ficam os documentos gerados](#onde-ficam-os-documentos-gerados)
  - [Estrutura da stack](#estrutura-da-stack)
  - [Como começar com a stack de IA](#como-começar-com-a-stack-de-ia)
- [Atualizações da stack](#atualizações-da-stack)
- [Referências](#referências)

---

## Para quem é este documento

Este README é para quem precisa usar, adaptar ou manter este skeleton da stack de IA. Ele explica como os agentes, prompts, skills e o fluxo SDD com SpecKit estão organizados neste repositório.

O foco é exclusivamente a camada de IA. Qualquer menção a módulos SEI aparece apenas como contexto de uso das skills, não como documentação da aplicação SEI.

---

## Stack de IA

### Introdução

Esta é a camada de inteligência artificial do repositório. Mesmo que você nunca tenha trabalhado com IA antes, a leitura a seguir mostra o que existe, como está organizado e como você pode começar a usar.

Exemplos práticos do que você pode pedir ao assistente:

- *"Analise este diretório e me diga quais são os pontos de risco de segurança."*
- *"Crie um plano de implementação para adicionar um novo campo no formulário X."*
- *"Revise o código que acabei de escrever e verifique se segue os padrões do projeto."*

Prompts prontos para adaptar e enviar estão em [`prompts-exemplo.md`](prompts-exemplo.md).

---

### Filosofia e origem da stack

A stack foi construída sobre um padrão aberto adotado por comunidades de desenvolvimento ao redor do mundo: o [AGENTS.md](https://agents.md). Esse padrão, hoje mantido pela Agentic AI Foundation sob a Linux Foundation e presente em mais de 60 mil projetos de código aberto (projetos cujo código-fonte é público e pode ser inspecionado por qualquer pessoa), propõe uma separação clara entre o que é escrito para humanos e o que é escrito para agentes de IA:

- **README.md**: para humanos (visão geral, contexto, como começar)
- **AGENTS.md**: para agentes (regras de codificação, restrições, padrões do projeto)

Ao seguir esse padrão, a stack se torna **agnóstica de ferramenta**: qualquer assistente de IA que respeite o `AGENTS.md` consegue trabalhar no repositório sem configuração adicional. O projeto não fica preso a uma ferramenta específica, e o contexto viaja junto com o código.

Ferramentas como GitHub Copilot, OpenCode e outras da comunidade já seguem esse padrão nativamente. Isso significa que o investimento feito na stack funciona independentemente de qual ferramenta cada pessoa escolher usar.

> **Origem da convenção:** o `AGENTS.md` é estruturado com base na convenção publicada em [agents.md](https://agents.md). O padrão não possui versionamento formal; a referência de atualização é o próprio site.

O arquivo `CLAUDE.md` existe apenas como ponteiro de compatibilidade para o `AGENTS.md`.

---

### O que são modelos de IA

Um **modelo de IA** é o "cérebro" por trás do assistente: o sistema que entende o que você escreve e gera respostas. Modelos conhecidos incluem Claude, GPT e outros modelos compatíveis com ferramentas de desenvolvimento.

Os modelos são acessados por meio de ferramentas já integradas ao fluxo de trabalho. Você não precisa acessar o modelo diretamente; a ferramenta faz isso por você.

| Ferramenta | Modelo / Provedor |
|---|---|
| GitHub Copilot | GPT ou Claude, dependendo do plano da conta |
| OpenCode | Configurável, compatível com múltiplos modelos |
| Claude Code | Modelo Claude (Anthropic) |

Os modelos evoluem com frequência. O que importa para o uso do dia a dia é a **ferramenta**; o modelo é apenas o motor por baixo.

---

### O que são agentes de IA

Um **agente de IA** é um assistente configurado para operar com um conjunto específico de instruções, contexto e regras. Diferente de um modelo genérico que você acessa pelo navegador, um agente:

- Conhece o projeto em que está trabalhando
- Segue **guardrails** (regras que definem o que ele pode e não pode fazer, como quais arquivos pode modificar e quais padrões de código deve seguir)
- Segue um fluxo estruturado em vez de responder de forma livre

Os agentes são configurados na pasta `.agents/` e integrados às ferramentas via `.github/` (Copilot), `.opencode/` (OpenCode) e `.claude/` (Claude Code). Eles não são programas independentes; são instruções que ensinam a ferramenta de IA a agir como especialista no contexto deste projeto.

**Na prática:** quando você abre o repositório no VS Code (editor de código da Microsoft) com o Copilot e pede *"revise este código segundo os padrões do projeto"*, o agente carrega automaticamente as regras do `AGENTS.md`, os guardrails de segurança e os padrões de codificação, e entrega uma revisão contextualizada, não genérica.

#### Skills Disponíveis

Cada pasta de primeiro nível em `.agents/skills/` corresponde a uma skill da tabela. Consulte `THIRD_PARTY_NOTICES.md` na raiz para identificar as skills de terceiros, suas origens e licenças.

**Explícito por nome** significa que, no uso avulso, você deve citar a skill no pedido. Mencionar o formato do arquivo ou o tipo de tarefa é insuficiente. Outra skill pode chamá-la expressamente como parte de um procedimento, sem que você precise repetir o nome. Por exemplo, `grill-me` chama `grilling`, e `sei-revisao-tecnica` chama `pdf` para validar PDF e `web-artifacts-builder` para consultar as diretrizes visuais do HTML executivo local quando você pede esses formatos.

| Skill | Use para | Acionamento |
|---|---|---|
| `caveman` | Encurtar respostas e preservar os detalhes técnicos. | Explícito por nome |
| `cloudflare-security-audit` | Comparar evidências de segurança durante a homologação. | Por nome ou na etapa 7 da revisão com Segurança no escopo |
| `configuracao-de-testes-unitarios` | Diagnosticar o ambiente e planejar testes unitários e cobertura. | Ao planejar a configuração de testes |
| `dicionario-dados-db-scan-codebase-docs` | Criar, atualizar ou verificar dicionários de dados e históricos de alterações. | A pedido, ao identificar lacuna no dicionário ou em release com DDL (R7) |
| `docx` | Criar, ler e revisar documentos e modelos do Word. | Explícito por nome |
| `frontend-design` | Definir a direção visual, a tipografia e a hierarquia de interfaces. | Explícito por nome |
| `gauntlet-loop-forge` | Criar ou revisar um prompt de execução com critérios de aceite e revisão independente. | Ao preparar um Gauntlet Loop |
| `grill-me` | Iniciar uma entrevista sobre um plano ou decisão por meio de `grilling`. | Explícito por nome |
| `grilling` | Examinar premissas e decisões em rodadas de perguntas com recomendações. | Explícito por nome |
| `impeccable` | Projetar e revisar interfaces, usabilidade, acessibilidade e apresentação visual. | Explícito por nome |
| `manual-creator-scan-codebase` | Criar, atualizar ou verificar manuais em Markdown a partir do código. | Ao trabalhar com manuais ou seus adaptadores |
| `napkin` | Manter o registro local de orientações operacionais do desenvolvedor. | Automático em toda sessão |
| `owasp-playbook` | Revisar segurança com os 16 procedimentos do OWASP Secure Agent Playbook. | Por pedido explícito de segurança ou chamada de outra skill |
| `pdf` | Ler, extrair, combinar, preencher ou gerar arquivos PDF. | Explícito por nome |
| `sei-direcionador-integracao` | Procurar nos catálogos de Classes API, Eventos e Operações do manual de Módulos o contrato oficial do SEI e dar o veredito "Reuso do core". Não implementa. | Antes de criar código que lê ou altera dado do core ou reage a ação ou tela do core, na dúvida entre API, evento e operação ou ao conferir o reuso do core |
| `sei-gerador-crud` | Gerar as telas e camadas de uma entidade a partir de um contrato. | Somente por escolha explícita do gerador |
| `sei-gerador-scripts-release` | Preparar scripts de instalação e atualização do SEI. | Quando a entrega afetar a versão do lado SEI |
| `sei-guardrails-modulo` | Verificar limites do módulo, dependências do núcleo e padrões de implementação. | Ao criar módulos, implementar CRUD manual ou avaliar dependências, interfaces e novos padrões |
| `sei-menu-pagina` | Criar ou ajustar páginas, ações e menus internos. | Ao alterar página PHP, ação ou menu interno |
| `sei-mod-api-classes` | Identificar classes e contratos de entrada e saída da API. | Ao consultar contratos da API |
| `sei-mod-api-eventos` | Interceptar eventos e estender comportamentos do SEI. | Ao implementar eventos ou menus externos |
| `sei-mod-api-operacoes` | Executar operações oficiais da API por meio de `SeiRN`. | Ao integrar operações da API |
| `sei-report-todos` | Listar pendências marcadas com `TODO:` nos módulos escolhidos. | Por pedido explícito de relatório e indicação dos módulos |
| `sei-revisao-tecnica` | Revisar alterações, arquivos ou módulos e emitir parecer técnico. | Ao solicitar revisão técnica ou de conformidade |
| `sei-tipagem-phpdoc` | Revisar tipos e documentação PHPDoc com compatibilidade de assinaturas. | Por pedido explícito de tipagem ou PHPDoc |
| `sei-validacao-padrao` | Validar código PHP, interação visual, cores e contraste. | Em toda entrega PHP ou alteração visual do SEI |
| `sei-verificacao-banco-dados` | Conferir modelagem, DTO e acesso ao banco de dados. | Ao criar ou alterar uma classe BD, um DTO ou o DDL |
| `sei-verificacao-controladores` | Conferir controladores Ajax e de serviços web. | Ao alterar controladores de integração |
| `sei-verificacao-pagina` | Verificar permissões, links assinados e padrões de tela. | Ao criar ou alterar páginas PHP |
| `sei-verificacao-rn` | Verificar regras de negócio, auditoria e transações. | Ao criar ou alterar uma classe RN |
| `sei-verificacao-tarefa` | Conferir identificadores e cadastro de tarefas de andamento. | Ao cadastrar uma tarefa de andamento |
| `sip-gerador-scripts-release` | Preparar scripts de recursos, perfis, menus e auditoria do SIP. | Quando a entrega afetar a versão do lado SIP |
| `skill-creator` | Criar, ajustar e avaliar skills. | Ao desenvolver ou avaliar uma skill |
| `speckit-analyze` | Conferir a consistência entre especificação, plano e tarefas. | `/speckit-analyze` |
| `speckit-checklist` | Gerar uma lista de verificação da qualidade dos requisitos. | `/speckit-checklist` |
| `speckit-clarify` | Resolver ambiguidades antes do planejamento. | `/speckit-clarify` |
| `speckit-constitution` | Manter a constituição do SpecKit, intencionalmente vazia no SEI. | `/speckit-constitution` |
| `speckit-converge` | Comparar o código com o escopo e registrar tarefas pendentes. | `/speckit-converge` |
| `speckit-implement` | Implementar as tarefas planejadas. | `/speckit-implement` |
| `speckit-plan` | Elaborar o plano técnico da funcionalidade. | `/speckit-plan` |
| `speckit-specify` | Transformar o pedido em especificação estruturada. | `/speckit-specify` |
| `speckit-tasks` | Dividir o plano em tarefas ordenadas por dependência. | `/speckit-tasks` |
| `speckit-taskstoissues` | Converter tarefas em issues no GitHub. | `/speckit-taskstoissues` |
| `web-artifacts-builder` | Criar painéis, simuladores e protótipos em HTML interativo para apoio administrativo e técnico fora do SEI. | Explícito por nome |
| `webapp-testing` | Investigar falhas de interface no E2E isolado do SEI com Playwright e identificar lacunas de cobertura. | Explícito por nome |
| `writing-for-agents` | Redigir instruções, referências e documentos que orientam agentes. | Ao escrever instruções para agentes |

No uso avulso, `web-artifacts-builder` serve ao apoio administrativo e técnico. Por exemplo, peça “Use `web-artifacts-builder` para criar um simulador de cenários com dados fictícios em um HTML independente”. Use uma pasta isolada para o projeto React. Confira o conteúdo incorporado, a abertura local e as interações antes de compartilhar o arquivo. A skill fica fora do Fluxo Direto, do Spec Kit e dos controles técnicos. Na revisão técnica, o pedido de HTML executivo local ativa somente o modelo interativo incorporado. A emissão e a reemissão dispensam Node, instalação de pacotes e acesso à rede.

Consulte os [exemplos de uso de `grill-me` e `caveman`](prompts-exemplo.md#interrogar-um-plano-ou-um-pedido-utilizando-o-grill-me). Para atualizar as cópias de terceiros, siga a [manutenção da stack](manutencao-da-stack.md). Preserve a pasta `upstream/` da `owasp-playbook` sem edições locais. A integração com os controles do SEI fica em `.agents/security/mapa-seguranca-cwe-sei.md`.

Use `sei-revisao-tecnica` diretamente para revisão técnica, security review, compliance, gates ou módulo SEI, inclusive sobre worktree ou diff fornecido. Os aliases históricos são resolvidos textualmente conforme a matriz de roteamento em [`.agents/references/roteamento-de-skills.md`](../../.agents/references/roteamento-de-skills.md).

Cada revisão salva o relatório executivo em Markdown e o JSON correspondente em `specs/relatorios/`. Guarde os dois arquivos juntos. O HTML opcional oferece busca com `Ctrl+K`, filtros por dimensão e severidade, marcadores por revisão, temas claro e escuro e impressão. O último capítulo traz as issues prontas para copiar quando houver achados acionáveis. Consulte os [exemplos de PDF e HTML](prompts-exemplo.md#variações-de-saída-da-revisão-técnica) para solicitar um ou ambos na revisão inicial ou [reemitir uma revisão salva](prompts-exemplo.md#para-uma-revisão-técnica-já-entregue) sem consultar o código novamente.

> **Glossário rápido:** CRUD = conjunto de operações de criar, ler, atualizar e deletar registros. Script de release = arquivo executado na instalação ou atualização do módulo no servidor.

---

### O que é SDD

**[SDD](https://martinfowler.com/articles/exploring-gen-ai/sdd-3-tools.html)** (Specification-Driven Development, ou Desenvolvimento Orientado por Especificação) é uma abordagem de trabalho que coloca a especificação antes da implementação.

A ideia central é simples: antes de escrever código (implementar = traduzir uma necessidade em instruções que o computador executa), você produz uma descrição clara e estruturada do que precisa ser feito, e o agente de IA parte sempre dessa descrição. Isso evita o problema mais comum no uso de IA para código: pedir para implementar algo sem ter definido direito o que é esse "algo". Com SDD, o raciocínio vem antes da implementação.

Neste repositório, o SDD é implementado pelo framework **SpecKit**, descrito na seção [O que é o SpecKit](#o-que-é-o-speckit). O fluxo completo vai de `especificar → clarificar → planejar → decompor → implementar`.

---

### Ferramentas de IA suportadas

O repositório é **agnóstico de ferramenta**: você pode usar qualquer assistente de IA, desde que ele consiga ler o contexto do repositório (especialmente `.agents/skills/` e `AGENTS.md`).

A ferramenta **recomendada** é a extensão do **GitHub Copilot no [VS Code](https://code.visualstudio.com)** (editor de código gratuito da Microsoft), por ser a mais simples de configurar.

| Ferramenta | Como instalar | Arquivos de configuração |
|---|---|---|
| **[GitHub Copilot](https://github.com/features/copilot)** | Instale a extensão "GitHub Copilot" pelo marketplace do VS Code (a loja de extensões do editor, equivalente a uma loja de aplicativos) e faça login com sua conta GitHub | `.github/copilot-instructions.md` e `.vscode/settings.json` |
| **[OpenCode](https://opencode.ai)** | Instale via terminal (a interface de texto do computador onde você digita comandos) com `npm install -g opencode-ai` e configure o modelo desejado | `.opencode/opencode.json` |
| **[Claude Code](https://claude.com/claude-code)** | Instale via terminal com `curl -fsSL https://claude.ai/install.sh \| bash` e faça login com sua conta Claude | `.claude-plugin/marketplace.json` e `.claude/settings.json` |

> **Primeira vez no Claude Code?** As skills aparecem a partir da segunda sessão. A primeira abertura na pasta registra o plugin da stack, e a seguinte já carrega as skills. Se você abriu e não viu nenhuma, feche e abra de novo. Não é preciso rodar nenhum comando.

> **O que é npm?** É o gerenciador de pacotes do Node.js, uma ferramenta de linha de comando usada para instalar softwares de desenvolvimento. Se você nunca usou, peça ajuda a um desenvolvedor da equipe para instalar o OpenCode.

Se você optar por uma ferramenta diferente das listadas acima, confirme antes que ela consegue ler `.agents/skills/` e seguir as instruções do `AGENTS.md`.

---

### O que é o SpecKit

> **Não é necessário instalar o SpecKit.** Toda a estrutura já está presente no repositório. O único requisito é ter uma das ferramentas listadas em [Ferramentas de IA suportadas](#ferramentas-de-ia-suportadas) instalada e configurada.

**SpecKit** é o framework de especificação que estrutura o fluxo SDD no repositório. Ele divide o trabalho em fases sequenciais e produz documentos padronizados (especificação, plano técnico e lista de tarefas) que servem de contexto para a implementação.

O SpecKit é o ponto de partida do SDD por algumas razões práticas: é de fácil adoção para equipes que estão começando a introduzir especificação no fluxo de desenvolvimento, tem integração direta com o GitHub Copilot e conta com uma comunidade ativa que mantém o framework atualizado. Isso reduz o risco de depender de algo que ficará sem suporte.

> **Não substitua os arquivos do SpecKit por conta própria.** Se houver uma nova versão disponível, a atualização deve ser coordenada pela equipe seguindo o processo de [`manutencao-da-stack.md`](manutencao-da-stack.md). Substituir os arquivos sem revisão pode quebrar o fluxo para todas as ferramentas integradas.

> **Versão do template:** a estrutura instalada foi gerada a partir do **Template Version 1.0.3**. Consulte essa versão como referência ao comparar ou atualizar os arquivos em `.specify/`.

#### Quando usar o SpecKit

Use o SpecKit quando a demanda for **maior, nova ou ambígua**, quando você sente que precisa pensar antes de implementar.

Para correções pontuais e pequenas alterações, o fluxo direto (conversa com o agente) é suficiente. Linha de corte prática: se a mudança cabe em uma frase e não cria tela, permissão ou fluxo novos, não precisa de SpecKit.

#### Fases do SpecKit

São 10 fases. Seis formam o fluxo principal, na ordem da tabela.

| Ordem | Fase | Comando | O que faz |
|---|---|---|---|
| 1 | Especificação | `/speckit-specify` | Transforma a descrição em linguagem natural em uma especificação estruturada |
| 2 | Clarificação | `/speckit-clarify` | Levanta dúvidas e ambiguidades antes de planejar |
| 3 | Planejamento | `/speckit-plan` | Produz o plano técnico de implementação |
| 4 | Tarefas | `/speckit-tasks` | Decompõe o plano em tarefas granulares e sequenciadas |
| 5 | Análise | `/speckit-analyze` | Analisa riscos, dependências e impactos |
| 6 | Implementação | `/speckit-implement` | Implementa seguindo o plano e as tarefas definidos nas fases anteriores |

As quatro restantes são auxiliares e entram só quando você precisa delas.

| Fase | Comando | O que faz |
|---|---|---|
| Checklist | `/speckit-checklist` | Gera o checklist de validação dos requisitos da funcionalidade |
| Tarefas para issues | `/speckit-taskstoissues` | Converte as tarefas geradas em issues no GitHub |
| Convergência | `/speckit-converge` | Compara a codebase com a spec, o plano e as tarefas, e acrescenta em `tasks.md` o que ainda falta construir |
| Constituição | `/speckit-constitution` | Mantém o arquivo `.specify/memory/constitution.md`, que é mantido intencionalmente vazio |

O `constitution.md` fica vazio de propósito e não governa o fluxo: as regras do projeto ficam no `AGENTS.md`, que a ferramenta carrega em toda sessão, e o fluxo de cada fase fica na skill da fase, em `.agents/skills/speckit-*/`.

#### Como invocar as fases

| Ferramenta | Como invocar |
|---|---|
| GitHub Copilot (VS Code) | Abra o painel de chat do Copilot (ícone de balão de conversa na barra lateral esquerda), clique no nome do agente atual (geralmente `@GitHub Copilot` ou `@workspace`, acima da caixa de texto) e selecione a skill, como `speckit-specify` |
| OpenCode (terminal) | Digite o comando diretamente, como `/speckit-specify` |
| Claude Code (terminal ou app) | Digite o comando diretamente, como `/speckit-specify` |

O nome do comando sai do diretório da skill, então ele é o mesmo nas três ferramentas, sempre com hífen: `/speckit-specify`, `/speckit-plan`.

#### Como cada ferramenta encontra as fases

O fluxo de cada fase existe uma vez só, em `.agents/skills/speckit-<fase>/SKILL.md`. Nenhuma ferramenta guarda uma cópia.

As três leem `.agents/skills/` direto e encontram as fases lá, lado a lado com as demais skills, sem symlink e sem cópia. Cada uma chega por um caminho de configuração próprio:

| Ferramenta | Caminho de configuração |
|---|---|
| Claude Code | Plugin local `stack-ai`, do marketplace local do repositório, declarado em `.claude-plugin/marketplace.json` e ligado em `.claude/settings.json` |
| GitHub Copilot | Chave `chat.agentSkillsLocations` em `.vscode/settings.json` |
| OpenCode | Chave `skills.paths` em `.opencode/opencode.json` |

Isso funciona porque a descoberta de skill procura um nível abaixo do diretório configurado, no formato `<local>/<nome>/SKILL.md`, e as fases ficam exatamente nesse nível.

Nenhuma das três precisa de arquivo de comando. Se o repositório tiver pastas de comando vazias, como `.claude/commands/`, `.github/prompts/` ou `.opencode/command/`, elas são convenção da ferramenta e não precisam de conteúdo. Não crie arquivo de comando para expor uma fase.

#### Onde ficam os documentos gerados

Os documentos gerados (especificação, plano, tarefas) ficam em `specs/<nome-da-funcionalidade>/`, na sua máquina.

A pasta `specs/` está no `.gitignore`: os documentos ficam somente na sua máquina e nunca são enviados ao repositório compartilhado. Isso é intencional, porque esses arquivos são descartáveis e existem apenas para guiar aquela entrega específica.

Os scripts que as fases executam ficam em `.specify/scripts/`, em duas versões equivalentes: `bash/` para Linux, macOS e WSL, e `powershell/` para Windows. Cada fase escolhe a versão certa conforme o shell da sessão.

---

### Estrutura da stack

```text
.agents/
├── checklists/    # Checklists modulares de validação técnica (BD, DTO, RN, permissões, segurança)
├── memory/        # Contexto operacional reutilizável entre sessões (ex: runbooks e guias rápidos)
├── references/    # Material de referência consultado pelas skills: padrões, roteamento e pontos de verificação
├── security/      # Guias e matrizes de revisão de segurança
└── skills/        # As skills: agentes especializados por domínio ou tipo de tarefa

.claude/
└── settings.json  # Registra o marketplace do repositório e liga o plugin stack-ai

.claude-plugin/
└── marketplace.json  # Plugin local stack-ai; é assim que o Claude Code enxerga as skills

.github/
└── copilot-instructions.md  # Instruções curtas carregadas pelo Copilot

.opencode/
└── opencode.json  # Configuração do OpenCode para o repositório

.specify/
├── integrations/  # Manifestos de integração do SpecKit por ferramenta
├── memory/        # Contém o constitution.md do SpecKit, mantido intencionalmente vazio
├── scripts/       # Scripts chamados pelas skills em tempo de execução (ex: criação de branch)
├── templates/     # Templates de origem do SpecKit, base de comparação para atualizações
└── workflows/     # Registro de workflows do SpecKit

.vscode/
└── settings.json  # Aponta o Copilot para .agents/skills/

docs/stack_ai/     # Esta documentação
docs/architecture/ # Documentação de arquitetura do projeto, com as decisões registradas em adr/
docs/manuais/      # Manuais, uma subpasta por módulo (apoio-plano-trabalho/) e sei/ com o manual de desenvolvimento, dividido por capítulo em sei/manual_md/
docs/requisitos-ancorados/ # Requisitos vigentes de cada módulo: regras de negócio, requisitos funcionais e requisitos técnicos
specs/             # Documentos gerados pelo SpecKit por funcionalidade (somente na sua máquina)
AGENTS.md          # Regras do projeto para agentes de IA (leia antes de contribuir)
CLAUDE.md          # Ponteiro de compatibilidade para AGENTS.md
```

As pastas que começam com ponto são pastas de configuração. Elas não contêm código da aplicação, e sim as instruções e ferramentas que orientam o trabalho dos agentes de IA.

**O que cada pasta de `.agents/` faz na prática:**

- `checklists/`: checklists modulares de validação técnica por camada (BD, DTO, RN, permissões, segurança). Consultados pela skill `sei-revisao-tecnica` e usados manualmente antes do merge.
- `memory/`: guarda contexto operacional reutilizável entre sessões de trabalho. O `runbook.md` dessa pasta é pessoal de cada desenvolvedor e não é versionado.
- `references/`: material base consultado pelas skills: padrões de codificação, roteamento de demandas e pontos de verificação obrigatórios.
- `security/`: guias e matrizes de revisão de segurança do código, consultados pela skill `sei-revisao-tecnica`.
- `skills/`: as skills, uma pasta por skill, cada uma com escopo e instruções próprias.

A pasta `specs/` não vem na instalação: ela é criada na primeira vez que uma fase do SpecKit rodar, e guarda os documentos gerados para cada funcionalidade.

**Arquivos e pastas no `.gitignore`**

Alguns itens existem apenas localmente em cada máquina e estão listados no `.gitignore` para não serem versionados. Eles devem permanecer assim:

| Item | Por que não é versionado |
|---|---|
| `specs/` | Documentos gerados pelo SpecKit para cada funcionalidade; são locais e descartáveis |
| `.agents/memory/runbook.md` | Runbook pessoal de cada desenvolvedor, mantido localmente pela skill `napkin` |
| `.claude/settings.local.json` | Configuração local do Claude Code, diferente em cada máquina |
| `.specify/feature.json`, `.specify/init-options.json` e `.specify/integration.json` | Configuração local do SpecKit, por desenvolvedor e por ferramenta |
| `node_modules/` | Dependências instaladas pelo npm; nunca devem ser salvas no repositório |
| `.env*` | Arquivos de configuração com dados sensíveis como senhas e chaves de acesso |

Antes de remover qualquer item do `.gitignore`, avalie se a remoção é realmente necessária. Na dúvida, mantenha.

---

### Como começar com a stack de IA

**Passo 1: Baixe o repositório.** Faça o clone do repositório (baixe uma cópia local usando Git) e abra a pasta raiz no VS Code.

**Passo 2: Instale uma ferramenta.** A recomendada é a extensão GitHub Copilot no VS Code. Abra o VS Code, clique no ícone de extensões na barra lateral (quatro quadradinhos), pesquise "GitHub Copilot" e clique em instalar. Depois faça login com sua conta GitHub. O Copilot detecta automaticamente os arquivos de configuração do projeto: ao abrir a pasta, ele lê o `AGENTS.md` e as pastas `.github/` e `.agents/`, carregando as regras e os agentes do projeto sem nenhuma ação adicional sua.

**Passo 3: Para uma demanda simples,** abra o chat da ferramenta e descreva o que precisa. Exemplo:

> *"Analise o diretório X sem alterar nada. Quero entender como essa parte funciona."*

**Passo 4: Para uma demanda maior ou ambígua,** use o fluxo SpecKit, começando por `/speckit-specify`. Leia antes a seção [O que é o SpecKit](#o-que-é-o-speckit).

**Passo 5: Consulte os exemplos** em [`prompts-exemplo.md`](prompts-exemplo.md) para ver como formular bons pedidos para diferentes tipos de demanda.

Você **não** precisa instalar o SpecKit nem qualquer componente adicional da stack. Tudo já está configurado no repositório. O único passo é instalar a ferramenta de IA.

---

## Atualizações da stack

A manutenção da stack tem documento próprio: [`manutencao-da-stack.md`](manutencao-da-stack.md). Ele cobre como o SpecKit está organizado, o mapa de atualização, como atualizar o SpecKit, como atualizar a skill `owasp-playbook` e como atualizar os demais arquivos da stack.

Não substitua arquivos da stack por conta própria. A atualização é coordenada pela equipe, em branch dedicada e com Pull Request para revisão.

---

## Referências

**Documentação interna do projeto:**

| Documento | O que contém |
|---|---|
| [`AGENTS.md`](../../AGENTS.md) | Regras centrais do projeto para agentes: o que pode ser feito, padrões de código e regras de decisão |
| [`prompts-exemplo.md`](prompts-exemplo.md) | Prompts prontos para as demandas reais: bug, fluxo SpecKit, ajuste pontual, revisão técnica, teclas de atalho de um módulo, dicionário de dados e modos auxiliares |
| [`manutencao-da-stack.md`](manutencao-da-stack.md) | Manutenção da stack: organização do SpecKit, mapa de atualização e procedimentos de atualização do SpecKit e da skill `owasp-playbook` |
| [`docs/manuais/sei/manual_md/`](../manuais/sei/manual_md/) | Manual oficial de desenvolvimento de módulos SEI |
| [`docs/dicionario_dados/`](../dicionario_dados/) | Dicionário de dados por módulo (uma pasta por módulo: SEI, SIP, Litigioso, ...) |
| [`.agents/references/roteamento-de-skills.md`](../../.agents/references/roteamento-de-skills.md) | Qual skill usar para cada tipo de demanda |
| [`.agents/references/gates-de-implementacao.md`](../../.agents/references/gates-de-implementacao.md) | Pontos de verificação obrigatórios que impedem a implementação de avançar com problemas não resolvidos |
| [`.agents/references/padrao-acessibilidade-cores-sei.md`](../../.agents/references/padrao-acessibilidade-cores-sei.md) | Orientação de contraste e verificação dos esquemas de cores em interfaces SEI |
| [`.agents/references/padrao-interacao-telas-sei.md`](../../.agents/references/padrao-interacao-telas-sei.md) | Foco inicial, botão padrão do Enter, barras de comandos, teclas de atalho e ordenação de grid em telas SEI |

**Ferramentas e padrões externos:**

| Ferramenta / Padrão | Link |
|---|---|
| VS Code | [code.visualstudio.com](https://code.visualstudio.com) |
| GitHub Copilot | [github.com/features/copilot](https://github.com/features/copilot) |
| OpenCode | [opencode.ai](https://opencode.ai) |
| Claude Code | [claude.com/claude-code](https://claude.com/claude-code) |
| Git | [git-scm.com](https://git-scm.com) |
| SpecKit | [github.com/github/spec-kit](https://github.com/github/spec-kit) |
| Padrão AGENTS.md | [agents.md](https://agents.md) |

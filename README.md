# SEI

Este é o repositório de código do SEI na Anatel. Aqui vivem o código-fonte, as configurações de ambiente, os módulos desenvolvidos pela equipe, a stack de inteligência artificial do projeto e o [manual de desenvolvimento de módulos SEI](docs/manuais/sei/manual_md/).

---

## Sumário

- [Para quem é este documento](#para-quem-é-este-documento)
- [O que é o SEI](#o-que-é-o-sei)
- [Stack de IA](#stack-de-ia)
  - [Skills Disponíveis](#skills-disponíveis)
- [Módulos](#módulos)
  - [Introdução](#introdução)
  - [O que é o InfraPHP](#o-que-é-o-infraphp)
  - [Lista de módulos](#lista-de-módulos)
- [Ambiente de Desenvolvimento](#ambiente-de-desenvolvimento)
  - [Introdução](#introdução)
  - [Pré-requisitos](#pré-requisitos)
  - [Estrutura de diretórios](#estrutura-de-diretórios)
  - [Ambiente local](#ambiente-local)
- [Testes](#testes)
  - [Como rodar](#como-rodar)
  - [Opções dos testes unitários](#opções-dos-testes-unitários)
  - [Testes e2e](#testes-e2e)
- [Referências](#referências)

---

## Para quem é este documento

Este repositório é usado por pessoas de perfis variados: desenvolvedores, analistas de sistemas, gestores e outros profissionais que interagem com o SEI ou com a stack de IA do projeto. Este README foi escrito para que qualquer pessoa que entre no projeto pela primeira vez consiga entender o que existe aqui, para que serve e como usar.

Se você é desenvolvedor, encontrará aqui as instruções técnicas de ambiente e os ponteiros para os padrões de codificação do projeto. Se você não é desenvolvedor, a seção [Stack de IA](#stack-de-ia) mostra onde está a documentação da camada de inteligência artificial, escrita em linguagem acessível.

---

## O que é o SEI

O **SEI** (Sistema Eletrônico de Informações) é um sistema de gestão de processos e documentos eletrônicos desenvolvido pelo Tribunal Regional Federal da 4ª Região. O TRF4 criou o SEI e o disponibilizou como software público para outros órgãos federais, que podem adaptá-lo às suas necessidades. A Anatel adotou o SEI junto a milhares de outros órgãos públicos brasileiros. É por ele que tramitam (circulam e são processados) os processos administrativos da agência em formato digital.

O **SIP** (Sistema de Permissões) é o painel administrativo do SEI. Enquanto o SEI cuida dos processos e documentos, o SIP cuida de quem pode acessar o quê: gerencia usuários, perfis de acesso e permissões. Na prática, os dois sistemas funcionam juntos; as configurações feitas no SIP refletem diretamente no que cada usuário consegue fazer dentro do SEI.

Neste repositório vivem as **adaptações e módulos** do SEI desenvolvidos pela equipe da Anatel: funcionalidades adicionais, integrações com outros sistemas e configurações específicas da agência.

---

## Stack de IA

Este repositório traz uma camada de inteligência artificial integrada ao código: agentes, skills e o fluxo SDD com SpecKit. Ela funciona com GitHub Copilot, OpenCode e Claude Code, e o contexto do projeto viaja junto com o repositório.

Na revisão técnica com Segurança no escopo, a equipe compara evidências complementares da Cloudflare durante a homologação. A revisão SEI mantém o parecer. Consulte `docs/stack_ai/auditoria-complementar.md` para conhecer a cobertura e as limitações.

Toda a documentação da stack está em [`docs/stack_ai/README.md`](docs/stack_ai/README.md): o que é a stack, o que são agentes e skills, quais ferramentas de IA funcionam aqui, como usar o SpecKit, quais skills existem, prompts prontos e como manter tudo atualizado.

Regras de código, limites de escrita e padrões deste projeto ficam no [`AGENTS.md`](AGENTS.md).

### Skills Disponíveis

Cada pasta de primeiro nível em `.agents/skills/` corresponde a uma skill da tabela. Consulte `THIRD_PARTY_NOTICES.md` na raiz para identificar as skills de terceiros, suas origens e licenças.

**Explícito por nome** significa que, no uso avulso, você deve citar a skill no pedido. Mencionar o formato do arquivo ou o tipo de tarefa é insuficiente. Outra skill pode chamá-la expressamente como parte de um procedimento, sem que você precise repetir o nome. Por exemplo, `grill-me` chama `grilling`, e `sei-revisao-tecnica` chama `pdf` para validar PDF e `frontend-design` e `impeccable` para validar HTML quando você pede esses formatos.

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

---

## Módulos

### Introdução

Os módulos são extensões desenvolvidas pela Anatel que adicionam funcionalidades ao SEI padrão. Cada módulo tem seu próprio ciclo de desenvolvimento, versionamento (controle de histórico de alterações do código) e documentação.

Todos os módulos seguem a mesma estrutura interna definida pelo InfraPHP, o framework PHP do projeto, explicado na seção a seguir.

### O que é o InfraPHP

**InfraPHP** é o framework interno desenvolvido em PHP (linguagem de programação usada para construir o SEI e seus módulos) que estrutura todos os módulos. Um framework é um conjunto de regras e ferramentas que padronizam como o código é organizado, evitando que cada desenvolvedor resolva o mesmo problema de um jeito diferente.

O InfraPHP separa o código em três camadas: páginas, regras de negócio e banco de dados. Os módulos usam quatro tipos de classe:

| Sigla | Tipo | O que faz |
|---|---|---|
| **DTO** | Data Transfer Object | Transporta os dados de uma entidade entre as camadas, como os campos de um formulário |
| **RN** | Regra de Negócio | Contém a lógica da operação: validações, cálculos e coordenação entre os demais componentes |
| **BD** | Banco de Dados | Contém as instruções de leitura e escrita no banco de dados |
| **INT** | Interface | Reúne controles de tela usados por mais de uma página, como listas de seleção |

Quando um agente ou skill menciona "DTO", "RN" ou "BD", está se referindo a esses tipos de classe. O ponto de entrada do módulo no SEI, com menus, ações e eventos, é a classe cujo nome termina em `Integracao`.

### Lista de módulos

| Módulo | Descrição | Documentação / Pasta |
|---|---|---|
| `ia` | Integração com o Servidor de Soluções de IA da Anatel | [README](fontes/sei/src/main/php/sei/web/modulos/ia/README.md) |
| `utilidades` | Distribuição e acompanhamento de carga horária por desempenho | [README](fontes/sei/src/main/php/sei/web/modulos/utilidades/README.md) |
| `apoio-plano-trabalho` (APT) | Associação de documentos modelo aos itens de etapa dos planos de trabalho | [README](fontes/sei/src/main/php/sei/web/modulos/apoio-plano-trabalho/README.md) |
| `controle-de-demandas` | Controle de demandas externas e internas | [README](fontes/sei/src/main/php/sei/web/modulos/relacionamento-institucional/README.md) |
| `litigioso` | Controle de processos litigiosos, sanções e decisões | [README](fontes/sei/src/main/php/sei/web/modulos/litigioso/README.md) |
| `peticionamento` | Peticionamento e intimação eletrônicos para usuários externos | [README](fontes/sei/src/main/php/sei/web/modulos/peticionamento/README.md) |
| `pesquisa` | Pesquisa pública de processos e documentos | [README](fontes/sei/src/main/php/sei/web/modulos/pesquisa/README.md) |
| `correios` | Expedição postal via integração com os Correios | [README](fontes/sei/src/main/php/sei/web/modulos/correios/README.md) |
| `mod-sei-estatisticas` | Coleta e envio de estatísticas ao PEN (Processo Eletrônico Nacional) | [mod-sei-estatisticas/](fontes/sei/src/main/php/sei/web/modulos/mod-sei-estatisticas/) |
| `centraliza-modulos` | Centralização de módulos e cadastro de instalações externas | [centraliza-modulos/](fontes/sei/src/main/php/sei/web/modulos/centraliza-modulos/) |
| `pen` | Envio e recebimento de processos e documentos pelo Tramita GOV.BR | [pen/](fontes/sei/src/main/php/sei/web/modulos/pen/) |
| `cgu/mod-sei-eouv` | Integração SEI/FalaBR para importação de manifestações e recursos | [cgu/mod-sei-eouv/](fontes/sei/src/main/php/sei/web/modulos/cgu/mod-sei-eouv/) |
| `trf4/julgamento` | SEI Julgar, gestão de colegiados e sessões de julgamento | [trf4/julgamento/](fontes/sei/src/main/php/sei/web/modulos/trf4/julgamento/) |

Cada README de módulo contém: requisitos de versão do SEI, procedimentos de instalação, orientações de negócio e instruções de configuração pós-instalação.

O módulo `controle-de-demandas` está armazenado na pasta `relacionamento-institucional/` por compatibilidade com a organização atual do repositório.

---

## Ambiente de Desenvolvimento

> Se você não é desenvolvedor e não precisa rodar o SEI localmente, pode pular esta seção.

### Introdução

O ambiente de desenvolvimento roda em contêineres: ambientes isolados, que funcionam como "mini-computadores" dentro do seu computador, com o SEI, o banco de dados e os serviços de apoio. No Windows, há duas opções, nenhuma com o Docker Desktop: o **Podman**, com interface gráfica parecida com a do Docker Desktop e o código no `C:`, ou o **Docker Engine** dentro do WSL, sem interface gráfica, só pelo terminal, com o código no disco do Linux. Os comandos do projeto usam o `docker` e o `docker compose`, que falam com o motor escolhido. O **Docker Compose** inicia todos os contêineres juntos com um único comando, sem precisar instalar PHP, banco de dados ou outros serviços manualmente.

### Pré-requisitos

| Componente | O que é | Observação |
|---|---|---|
| [Git](https://git-scm.com) | Ferramenta de controle de versão de código | Usado para baixar (clonar) e versionar o repositório |
| [Podman](https://podman.io) ou [Docker Engine](https://docs.docker.com/engine/install/) | Motor que roda os contêineres | Garante que o projeto funcione igual em qualquer máquina. No Windows, escolha uma das duas opções e siga o passo a passo da primeira vez, sem o Docker Desktop: [Opção 1. Podman, com interface gráfica](ops/README.md#opção-1-podman-com-interface-gráfica) ou [Opção 2. WSL com Docker, sem interface gráfica](ops/README.md#opção-2-wsl-com-docker-sem-interface-gráfica) |
| `docker` e `docker compose` | Comandos que os scripts e o `make` usam para falar com o motor | Entram no passo a passo de cada opção, sem o Docker Desktop |
| `make` | Ferramenta que roda os comandos do projeto no Linux e no WSL | Instale com `sudo apt install make`. Com o Podman no Windows, os comandos são scripts `.bat`, e o `make` não é necessário |

### Estrutura de diretórios

```text
SEI/
├── .agents/       # Configurações dos agentes de IA: skills, regras e referências
├── .claude/       # Integração com o Claude Code
├── .github/       # Integração com o GitHub Copilot
├── .opencode/     # Integração com o OpenCode
├── .specify/      # SpecKit: scripts de execução do fluxo SDD (templates usados apenas no setup inicial)
├── docs/          # Documentação técnica: manual de desenvolvimento de módulos SEI, exemplos de uso da IA e dicionários de dados
│   ├── dicionario_dados/  # Dicionário de dados por módulo (sei/, sip/, litigioso/, ...)
│   ├── manuais/           # Manuais, uma subpasta por módulo
│   │   ├── apoio-plano-trabalho/  # Manual de uso do módulo Apoio a Plano de Trabalho
│   │   └── sei/                   # Manual de desenvolvimento de módulos SEI nos formatos de origem
│   │       └── manual_md/         # O mesmo manual dividido por capítulo em Markdown
│   └── stack_ai/          # Documentação da stack de IA
├── fontes/sei/
│   └── src/main/php/
│       ├── sei/   # Código-fonte SEI: páginas, módulos e scripts de atualização
│       ├── sip/   # Código-fonte SIP: scripts de atualização
│       └── infra/ # InfraPHP
├── ops/           # Ambientes Docker locais, um por pasta, e os scripts do dia a dia: iniciar e parar o ambiente do SEI e rodar os testes
│   ├── docker-e2e/            # Testes e2e com Playwright, com SEI e banco próprios
│   ├── docker-qa/             # Testes unitários, análise estática e SonarQube local
│   └── docker-sei-localhost/  # Ambiente do SEI de desenvolvimento (ambiente principal)
├── specs/         # Documentos gerados pelo SpecKit por funcionalidade (somente locais)
├── tests/         # Testes automatizados: unit/ (PHPUnit) e e2e/ (Playwright)
├── AGENTS.md      # Regras do projeto para os agentes de IA (leia antes de contribuir)
└── Makefile       # Comandos make para Linux e WSL; os alvos ficam em ops/Makefile
```

As pastas que começam com ponto (`.agents`, `.claude`, `.github`, `.opencode`, `.specify`) são pastas de configuração. Elas não contêm código do SEI, mas contêm as instruções e ferramentas que orientam o trabalho dos agentes de IA. Cada uma é explicada em detalhes em [`docs/stack_ai/README.md`](docs/stack_ai/README.md).

### Ambiente local

Para subir o ambiente do SEI de desenvolvimento:

- Com o Podman no Windows, rode o `iniciar_ambiente_dev_local.bat`, da pasta `ops`.
- No Linux e no WSL, rode `make iniciar_ambiente_dev_local` na raiz do repositório.

Para desligar o ambiente, rode o `parar_ambiente_dev_local.bat`, da mesma pasta, ou `make parar_ambiente_dev_local`. O banco fica guardado para a próxima vez.

O SonarQube local sobe à parte, pelo `iniciar_ambiente_qa.bat`, da pasta `ops/docker-qa`, ou por `make iniciar_ambiente_qa`, como explica o [`docs/sonarqube_local/README.md`](docs/sonarqube_local/README.md).

Na primeira vez, o comando do ambiente do SEI cria o `.env` do ambiente a partir do modelo e constrói as imagens, o que leva alguns minutos. Depois, os serviços abaixo ficam disponíveis no seu navegador:

> **O que é `localhost`?** É o endereço que o computador usa para se referir a si mesmo. Os links abaixo funcionam apenas no computador onde o Docker está rodando e somente enquanto o ambiente estiver ativo. Eles não abrem em celulares nem em outros computadores da rede.

| Serviço | O que é | Endereço | Credenciais |
|---|---|---|---|
| SEI | O sistema principal | http://localhost:8000/sei | `teste` / `teste` |
| SIP | O painel de permissões | http://localhost:8000/sip | `teste` / `teste` |
| Solr | Motor de busca textual (pesquisa de processos e documentos) | http://localhost:8983/solr | - |
| MailCatcher | Servidor de e-mail local para capturar e-mails enviados durante testes | http://localhost:1080 | - |

Instruções completas:

- [`ops/README.md`](ops/README.md): os três ambientes Docker, a lista dos comandos do Windows e do Linux com o que cada um faz e as duas opções de preparar o Windows na primeira vez **(doc principal)**
- [`ops/docker-sei-localhost/README.md`](ops/docker-sei-localhost/README.md): o guia original do projeto sei-docker, útil para consultar os usuários e as senhas de acesso direto aos bancos. Não siga os passos de subida desse guia: eles usam o `env.env` e o Makefile do projeto original, e não os comandos acima

---

## Testes

> Se você não é desenvolvedor, pode pular esta seção.

O projeto tem três tipos de teste automatizado, na pasta [`tests/`](tests/). Os três rodam em contêineres Docker, sem instalar nada na sua máquina.

| Tipo | Pasta | O que testa | Ferramenta | Precisa do SEI no ar |
|---|---|---|---|---|
| Unitário | [`tests/unit/`](tests/unit/) | Regras dos módulos, sem banco de dados e sem login, e o smoke test, que instancia o integrador de cada módulo para achar erro de sintaxe | PHPUnit 11, no contêiner `qa` | Não, mas o SEI precisa ter subido ao menos uma vez na máquina |
| E2E (end-to-end, de ponta a ponta) | [`tests/e2e/`](tests/e2e/) | Telas do SEI no navegador, como uma pessoa usaria | Playwright e pytest, no serviço `pw` | Não: os testes sobem um SEI próprio, com banco novo a cada rodada |
| Integração | [`tests/integracao/`](tests/integracao/) | Regras dos módulos com banco e servidor de e-mail reais, como o desfazimento depois de uma falha no meio da conclusão | PHPUnit, no serviço `integracao` | Não: os testes usam o SEI do e2e |

### Como rodar

Antes de abrir o MR (merge request), rode os três tipos. Com o Podman no Windows, rode o `executar_testes_unitarios.bat`, o `executar_testes_e2e.bat` e o `executar_testes_integracao.bat`, da pasta `ops`. No Linux e no WSL, rode `make executar_testes_unitarios`, `make executar_testes_e2e` e `make executar_testes_integracao`, na raiz do repositório. Os comandos de teste sobem o que estiver faltando: o de testes unitários sobe só o contêiner `qa`, sem o SonarQube local, e os de testes e2e e de integração sobem antes o SEI do e2e.

O `qa` usa a `ConfiguracaoSEI.php` que o SEI cria na primeira vez que sobe. Por isso, em uma máquina nova, suba o SEI uma vez antes de rodar os testes. Se o `qa` não subir, rode o `iniciar_ambiente_qa.bat`, da pasta `ops/docker-qa`, ou `make iniciar_ambiente_qa`, que mostra o que falta e constrói a imagem do `httpd` quando ela ainda não existe. Todos os comandos, com o que cada um faz: [`ops/README.md`](ops/README.md#comandos).

| Para | Windows, na pasta `ops` | Linux ou WSL, na raiz do repositório |
|---|---|---|
| Rodar os testes unitários | `executar_testes_unitarios.bat` | `make executar_testes_unitarios` |
| Rodar só o smoke test | `executar_testes_unitarios.bat --group smoke` | `make executar_testes_unitarios OPCOES="--group smoke"` |
| Desligar o `qa` e o SonarQube local depois dos testes | `docker-qa\parar_ambiente_qa.bat` | `make parar_ambiente_qa` |

O ambiente dos testes e2e fica na pasta `ops/docker-e2e`, separado do `qa` e do ambiente de desenvolvimento, com um SEI próprio do e2e.

| Para | Windows, na pasta `ops` | Linux ou WSL, na raiz do repositório |
|---|---|---|
| Subir o SEI do e2e e construir as imagens | `docker-e2e\iniciar_ambiente_e2e.bat` | `make iniciar_ambiente_e2e` |
| Rodar os testes, subindo antes o SEI do e2e quando ele está parado, e resetar o banco no fim | `executar_testes_e2e.bat` | `make executar_testes_e2e` |
| Rodar os testes de integração, subindo antes o SEI do e2e quando ele está parado, e resetar o banco no fim | `executar_testes_integracao.bat` | `make executar_testes_integracao` |
| Acompanhar os testes e2e na tela, com o navegador pelo WSLg | Sem `.bat` | `make assistir_testes_e2e OPCOES="-k arquivo_que_some"` |
| Desligar o SEI do e2e e apagar o banco dele depois dos testes | `docker-e2e\parar_ambiente_e2e.bat` | `make parar_ambiente_e2e` |

No Windows, as opções do PHPUnit e do pytest vão no fim do comando; no `make`, vão em `OPCOES="..."`. Na primeira vez, a subida do `qa` constrói a imagem dele, que já traz o PHPUnit, e o `iniciar_ambiente_e2e` baixa a imagem do Playwright, de 3,4 GB, e instala os pacotes Python.

### Opções dos testes unitários

| Para | Opção do PHPUnit |
|---|---|
| Rodar só uma classe ou um teste | `--filter MdAptIntegracaoTest` ou `--filter testCadastrarGravaODocumentoValidado` |
| Ver o nome de cada teste | `--testdox` |
| Rodar só os testes de defeito conhecido, que mostram um defeito real ainda sem correção | `--group defeito-conhecido` |
| Rodar todos, inclusive os de defeito conhecido | `--group default --group smoke --group defeito-conhecido` |
| Medir a cobertura de linhas de todos os módulos, sem as pastas `vendor` | `--coverage-text`, com o Xdebug ligado: `docker compose exec -e XDEBUG_MODE=coverage qa composer test -- --coverage-text`, na pasta `ops/docker-qa`. Leva cerca de 1 minuto |

As regras para escrever teste unitário estão no [`AGENTS.md`](AGENTS.md), na seção "Testes Unitários (PHPUnit)", e em [`.agents/references/padrao-testes-phpunit.md`](.agents/references/padrao-testes-phpunit.md).

### Testes de integração

- Os testes ficam em [`tests/integracao/`](tests/integracao/) e rodam no serviço `integracao` do [`ops/docker-e2e/docker-compose.yml`](ops/docker-e2e/docker-compose.yml), com a imagem do `qa`, o banco do e2e e o servidor de e-mail `smtp`.
- Cada teste roda em um processo próprio, como uma requisição, compara todas as tabelas do banco antes e depois da ação e lê os e-mails que chegaram ao servidor de teste.
- A falha entra por herança, em [`tests/integracao/doubles/`](tests/integracao/doubles/), ou com dado que o core recusa. O módulo não muda para o teste.
- O teste de falha confere a causa, para não passar por outro motivo, e termina com a nova tentativa sem falha, que prova que a operação grava de verdade.

### Testes e2e

- O SEI do e2e usa a [`tests/e2e/sei/config/ConfiguracaoSEI.php`](tests/e2e/sei/config/ConfiguracaoSEI.php), e não a `ConfiguracaoSEI.php` da sua máquina. O módulo testado precisa estar na chave `Modulos` desse arquivo.
- O banco do e2e é novo a cada rodada, com os dados iniciais da imagem do banco e os que o seed grava antes dos testes. O [`tests/e2e/seed.php`](tests/e2e/seed.php) é o ponto de entrada e chama o seed de cada módulo, em [`tests/e2e/seeds/`](tests/e2e/seeds/), na pasta com o mesmo nome da pasta do módulo.
- O seed roda na rede do SEI do e2e, como o `pw`: as RNs que consultam o SIP pelo web service, como as do Controle Litigioso, alcançam o SIP do e2e em `localhost:8000`.
- O teste entra com o usuário `teste`, de senha `teste`, da imagem de desenvolvimento do SEI. Para usar outro usuário, rode o `pw` direto, na pasta `ops/docker-e2e`: `docker compose --env-file ../docker-sei-localhost/.env run --rm -e SEI_USUARIO=... -e SEI_SENHA=... pw`. Nunca use credencial de produção.
- O teste do acesso externo entra com o usuário externo que o seed grava.
- O `make assistir_testes_e2e` abre o navegador na tela do Windows, pelo WSLg, roda devagar, para 6 segundos nos pontos principais e deixa uma janela do MailCatcher aberta, com o e-mail entrando na lista quando o SEI envia. Ele não reseta o banco no fim, e a rodada seguinte recria o banco.
- Os e-mails que o SEI do e2e envia aparecem em [http://localhost:1081](http://localhost:1081) enquanto o e2e está no ar. O reset do fim do `make executar_testes_e2e` apaga os e-mails: para lê-los, rode o `pw` direto, na pasta `ops/docker-e2e`: `docker compose --env-file ../docker-sei-localhost/.env run --rm pw`.
- Cada rodada do `executar_testes_e2e` gasta cerca de 3 minutos a mais que os testes, com o código no disco Linux: o seed roda antes deles, mesmo com os dados já gravados, e o reset do banco roda depois.
- Para repetir um teste sem esperar o seed e o reset, rode o `pw` direto, na pasta `ops/docker-e2e`: `docker compose --env-file ../docker-sei-localhost/.env run --rm --no-deps pw -k login`. O SEI do e2e precisa estar no ar e com o seed já gravado. Como o `executar_testes_e2e` termina com o banco novo, rode antes, uma vez, o mesmo comando sem o `--no-deps`, que roda o seed. Os dados que o teste criar continuam no banco até o próximo `executar_testes_e2e`.
- O login costuma levar cerca de 2 segundos com o código no disco Linux, mas às vezes passa de 10 segundos, e a primeira página pode estourar o limite de 30 segundos do Playwright.
- As opções do pytest vão no fim do comando, ou em `OPCOES` no `make`: `sei/web/modulos/apoio-plano-trabalho` ou `sei/test_login.py` roda só uma pasta ou um arquivo, `-k login` roda só os testes com esse trecho no nome e `--tracing on` grava o passo a passo de todos os testes.
- Na falha, a pasta `tests/e2e/test-results/<nome do teste>/` guarda o retrato da tela (`test-failed-1.png`) e o passo a passo (`trace.zip`). Para ver o passo a passo, abra o [visualizador de traces do Playwright](https://trace.playwright.dev/) e arraste o arquivo, que é lido só na sua máquina. Com o repositório dentro do WSL, o Windows abre essa pasta em `\\wsl.localhost\<distribuição>\<caminho do repositório>\tests\e2e\test-results`.

Para escrever um teste e2e:

1. Crie o arquivo `test_<funcionalidade>.py` em `tests/e2e`, no mesmo caminho do código testado, como `sei/web/modulos/apoio-plano-trabalho/`. O pytest só encontra arquivo e função que começam com `test_`.
2. Comece com `entrar_no_sei(page)` ou, no acesso externo, com `entrar_no_acesso_externo(page)`, as duas de `helpers.login`, e chegue à tela pelo menu. As ações do SEI exigem link assinado, então uma URL montada à mão cai na tela de link inválido.
3. No menu do SEI 5, o grupo é um botão e o item é um link: `page.get_by_role("button", name="Administração")` e depois `page.get_by_role("link", name="Apoio a Plano de Trabalho")`.
4. Verifique com `expect(...)`, que espera o elemento aparecer. O teste só lê o que já existe ou apaga no fim o que criou, porque os testes da mesma rodada dividem o banco do e2e. Quando o módulo não tem tela para apagar o que o teste grava, como o controle do Controle Litigioso, o seed grava um processo para cada teste, e nenhum outro teste usa esse processo; repetir o teste com `--no-deps` exige rodar o seed de novo num banco novo.
5. Rode o teste com o módulo desligado e confira que ele falha pelo motivo certo.

---

## Referências

| Documento | O que contém |
|---|---|
| [`AGENTS.md`](AGENTS.md) | Regras centrais do projeto para agentes: o que pode ser feito, padrões de código e regras de decisão |
| [`docs/stack_ai/README.md`](docs/stack_ai/README.md) | Documentação da stack de IA: conceitos, ferramentas, SpecKit, skills, prompts e manutenção |
| [`docs/manuais/sei/manual_md/`](docs/manuais/sei/manual_md/) | Manual oficial de desenvolvimento de módulos SEI |
| [`docs/dicionario_dados/`](docs/dicionario_dados/) | Dicionário de dados por módulo (uma pasta por módulo: SEI, SIP, Litigioso, ...) |

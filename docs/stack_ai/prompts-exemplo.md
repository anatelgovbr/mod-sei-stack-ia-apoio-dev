# Prompts de Exemplo para Usar no SEI

## Sumário

- [Introdução](#introdução)
- [Pré-requisitos de Automação de Navegador (Playwright e Selenium)](#pré-requisitos-de-automação-de-navegador-playwright-e-selenium)
- [gauntlet-loop-forge](#gauntlet-loop-forge)
- [Correção de Bugs](#correção-de-bugs)
	- [Investigar e corrigir bug](#investigar-e-corrigir-bug)
	- [Investigar e corrigir bug com auxílio do Playwright](#investigar-e-corrigir-bug-com-auxílio-do-playwright)
	- [Investigar e corrigir bug com auxílio do Selenium](#investigar-e-corrigir-bug-com-auxílio-do-selenium)
- [Fluxo Speckit para Funcionalidade Nova](#fluxo-speckit-para-funcionalidade-nova)
	- [Fluxo padrão](#fluxo-padrão)
	- [Fluxo alternativo (com passos opcionais)](#fluxo-alternativo-com-passos-opcionais)
- [Revisão Técnica (inclui Segurança e Vulnerabilidade)](#revisão-técnica-inclui-segurança-e-vulnerabilidade)
	- [Revisão Técnica de alterações](#revisão-técnica-de-alterações)
	- [Revisão Técnica de módulo ou arquivo](#revisão-técnica-de-módulo-ou-arquivo)
	- [Revisão Técnica de Dimensões Específicas](#revisão-técnica-de-dimensões-específicas)
	- [Variações de Saída da Revisão Técnica](#variações-de-saída-da-revisão-técnica)
		- [PDF e HTML na revisão](#pdf-e-html-na-revisão)
		- [Exemplo completo preenchido](#exemplo-completo-preenchido)
		- [Para uma revisão técnica já entregue](#para-uma-revisão-técnica-já-entregue)
	- [Depois da revisão: marcar ou planejar a correção](#depois-da-revisão-marcar-ou-planejar-a-correção)
- [Teclas de Atalho de um Módulo](#teclas-de-atalho-de-um-módulo)
	- [Gerar a HU de correção das teclas de atalho](#gerar-a-hu-de-correção-das-teclas-de-atalho)
	- [Corrigir as teclas de atalho](#corrigir-as-teclas-de-atalho)
- [configuracao-de-testes-unitarios](#configuracao-de-testes-unitarios)
	- [Projeto sem testes](#projeto-sem-testes)
	- [Projeto que já tem testes](#projeto-que-já-tem-testes)
	- [Projeto que roda em Docker](#projeto-que-roda-em-docker)
	- [Projeto sem Docker](#projeto-sem-docker)
	- [Analisar o repositório e planejar os testes unitários](#analisar-o-repositório-e-planejar-os-testes-unitários)
- [manual-creator-scan-codebase](#manual-creator-scan-codebase)
	- [Preparar o adaptador do sistema/módulo](#preparar-o-adaptador-do-sistemamódulo)
	- [Criar um manual de uso](#criar-um-manual-de-uso)
	- [Atualizar um manual de uso](#atualizar-um-manual-de-uso)
	- [Verificar um manual de uso sem escrita](#verificar-um-manual-de-uso-sem-escrita)
- [dicionario-dados-db-scan-codebase-docs](#dicionario-dados-db-scan-codebase-docs)
	- [Criar o adaptador](#criar-o-adaptador)
	- [Criar o dicionário de dados](#criar-o-dicionário-de-dados)
	- [Atualizar o dicionário](#atualizar-o-dicionário)
	- [Revisar a qualidade do dicionário](#revisar-a-qualidade-do-dicionário)
	- [Gerar prints de tela como insumo complementar](#gerar-prints-de-tela-como-insumo-complementar)
- [Modos Auxiliares (Skills Externas de Uso Geral)](#modos-auxiliares-skills-externas-de-uso-geral)
	- [Interrogar um plano ou um pedido utilizando o grill-me](#interrogar-um-plano-ou-um-pedido-utilizando-o-grill-me)
	- [Comprimir a resposta utilizando o caveman](#comprimir-a-resposta-utilizando-o-caveman)

---

## Introdução

Este arquivo reúne exemplos reais de prompts para usar no SEI. Escolha o que corresponde à sua necessidade, preencha os campos indicados e copie o bloco inteiro para a conversa com o agente.

O `AGENTS.md` é carregado em toda sessão deste repositório e concentra as regras do projeto, então os prompts abaixo não repetem o que já está lá. Repita uma orientação do `AGENTS.md` dentro de um prompt só quando quiser reforçar um ponto muito crítico, para reduzir o risco de o agente falhar justamente nesse ponto.

O `AGENTS.md` e as skills definem as regras de execução. Os prompts informam o objetivo, o alvo e as escolhas específicas de cada pedido, como revisar apenas um assunto ou aguardar sua aprovação antes de implementar.

Na revisão técnica, a skill já exige evidências e uma segunda verificação para descartar falsos positivos. Por isso, o prompt não precisa repetir essas etapas nem terminar com uma solicitação genérica de justificativa. Nos pedidos de investigação, os exemplos indicam quais evidências apresentar e como comunicar uma conclusão que ainda não foi confirmada. Fontes: `AGENTS.md`, seções "Guardrails Universais" e "Regras de Decisão"; `sei-revisao-tecnica/SKILL.md`, seção "Segunda passada obrigatória".

Nos blocos para copiar, os campos entre `<` e `>` são informações que você deve preencher. Estes são os campos que aparecem em mais de um prompt:

| Campo | O que preencher | Exemplo |
|---|---|---|
| `<nome do módulo>` | Só o nome do módulo | `peticionamento` |
| `<nome do sistema ou do módulo>` | O nome do módulo, do sistema inteiro ou da base de dados | `peticionamento` |
| `<caminho do módulo ou arquivo>` | A pasta do módulo ou um arquivo dentro dela | `fontes/sei/src/main/php/sei/web/modulos/peticionamento/` |
| `<caminho do arquivo>` | Um arquivo só | `fontes/sei/src/main/php/sei/web/modulos/litigioso/rn/MdLitLancamentoRN.php` |
| `<caminho da pasta ou do arquivo>` | Qualquer pasta ou arquivo, sem depender de módulo | `fontes/sei/src/main/php/sei/web/modulos/peticionamento/` |

Os demais campos aparecem em um prompt só e o próprio texto entre `<` e `>` diz o que preencher. Datas de relatórios, identificadores de achados e nomes de arquivos de saída são gerados pelo agente.

Se um campo disser "se souber", "se houver", "se existir", "se você confirmou" ou "opcional" e você não tiver a informação, apague a linha inteira. Substitua os demais campos antes de enviar e nunca envie um prompt com texto entre `<` e `>` ainda dentro dele. Quando faltar uma informação necessária, descreva o que você sabe; o agente pode investigar ou pedir o dado que falta.

Nenhum prompt precisa ser enviado igual ao template. Os templates servem a mais de um módulo e a mais de um arquivo, e você nem sempre vai ter todo dado disponível na hora. Apague a linha que não se aplica ao seu caso e mande só o que você tem de fato: quanto mais informação e validação você der, mais assertivo o agente tende a ser, mas um prompt enxuto também funciona.

Os exemplos preenchidos mostram como adaptar os modelos. Informe o que observou, o resultado esperado e as evidências disponíveis. Apresente suspeitas como hipóteses, para que o agente possa conferi-las.

Antes de enviar mensagens de erro, capturas de tela ou outros materiais, oculte estes valores reais, independentemente do ambiente:

- senha ou qualquer outra credencial
- dado pessoal (CPF, nome completo, e-mail, endereço)
- segredo (token, chave de API ou credencial na configuração de conexão)

Troque cada valor por um texto genérico, mantendo claro o que está errado. Ambientes de teste e desenvolvimento também podem conter credenciais válidas ou dados reais.

Se a regra de negócio não estiver documentada no repositório, escreva a regra no próprio prompt.

Todo prompt deste arquivo é só o ponto de partida da sessão, não uma interação única: depois do resultado, continue na mesma janela para ajustar, aprofundar ou corrigir o que vier. A revisão técnica salva automaticamente o Markdown e o JSON em `specs/relatorios/`. Para guardar outras entregas, peça um Markdown na pasta local `specs/`.

A última seção do arquivo, "Modos Auxiliares (Skills Externas de Uso Geral)", não tem prompt de demanda. Ela reúne dois modos opcionais que se combinam com qualquer prompt anterior, para comprimir a resposta ou para interrogar um plano ou um pedido antes de implementar.

---

## Pré-requisitos de Automação de Navegador (Playwright e Selenium)

Consulte esta seção antes de usar qualquer prompt deste arquivo que peça Playwright ou Selenium. Os prompts que usam uma dessas ferramentas apontam para cá em vez de repetir o conteúdo.

Use o ambiente de desenvolvimento local do SEI (`README.md`, seção "Ambiente de Desenvolvimento"), salvo quando o prompt permitir um ambiente remoto. Para confirmar o carregamento de um módulo, verifique se ele aparece no menu Infra/Módulos do SEI da instância-alvo. Sem acesso ao menu, registre a verificação como pendente. O array `Modulos` de `ConfiguracaoSEI.php` indica apenas o registro na instância correspondente, não comprova a ativação. Somente se o alvo for local e faltar o registro, o agente pode incluí-lo com sua autorização explícita, sem comitar. Depois, confira o menu novamente.

**Playwright:** o pré-requisito é ter o Playwright configurado, por exemplo com a imagem Docker `mcr.microsoft.com/playwright` na tag que você for usar; os prompts deste arquivo usam a tag `v1.60.0-noble` como ilustração. Confirme que a ferramenta de IA da sua sessão consegue executá-la. Qualquer ajuste de configuração feito só para habilitá-la é local e não deve ser comitado.

**Selenium:** já vem configurado via Docker em `ops/docker-sei-localhost/tests/`, com o container `selenium/standalone-chrome` e um runner pytest. Para rodar a suíte de exemplo (login, criação de processo, logout), use `make test_selenium_basico1` dentro de `ops/docker-sei-localhost/tests/`. Essa suíte serve de referência para você adaptá-la a outros cenários. Essa configuração funciona só em Linux, com o ambiente em localhost.

---

## gauntlet-loop-forge

A skill `gauntlet-loop-forge` monta um prompt com a técnica de loop de verificação a partir do que você tiver: uma ideia, uma especificação ou um prompt que já existe. Ela só escreve o prompt e para: executar é um pedido separado, em uma janela nova.

Para agregar a técnica, acrescente esta linha ao início ou ao fim de qualquer prompt deste arquivo, antes de enviar:

```text
Use a skill `gauntlet-loop-forge` para acrescentar a técnica de loop ao prompt <acima/abaixo>.
```

Antes de acionar o loop, confirme que a tarefa é complexa ou que um erro nela é difícil de reverter. Em tarefa pequena e reversível, o loop custa mais do que resolve.

Onde o loop compensa:

| Demanda | Quando o loop compensa |
|---|---|
| Correção de bug | A correção muda comportamento em fluxo crítico, mexe em transação ou migra dado, e precisa preservar o que já funciona. |
| Pedido inicial e entregáveis do Speckit | O documento de uma fase é insumo de todas as fases seguintes, e o `/speckit-analyze` só roda depois do `/speckit-tasks`. |
| Revisão técnica e de segurança | O código vai para produção, trata dado pessoal ou já causou incidente. |

**Modelo para executar o prompt com loop:** prefira modelos intermediários e mais baratos. Exemplos em 2026: Luna e Terra (GPT), Haiku e Sonnet (Claude). Eles tendem a gastar menos tokens e, com o loop e os critérios bem definidos no prompt, entregam bom resultado. Modelos de topo, como Opus e Fable (Claude) ou Sol e Astra (GPT), tendem a alongar o loop, porque o mecanismo de execução do próprio modelo já repete e reverifica passos por conta própria, e o gasto de tokens cresce muito.

---

## Correção de Bugs

### Investigar e corrigir bug

Use este prompt como ponto de partida para qualquer bug. Quanto mais insumos você informar (print, mensagem de erro, chamado, suspeita de causa), menor a investigação exploratória e mais assertiva a correção.

**Prompt:**

```text
Objetivo: investigar o defeito abaixo e apresentar o plano de correção. Depois do meu OK, implementar a correção.

Defeito: <descreva o defeito em uma frase>.
Local: <caminho do módulo ou arquivo>.

Fora de escopo: refatorar código adjacente, renomear método ou arquivo, alterar comportamento de outras funcionalidades da mesma tela.

Fatos verificados:
- comportamento atual: <descreva o erro com os valores necessários para reproduzi-lo, ocultando segredos e dados pessoais>
- comportamento esperado: <descreva o correto>
- frequência: <sempre reproduz, intermitente, só em certas condições>
- ambiente onde ocorre: <desenvolvimento, homologação, produção>
- perfil ou usuário afetado: <perfil, permissão ou tipo de usuário>
- mensagem de erro: <cole aqui, se existir, com segredo e dado pessoal mascarados>
- print de tela: <anexe o arquivo de imagem, se existir>

Como reproduzir:
1. <passo 1>
2. <passo 2>
3. <passo 3>

Hipóteses: investigue estas pistas no código e informe quais foram confirmadas, refutadas ou permaneceram sem confirmação.
- desde quando ocorre: <sempre ocorreu, ou começou após uma mudança específica, ex.: "não ocorria na versão 5.1 do módulo, passou a ocorrer na 5.2">
- arquivos ou classes suspeitas: <se já tiver uma suspeita, ex.: "deve estar na BD, no método que monta o filtro">
- mudança recente relacionada: <commit, PR ou release que pode ter causado, se souber, ex.: "a mesma atualização que trocou o componente de data">
- relato do usuário: <cole aqui o texto que ele reportou, ex.: "a listagem está trazendo processos de fevereiro mesmo eu filtrando só janeiro">

Critério de aceite:
1. Sucesso: <entrada concreta e resultado esperado após a correção>
2. Validação: <condição limite e comportamento esperado>
3. Regressão: <o que já funciona nessa tela ou fluxo e precisa continuar funcionando>

Impacto: <negócio, segurança, usabilidade, regressão>

Protocolo de execução:
1. Investigue o defeito. Se confirmar a causa, apresente as evidências (arquivo e linha) e o plano de correção; caso contrário, informe o que falta verificar. Aguarde meu OK antes de editar qualquer coisa.
2. Só então implemente e valide.
```

**Exemplo preenchido, filtro de período que ignora o intervalo:** use este padrão de preenchimento para qualquer outro prompt deste arquivo. O exemplo descreve um defeito hipotético em uma tela real do módulo `peticionamento`, para você ver o preenchimento com caminhos verdadeiros.

```text
Objetivo: investigar o defeito abaixo e apresentar o plano de correção. Depois do meu OK, implementar a correção.

Defeito: o filtro de período da listagem de indisponibilidades ignora o intervalo e retorna somente os registros com data exatamente igual à informada.
Local: fontes/sei/src/main/php/sei/web/modulos/peticionamento/md_pet_indisponibilidade_lista.php.

Fora de escopo: refatorar código adjacente, renomear método ou arquivo, alterar comportamento dos demais filtros da tela.

Fatos verificados:
- comportamento atual: com Início 01/01/2026 00:00 e Fim 31/01/2026 23:59, a listagem volta vazia, mesmo havendo indisponibilidades cadastradas dentro desse intervalo
- comportamento esperado: a listagem deve mostrar todas as indisponibilidades do intervalo informado, respeitando início e fim
- frequência: sempre reproduz quando os dois campos de data são preenchidos
- ambiente onde ocorre: homologação
- perfil ou usuário afetado: qualquer perfil com acesso à listagem de indisponibilidades
- mensagem de erro: nenhuma, o filtro só não funciona
- print de tela: enviado junto com esta mensagem

Como reproduzir:
1. Abrir a listagem de indisponibilidades do módulo Peticionamento
2. Preencher Início 01/01/2026 00:00 e Fim 31/01/2026 23:59
3. Clicar em pesquisar

Hipóteses: investigue estas pistas no código e informe quais foram confirmadas, refutadas ou permaneceram sem confirmação.
- desde quando ocorre: sempre ocorreu, ninguém do time lembra do filtro funcionando por intervalo
- arquivos ou classes suspeitas: os campos txtDtInicio e txtDtFim parecem ser aplicados como igualdade no DTO, e não como faixa de datas na BD do módulo
- relato do usuário: "filtrei o mês de janeiro e a tela não trouxe nenhuma indisponibilidade, mas elas aparecem na lista sem filtro"

Critério de aceite:
1. Sucesso: com Início 01/01/2026 00:00 e Fim 31/01/2026 23:59, a listagem mostra as indisponibilidades do intervalo, incluindo a que começa em 01/01/2026 e a que termina em 31/01/2026
2. Validação: com apenas um dos dois campos preenchido, o filtro aplica só o limite informado e não lança erro
3. Regressão: os demais filtros e a ordenação da listagem continuam funcionando isolados e combinados com o filtro de período

Impacto: usabilidade, o usuário conclui que não existe indisponibilidade no período consultado

Protocolo de execução:
1. Investigue o defeito. Se confirmar a causa, apresente as evidências (arquivo e linha) e o plano de correção; caso contrário, informe o que falta verificar. Aguarde meu OK antes de editar qualquer coisa.
2. Só então implemente e valide.
```

### Investigar e corrigir bug com auxílio do Playwright

Para o E2E isolado, use o serviço `pw` de `ops/docker-e2e`. O endereço `localhost:8000` dentro de `pw` leva ao SEI de teste. No host, pode levar ao desenvolvimento. Os exemplos de execução avulsa abaixo usam outro ambiente.

> Use `webapp-testing` para investigar a navegação de Administração até Apoio a Plano de Trabalho. Examine o teste existente, o seed e o trace local. Informe o último passo confirmado, o estado esperado e observado e as lacunas da verificação. Preserve os dados e não altere o código.

Use esta variação quando o bug for difícil de reproduzir só pela descrição, ou quando você quiser confirmação visual do antes e do depois da correção.

Pré-requisito: veja "Pré-requisitos de Automação de Navegador (Playwright e Selenium)", bloco Playwright, no início deste arquivo.

**Prompt:**

```text
Objetivo: investigar o defeito abaixo e apresentar o plano de correção. Depois do meu OK, implementar a correção. Use Playwright para reproduzir o bug e validar a correção visualmente.

Defeito: <descreva o defeito em uma frase>.
Local: <caminho do módulo ou arquivo>.

Fora de escopo: refatorar código adjacente, comitar qualquer ajuste de configuração feito só para habilitar a automação de navegador.

Fatos verificados:
- comportamento atual: <descreva o erro com os valores necessários para reproduzi-lo, ocultando segredos e dados pessoais>
- comportamento esperado: <descreva o correto>
- frequência: <sempre reproduz, intermitente, só em certas condições>
- mensagem de erro: <cole aqui, se existir, com segredo e dado pessoal mascarados>
- print de tela anterior: <anexe o arquivo de imagem, se existir>

Hipóteses: investigue estas pistas no código e informe quais foram confirmadas, refutadas ou permaneceram sem confirmação.
- desde quando ocorre: <sempre ocorreu, ou começou após uma mudança específica, ex.: "não ocorria na versão 5.1 do módulo, passou a ocorrer na 5.2">
- arquivos ou classes suspeitas: <se já tiver uma suspeita, ex.: "deve estar na BD, no método que monta o filtro">
- relato do usuário: <cole aqui o texto que ele reportou, ex.: "a listagem está trazendo processos de fevereiro mesmo eu filtrando só janeiro">

Critério de aceite:
1. Sucesso: <entrada concreta e resultado esperado, verificável na tela>
2. Validação: <condição limite e comportamento esperado>
3. Regressão: <o que já funciona nesse fluxo e precisa continuar funcionando>

Acesso ao ambiente de teste:
- endereço: <URL do ambiente de teste, ex.: http://localhost:8000/sei>
- autenticação: use as credenciais de teste já documentadas no `README.md` (usuário `teste`); se precisar de outro perfil, pare e me peça para configurar a credencial dele em um arquivo local não versionado, sem recebê-la pela conversa

Passos:
1. Use a imagem Docker `mcr.microsoft.com/playwright:v1.60.0-noble` (baixe se ainda não tiver localmente) para abrir a seguinte tela ou fluxo: <tela ou fluxo onde o bug ocorre>. Se a reprodução exigir um estado específico na base (registro, status, permissão), prepare esse estado você mesmo antes de tentar reproduzir o problema.
2. Capture um print do estado com o bug, antes da correção, e salve em <pasta de destino>.
3. Apresente a causa, se confirmada, com evidências (arquivo e linha) e o plano de correção. Se a investigação for inconclusiva, informe o que falta verificar. Aguarde meu OK antes de corrigir.
4. Corrija a causa raiz no local informado acima.
5. Repita a navegação, capture um novo print de cada critério de aceite confirmado e salve os arquivos na mesma pasta.

Referencie os prints de antes e depois como evidência de cada critério de aceite verificado na tela.
```

**Exemplo preenchido, reproduzir o filtro de período com Playwright:**

```text
Objetivo: investigar o defeito abaixo e apresentar o plano de correção. Depois do meu OK, implementar a correção. Use Playwright para reproduzir o bug e validar a correção visualmente.

Defeito: o filtro de período da listagem de indisponibilidades ignora o intervalo e retorna somente os registros com data exatamente igual à informada.
Local: fontes/sei/src/main/php/sei/web/modulos/peticionamento/md_pet_indisponibilidade_lista.php.

Fora de escopo: refatorar código adjacente, comitar qualquer ajuste de configuração feito só para habilitar a automação de navegador.

Fatos verificados:
- comportamento atual: com Início 01/01/2026 00:00 e Fim 31/01/2026 23:59, a listagem volta vazia, mesmo havendo indisponibilidades cadastradas dentro desse intervalo
- comportamento esperado: a listagem deve mostrar todas as indisponibilidades do intervalo informado, respeitando início e fim
- frequência: sempre reproduz quando os dois campos de data são preenchidos

Hipóteses: investigue estas pistas no código e informe quais foram confirmadas, refutadas ou permaneceram sem confirmação.
- desde quando ocorre: sempre ocorreu, ninguém do time lembra do filtro funcionando por intervalo
- arquivos ou classes suspeitas: os campos txtDtInicio e txtDtFim parecem ser aplicados como igualdade no DTO, e não como faixa de datas na BD do módulo
- relato do usuário: "filtrei o mês de janeiro e a tela não trouxe nenhuma indisponibilidade, mas elas aparecem na lista sem filtro"

Critério de aceite:
1. Sucesso: com Início 01/01/2026 00:00 e Fim 31/01/2026 23:59, a listagem mostra as indisponibilidades do intervalo, incluindo a que começa em 01/01/2026 e a que termina em 31/01/2026
2. Validação: com apenas um dos dois campos preenchido, o filtro aplica só o limite informado e não lança erro
3. Regressão: os demais filtros e a ordenação da listagem continuam funcionando isolados e combinados com o filtro de período

Acesso ao ambiente de teste:
- endereço: http://localhost:8000/sei
- autenticação: use as credenciais de teste já documentadas no `README.md` (usuário `teste`); se precisar de outro perfil, pare e me peça para configurar a credencial dele em um arquivo local não versionado, sem recebê-la pela conversa

Passos:
1. Use a imagem Docker `mcr.microsoft.com/playwright:v1.60.0-noble` (baixe se ainda não tiver localmente) para abrir a seguinte tela ou fluxo: Indisponibilidades do SEI, no menu do módulo Peticionamento. Se a reprodução exigir um estado específico na base (registro, status, permissão), prepare esse estado você mesmo antes de tentar reproduzir o problema.
2. Capture um print do estado com o bug, antes da correção, e salve em specs/bug-filtro-indisponibilidade/prints/.
3. Apresente a causa, se confirmada, com evidências (arquivo e linha) e o plano de correção. Se a investigação for inconclusiva, informe o que falta verificar. Aguarde meu OK antes de corrigir.
4. Corrija a causa raiz no local informado acima.
5. Repita a navegação, capture um novo print de cada critério de aceite confirmado e salve os arquivos na mesma pasta.

Referencie os prints de antes e depois como evidência de cada critério de aceite verificado na tela.
```

### Investigar e corrigir bug com auxílio do Selenium

Use esta variação quando quiser reproduzir e validar o bug via Selenium em vez de Playwright. A lógica é a mesma: reproduzir o bug, corrigir e validar visualmente o antes e o depois.

Pré-requisito: veja "Pré-requisitos de Automação de Navegador (Playwright e Selenium)", bloco Selenium, no início deste arquivo.

**Prompt:**

```text
Objetivo: investigar o defeito abaixo e apresentar o plano de correção. Depois do meu OK, implementar a correção. Use Selenium para reproduzir o bug e validar a correção visualmente.

Defeito: <descreva o defeito em uma frase>.
Local: <caminho do módulo ou arquivo>.

Fora de escopo: refatorar código adjacente, comitar qualquer ajuste de configuração feito só para habilitar a automação de navegador, alterar `test_suiteBasics.py` (crie uma cópia adaptada em vez de editar o script de referência).

Fatos verificados:
- comportamento atual: <descreva o erro com os valores necessários para reproduzi-lo, ocultando segredos e dados pessoais>
- comportamento esperado: <descreva o correto>
- frequência: <sempre reproduz, intermitente, só em certas condições>
- mensagem de erro: <cole aqui, se existir, com segredo e dado pessoal mascarados>
- print de tela anterior: <anexe o arquivo de imagem, se existir>

Hipóteses: investigue estas pistas no código e informe quais foram confirmadas, refutadas ou permaneceram sem confirmação.
- desde quando ocorre: <sempre ocorreu, ou começou após uma mudança específica, ex.: "não ocorria na versão 5.1 do módulo, passou a ocorrer na 5.2">
- arquivos ou classes suspeitas: <se já tiver uma suspeita, ex.: "deve estar na BD, no método que monta o filtro">
- relato do usuário: <cole aqui o texto que ele reportou, ex.: "a listagem está trazendo processos de fevereiro mesmo eu filtrando só janeiro">

Critério de aceite:
1. Sucesso: <entrada concreta e resultado esperado, verificável na tela>
2. Validação: <condição limite e comportamento esperado>
3. Regressão: <o que já funciona nesse fluxo e precisa continuar funcionando>

Acesso ao ambiente de teste:
- endereço: <URL do ambiente de teste, ex.: http://localhost:8000/sei>
- autenticação: use as credenciais de teste já documentadas no `README.md` (usuário `teste`); se precisar de outro perfil, pare e me peça para configurar a credencial dele em um arquivo local não versionado, sem recebê-la pela conversa
- driver e navegador: container `selenium/standalone-chrome` já configurado em `ops/docker-sei-localhost/tests/`, com os comandos no `Makefile` dessa mesma pasta

Passos:
1. Copie `ops/docker-sei-localhost/tests/Selenium/PythonExported/test_suiteBasics.py` para um script novo, com nome diferente de `test_suiteBasics-executar.py`, e substitua os marcadores `<<PROTOCOLO>>`, `<<HOST>>` e `<<SENHA>>` pelos valores do ambiente de teste. Adapte-o para reproduzir o bug na seguinte tela ou fluxo: <tela ou fluxo onde o bug ocorre>.
2. Suba o container com o comando `CMDSELENIUMCHROMELOCAL` do `ops/docker-sei-localhost/tests/Makefile` e rode o script novo com o comando `CMDSELENIUMTEST` do mesmo Makefile, trocando o nome do arquivo no `pytest`. Capture um print do estado com o bug, antes da correção, e salve em <pasta de destino>.
3. Apresente a causa, se confirmada, com evidências (arquivo e linha) e o plano de correção. Se a investigação for inconclusiva, informe o que falta verificar. Aguarde meu OK antes de corrigir.
4. Corrija a causa raiz no local informado acima.
5. Repita a navegação, capture um novo print de cada critério de aceite confirmado e salve os arquivos na mesma pasta.

Referencie os prints de antes e depois como evidência de cada critério de aceite verificado na tela.
```

**Exemplo preenchido, reproduzir o filtro de período com Selenium:**

```text
Objetivo: investigar o defeito abaixo e apresentar o plano de correção. Depois do meu OK, implementar a correção. Use Selenium para reproduzir o bug e validar a correção visualmente.

Defeito: o filtro de período da listagem de indisponibilidades ignora o intervalo e retorna somente os registros com data exatamente igual à informada.
Local: fontes/sei/src/main/php/sei/web/modulos/peticionamento/md_pet_indisponibilidade_lista.php.

Fora de escopo: refatorar código adjacente, comitar qualquer ajuste de configuração feito só para habilitar a automação de navegador, alterar `test_suiteBasics.py` (crie uma cópia adaptada em vez de editar o script de referência).

Fatos verificados:
- comportamento atual: com Início 01/01/2026 00:00 e Fim 31/01/2026 23:59, a listagem volta vazia, mesmo havendo indisponibilidades cadastradas dentro desse intervalo
- comportamento esperado: a listagem deve mostrar todas as indisponibilidades do intervalo informado, respeitando início e fim
- frequência: sempre reproduz quando os dois campos de data são preenchidos

Hipóteses: investigue estas pistas no código e informe quais foram confirmadas, refutadas ou permaneceram sem confirmação.
- desde quando ocorre: sempre ocorreu, ninguém do time lembra do filtro funcionando por intervalo
- arquivos ou classes suspeitas: os campos txtDtInicio e txtDtFim parecem ser aplicados como igualdade no DTO, e não como faixa de datas na BD do módulo
- relato do usuário: "filtrei o mês de janeiro e a tela não trouxe nenhuma indisponibilidade, mas elas aparecem na lista sem filtro"

Critério de aceite:
1. Sucesso: com Início 01/01/2026 00:00 e Fim 31/01/2026 23:59, a listagem mostra as indisponibilidades do intervalo, incluindo a que começa em 01/01/2026 e a que termina em 31/01/2026
2. Validação: com apenas um dos dois campos preenchido, o filtro aplica só o limite informado e não lança erro
3. Regressão: os demais filtros e a ordenação da listagem continuam funcionando isolados e combinados com o filtro de período

Acesso ao ambiente de teste:
- endereço: http://localhost:8000/sei
- autenticação: use as credenciais de teste já documentadas no `README.md` (usuário `teste`); se precisar de outro perfil, pare e me peça para configurar a credencial dele em um arquivo local não versionado, sem recebê-la pela conversa
- driver e navegador: container `selenium/standalone-chrome` já configurado em `ops/docker-sei-localhost/tests/`, com os comandos no `Makefile` dessa mesma pasta

Passos:
1. Copie `ops/docker-sei-localhost/tests/Selenium/PythonExported/test_suiteBasics.py` para um script novo, com nome diferente de `test_suiteBasics-executar.py`, e substitua os marcadores `<<PROTOCOLO>>`, `<<HOST>>` e `<<SENHA>>` pelos valores do ambiente de teste. Adapte-o para reproduzir o bug na seguinte tela ou fluxo: Indisponibilidades do SEI, no menu do módulo Peticionamento.
2. Suba o container com o comando `CMDSELENIUMCHROMELOCAL` do `ops/docker-sei-localhost/tests/Makefile` e rode o script novo com o comando `CMDSELENIUMTEST` do mesmo Makefile, trocando o nome do arquivo no `pytest`. Capture um print do estado com o bug, antes da correção, e salve em specs/bug-filtro-indisponibilidade/prints/.
3. Apresente a causa, se confirmada, com evidências (arquivo e linha) e o plano de correção. Se a investigação for inconclusiva, informe o que falta verificar. Aguarde meu OK antes de corrigir.
4. Corrija a causa raiz no local informado acima.
5. Repita a navegação, capture um novo print de cada critério de aceite confirmado e salve os arquivos na mesma pasta.

Referencie os prints de antes e depois como evidência de cada critério de aceite verificado na tela.
```

---

## Fluxo Speckit para Funcionalidade Nova

Use o fluxo Speckit sempre que a demanda criar algo que ainda não existe: nova funcionalidade, nova entidade CRUD completa, novo menu e página, nova operação de API ou WebService, ou release com DDL novo.

Os gates técnicos do SEI (verificação de página, RN, banco de dados, controladores, tarefa e geração de scripts de release) vêm do `AGENTS.md`, seção "Roteamento", e valem em qualquer fase. Se quiser garantir que eles apareçam, peça os gates aplicáveis dentro do `/speckit-plan` e do `/speckit-implement`.

Se você tem a tarefa na cabeça e não sabe como escrever esse pedido, interrogue a ideia com o [grill-me](#interrogar-um-plano-ou-um-pedido-utilizando-o-grill-me) antes de a fase rodar, e peça no fim da entrevista o texto do pedido.

Quanto mais detalhado o pedido em `/speckit-specify`, melhor a especificação gerada. Descreva contexto, comportamento esperado e critério de aceite em linguagem de negócio; deixe stack técnica, classe e padrão de implementação para o `/speckit-plan`, que é a fase certa para essa decisão.

Os exemplos abaixo usam como demanda "uma tela de relatório das demandas institucionais agrupadas por tema, com filtro de período", no módulo `relacionamento-institucional`. Troque pelo objetivo real antes de enviar.

### Fluxo padrão

Especificar, planejar, decompor em tarefas e implementar, nessa ordem.

**1. Especificar:**

```text
/speckit-specify

Quero <descreva a funcionalidade nova em uma frase>.

Módulo: <nome do módulo>.

Contexto:
- quem usa: <perfil ou permissão>
- comportamento esperado: <resultado esperado>
- fora de escopo: <o que essa funcionalidade não faz>

Critério de aceite inicial:
1. Sucesso: <entrada concreta e resultado esperado>
2. Validação: <condição limite e comportamento esperado>

Fatos verificados:
- regra de negócio confirmada: <se houver, ex.: "só usuários com perfil Administrador podem ver processos sigilosos no filtro">
- tela ou fluxo semelhante que serve de referência: <se houver, ex.: "a listagem de temas já resolve a leitura e a exibição">

Hipóteses: investigue estas pistas no código e informe quais foram confirmadas, refutadas ou permaneceram sem confirmação.
- impacto suposto em permissão, menu ou release: <se souber, ex.: "deve exigir recurso e item de menu novos no SIP, sem mudança de estrutura no banco">
```

**Exemplo preenchido, relatório de demandas por tema:**

```text
/speckit-specify

Quero uma tela de relatório das demandas institucionais agrupadas por tema, com filtro de período.

Módulo: relacionamento-institucional.

Contexto:
- quem usa: usuário com o perfil Administrador, que já acessa os cadastros do módulo
- comportamento esperado: a tela mostra a quantidade de demandas registradas por tema dentro do período informado, com link para abrir cada demanda
- fora de escopo: alterar o cadastro de demandas, criar tema ou subtema novo e exportar o resultado para outro formato

Critério de aceite inicial:
1. Sucesso: com o período de 01/01/2026 a 31/01/2026, a tela lista cada tema com a contagem de demandas registradas no intervalo
2. Validação: com um período sem demanda registrada, a tela informa que não há resultado e não apresenta erro

Fatos verificados:
- regra de negócio confirmada: uma demanda pode ter mais de um tema associado e deve ser contada uma vez em cada tema
- tela ou fluxo semelhante que serve de referência: a listagem de temas em md_ri_classificacao_tema_lista.php já resolve a leitura e a exibição dos temas

Hipóteses: investigue estas pistas no código e informe quais foram confirmadas, refutadas ou permaneceram sem confirmação.
- impacto suposto em permissão, menu ou release: tela nova deve exigir recurso e item de menu novos no SIP, sem mudança de estrutura no banco
```

**2. Planejar:**

```text
/speckit-plan

Use `PaginaSEI::POST/GET` com normalização de tipo nos parâmetros novos. Reaproveite tela, RN ou padrão semelhante já existente no módulo antes de propor algo novo.

Módulo: <nome do módulo>.
Parâmetros novos: <parâmetros da funcionalidade>.

No plano, declare explicitamente: impacto em script de release SEI e SIP, impacto em recurso e perfil SIP, e impacto em estrutura de banco. Se algum desses impactos existir, marque-o como ponto de parada para minha decisão antes da implementação.

Aplique também os gates por artefato do `AGENTS.md`, seção "Roteamento", aos artefatos previstos no plano.
```

**Exemplo preenchido, plano do relatório de demandas por tema:**

```text
/speckit-plan

Use `PaginaSEI::POST/GET` com normalização de tipo nos parâmetros novos. Reaproveite tela, RN ou padrão semelhante já existente no módulo antes de propor algo novo.

Módulo: relacionamento-institucional.
Parâmetros novos: data inicial, data final e identificador de tema do relatório.

No plano, declare explicitamente: impacto em script de release SEI e SIP, impacto em recurso e perfil SIP, e impacto em estrutura de banco. Se algum desses impactos existir, marque-o como ponto de parada para minha decisão antes da implementação.

Aplique também os gates por artefato do `AGENTS.md`, seção "Roteamento", aos artefatos previstos no plano.
```

**3. Decompor em tarefas:** a decomposição usa a spec e o plano já aprovados nas fases anteriores. Não precisa de argumento adicional, então o bloco abaixo já é o texto final para copiar.

```text
/speckit-tasks
```

**4. Implementar:** executa as tarefas geradas. Não precisa de argumento adicional, então o bloco abaixo já é o texto final para copiar.

```text
/speckit-implement
```

### Fluxo alternativo (com passos opcionais)

Mesmo fluxo, com três passos opcionais inseridos: clarificar dúvidas antes de planejar, gerar um checklist de requisitos sensíveis antes de decompor, e analisar consistência antes de implementar.

**1. Especificar:** igual ao fluxo padrão.

**2. Clarificar:** use quando a spec tiver ambiguidade. A skill faz até 5 perguntas objetivas e grava as respostas na própria spec. Não precisa de argumento adicional, então o bloco abaixo já é o texto final para copiar.

```text
/speckit-clarify
```

**3. Planejar:** igual ao fluxo padrão.

**4. Gerar checklist:** use quando o domínio for sensível, como permissão, auditoria ou modelagem de dados, e você quiser validar a qualidade dos requisitos antes de decompor em tarefas.

```text
/speckit-checklist

Gere um checklist para validar os requisitos de permissão e auditoria antes de implementar.

Funcionalidade: <nome da funcionalidade>.
```

**Exemplo preenchido, checklist de permissão e auditoria:**

```text
/speckit-checklist

Gere um checklist para validar os requisitos de permissão e auditoria antes de implementar.

Funcionalidade: relatório de demandas institucionais por tema.
```

**5. Decompor em tarefas:** igual ao fluxo padrão.

**6. Analisar:** checa a consistência entre spec, plano e tarefas antes de implementar. Não precisa de argumento adicional, então o bloco abaixo já é o texto final para copiar.

```text
/speckit-analyze
```

**7. Implementar:** igual ao fluxo padrão.

---

## Revisão Técnica (inclui Segurança e Vulnerabilidade)

Use `sei-revisao-tecnica` para conferir os padrões técnicos do SEI em código já implementado: escopo, arquitetura, permissões, transação, controladores, entrada e saída, segurança, banco, release, integrações, qualidade e testes. A skill aciona as verificações de cada artefato encontrado, como página, RN, banco de dados, controladores e tarefa, e o relatório reúne o resultado dessas verificações. Ela não avalia requisito, regra de negócio nem especificação.

### Revisão Técnica de alterações

Sempre que fizer alterações antes de realizar um merge para branches de ambiente utilize estes exemplos para garantir a qualidade da entrega.

| O que você quer revisar | O que escrever no lugar de `<o que revisar>` |
|---|---|
| Uma branch antes do merge | `da branch <nome da branch>, comparada com <branch ou commit de referência>` |
| Um commit | `do commit <identificador do commit>` |
| Mais de um commit | `dos commits <identificador 1> e <identificador 2>`, etc... |

**Prompt:**

```text
Use a skill `sei-revisao-tecnica` para fazer a **Revisão Técnica** <o que revisar>
```

Se quiser dar contexto ao agente, acrescente as duas linhas abaixo ao final do prompt. Elas são opcionais: apague a que você não tiver como preencher.

```text
Escopo da mudança: <resumo do que foi alterado>
Pontos de atenção conhecidos: <o que você já sabe que merece olhar>
```

As branches e os identificadores dos exemplos existem neste repositório. Troque pelos da sua mudança antes de enviar.

**Exemplo preenchido, avaliar o diff da branch antes do merge:**

```text
Use a skill `sei-revisao-tecnica` para fazer a **Revisão Técnica** da branch origin/pet_v4.6.6, comparada com origin/master
```

**Exemplo preenchido, um commit:**

```text
Use a skill `sei-revisao-tecnica` para fazer a **Revisão Técnica** do commit 8bf4ab729d
```

**Exemplo preenchido, mais de um commit:**

```text
Use a skill `sei-revisao-tecnica` para fazer a **Revisão Técnica** dos commits 29e8ee1308 e 19b852d280
```

**Exemplo preenchido, com o contexto opcional:**

```text
Use a skill `sei-revisao-tecnica` para fazer a **Revisão Técnica** do commit 8bf4ab729d

Escopo da mudança: o cadastro de controle do módulo litigioso passou a exigir dispositivo normativo ou conduta vinculada.
Pontos de atenção conhecidos: a validação entrou na RN e na página de cadastro, e quero saber se ela continua valendo em chamada direta pela URL.
```

### Revisão Técnica de módulo ou arquivo

Use para levantar o estado atual do código que está no repositório, incluindo o passivo. Em um módulo, a revisão cobre todas as dimensões técnicas e também os scripts SEI e SIP de instalação e atualização mapeados para ele. Fonte: `sei-revisao-tecnica/SKILL.md`, seção "Escopo de módulo completo".

**Prompt para módulo inteiro:**

```text
Use a skill `sei-revisao-tecnica` para fazer a **Revisão Técnica Completa** do módulo: <nome do módulo>
```

**Prompt para módulo inteiro, exemplo preenchido:**

```text
Use a skill `sei-revisao-tecnica` para fazer a **Revisão Técnica Completa** do módulo: Peticionamento
```

**Prompt para arquivo:**

```text
Use a skill `sei-revisao-tecnica` para fazer a **Revisão Técnica Completa** do arquivo: <caminho do arquivo>
```

**Prompt para arquivo, exemplo preenchido:**

```text
Use a skill `sei-revisao-tecnica` para fazer a **Revisão Técnica Completa** do arquivo: fontes/sei/src/main/php/sei/web/modulos/litigioso/rn/MdLitLancamentoRN.php
```

### Revisão Técnica de Dimensões Específicas

Use quando quiser limitar a revisão a uma ou mais dimensões. A tabela traduz o assunto para o nome exato da dimensão usada pela skill. Escreva o nome como está na coluna da direita. Fonte: `sei-revisao-tecnica/SKILL.md`, seção "Dimensões técnicas".

| Assunto | Dimensão para escrever no prompt |
|---|---|
| Caminhos de escrita permitidos e proteção do núcleo do SEI | `Escopo` |
| Separação de camadas, DTO entre camadas e reaproveitamento técnico | `Arquitetura` |
| Link assinado, permissão por ação, recurso SIP e auditoria na RN | `Permissões` |
| Consistência da gravação e efeitos disparados após o commit, como e-mail e chamada externa | `Transação` |
| Dispatch de Ajax e WebService e autorização por ação ou serviço | `Controladores` |
| Normalização da entrada HTTP, sanitização da saída e encoding | `Entrada/saída` |
| Vulnerabilidade explorável, segredo exposto e dado pessoal | `Segurança` |
| DTO, BD, DDL, consultas SQL, nomes e compatibilidade multi-SGBD | `Banco` |
| Scripts de instalação e atualização, versões, recursos e parâmetros | `Release` |
| API oficial do SEI, eventos, operações e contratos com outros sistemas | `Integrações` |
| Clareza, duplicação, acoplamento, complexidade e desempenho do código | `Qualidade` |
| Lint, checks locais e cobertura técnica do caminho alterado | `Testes` |

**Prompt:**

```text
Use a skill `sei-revisao-tecnica` para fazer a **Revisão Técnica** somente destas **Dimensões**: <dimensões escolhidas>
- Alvo: <caminho do módulo ou arquivo>
```

**Exemplo preenchido:**

```text
Use a skill `sei-revisao-tecnica` para fazer a **Revisão Técnica** somente destas **Dimensões**: Permissões e Transação
- Alvo: fontes/sei/src/main/php/sei/web/modulos/peticionamento/rn/MdPetIntEmailNotificacaoRN.php
```

**Exemplo preenchido:**

```text
Use a skill `sei-revisao-tecnica` para fazer a **Revisão Técnica** somente destas **Dimensões**: Segurança
- Alvo: fontes/sei/src/main/php/sei/web/modulos/peticionamento/
```

### Variações de Saída da Revisão Técnica

Cada revisão nova salva em `specs/relatorios/` o relatório executivo em Markdown e o JSON correspondente, inclusive com parecer bloqueado. O chat traz a síntese e os caminhos. O último capítulo reúne as issues prontas para copiar quando houver achados acionáveis. Nenhuma issue é aberta.

#### PDF e HTML na revisão

Acrescente um dos blocos ao pedido de revisão de alteração, módulo, arquivo ou dimensão. A revisão ocorre uma vez.

**PDF**

```text
Gere também o PDF executivo local a partir do mesmo resultado validado.
```

**HTML**

```text
Gere também o HTML executivo local a partir do mesmo resultado validado.
```

**Ambos**

```text
Gere também o PDF e HTML executivo local a partir do mesmo resultado validado.
```

#### Exemplo completo preenchido

```text
Use a skill `sei-revisao-tecnica` para fazer a **Revisão Técnica Completa** do módulo: Correios

Gere também o HTML executivo local a partir do mesmo resultado validado.
```

#### Para uma revisão técnica já entregue

Na mesma conversa, escolha um dos blocos a seguir.

```text
Use a revisão técnica que você acabou de salvar. Gere apenas o PDF executivo local a partir do resultado validado já salvo, sem consultar o código nem refazer a revisão técnica.
```

```text
Use a revisão técnica que você acabou de salvar. Gere apenas o HTML executivo local a partir do resultado validado já salvo, sem consultar o código nem refazer a revisão técnica.
```

```text
Use a revisão técnica que você acabou de salvar. Gere o PDF e HTML executivo local a partir do resultado validado já salvo, sem consultar o código nem refazer a revisão técnica.
```

Em outra conversa, informe o caminho do JSON ou do Markdown que tenha o JSON correspondente na mesma pasta. Com Markdown isolado, a reprodução é parcial.

```text
Use a revisão técnica salva em <caminho do JSON>. Gere apenas o PDF executivo local a partir do resultado validado já salvo, sem consultar o código nem refazer a revisão técnica.
```

```text
Use a revisão técnica salva em <caminho do JSON>. Gere apenas o HTML executivo local a partir do resultado validado já salvo, sem consultar o código nem refazer a revisão técnica.
```

```text
Use a revisão técnica salva em <caminho do JSON>. Gere o PDF e HTML executivo local a partir do resultado validado já salvo, sem consultar o código nem refazer a revisão técnica.
```

### Depois da revisão: marcar ou planejar a correção

Os dois prompts abaixo são continuação da mesma conversa, logo depois que o agente entregou o relatório de uma das revisões desta seção. Não cole nem repita os achados: o agente já tem o relatório na conversa. Escolha um dos dois caminhos; nenhum dos dois corrige nada sozinho.

**Marcar TODO: a partir de um relatório de revisão**

Use quando quiser só registrar a dívida no código, sem planejar a correção agora. O bloco abaixo não tem campo para preencher, então já é o texto final para copiar.

```text
No relatório que você acabou de me entregar, pegue os achados WARN e o passivo preexistente e registre cada um em um comentário no código, junto ao local do achado, neste formato:

// TODO: <descrição objetiva em uma linha>

Aplique achado por achado, com minha confirmação antes de cada um. Nunca marque achados classificados como BLOCK; eles exigem correção, não marcação.

Não corrija a causa de nenhum achado nesta etapa, só marque.
```

**Transformar achados em especificação e tarefas**

Use quando tiver vários achados para coordenar e quiser uma lista de tarefas rastreável, para corrigir depois (em outra sessão, ou por outra pessoa) ou agora mesmo.

```text
Transforme em uma especificação de correção e uma lista de tarefas os achados do relatório que você acabou de me entregar.

Alvo do relatório: <caminho do módulo ou arquivo>.

Para cada achado, gere uma tarefa com: título objetivo, arquivo e linha, ação mínima, critério de aceite (o gate ou controle volta a passar) e dependência entre tarefas, se houver. Ordene as tarefas da maior para a menor prioridade (BLOCK primeiro, depois WARN).

Salve a especificação e a lista de tarefas em um arquivo Markdown (`.md`) na pasta `specs/`, que é local e não versionada.

Pare aqui. Se eu pedir para implementar agora, use o prompt "Investigar e corrigir bug" deste arquivo para cada tarefa, achado por achado, com minha confirmação antes de cada um.
```

**Exemplo preenchido, achados de um módulo:**

```text
Transforme em uma especificação de correção e uma lista de tarefas os achados do relatório que você acabou de me entregar.

Alvo do relatório: fontes/sei/src/main/php/sei/web/modulos/peticionamento/.

Para cada achado, gere uma tarefa com: título objetivo, arquivo e linha, ação mínima, critério de aceite (o gate ou controle volta a passar) e dependência entre tarefas, se houver. Ordene as tarefas da maior para a menor prioridade (BLOCK primeiro, depois WARN).

Salve a especificação e a lista de tarefas em um arquivo Markdown (`.md`) na pasta `specs/`, que é local e não versionada.

Pare aqui. Se eu pedir para implementar agora, use o prompt "Investigar e corrigir bug" deste arquivo para cada tarefa, achado por achado, com minha confirmação antes de cada um.
```

---

## Teclas de Atalho de um Módulo

Os dois prompts abaixo varrem as teclas de atalho (`accesskey`) de todas as telas de um módulo. O primeiro só levanta os desvios e devolve uma HU para o Redmine SGDTI; o segundo corrige. A regra está em `.agents/references/padrao-interacao-telas-sei.md`, seções "Teclas de atalho" e "Barras de comandos", e o auditor do `sei-verificacao-pagina` confere no código as regras P11 a P16, descritas na seção "Teclas de atalho" de `sei-verificacao-pagina/SKILL.md`. O auditor lê o arquivo inteiro, então a letra repetida (P16) sai como aviso e o agente confirma cada uma no mapa de letras por modo da tela. Rótulo de campo sem tecla segue o core e não é desvio. Botão fora da tabela da referência não tem letra definida, então o agente lista esses botões e confere se cada um usa a mesma letra em todas as telas e módulos.

O acionamento real da tecla depende do navegador e fica para o teste da HU ou para a verificação no console descrita na referência.

Nos dois prompts, só os campos entre `<` e `>` são seus. Os campos entre chaves, como `{título}` e `{letra}`, são o molde da resposta e o agente os preenche; envie-os como estão.

### Gerar a HU de correção das teclas de atalho

Use para abrir a HU antes de corrigir. A descrição traz os critérios de aceite em linguagem de tela e, no fim, a especificação técnica com arquivo e linha de cada correção. O agente não altera nenhum arquivo.

**Prompt:**

```text
Objetivo: levantar os desvios de teclas de atalho de todas as telas do módulo abaixo e devolver uma HU pronta para o Redmine SGDTI, com uma especificação técnica que diga, arquivo por arquivo e linha por linha, onde e como corrigir. Não altere nenhum arquivo.

Módulo: <nome do módulo>.

Levantamento:
1. Rode o auditor do sei-verificacao-pagina pelo comando "teclas de atalho de um modulo inteiro" da seção "Como Rodar" de `sei-verificacao-pagina/SKILL.md`, sobre a pasta do módulo. Do auditor, use só os achados P011 a P016.
2. Para cada página com achado, monte o mapa de letras por modo. Combine os blocos if que podem executar juntos em cada ação e registre o título, as permissões e os botões e rótulos visíveis e habilitados. Confirme P016 se dois elementos acionáveis usam a letra no mesmo estado. Registre a condição que exclui a colisão ou a pendência de verificação no navegador.
3. Liste os botões do módulo que não estão na tabela da seção "Teclas de atalho" da referência, com a letra e o arquivo de cada ocorrência. Compare também com os botões de mesmo texto nos demais módulos. O mesmo texto com letras diferentes é desvio, com o código "letra divergente".
4. Defina a correção pela seção "Teclas de atalho" de .agents/references/padrao-interacao-telas-sei.md, com uma só letra por botão em todos os módulos. Para rótulo, use a primeira letra permitida do próprio texto que estiver livre no modo. Página sem barra inferior entra só em "Desvios fora do escopo".
5. Para o ONDE, descubra como cada tela é aberta: item de menu no script SIP do módulo ou ícone e botão de outra tela. Sem fonte, escreva "caminho não confirmado".

Saída: dois blocos de código, sem texto entre eles, sem tabela, sem hífen no início de linha, sem o sinal de maior, marcadores em **negrito** e uma informação por linha. Da HU até as Dependências, só o que o testador vê na tela: título da tela, rótulo do botão ou do campo entre aspas e a letra. Arquivo, linha e código da regra vão só na seção **Especificação técnica**, no fim do bloco 2. Nenhum trecho de código em lugar nenhum da HU, nem tag HTML, nem atributo, nem chamada PHP: o SGDTI bloqueia a gravação da issue com código.

Bloco 1, título: [{NOME DO MÓDULO EM MAIÚSCULAS}] Ajustar as teclas de atalho das telas ao padrão do SEI

Bloco 2, descrição:
**COMO** Administrador, se todas as telas vêm do menu Administração; senão Usuário Interno ou Usuário Externo
**ONDE** caminho de cada tela afetada, separados por ponto e vírgula
**QUANDO** usar as teclas de atalho nas telas do módulo
**QUERO** que cada botão e campo com letra sublinhada seja acionado pela sua tecla de atalho, sem conflito com o navegador, sem letra repetida na tela e com a mesma letra para o mesmo botão em todas as telas
**PARA** operar o módulo pelo teclado do mesmo modo que as telas do SEI
**Critérios de Aceitação**
**CA-01: DADO** que estou em qualquer tela do módulo, **QUANDO** confiro as letras sublinhadas dos botões e dos rótulos, **DEVE** haver no máximo um elemento por letra, **ENTÃO** nenhuma letra sublinhada é C, D, E ou F.
**CA-02: DADO** que estou em qualquer tela do módulo, **QUANDO** pressiono Alt e a letra sublinhada no Chrome ou no Edge, ou Alt, Shift e a letra no Firefox, **DEVE** acionar o botão ou levar o foco ao campo daquela letra, **ENTÃO** o navegador não abre menu, barra de endereço nem Copilot.
**CA-03: DADO** que o mesmo botão aparece em mais de uma tela do módulo, **QUANDO** comparo a letra sublinhada dele entre as telas, **DEVE** ser a mesma letra, **ENTÃO** a tecla de atalho aprendida em uma tela vale nas demais.
**CA-04**, só se alguma tela tiver barra de botões no rodapé: **DADO** que a tela exibe a barra também no rodapé, **QUANDO** pressiono a tecla de atalho de um botão, **DEVE** acionar o botão do topo, **ENTÃO** o foco não vai para o rodapé.
Um CA por tela e modo com correção: **DADO** que estou na tela "{título}", aberta por {caminho}, **QUANDO** pressiono a tecla de atalho "{letra}", **DEVE** acionar o botão "{rótulo}" ou levar o foco ao campo "{rótulo}", **ENTÃO** a letra "{letra}" aparece sublinhada em "{rótulo}". Com mais de 10 telas, agrupe por tipo de correção e deixe o detalhe na Especificação técnica.
**Requisitos Não Funcionais, Riscos e Restrições**: teclado no Chrome, no Edge e no Firefox; botões que mudam de letra, como "Cancelar" de C para a; sem alteração no core.
**Evidências para futura estimativa SPP**: entrega observável, quantidade de telas, modos e correções, regras P011 a P016 e letras divergentes presentes e CA relacionados.
**Dependências**: "Não foram identificadas dependências." quando não houver.

**Especificação técnica**
Na primeira linha, a pasta do módulo a partir de fontes/sei/src/main/php; nos achados, só o nome do arquivo
**Arquivo:** nome do arquivo
**Linha {n}**, modo {ação}, {código P0xx ou letra divergente}: problema em uma frase
Atual: tecla "{letra}", letra "{letra}" sublinhada ({n}ª letra de "{rótulo}"), ou "sem tecla de atalho" e "nenhuma letra sublinhada"
Corrigir para: o mesmo formato, com a letra nova; a barra do rodapé vira "montar a barra do rodapé sem as teclas de atalho, mantendo as teclas só na barra do topo, como no core"
Depois dos achados: **Mapa final de letras por tela e modo**, **Avisos descartados** com o motivo, **Desvios fora do escopo** e **Verificação após a correção**, com o auditor sem P011 a P015, nenhum botão com letra divergente e o comando de console da seção "Verificação" da referência.

Depois dos dois blocos, uma linha: Conferência: {X} achados do auditor, {Y} correções, {Z} avisos descartados. Sem nenhum achado P011 a P016 e sem letra divergente, responda só que o módulo não tem desvio de tecla de atalho, com a linha de conferência.
```

### Corrigir as teclas de atalho

Use para aplicar a correção. Se você já gerou a HU com o prompt anterior, cole a seção Especificação técnica da HU no campo opcional: o agente confere cada linha contra o código antes de usar.

**Prompt:**

```text
Objetivo: corrigir as teclas de atalho de todas as telas do módulo abaixo para o padrão do SEI. Apresente o plano e aguarde meu OK antes de editar.

Módulo: <nome do módulo>.
Especificação da HU (opcional): <cole a seção Especificação técnica da HU gerada pelo prompt "Gerar a HU de correção das teclas de atalho">

Levantamento:
1. Rode o auditor do sei-verificacao-pagina pelo comando "teclas de atalho de um modulo inteiro" da seção "Como Rodar" do SKILL.md, sobre a pasta do módulo, e guarde a saída como o "antes". Do auditor, use só os achados P011 a P016. Se veio a especificação, confira arquivo, linha e trecho de cada item contra o auditor e o código; item que não bate é refeito.
2. Monte o mapa de letras por modo de cada página com achado. Combine os blocos if que podem executar juntos em cada ação. Confirme P016 se dois elementos visíveis e habilitados usam a letra no mesmo estado. Registre a condição que exclui a colisão ou a pendência de verificação no navegador.
3. Liste os botões do módulo que não estão na tabela da seção "Teclas de atalho" da referência, com a letra e o arquivo de cada ocorrência. Compare também com os botões de mesmo texto nos demais módulos. O mesmo texto com letras diferentes é desvio, com o código "letra divergente".
4. Defina a correção pela seção "Teclas de atalho" de .agents/references/padrao-interacao-telas-sei.md, com uma só letra por botão em todos os módulos. Para rótulo, use a primeira letra permitida do próprio texto que estiver livre no modo.

Fora de escopo: criar barra inferior onde não existe, foco inicial, botão padrão do Enter e ordenação de grid. Mude só o atributo accesskey, o span infraTeclaAtalho e a chamada da barra inferior existente.

Plano: liste cada achado com arquivo, linha, modo, código, trecho atual e trecho corrigido, os avisos descartados com o motivo e o mapa final de letras por tela e modo. Aguarde meu OK.

Execução, depois do meu OK:
1. Troque por número de linha. O mesmo botão costuma se repetir em vários modos, então pare se o trecho atual não aparecer exatamente uma vez na linha do achado.
2. Rode o auditor de novo e compare com o "antes": P011 a P015 zerados, cada P016 restante explicado, nenhum botão com letra divergente e nenhum código novo fora do grupo de atalhos.
3. Verificação no navegador: rode, em cada tela e modo alterado, o comando de console da seção "Verificação" da referência. Sem acesso à tela, deixe como pendente para mim, com Alt e a letra no Chrome e no Edge e Alt, Shift e a letra no Firefox.

Na resposta final, inclua a tabela "arquivo:linha, modo, código, antes, depois", o mapa final de letras e as páginas sem barra inferior como observação.
```

---

## configuracao-de-testes-unitarios

Lê o projeto e devolve um plano para configurar os testes unitários e a cobertura, sem meta de cobertura. A skill só lê: quem executa o plano é você, com o agente, depois de aprovar.

Os prompts de situação, com ou sem testes, e os de ambiente, com ou sem Docker, se combinam: junte em um só pedido as linhas que descrevem o seu projeto.

### Projeto sem testes

Use quando o projeto nunca teve teste automatizado.

**Prompt:**

```text
Use a skill `configuracao-de-testes-unitarios` para planejar a configuração de testes unitários no repositório em <caminho da raiz>.
- Situação do projeto: ainda não tem nenhum teste
```

### Projeto que já tem testes

Use quando o projeto já tem testes e você quer saber como rodá-los e como medir quanto do código eles exercitam.

**Prompt:**

```text
Use a skill `configuracao-de-testes-unitarios` no repositório em <caminho da raiz>.
- Situação do projeto: já tem testes
```

### Projeto que roda em Docker

Use quando a aplicação sobe em contêiner, pelo Docker.

**Prompt:**

```text
Use a skill `configuracao-de-testes-unitarios` para planejar a configuração de testes unitários no repositório em <caminho da raiz>.
- Ambiente: a aplicação roda em Docker
- Serviço da aplicação: <nome do serviço, se souber>
```

### Projeto sem Docker

Use quando a aplicação roda direto na máquina, sem contêiner.

**Prompt:**

```text
Use a skill `configuracao-de-testes-unitarios` para planejar a configuração de testes unitários no repositório em <caminho da raiz>.
- Ambiente: o projeto não usa Docker e roda direto na máquina
```

### Analisar o repositório e planejar os testes unitários

Use quando, além do plano de configuração, você quer saber por onde começar a escrever os testes. Essa análise fica fora do que a skill entrega e vem depois do plano.

**Prompt:**

```text
Use a skill `configuracao-de-testes-unitarios` para analisar o repositório em <caminho da raiz> e montar o plano de configuração dos testes unitários.

Depois de entregar o plano, traga uma análise com:
- Testável sem refatoração: as unidades que já podem ser testadas isoladamente, sem mexer no código, com o caminho de cada uma
- Partes críticas: as que merecem prioridade nos primeiros testes, com o caminho e o motivo de cada uma; considere crítica a unidade com regra de negócio, cálculo ou validação, priorizando as que mais mudaram no histórico do versionamento
```

---

## manual-creator-scan-codebase

Prepara adaptadores de sistemas ou módulos e cria, atualiza ou verifica manuais de uso em Markdown a partir da codebase. O adaptador registra convenções, contexto, idiomas e recursos; a skill investiga antes de perguntar pelas lacunas. Informe o caso de uso, o alvo e o que já souber nos campos abaixo. Informações previamente fornecidas são aproveitadas na entrevista.

Na criação e atualização, a skill prepara ou revalida o adaptador, investiga as tarefas do público escolhido, aplica as Regras de Escrita e articula o texto com capturas disponíveis ou avisos para coleta manual dos prints. O destino padrão é `docs/manuais/<slug_do_manual>.md`, com imagens em `docs/manuais/imagens-<slug_do_manual>/`, salvo destino diferente registrado no adaptador.

A criação, atualização e verificação exigem adaptador existente e atualizado frente à codebase do alvo; a skill avalia e executa sua preparação prévia quando necessário. A atualização preserva conhecimento prévio e inclui somente melhorias editoriais necessárias, com conferências próprias e revisão adversarial de necessidade e equivalência. Mudança de mérito exige decisão específica. Depois da preparação do adaptador, a verificação entrega somente o relatório, sem alterar manual e imagens. Código disponível não comprova versão implantada ou conteúdo dinâmico; lacunas e prints pendentes são reportados no chat.

### Preparar o adaptador do sistema/módulo

Use para criar ou atualizar somente o adaptador, sem gerar manuais. A escolha dos destinatários e do alcance de cada futuro manual fica para sua criação.

```text
Use a skill `manual-creator-scan-codebase` para **criar ou atualizar somente o adaptador** do <sistema ou módulo> neste repositório.

- Versão: <se souber>.
- Logo: <arquivo, anexo ou local onde encontrá-la, se houver>.
- Idioma da interface: <idioma da interface do sistema/módulo>.
- Idioma para o Manual: <idioma de redação dos futuros manuais>.
- Contexto do sistema/módulo: <o que faz e quem o usa, se souber>.
- Materiais complementares para o adaptador: <arquivos, anexos ou links de referência, se houver>.
```

### Criar um manual de uso

```text
Use a skill `manual-creator-scan-codebase` para **criar o manual** de uso do <sistema ou módulo> neste repositório.

- Público-alvo: <persona ou grupo de personas e seus objetivos - p. ex. Administração, Usuário Interno e Usuário Externo>.
- Materiais complementares: <arquivos, anexos ou links de referência, se houver>.
```

### Atualizar um manual de uso

```text
Use a skill `manual-creator-scan-codebase` para **atualizar o manual** em <docs/manuais/nome-do-manual.md> referente ao <sistema ou módulo> neste repositório.

- Público-alvo: <persona ou grupo de personas e seus objetivos - p. ex. Administração, Usuário Interno e Usuário Externo>.
- Materiais complementares: <arquivos, anexos ou links de referência, se houver>.
```

### Verificar um manual de uso sem escrita

```text
Use a skill `manual-creator-scan-codebase` para **verificar o manual** em <docs/manuais/nome-do-manual.md> referente ao <sistema ou módulo> neste repositório, sem alterar o manual nem suas imagens.

- Materiais complementares: <arquivos, anexos ou links de referência, se houver>.
```

---

## dicionario-dados-db-scan-codebase-docs

A skill `dicionario-dados-db-scan-codebase-docs` investiga a codebase, os scripts de banco e qualquer documentação ou material complementar disponível para gerar e manter dicionários de dados. Ela nasceu de um [documento conceitual](../../.agents/skills/dicionario-dados-db-scan-codebase-docs/references/conceitos-e-instrucoes-tecnicas_descricao_tabelas_colunas.md) apoiado na família de normas ISO/IEC de qualidade de dados e metadados (ISO 8000-1, ISO/IEC 25012/25024 e ISO/IEC 11179). O alvo pode ser o sistema, um módulo, uma base de dados corporativa ou DW. Todo alvo reconhecido precisa de um adaptador registrado.

O adaptador é o arquivo que ensina a skill a localizar, investigar e versionar esse alvo: onde fica a fonte estrutural, qual fonte tem precedência quando houver mais de uma, como a versão é identificada e onde buscar no código. Ele fica em `adapters/<família>/<caminho-do-adaptador>.md`, listado em `registro-adaptadores.md`, ambos na raiz da skill. Use o prompt "Criar o adaptador" a seguir para criar e registrar o adaptador. Sem ele registrado, a skill se recusa a gerar o dicionário e aponta a lacuna.

A skill gera três artefatos de saída: `dicionario_tabelas.md` e `dicionario_colunas.md`, com as descrições semânticas, e `CHANGELOG.md`, com o changelog estrutural.

### Criar o adaptador

Use este prompt no primeiro contato com um alvo que a skill ainda não reconhece, seja o sistema, um módulo ou uma base de dados corporativa. Ele cria só o adaptador. Gere o dicionário depois, em um pedido separado, com o prompt "Criar o dicionário de dados" a seguir. Informe as convenções que você já souber, para reduzir as perguntas que a skill vai precisar fazer. O que você não souber, ela tenta inferir da codebase antes de perguntar.

Para um módulo comum do SEI ou do SIP, a skill pode concluir que o adaptador padrão já cobre o alvo e apenas registrar o módulo, em vez de criar um arquivo novo. Isso não é falha do pedido.

**Prompt:**

```text
Use a skill `dicionario-dados-db-scan-codebase-docs` para criar o adaptador do alvo abaixo. Investigue a codebase, crie o adaptador completo e registre-o. Não gere o dicionário de dados nem o changelog nesta etapa.
- Alvo: <nome do sistema ou do módulo>

O que eu já sei sobre ele:
- pistas que identificam este sistema ou módulo (nome, caminhos, prefixo de tabela, pasta de documentação, ou a própria codebase, se for o sistema inteiro): <se souber, ex.: "prefixo pedidos_, models em app/Models/Pedido.php, migrations em database/migrations/">
- fonte estrutural e convenção de versionamento: <scripts de instalação, migrations, schema ou DDL, se souber, ex.: "migrations em migrations/Version20240115120000.php">
- precedência entre fontes, se houver mais de uma fonte estrutural para a mesma informação: <qual prevalece, se souber, ex.: "migration mais recente prevalece sobre o schema.sql legado">
- codificação, camadas e onde buscar no código: <se souber, ex.: "camadas Entity/Repository/Controller">
- títulos e pasta de destino dos dicionários: <se souber, ex.: "docs/dicionario_dados/correios/">
- particularidades ou exceções conhecidas: <se houver, ex.: "módulo tem tabela compartilhada com outro módulo, não duplicar no dicionário">

Confira no código cada item que informei acima e me avise se encontrar divergência.

Pergunte objetivamente só sobre o que não puder ser inferido nem tiver sido informado acima.
```

**Exemplo preenchido, adaptador de um módulo do SEI:**

```text
Use a skill `dicionario-dados-db-scan-codebase-docs` para criar o adaptador do alvo abaixo. Investigue a codebase, crie o adaptador completo e registre-o. Não gere o dicionário de dados nem o changelog nesta etapa.
- Alvo: relacionamento-institucional

O que eu já sei sobre ele:
- pistas que identificam este sistema ou módulo: prefixo md_ri_, código em fontes/sei/src/main/php/sei/web/modulos/relacionamento-institucional/, com DTO em dto/ e repositório em bd/
- fonte estrutural e convenção de versionamento: scripts em fontes/sei/src/main/php/sei/scripts/sei_atualizar_versao_modulo_relacionamento_institucional.php e fontes/sei/src/main/php/sip/scripts/sip_atualizar_versao_modulo_relacionamento_institucional.php
- precedência entre fontes: a versão retornada por RelacionamentoInstitucionalIntegracao::getVersao() prevalece como versão-alvo
- codificação, camadas e onde buscar no código: PHP em ISO-8859-1, camadas dto/, rn/, bd/ e int/, com as páginas na raiz do módulo
- títulos e pasta de destino dos dicionários: docs/dicionario_dados/relacionamento-institucional/
- particularidades ou exceções conhecidas: o script SIP traz recursos e menus, e o script SEI concentra a estrutura de tabelas

Confira no código cada item que informei acima e me avise se encontrar divergência.

Pergunte objetivamente só sobre o que não puder ser inferido nem tiver sido informado acima.
```

### Criar o dicionário de dados

Use este prompt na primeira vez que for gerar o dicionário de um sistema ou módulo, depois que ele já tiver um adaptador (crie primeiro com "Criar o adaptador", se ainda não existir). Anexar material complementar aumenta o contexto negocial disponível para a skill e tende a melhorar a qualidade do resultado. Pode ser qualquer formato: esquema de banco em outra ferramenta, dicionário anterior, prints de tela, manuais, vídeos ou transcrições. Cite os materiais que tiver e, se houver mais de um, indique qual é o material prioritário. A skill sempre confere as informações com base nas fontes estruturais disponíveis (codebase, esquema de banco ou DDL) antes de publicar qualquer descrição, com ou sem material complementar.

**Prompt:**

```text
Use a skill `dicionario-dados-db-scan-codebase-docs` para criar o dicionário de dados e o changelog estrutural do alvo abaixo.
- Alvo: <nome do sistema ou do módulo>

Investigue as fontes estruturais disponíveis (codebase, scripts de instalação, migrations, schemas ou DDLs) para identificar a convenção de versionamento e, quando houver codebase, onde ficam as regras de negócio. Aproveite também qualquer documentação já existente. Só publique uma descrição quando as evidências encontradas sustentarem a semântica dela; sem essa sustentação, marque a descrição como não confirmada.

Materiais complementares: <arquivos anexados, esquema em outro formato, dicionário anterior, capturas de tela, manuais, vídeos ou transcrições, se houver>.
Material prioritário: <arquivo ou material ao qual dar mais atenção, opcional>.

Confira as informações dos materiais com base na fonte estrutural disponível (código, esquema de banco ou DDL) antes de publicar qualquer descrição.

Ao final, informe explicitamente: 1) as tabelas ou colunas cuja semântica você não conseguiu confirmar nas fontes disponíveis; 2) o que faltou para confirmá-las; 3) os pontos em que algum material complementar divergiu da fonte estrutural, com a fonte que você adotou.
```

**Exemplo preenchido, primeiro dicionário de um módulo:**

```text
Use a skill `dicionario-dados-db-scan-codebase-docs` para criar o dicionário de dados e o changelog estrutural do alvo abaixo.
- Alvo: relacionamento-institucional

Investigue as fontes estruturais disponíveis (codebase, scripts de instalação, migrations, schemas ou DDLs) para identificar a convenção de versionamento e, quando houver codebase, onde ficam as regras de negócio. Aproveite também qualquer documentação já existente. Só publique uma descrição quando as evidências encontradas sustentarem a semântica dela; sem essa sustentação, marque a descrição como não confirmada.

Materiais complementares: o README do módulo em fontes/sei/src/main/php/sei/web/modulos/relacionamento-institucional/README.md e os prints de tela em specs/dicionario-ri/relacionamento-institucional/screenshots/.
Material prioritário: o README do módulo em fontes/sei/src/main/php/sei/web/modulos/relacionamento-institucional/README.md.

Confira as informações dos materiais com base na fonte estrutural disponível (código, esquema de banco ou DDL) antes de publicar qualquer descrição.

Ao final, informe explicitamente: 1) as tabelas ou colunas cuja semântica você não conseguiu confirmar nas fontes disponíveis; 2) o que faltou para confirmá-las; 3) os pontos em que algum material complementar divergiu da fonte estrutural, com a fonte que você adotou.
```

### Atualizar o dicionário

Use quando o dicionário já existir e você quiser sincronizá-lo com as mudanças estruturais do sistema ou do módulo (novas tabelas, colunas ou regras de negócio), inclusive depois de uma nova versão. Também serve para corrigir uma descrição anterior, mas só quando houver divergência estrutural ou domínio incompleto já confirmado, nunca por ajuste de estilo.

**Prompt:**

```text
Use a skill `dicionario-dados-db-scan-codebase-docs` para atualizar o dicionário de dados conforme o estado mais recente das fontes disponíveis.
- Alvo: <nome do sistema ou do módulo>

Compare o dicionário de dados e o changelog já existentes com a estrutura e as regras de negócio atuais e altere somente o que realmente mudou desde a última atualização, preservando os demais conteúdos.

Referência da atualização: <versão, commits ou scripts de mudança, se souber>. Se eu não indicar a referência, identifique o escopo da diferença pelas próprias fontes estruturais.

Materiais complementares: <arquivos anexados, esquema em outro formato, dicionário anterior, capturas de tela, manuais, vídeos ou transcrições, se houver>.
Material prioritário: <arquivo ou material ao qual dar mais atenção, opcional>.

Confira as informações dos materiais com base na fonte estrutural disponível (código, esquema de banco ou DDL) antes de publicar qualquer descrição.

Ao final, liste o que foi alterado e o que foi preservado intencionalmente.
```

**Exemplo preenchido, sincronizar com a versão mais recente:**

```text
Use a skill `dicionario-dados-db-scan-codebase-docs` para atualizar o dicionário de dados conforme o estado mais recente das fontes disponíveis.
- Alvo: peticionamento

Compare o dicionário de dados e o changelog já existentes com a estrutura e as regras de negócio atuais e altere somente o que realmente mudou desde a última atualização, preservando os demais conteúdos.

Referência da atualização: da versão registrada no dicionário atual para a versão retornada por PeticionamentoIntegracao::getVersao(), usando fontes/sei/src/main/php/sei/scripts/sei_atualizar_versao_modulo_peticionamento.php como fonte estrutural.

Confira as informações dos materiais com base na fonte estrutural disponível (código, esquema de banco ou DDL) antes de publicar qualquer descrição.

Ao final, liste o que foi alterado e o que foi preservado intencionalmente.
```

### Revisar a qualidade do dicionário

Use quando quiser avaliar se um dicionário já existente segue os critérios de qualidade e as convenções da própria skill (completude, consistência, terminologia, distinções documentadas), sem alterar arquivos. A revisão também compara a estrutura documentada com a fonte estrutural e aponta as divergências sem corrigi-las; para incorporar mudanças do código, use "Atualizar o dicionário".

**Prompt:**

```text
Use a skill `dicionario-dados-db-scan-codebase-docs` para revisar a qualidade e a consistência do dicionário de dados do alvo abaixo.
- Alvo: <nome do sistema ou do módulo>

Classifique cada achado como problema de qualidade documental (descrição incompleta, inconsistente, genérica ou fora das convenções da skill), como lacuna (elemento sem descrição) ou como divergência estrutural (tabela ou coluna documentada de forma diferente da fonte estrutural).
```

**Exemplo preenchido, dicionário já publicado:**

```text
Use a skill `dicionario-dados-db-scan-codebase-docs` para revisar a qualidade e a consistência do dicionário de dados do alvo abaixo.
- Alvo: litigioso

Classifique cada achado como problema de qualidade documental (descrição incompleta, inconsistente, genérica ou fora das convenções da skill), como lacuna (elemento sem descrição) ou como divergência estrutural (tabela ou coluna documentada de forma diferente da fonte estrutural).
```

### Gerar prints de tela como insumo complementar

Use este exemplo quando o módulo já tiver um ambiente de teste no ar, local ou remoto, antes de rodar o prompt. Os prints gerados aqui podem ser apontados como material complementar no exemplo "Criar o dicionário de dados".

Pré-requisito: veja "Pré-requisitos de Automação de Navegador (Playwright e Selenium)", bloco Playwright, no início deste arquivo.

**Prompt:**

```text
Gere os prints de tela do módulo abaixo para servirem de insumo complementar ao dicionário de dados (skill `dicionario-dados-db-scan-codebase-docs`).

Módulo: <nome do módulo>.

O ambiente de teste já está disponível em <endereço ou instrução para subir o ambiente>. Para autenticar, leia a credencial na <variável de ambiente ou arquivo local não versionado>; se não houver, pare e me peça para configurá-la nesse local, sem recebê-la pela conversa. Nunca use credencial de produção.

Use a imagem Docker `mcr.microsoft.com/playwright:v1.60.0-noble` (baixe se ainda não tiver localmente) para rodar um script de automação que:

1. Identifique a instância-alvo. Após o login do passo 2, confirme o carregamento do módulo pela presença dele no menu Infra/Módulos do SEI dessa instância. Sem acesso ao menu, registre a verificação como pendente. O array `Modulos` de `ConfiguracaoSEI.php` indica apenas o registro na instância correspondente, não comprova a ativação. Se o alvo for remoto, preserve a configuração local. Se for local e faltar o registro, aguarde minha autorização explícita para incluí-lo sem comitar e confira o menu novamente.
2. Faça login no ambiente de teste.
3. Navegue pelas telas que leem ou gravam as tabelas do módulo, criando os dados de teste (seeds) necessários para preencher cada tela. Se o ambiente for remoto ou compartilhado, confirme comigo antes de criar dados.
4. Capture um print de cada uma dessas telas (listagem, formulário vazio, formulário preenchido, modal, estado intermediário).
5. Salve os PNGs em <pasta de destino>/screenshots/, organizados por subpasta.
6. Exporte os seeds e dados de teste usados no passo 3 (SQL de insert ou passo a passo reprodutível) em <pasta de destino>/seeds/, para reaproveitar em futuras implementações sem recriar a massa de teste do zero.

Ao final, liste as telas que não conseguiu capturar e o motivo de cada uma.
```

**Exemplo preenchido, prints de um módulo no ambiente local:**

```text
Gere os prints de tela do módulo abaixo para servirem de insumo complementar ao dicionário de dados (skill `dicionario-dados-db-scan-codebase-docs`).

Módulo: relacionamento-institucional.

O ambiente de teste já está disponível em http://localhost:8000/sei, com o Docker iniciado conforme o `README.md`. Para autenticar, leia a credencial no arquivo local não versionado ops/docker-sei-localhost/.env; se não houver, pare e me peça para configurá-la nesse local, sem recebê-la pela conversa. Nunca use credencial de produção.

Use a imagem Docker `mcr.microsoft.com/playwright:v1.60.0-noble` (baixe se ainda não tiver localmente) para rodar um script de automação que:

1. Após o login do passo 2, confirme o carregamento do módulo pela presença dele no menu Infra/Módulos do SEI da instância local indicada. Sem acesso ao menu, registre a verificação como pendente. O array `Modulos` de `ConfiguracaoSEI.php` indica apenas o registro nessa instância, não comprova a ativação. Se faltar o registro local, aguarde minha autorização explícita para incluí-lo sem comitar e confira o menu novamente.
2. Faça login no ambiente de teste.
3. Navegue pelas telas que leem ou gravam as tabelas do módulo, criando os dados de teste (seeds) necessários para preencher cada tela. Se o ambiente for remoto ou compartilhado, confirme comigo antes de criar dados.
4. Capture um print de cada uma dessas telas (listagem, formulário vazio, formulário preenchido, modal, estado intermediário).
5. Salve os PNGs em specs/dicionario-ri/relacionamento-institucional/screenshots/, organizados por subpasta.
6. Exporte os seeds e dados de teste usados no passo 3 (SQL de insert ou passo a passo reprodutível) em specs/dicionario-ri/relacionamento-institucional/seeds/, para reaproveitar em futuras implementações sem recriar a massa de teste do zero.

Ao final, liste as telas que não conseguiu capturar e o motivo de cada uma.
```

---

## Modos Auxiliares (Skills Externas de Uso Geral)

Esta seção é diferente das anteriores. As skills aqui não resolvem uma demanda de SEI: elas mudam o modo como o agente trabalha em qualquer prompt deste arquivo. O `caveman` muda como o agente escreve, e o `grill-me` muda como o agente entrevista você.

As duas são opcionais e nenhuma liga sozinha. O agente nunca aciona esses modos por conta própria: eles só entram se você os invocar.

Nenhum desses modos afrouxa o `AGENTS.md`. Permissão e link assinado, transação, auditoria, encoding e o `php -l` obrigatório continuam valendo integralmente. Se a instrução do modo colidir com uma regra do `AGENTS.md`, vale o `AGENTS.md`.

Envie o comando sozinho, em uma mensagem separada, antes do prompt real. O `caveman` continua ativo nas respostas seguintes até você desligá-lo ou até a sessão acabar. O `grill-me` vale só para a resposta que ele gera.

### Interrogar um plano ou um pedido utilizando o grill-me

Use antes de aprovar um plano ou antes de escrever um pedido. São três momentos típicos: antes do `/speckit-specify`, quando a tarefa ainda está só na sua cabeça e você não sabe como escrever o pedido; entre o `/speckit-specify` e o `/speckit-plan`, para interrogar a especificação antes de aprová-la; e antes de dar o OK no protocolo de execução dos prompts deste arquivo. Quando a entrevista vier antes do `/speckit-specify`, peça no fim o texto do pedido da fase, pronto para colar. Comece em uma janela nova.

A entrevista vem em rodadas. Cada rodada traz as perguntas que já dá para responder agora, numeradas e com a resposta que o agente recomenda, e o agente espera as suas respostas antes de abrir a rodada seguinte. Quando a pergunta puder ser respondida lendo o código, o agente busca o dado em vez de perguntar. A entrevista acaba quando não sobra pergunta em aberto. Nada é gravado em arquivo: se quiser guardar o que ficou decidido, peça no fim da entrevista.

Não peça a entrevista nem descreva o formato das perguntas: a skill já cuida das duas coisas. Diga só três coisas: o que vai ser interrogado, a decisão que ainda está em aberto e o que mais preocupa você. Responder "tanto faz" ou concordar com tudo esvazia a entrevista: são as suas objeções que fazem o agente mudar de direção.

**Prompt:**

```text
/grill-me

<o plano, a spec ou a decisão a ser interrogada>

Ainda em aberto: <a decisão que você não tomou>

Me preocupa: <o que mais preocupa você>
```

**Exemplo preenchido, interrogar um plano do Speckit:**

```text
/grill-me

O plano gerado pelo /speckit-plan para o relatório de demandas por tema do módulo relacionamento-institucional.

Ainda em aberto: se o relatório entra como opção nova no menu do módulo ou como aba dentro da listagem de temas que já existe.

Me preocupa: recurso e perfil novos no SIP, desempenho da consulta quando um tema tem muitas demandas, e o que a tela mostra para demandas sem tema associado.
```

### Comprimir a resposta utilizando o caveman

Use quando a sessão for gerar texto longo, como a revisão técnica de um módulo inteiro, e você quiser o conteúdo sem a prosa em volta. O `caveman` corta artigo, ressalva e frase de cortesia. Ele não corta conteúdo técnico: termo técnico, trecho de código, nome de classe ou de API e mensagem de erro saem literais, iguais ao modo normal. Código, mensagem de commit e descrição de PR também continuam em texto normal.

A skill tem seis níveis, e três servem para o trabalho neste repositório. O `lite` mantém frase completa e tira só o excesso. O `full` é o padrão e usa frase fragmentada. O `ultra` abrevia palavra de prosa (DB, config, req) e nunca abrevia nome de função, símbolo de código ou mensagem de erro. Os outros três (`wenyan-lite`, `wenyan-full` e `wenyan-ultra`) escrevem em chinês clássico e não têm uso aqui.

Na sequência, na mesma janela, envie o prompt real. Exemplo: envie `/caveman full` e depois o prompt de "Revisar um módulo ou um arquivo" deste arquivo, para receber o mesmo relatório sem o texto de apoio. Para voltar ao normal, envie `stop caveman`.

O bloco abaixo não tem campo para preencher, então já é o texto final para copiar.

```text
/caveman full
```

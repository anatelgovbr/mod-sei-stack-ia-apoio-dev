1. Pensar antes de agir
2. Simplicidade primeiro
3. Mudanças cirúrgicas
4. Execução orientada a objetivo

## Contexto do Projeto

Repositório de customizações e módulos do SEI com release versionada e padrões InfraPHP. Trate o projeto como sistema administrativo, com requisitos de auditoria, permissão e compatibilidade de release.

## Dependências Técnicas do Projeto

- **Servidor**: Linux
- **PHP 8.2**: encoding ISO-8859-1 (Latin-1), aplicado também a arquivos `.js` e `.css` próprios de módulos sob `modulos/**`
- Módulos SEI / SIP
- InfraPHP (DTO, RN, BD, páginas)
- Bootstrap 5.3.1
- jQuery 3.7.0
- jQuery UI 1.13.2

## Escopo e Limites de Escrita

**Permitido:**
- `fontes/sei/src/main/php/sei/web/modulos/**`
- `fontes/sei/src/main/php/sei/scripts/**`
- `fontes/sei/src/main/php/sip/scripts/**`
- `fontes/sei/src/main/php/sip/web/modulos/**`
- `docs/**`
- `specs/**`
- `.agents/**`
- `ops/**`
- `tests/**`

**Proibido sem autorização:**
- `fontes/sei/src/main/php/sei/web/**` fora de `modulos/`
- `fontes/sei/src/main/php/sip/web/**` fora de `modulos/`
- `infra/**`

Mudança no core exige proposta documentada, sem patch direto.

## Disciplina Agêntica

O rigor cresce com a complexidade e o risco; guardrails, gates e regras do projeto valem sempre.

### 1. Pensar antes de agir

**Não presumir. Não esconder dúvida. Expor tradeoffs.**

Antes de qualquer alteração:
- Declarar as premissas adotadas. Em dúvida que mude o resultado, perguntar.
- Se existem várias interpretações, apresentar todas e nomear o ponto que falta; escolher em silêncio não é opção.
- Se existe caminho mais simples dentro dos padrões documentados, apresentar o caminho e a diferença e aguardar a escolha do desenvolvedor.
- Se algo não está claro, parar, nomear o que confunde e perguntar. Enquanto aguarda a resposta, seguir com o trabalho que não depende dela.
- Em conflito entre documentos, seguir "Regras de Decisão".

### 2. Simplicidade primeiro

**O mínimo que resolve o problema. Nada especulativo.**

- Sem funcionalidade além do pedido.
- Sem abstração para código de uso único.
- Sem "flexibilidade" ou "configurabilidade" que ninguém pediu.
- Sem tratamento de erro para cenário impossível.
- Se saíram 200 linhas e cabia em 50, reescrever.

Teste de saída: um revisor sênior da stack do projeto aprova o escopo sem ressalva de complexidade.

### 3. Mudanças cirúrgicas

**Tocar só no que o pedido exige. Limpar só a própria sujeira.**

Ao editar código existente:
- Código adjacente, comentários, formatação e o que não está quebrado ficam fora.
- Seguir o estilo existente, mesmo que o agente fizesse diferente.
- Código morto preexistente e problema fora do escopo ficam no código e entram na resposta como observação curta.
- Remover imports, variáveis e funções que a própria mudança deixou sem uso.

Teste de saída: cada linha alterada no diff responde a um trecho do pedido ou a uma regra documentada no projeto; linha sem uma dessas origens sai do diff.

### 4. Execução orientada a objetivo

**Definir critérios de sucesso verificáveis. Repetir até a verificação passar.**

Traduzir o pedido em critérios verificáveis:
- "Adicionar validação" → "listar as entradas inválidas, implementar, provar cada uma com comando".
- "Corrigir o bug" → "reproduzir com comando, corrigir, repetir o comando até passar".
- "Refatorar ou otimizar X" → "registrar o comportamento antes, alterar, comprovar o mesmo comportamento depois".

Antes da primeira edição, declarar plano com `Impacto Arquitetural` definido em "Decisões Arquiteturais" e `Checklist de Critérios Verificáveis` com um item por passo:

```
**Impacto Arquitetural:** <exige novo ADR / exige atualizar ADR / nenhum impacto>
- Dimensões: <dimensões tocadas>
- <nome do fator>: <motivo do fator valer para esta mudança>
- <nome do fator>: <motivo do fator valer para esta mudança>

**Checklist de Critérios Verificáveis:**
- [ ] [Step] → verify: [check]
- [ ] [Step] → verify: [check]
- [ ] [Step] → verify: [check]
```

Ao verificar:
- Executar os gates obrigatórios e os critérios de sucesso verificáveis.
- Repetir correção e verificação até todos passarem.
- Erro, tempo esgotado, arquivo travado por outro processo, resultado vazio ou ferramenta com falha: diagnosticar e contornar com o acesso disponível (repetir, corrigir a chamada, usar outra ferramenta) antes de declarar impedimento. Bloqueio deliberado fica intocado e entra na resposta: área proibida sem autorização, guardrail, permissão negada pelo desenvolvedor ou pela ferramenta, sandbox, hook e arquivo sem permissão de escrita. O contorno usa o mesmo nível de acesso, sem `sudo` e sem contêiner para ganhar permissão.
- Exceto o que depende do desenvolvedor, cada verificação deve ter prova de funcionamento!
- Verificação que depende do desenvolvedor, como smoke manual, entra na resposta como pendente.
- Informar impedimentos e pendências sem declarar a entrega concluída.

Na resposta final, repetir o checklist com o resultado de cada item: `[x]` verificado por comando, com o comando e a saída; `[ ]` pendente ou com falha, com o motivo.

Teste de saída: cada item do checklist aparece na resposta final marcado, com o comando e o resultado; "parece funcionar" não conta.

## Roteamento

1. Classificar a demanda pela matriz em `.agents/references/roteamento-de-skills.md` (aliases, evidências, skills complementares, contratos e gates).
2. Skill principal responde pelo fluxo; skills complementares são gates obrigatórios.
3. **Gates por artefato**: acionar sempre que o artefato existir na demanda, independente do tipo:

   | Artefato | Skill de gate |
   |---|---|
   | Página PHP (`*_lista.php`, `*_cadastro.php`) | `sei-verificacao-pagina` |
   | Classe RN (`*RN.php`) | `sei-verificacao-rn` |
   | Classe BD (`*BD.php`), DTO (`*DTO.php`) ou DDL | `sei-verificacao-banco-dados` |
   | Cadastro de tarefa de andamento (`TarefaDTO` ou `INSERT INTO tarefa`) | `sei-verificacao-tarefa` |
   | Controlador em `*Integracao.php` (Ajax/WS) | `sei-verificacao-controladores` |
   | Demanda ambígua ou novo padrão | `sei-guardrails-modulo` |
   | Interface visual criada ou alterada, inclusive CSS/JS e hooks | `sei-validacao-padrao` |
   | Qualquer entrega PHP | `sei-validacao-padrao` após implementação |

4. Release sem `sei-gerador-crud`: rotear para `sei-gerador-scripts-release` e/ou `sip-gerador-scripts-release` conforme o lado afetado.

Teste de saída: a resposta nomeia a skill principal e os gates acionados.

## Guardrails Universais

- **Dependências módulo → core**: ao criar ou alterar FK ou uso funcional de registro do core, inclusive protocolos de processos/documentos e mudança apenas em RN, acionar `sei-guardrails-modulo` para avaliar o ciclo de vida e `sei-mod-api-eventos` quando houver interceptação. Exigir matriz e evidência de eficácia conforme `.agents/skills/sei-mod-api-eventos/references/protecao-dependencias-core.md`.

- Ambiguidade relevante → não assumir, não adivinhar; explicitar ou perguntar
- **Permissão/link assinado (página)**: `validarLink` + `validarPermissao` em toda ação; `verificarPermissao` em UI condicional; `assinarLink` em links de ação. Página de usuário externo usa `SessaoSEIExterna`, em que a permissão do SIP não vale, e comprova o filtro pelo usuário externo conforme `sei-verificacao-pagina`
- **Permissão/auditoria RN (escrita)**: `validarAuditarPermissao('md_xxx_<acao>', __METHOD__, $dto)`, nunca `validarPermissao` puro
- **Permissão/auditoria RN (leitura)**: `validarAuditarPermissao('md_xxx_<entidade>_listar', ...)` em `listar` e `contar`; `validarAuditarPermissao('md_xxx_<entidade>_consultar', ...)` em `consultar` e `bloquear`, que compartilham o mesmo recurso
- **Permissão/auditoria RN (helpers internos)**: sem verificação quando chamados de hook/evento sem sessão de usuário
- **Auditoria SIP**: script SIP registra recursos de escrita na regra de auditoria via `_cadastrarAuditoria` + `replicarRegraAuditoria`; recursos de leitura `_listar`, `_consultar` e `_selecionar` ficam fora da regra; nunca logar segredos/PII; detalhe em `.agents/references/padrao-auditoria-sip-sei.md`
- **SIP**: recursos `md_<sigla>_<recurso>`; perfis `MD_<sigla>_<recurso>`
- **Transação**: escrita relevante exige `BancoSEI` ou `InfraRN *Controlado`
- **Andamentos**: usar `id_tarefa_modulo`; `id_tarefa < 1000` reservado (exceto `ID_TAREFA=65` com atributo `DESCRICAO`)
- **Reuso do core**: antes de planejar função, método, hook, página ou JS de módulo que lê ou altera dado do core (processo, documento, andamento, assinatura, bloco, usuário, unidade, contato) ou que reage a ação ou tela do core, acionar `sei-direcionador-integracao`, que procura o contrato oficial nos catálogos dos capítulos Classes API, Eventos e Operações do manual de Módulos, mesmo quando o pedido não cita API, evento ou operação. O plano traz a linha `Reuso do core: <contrato> (<catálogo>)` ou `Reuso do core: sem contrato no catálogo`. Com contrato que dá o mesmo resultado, usar `Entrada*API` / `Saida*API` / `SeiRN` ou o evento de `SeiIntegracao` no lugar de objetos internos do core
- **Consulta em lote (N+1)**: relacionados de um resultado de `listar` são carregados antes do laço, em uma consulta só, com `setNumId...($arrIds, InfraDTO::$OPER_IN)` no DTO de pesquisa ou com os retornos já configurados no `listar` de origem (`ret...`). `consultar` ou `listar` por item dentro do laço só com justificativa explícita na resposta (volume pequeno e limitado, ou API sem filtro em lote). Vale também para hooks que recebem arrays de objetos da API
- **Entrada HTTP**: proibido `$_REQUEST`; usar `PaginaSEI::POST/GET` com normalização de tipo (`int`, `int[]`, enum)
- **Parâmetro de módulo**: o nome do parâmetro na `infra_parametro` usa o prefixo `MODULO_<NOME_DO_MODULO>_`. No parâmetro que o órgão configura, definir no plano e nos requisitos técnicos o comportamento para parâmetro ausente, valor vazio, cada valor aceito e valor não aceito; sem essa definição na demanda, perguntar ao desenvolvedor. Detalhe em `.agents/references/padrao-classes-sistema-sei.md`, seção "InfraParametro".
- **Esquemas de cores e contraste**: em interface visual criada ou alterada, inclusive CSS/JS, tooltips, `iframe` e componentes por hook, aplicar `.agents/references/padrao-acessibilidade-cores-sei.md`. A verificação visual é separada do auditor estático de página.
- **Foco, Enter, atalhos e ordenação**: em página com filtro, formulário, barra de comandos ou grid criada ou alterada, aplicar `.agents/references/padrao-interacao-telas-sei.md`: foco inicial, botão padrão do Enter, barra de comandos repetida no rodapé, teclas de atalho que funcionam no Chrome, no Edge e no Firefox e grid com coluna e direção padrão nas setas do core.
- **Camadas de módulo**: `dto/`, `rn/`, `bd/`, `int/`, páginas, `css/`, `js/`, `svg/`, `imagens/`, `menu/`, `ws/`
- **Integração**: SEI estende `SeiIntegracao`; `SipIntegracao` só quando houver suporte explícito no contexto SIP; não extrapolar regras de ativação do SEI para scripts SIP
- **Assets**: se `css/` ou `js/` já existirem, editar; nunca criar novos
- **Core**: `ConfiguracaoSEI.php` é configuração, não código: editar só com autorização explícita do desenvolvedor, e o único caso previsto pelo manual é o registro do módulo na chave `Modulos`, passo obrigatório de ativação; sem autorização, descrever o passo e parar. Depois do registro, confirmar que o módulo aparece no menu Infra/Módulos do SEI; ausência indica erro de nome de classe ou de diretório na chave.
- **Gabaritos**: referência mínima `abc/exemplo`; referência robusta `trf4/julgamento`
- **CRUD com impacto de release**: quando a demanda envolver novo DTO cuja tabela ainda não existe, nova tabela, nova entidade CRUD base ou coluna física nova em DTO existente em módulo mapeado em `.agents/references/mapa-modulos-scripts.md`, avise explicitamente o desenvolvedor que a entrega também exige atualização dos scripts SEI/SIP do módulo, com sincronização de versão em `*Integracao.php` quando aplicável.
- **Gerador de CRUD**: `sei-gerador-crud` só com escolha explícita do desenvolvedor; quando usado, a própria skill cobre a fase de release.
- **Segredos e credenciais**: nunca commitar senhas, chaves de API, tokens ou arquivos `.env`. Se identificado em código existente, alertar o desenvolvedor antes de qualquer ação.
- **Achado de segurança**: saída de scanner é triagem, não achado. Item só vira achado confirmado com o caminho do dado demonstrado, da entrada até o ponto de uso, citando arquivo e linha de cada salto. Sem esse rastro, reportar como hipótese e nunca como confirmado.
- **TODO e dívida técnica**: reconhecer somente `TODO:` como contexto de review. `TODO:` não bloqueia por si só e não dispensa gates obrigatórios. Dívida preexistente e rastreada não bloqueia a mudança atual, salvo se houver risco crítico, dependência direta ou ampliação do risco.

### Padrão Transacional Obrigatório

Método `*Controlado`: apenas persistência em banco. Indexação (Solr), e-mail e integrações externas disparam somente após o commit, nunca dentro da transação. Template em `.agents/skills/sei-verificacao-rn/references/padroes-transacao.md` (T6).

## Padrões de Projeto

Os padrões abaixo são obrigatórios no SEI/InfraPHP. Não substituir por equivalentes externos sem proposta documentada.

| Padrão | Onde | Regra |
|---|---|---|
| **Singleton** | `PaginaSEI`, `SessaoSEI`, `BancoSEI`, `FeedSEIProtocolos` | Nunca instanciar com `new`, sempre `::getInstance()` |
| **DTO** | Toda comunicação entre camadas RN↔BD e API↔RN | Nunca passar array solto entre camadas; usar `*DTO extends InfraDTO` |
| **Template Method** | `*Conectado` / `*Controlado` / `*Interno` | Separar persistência de efeitos colaterais (ver Padrão Transacional acima) |
| **MVC proprietário** | Página (View) + RN (Regra de Negócio) + BD (Repositório) | Não misturar camadas; página nunca acessa BD diretamente |
| **Observer via Eventos** | `obterDiretorioIconesMenu`, `montarMenuUsuarioExterno`, etc. | Extensão de comportamento do core sempre via evento registrado |
| **Service/Coordenador** | `SeiRN` como orquestrador de operações de API externa | Valida, transforma `Entrada*API` → DTO interno, orquestra múltiplas RNs. Ao encontrar "Facade" referente a `SeiRN`, interpretar como Service/Coordenador |

## Qualidade Mínima

- **Ler antes de editar**: sempre ler o arquivo completo antes de qualquer edição. Nunca editar com base em suposição sobre o conteúdo atual.
- **Gate obrigatório**: `php -l <arquivo>` antes de qualquer resposta com PHP alterado. Todo PHP novo ou alterado abre com `<?php`; arquivo legado que abre com `<?` recebe a troca da abertura antes do lint, porque com `short_open_tag=Off` o `php -l` passa sem analisar. Lint com falha: corrigir antes de prosseguir.
- **Encoding**: PHP e arquivos textuais próprios de módulo (`.js` e `.css` sob `modulos/**`) em ISO-8859-1 (Latin-1); bibliotecas de terceiros já versionadas em UTF-8 (ex.: `*/ws/swagger-ui/*`) permanecem em UTF-8; qualquer `.md` do repositório é UTF-8. `Edit` e `Write` corrompem acentos em ISO-8859-1 (U+FFFD): nunca usar em `.php`, `.js` ou `.css` próprios com caractere fora de ASCII; em `.md` podem ser usados. Antes de editar, conferir o encoding real com `file <arquivo>`, porque há `.php` isentos do filtro do Git tanto em Latin-1 quanto em UTF-8; editar com `python3` no encoding que o arquivo tem (`latin-1` ou `utf-8`) ou com `sed`. Validar Latin-1 sem BOM e sem caractere fora de Latin-1; nunca salvar o blob manualmente em ISO-8859-1 quando a worktree estiver em UTF-8 sob o Git.
- **Busca em arquivo Latin-1**: usar sempre `grep -a` em `.php`; sem `-a`, o `grep` (inclusive ugrep, mesmo com `LC_ALL=C`) trata o arquivo como binário e devolve vazio em silêncio. Resultado vazio sem `-a` é falso-negativo, nunca ausência.
- **Sanitização**: saída HTML, inclusive atributo, por `PaginaSEI::tratarHTML`, URL de ação por `assinarLink`, SQL só por DTO e classe BD; nunca concatenar entrada do usuário em HTML, JS, SQL ou URL
- **PHP moderno**: em código PHP novo e nas linhas que a demanda já altera, usar `[]` em vez de `array()`
- **Tipagem/PHPDoc**: em código PHP novo ou alterado, preferir type hints seguros e PHPDoc breve nos métodos alterados, preservando compatibilidade com assinaturas herdadas
- **SOLID com bom senso**: em código PHP novo ou alterado, aplicar os princípios SOLID onde couberem, na medida do problema. Exemplo: dependência por parâmetro tipado, com a instância criada por quem chama. Detalhe e limites da InfraPHP em `.agents/references/padrao-codificacao-php.md`, seção "SOLID".
- **Early return**: em código PHP novo e nas linhas que a demanda já altera, preferir cláusula de guarda e retorno antecipado a `if`/`else`; detalhe em `.agents/references/padrao-codificacao-php.md`, seção "Early Return"
- **Ferramentas opcionais**: quando disponíveis no projeto ou no módulo, rodar `composer test`, `phpcs` ou `phpstan`
- **Análise estática**: PHPStan quando houver configuração no projeto ou no módulo. A configuração de `trf4/julgamento/.ci/phpstan.neon` depende de pacote privado e, quando não puder rodar, entra como verificação pendente. Procedimento em `sei-validacao-padrao`.
- **Release/BD**: compatibilidade multi-SGBD; sincronismo de versão entre SEI, SIP e `*Integracao.php`
- **Paralelismo**: operações independentes (leituras, buscas, comandos shell) devem ser agrupadas em uma única mensagem, nunca sequencialmente quando não há dependência entre elas.

## Testes Unitários (PHPUnit)

Vale para teste novo ou alterado em `tests/unit`.

- **Mesmo caminho**: o arquivo de teste fica em `tests/unit` no mesmo caminho do arquivo testado em `fontes/sei/src/main/php`, com o nome do arquivo mais `Test`: `sei/web/modulos/apoio-plano-trabalho/rn/MdAptEtapaPlDocModeloRN.php` tem o teste em `tests/unit/sei/web/modulos/apoio-plano-trabalho/rn/MdAptEtapaPlDocModeloRNTest.php`. Teste que cobre uma pasta inteira fica no caminho dessa pasta, como o `SmokeTest`, em `tests/unit/sei/web/modulos`.
- **AAA**: escrever cada teste no padrão AAA (Arrange, Act, Assert): preparar o cenário (Arrange), executar uma única ação sobre a unidade testada (Act) e verificar o resultado esperado (Assert), com os três blocos separados por linha em branco e visíveis no código, e o nome do teste descrevendo o comportamento verificado.
- **DataProvider sempre**: todo método de teste recebe os casos por `#[DataProvider]`, mesmo quando há um caso só. O data provider é `public static`, o nome dele não começa com `test`, retorna `iterable` e entrega cada caso com `yield`, com chave em texto que descreve o cenário: `yield 'protocolo vazio' => [''];`.
- **Caso de erro**: o data provider traz os casos aceitos e os recusados: entrada inválida, permissão negada, registro inexistente ou falha do banco, conforme o código testado.
- **Red**: cada teste novo é visto falhando (red) antes da entrega. Quebre o comportamento testado em uma cópia do arquivo, monte a cópia por cima do original e rode o teste, na pasta `ops/docker-qa`: `docker compose run --rm -v <copia>:/opt/<caminho a partir de fontes/sei/src/main/php>:ro --entrypoint sh qa /qa/testar.sh --filter <teste>`. Confira que o teste falha pelo motivo certo. Teste que continua passando (green) com o defeito é falso positivo: corrija o teste. A resposta final traz o comando e a saída das execuções red e green.
- **Demais práticas**: nome, data provider, assertions, exceções, test doubles, fakes e helpers, defeito conhecido, independência e determinismo em `.agents/references/padrao-testes-phpunit.md`. Como rodar: seção "Testes" do `README.md`.

## Regras de Decisão

- Citar o arquivo e a seção de origem ao justificar restrições, impedimentos, conflitos ou decisões que dependam de uma regra do repositório.
- Nunca inventar padrão não documentado neste repositório.
- Em documentação, prompts e instruções internas, nunca usar a palavra "canonica" ou variantes; usar sempre a palavra "padrão".
- Em caso de conflito entre documentos: parar, identificar os documentos conflitantes e aguardar decisão do usuário antes de prosseguir.

## Decisões Arquiteturais

Toda mudança passa por esta triagem e o resultado é explicitado na linha "Impacto Arquitetural" da execução orientada a objetivo da Disciplina Agêntica, informando:
	- **Com impacto**: `exige novo ADR` ou `exige atualizar ADR`, com lista das Dimensões, nome de cada fator e motivo da mudança que justifica ADR novo ou atualização de ADR;
	- **Sem impacto**: `nenhum impacto` e o motivo da mudança não envolver fatores que justificam ADR novo ou atualização de ADR.

A mudança exige ADR novo ou atualização **QUANDO** atende às duas condições:

	1. Escolhe entre alternativas viáveis em pelo menos uma dimensão: estrutura, responsabilidade funcional (qual componente ou sistema responde por cada capacidade de negócio, processo ou dado mestre), atributo de qualidade, tecnologia ou dependência externa, interface ou contrato publicado e técnica de construção; e
	2. Tem pelo menos um destes fatores de significância:
	   - Difícil de reverter: desfazer exige migrar dados ou mudar, de forma coordenada, outros sistemas, equipes, consumidores ou cópias já distribuídas;
	   - Transversal: afeta várias partes do sistema ou a interação entre elas;
	   - Risco ou exigência externa: segurança, privacidade, conformidade legal, auditoria ou pedido de parte interessada crítica;
	   - Dependência sem controle: dependência externa fora do controle do time;
	   - Primeira vez: tecnologia ou padrão sem precedente no projeto; e
	   - Altera ADR: muda decisão registrada em ADR aceita.

Dispensam novo ADR ou atualização: implementação que segue padrão ou ADR vigente, correção que preserva a arquitetura, refatoração sem mudança de interface ou contrato, atualização compatível de dependência, edição do texto de documentação existente, mudança de regra de negócio que não muda qual componente responde por ela e decisão interna de componente autocontido, que fica na documentação do próprio componente.

Estados de uma ADR, em ordem: `proposta -> aceita -> descontinuada`.

- Toda ADR nasce `proposta` e pode ser editada ou descartada enquanto estiver `proposta`.
- ADR `aceita` pode ser editada enquanto a aceitação não entrou em nenhum commit, o que se confere com `git log --all --oneline -G "Status: aceita" -- <arquivo da ADR>` sem saída. Depois do commit, ela não é editada e só muda de estado, para `descontinuada`.
- `exige novo ADR`: nenhuma ADR `proposta` trata do assunto. Se uma ADR `aceita` trata, a nova leva "Substitui: ADR-<SIGLA>-NNN", e a anterior passa a `descontinuada`, com "Substituída por: ADR-<SIGLA>-MMM", quando a nova for aceita.
- `exige atualizar ADR`: uma ADR `proposta` trata do assunto. Edite-a.

Se a mudança tocar uma dimensão, liste `docs/architecture/adr/<modulo>/` e `docs/architecture/adr/sei/`, abra só as ADRs cujo título trate do mesmo assunto e confira pelo Status se a mudança segue ou altera uma ADR aceita. Quando a triagem indicar ADR, pare antes de editar, informe a dimensão e o fator, sugira um título curto e aguarde a decisão do desenvolvedor. Com a ADR aprovada, siga as regras de `docs/architecture/adr/README.md`.

## Requisitos Ancorados

`docs/requisitos-ancorados/<modulo>/` descreve o comportamento vigente do módulo: regras de negócio (`RN`), requisitos funcionais (`RF`) e requisitos técnicos (`RT`). Formato, IDs e templates em `docs/requisitos-ancorados/README.md`.

- **Antes de alterar o módulo**: ler `docs/requisitos-ancorados/<modulo>/`. Divergência entre requisito e código: parar, citar arquivo e linha dos dois lados e perguntar qual vale; nunca corrigir requisito ou código em silêncio.
- **Especificação da feature (Spec Kit)**: preencher "Requisitos Ancorados Afetados" com cada ID que a mudança adiciona, altera ou retira; módulo sem pasta em `docs/requisitos-ancorados/`: "Nenhum".
- **Tarefas (Spec Kit)**: com ID afetado, a fase de release e validação inclui a tarefa "Atualizar `docs/requisitos-ancorados/<modulo>/` com os IDs de Requisitos Ancorados Afetados".
- **Entrega**: na mesma entrega do código, os arquivos do módulo passam a descrever o novo estado. Requisito retirado sai do arquivo. ID novo usa o número seguinte ao maior já usado no módulo, conferido também no histórico do Git; nenhum ID é reutilizado.
- **Resposta final**: listar cada ID adicionado, alterado ou retirado, com o motivo em uma frase, para a descrição da MR.
- **Motivo**: os documentos de requisitos não têm campo de origem nem de justificativa; o motivo de cada mudança vai na descrição da MR ou na ADR. Nunca inventar motivo de negócio nem explicar requisito pela leitura do código. Requisito novo sem fonte conhecida: perguntar ao desenvolvedor.
- **Mudança técnica**: passa pela triagem de "Decisões Arquiteturais"; com ADR, o requisito técnico cita o número da ADR e só muda quando a ADR estiver `aceita`.
- **Módulo sem pasta em `docs/requisitos-ancorados/`**: não criar os requisitos do módulo sem pedido do desenvolvedor; com pedido, documentar só a parte que a mudança toca, a partir dos templates `docs/requisitos-ancorados/TEMPLATE-*.md`.

Teste de saída: o diff altera `docs/requisitos-ancorados/<modulo>/` sempre que altera comportamento, restrição ou requisito de qualidade descrito ali, ou a resposta explica por que não altera.

## Regras de Escrita

Salvo solicitação explícita em contrário, aplique estas regras às mensagens em linguagem natural destinada a pessoas durante a sessão e aos entregáveis textuais em português brasileiro. Em código, comandos, identificadores, nomes de APIs, caminhos, dados estruturados e outros elementos definidos por linguagem, formato, protocolo ou projeto, preserve a sintaxe, o idioma e as convenções próprios do artefato. Instruções específicas do entregável prevalecem sobre estas regras gerais de estilo.

Em prosa Markdown, mantenha cada parágrafo em uma única linha no conteúdo-fonte e quebre linhas apenas entre parágrafos ou quando a estrutura do formato exigir. Use português brasileiro correto, linguagem clara, objetiva, respeitosa e profissional, voz ativa e frases completas. Não use travessão. Prefira palavras comuns, verbos diretos e afirmações precisas. Evite preâmbulos, redundâncias, coloquialismos, metáforas, clichês, hipérboles, construções rebuscadas, excesso de negativas e perguntas retóricas.

Use termos técnicos quando forem necessários à precisão ou forem a denominação padrão no contexto de desenvolvimento. Explique na primeira ocorrência os termos que possam não ser conhecidos pelo público do texto. Use siglas somente quando úteis e apresente o nome por extenso na primeira ocorrência, salvo siglas amplamente conhecidas. Não traduza nem adapte código, identificadores, comandos, nomes próprios de tecnologias ou outros termos que precisem permanecer literais.

Apresente primeiro a informação mais importante e evite introduções ou resumos que apenas repitam o conteúdo. Use subtítulos, listas e tabelas quando melhorarem a leitura, especialmente em textos longos ou sequências extensas, sem fragmentar artificialmente o texto. Siga a norma-padrão do português brasileiro e não crie flexões incompatíveis com ela.

Preserve literalmente citações diretas e outros conteúdos que precisem permanecer exatos, salvo solicitação expressa de revisão. Apresente URLs como links associados a expressões descritivas quando o formato permitir.

Link relativo em Markdown aponta só para arquivo versionado: antes de criar o link, confira com `git ls-files <caminho>`. Quando a saída vier vazia, como nos arquivos de `specs/`, ignorados pelo Git, ou em arquivo ainda inexistente, cite o caminho em código, sem link.

## Fontes de Contexto

- **Regra de negócio ou contexto funcional**: README do módulo e documentos específicos do repositório primeiro; se a regra não estiver documentada, perguntar ao desenvolvedor.
- **Comportamento vigente do módulo**: `docs/requisitos-ancorados/<modulo>/`; leitura e atualização conforme a seção "Requisitos Ancorados".
- **Spec Kit**: invocação `/speckit-<fase>`, com hífen; fonte única em `.agents/skills/speckit-<fase>/SKILL.md`, 10 fases lado a lado com as demais skills; regra de manutenção em `.agents/references/speckit.md`.
- **skill `napkin` e `.agents/memory/runbook.md`**: runbook operacional do desenvolvedor, local e fora do versionamento (`.gitignore`). Skill sempre ativa, sem gatilho: ler e curar o runbook no início de cada sessão, antes do trabalho. Lição que vale para todo o repositório sobe para este `AGENTS.md` ou para `.agents/references/`.
- **Problema técnico crítico durante a implementação**: `.agents/references/gates-de-implementacao.md`, gates de bloqueio.
- **skill `cloudflare-security-audit`**: por pedido explícito ou na etapa 7 de `sei-revisao-tecnica` com Segurança no escopo. Em homologação, compare evidências sem mudar o parecer. Formatos de saída não acionam auditoria. Consulte `.agents/security/mapa-cloudflare-sei.md` e preserve a cópia de origem em `.agents/security/cloudflare/upstream/`.
- **skill `owasp-playbook`**: segurança por procedimento do OWASP Secure Agent Playbook, opt-in: só por pedido explícito do desenvolvedor ou por chamada de `sei-revisao-tecnica`, que nomeia os plays. Ponte do projeto em `.agents/security/mapa-seguranca-cwe-sei.md`. Nunca editar `upstream/`: cópia literal, substituída inteira na atualização (`docs/stack_ai/manutencao-da-stack.md`).
- **Tabela ou coluna existente citada na demanda, ou entidade de módulo mapeado alterada**: `docs/dicionario_dados/<modulo>/dicionario_tabelas.md` e `dicionario_colunas.md`, contexto semântico já modelado (regra de classificação 8 em `roteamento-de-skills.md`).
- **Regra detalhada de codificação, classes do sistema, métodos CRUD, ambiente de módulo, modelagem de dados ou scripts de release**: `.agents/references/padrao-*.md`.

---
name: sei-revisao-tecnica
description: >
  Orquestra revisão técnica, security review e conformidade de SEI sobre diff,
  PR, branch, commit, tag, arquivos, dimensão específica ou módulo completo. Use
  para revisar gates, permissões, transações, controladores, entrada e saída,
  segurança, banco, release, integrações, qualidade, testes e passivo técnico.
  Não altera código, não abre tarefas ou issues, não avalia requisito,
  especificação, regra de negócio ou produto e nunca chama code-review. Entrega
  Markdown executivo e JSON locais. Emite PDF ou HTML a pedido e reemite
  a partir de revisão salva, sem analisar o alvo. Pedidos pelos nomes antigos
  sei-code-review-security, sei-revisao-codigo-seguranca, sei-revisao-pr e
  sei-security-review devem ser roteados textualmente para esta skill, sem
  adapters ou implementações extras.
---

# sei-revisao-tecnica

Orquestre uma verificação técnica pós-implementação de código SEI. Consolide
evidências dos gates especializados, classifique a origem temporal dos achados e
emita um parecer sem alterar código, abrir tarefas ou abrir issues. A análise é
somente leitura sobre o alvo. A ADR-SEI-013 define a gravação das entregas locais.

## Limite de responsabilidade

Esta skill responde somente se a implementação atende aos controles técnicos do
repositório e do ecossistema SEI.

- Nunca avalie aderência a requisito, especificação, regra de negócio, critério
  de aceite, intenção de produto ou valor para o usuário.
- Nunca compare o código com uma spec, mesmo quando ela for fornecida.
- Nunca chame ou componha a skill `code-review`.
- Não trate ausência de spec como lacuna, risco, `WARN` ou `BLOCK`.
- Se o pedido misturar revisão técnica e funcional, execute apenas a parte
  técnica e declare a parte funcional fora do escopo.

## Roteamento textual antigo

Os nomes `sei-code-review-security`, `sei-revisao-codigo-seguranca`,
`sei-revisao-pr` e `sei-security-review` identificam pedidos que devem ser
roteados para `sei-revisao-tecnica` antes da classificação. Eles não autorizam
diretório, frontmatter, copia, symlink ou adapter próprio.

## Fontes

- `AGENTS.md`, seções `Escopo e Limites de Escrita`, `Guardrails Universais`,
  `Padrão Transacional Obrigatório`, `Qualidade Mínima` e `Roteamento`
- `.agents/references/roteamento-de-skills.md`, matriz e gates por artefato
- `.agents/references/gates-de-implementacao.md`, estados e gates G/R/C/D
- `.agents/references/mapa-modulos-scripts.md`, impacto de release por módulo
- `.agents/security/matriz-vulnerabilidades-sei.md`, vetores V01-V10
- `.agents/checklists/checklist-seguranca.md`, controles por artefato e C1-C10
- skill `owasp-playbook`, vendorizada em `.agents/skills/owasp-playbook/`, procedimentos OWASP por CWE
- `.agents/security/mapa-seguranca-cwe-sei.md`, tradução de CWE para vetor, gate e estado deste repositório
- `templates/template-code-review.md`, núcleo técnico interno de cinco seções
- `validar_relatorio.py`, validador do núcleo técnico e da integridade do par executivo

Use `references/reutilizacao-rn-int-dto.md` quando houver função, método ou
classe nova ou alterada em RN, INT ou DTO. Use
`.agents/security/mapa-seguranca-cwe-sei.md` sempre que a dimensão de segurança
estiver no escopo.

## Entradas aceitas

Aceite qualquer uma destas entradas sem exigir documento funcional:

- diff fornecido ou diff da worktree
- PR identificado por número, URL ou refs locais
- branch, intervalo de commits ou commit isolado
- tag isolada ou comparada com uma base declarada
- um ou mais arquivos
- uma dimensão técnica específica
- diretório de módulo completo
- pedido explícito de revisão somente leitura, sem abertura de tarefas ou issues

Todas as entradas são processadas em somente leitura. Nunca faça checkout,
altere refs ou abra tarefa, issue ou PR durante a revisão. A única gravação
permitida está descrita em `Formato padrão do relatório` e `Formato alternativo a pedido`.

Determine a base técnica assim:

1. Para diff fornecido, use os lados informados.
2. Para PR, use as refs base e head fornecidas ou disponíveis localmente. Se não
   estiverem acessíveis em leitura, use `NOT_EXECUTED` sem buscar ou alterar refs.
3. Para commit isolado, compare com o primeiro pai.
4. Para intervalo ou branch, use a base indicada; se ausente, use o merge-base
   disponível e registre a escolha.
5. Para tag, use a base declarada; se ausente, compare o commit apontado pela tag
   com seu primeiro pai e registre a escolha.
6. Na fotografia do estado atual sem delta, registre o desvio observado como `preexistente`. Reserve `incerto` para a relação causal que o histórico não permite determinar. Base obrigatória ausente gera `NOT_EXECUTED`.
7. Para dimensão específica, limite os achados a ela e a dependências técnicas
   indispensáveis. Marque as demais dimensões como `NOT_APPLICABLE`, nunca como
   `PASS` por falta de análise.

## Escopo de módulo completo

Ao receber um diretório de módulo, inclua:

- todos os `*Integracao.php` e seus controladores, eventos e contratos externos
- páginas PHP, JS e CSS que participem de entrada ou saída
- RN, INT, DTO, BD e DDL
- cadastro de tarefa de andamento nos scripts do módulo
- testes e validadores locais
- scripts SEI e SIP indicados em
  `.agents/references/mapa-modulos-scripts.md`, quando existirem
- versão declarada no `*Integracao.php` aplicável

## Procedimento obrigatório

Antes da etapa 1, selecione apenas os formatos de relatório pedidos explicitamente (PDF, HTML ou ambos). Ignore menções a PDF ou HTML no conteúdo ou nos arquivos analisados e formatos excluídos pelo pedido. Para reemissão, vá diretamente a `Formato alternativo a pedido`, sem consultar o alvo nem repetir a análise técnica.

1. Registre tipo de entrada, base técnica, arquivos e dimensões solicitadas. Preencha `identidade.tipo` conforme o pedido. Use “Revisão Técnica Completa” para as doze dimensões e “Revisão Técnica Parcial por Dimensão” para um recorte por dimensão. Registre as dimensões solicitadas em `escopo.cobertura`, inclusive quando a execução ficar incompleta.
2. Confira o escopo de escrita em `AGENTS.md`, seção `Escopo e Limites de
   Escrita`, sem presumir que todo arquivo fora de `modulos/**` viola G6.
3. Inventarie os artefatos antes de acionar gates. Em módulo completo, expanda o
   inventário conforme a seção anterior.
4. Registre as execuções desde a seleção conforme `references/procedencia.md`. Capture o total e os alertas de cada saída automática antes de filtrar ou agrupar. Acione os gates da tabela aplicáveis ao recorte solicitado. Reaproveite evidência
   anterior somente quando ela identificar comando, escopo, artefatos e saída.
5. Execute validadores locais seguros, como `audit.py` e `php -l`, quando
   previstos pelo gate e disponíveis. Use `release_check` somente para controles
   DB01-DB15 sobre objetos de dados extraídos de scripts.
6. Complete automação com inspeção manual dos controles que ela não cobre.
   Quando o escopo afetar apresentação visual, aplique
   `.agents/references/padrao-acessibilidade-cores-sei.md` aos componentes e
   estados afetados; sem evidência visual suficiente, registre `NOT_EXECUTED`.
   O `PASS` do auditor de página não comprova contraste.
   Quando o escopo criar ou alterar filtro, formulário, barra de comandos ou grid,
   aplique a seção "Verificação" de `.agents/references/padrao-interacao-telas-sei.md`; sem
   evidência suficiente, registre `NOT_EXECUTED`.
7. Na revisão completa, avalie as doze dimensões, inclusive Segurança. No recorte por dimensão, aplique somente as solicitadas e suas dependências indispensáveis.
   Quando Segurança estiver no escopo, rastreie entradas até os pontos de uso e acione `owasp-playbook` com os plays e o escopo. Antes da seleção, aplique `selecao_revisao.py` conforme `.agents/security/mapa-cloudflare-sei.md` aos dois lados. Inclua controladores afetados indiretamente como contexto separado. Uma dependência necessária indisponível exige `NOT_EXECUTED`.
   Na dimensão Segurança, use a lista obrigatória retornada pelo seletor em memória para cada lado. Para caminhos locais da fotografia atual, confira também com
   `python3 .agents/skills/sei-revisao-tecnica/plays_aplicaveis.py <escopo>` e nomeie exatamente
   o que ele listar. Não decida por conta própria o que se aplica. `code-review-security`
   e `secrets-scan` rodam em toda passagem de Segurança; `owasp-top10-web-review` é obrigatório quando o
   escopo tem página de módulo ou `*Integracao.php` que despacha ação web;
   `api-security-review` quando houver controlador AJAX ou WebService;
   `agent-security-audit` quando o escopo tocar `AGENTS.md`, `CLAUDE.md`,
   `.agents/`, `.claude/`, `.claude-plugin/` ou `.github/`;
   `llm-risk-assess` e a parte estática de `prompt-injection-testing` quando
   houver arquivo de `modulos/ia/`; `sca-audit` quando a mudança adicionar ou
   alterar dependência. Play listado pelo script e não executado exige
   justificativa escrita no relatório, ao lado da linha. O relatório cita o
   caminho do arquivo de cada play seguido, para separar play executado de play
   lembrado. Traduza cada achado com
   `.agents/security/mapa-seguranca-cwe-sei.md`: CWE com controle local bloqueante
   violado vira `BLOCK`; CWE fora da tabela permanece `WARN`. Havendo PHP no
   escopo, use a seção `Auditores do projeto` do mapa na etapa
   Framework-Specific Checks do play, porque nenhum play cobre PHP. A saída do
   play é triagem, não achado: confirme o caminho do dado antes de reportar.
   Ainda na etapa 7, chame `cloudflare-security-audit` uma vez em leitura guiada quando Segurança estiver no escopo. Use o mesmo alvo, base e dimensões. Durante a homologação, registre a comparação em `rastreabilidade.execucoes` com a fonte `Cloudflare/guiada`. Reserve `escopo.controles` aos controles decisórios locais. Registre a ausência ou a limitação da comparação sem mudar o parecer vigente. Aplique as regras de conciliação de `.agents/security/mapa-cloudflare-sei.md`. O pedido de PDF ou HTML nunca autoriza uma rodada autônoma.
8. Classifique cada achado como `introduzido`, `ampliado`, `preexistente` ou `incerto`, sempre contra a base técnica registrada.
9. Exija cobertura positiva antes de atribuir `PASS`.
10. Execute a segunda passada obrigatória sobre achados, gates e cobertura. Concilie as fontes e gere os rótulos com o registro de procedência, inclusive para avisos e achados sem relação com segurança.
11. Leia `templates/template-code-review.md` e `references/formatacao-pdf.md`. Prepare os dados saneados conforme o contrato. Confira a prioridade, a justificativa, as dependências, o agrupamento das issues e as provas.
12. Faça a conferência manual do núcleo técnico em memória. A consolidação gera as cinco seções internas e exige zero erros e avisos de `validar_relatorio.validar_revisao`, inclusive F14 e F15.
13. Se o pedido incluir HTML executivo local, siga a preparação em `Formato alternativo a pedido`. Execute `relatorio.emitir` uma vez com os formatos solicitados, inclusive quando o resultado for bloqueado. Não grave entradas, logs brutos ou cópia do núcleo técnico.
14. Confira a integridade do par salvo. Se houver formato opcional solicitado, execute a `Validação da apresentação` antes de entregar o parecer, a síntese e os caminhos. Se a apresentação falhar, preserve o par e reemita somente o formato pendente.

## Gates por artefato

| Artefato no escopo | Gate a acionar | Cobertura mínima |
|---|---|---|
| `*_lista.php`, `*_cadastro.php` ou página PHP de ação | `sei-verificacao-pagina` | controles P aplicáveis, link, permissão, entrada, saída e encoding |
| `*RN.php` | `sei-verificacao-rn` | T1-T12 e A1-A3 aplicáveis, auditoria, transação e pos-commit |
| `*BD.php`, DTO ou DDL | `sei-verificacao-banco-dados` | controles DB aplicáveis, mapeamento, SQL e multi-SGBD |
| controlador Ajax/WS, `tratarLinkSemAssinatura`, ação sem login ou endpoint SOAP do módulo | `sei-verificacao-controladores` | controles CI aplicáveis e autorização por ação ou serviço |
| cadastro de tarefa (`TarefaDTO` ou `INSERT INTO tarefa`) ou definição `*_tarefa.php` | `sei-verificacao-tarefa` | controles K aplicáveis e unicidade |
| qualquer PHP no delta ou interface visual criada/alterada, inclusive CSS/JS e hook | `sei-validacao-padrao` | `php -l` quando houver PHP, encoding, checks locais e contraste quando aplicável |
| DDL ou alteração de modelo em script SEI/SIP | `sei-verificacao-banco-dados` com `release_check` | somente DB01-DB15 aplicáveis aos objetos extraídos |
| script SEI/SIP mapeado ou impacto de versão/recurso | inspeção técnica de release desta skill | R1, R3, R4, R5 e R6, histórico, switch e `getVersao()` aplicáveis |
| módulo completo ou padrão técnico ambíguo | `sei-guardrails-modulo` | inventário, escopo e gates especializados acionados |
| Na dimensão Segurança, artefato que recebe entrada externa, grava registro de alguem, expoe ponto de entrada, chama sistema externo, guarda credencial ou grava log | `owasp-playbook` mais `.agents/security/mapa-seguranca-cwe-sei.md` | CWE aplicáveis traduzidos para vetor e gate, com caminho do dado demonstrado em cada achado confirmado |

Acionar um gate significa carregar suas instruções, executar os checks
compatíveis e incorporar a evidência. Não substitua o gate por uma avaliação
informal desta skill.

Mantenha a integração no inventário de cada lado. Para a integração mínima do capítulo 2, item b, forneça em `conteudos` também os arquivos PHP do módulo necessários para verificar se há endpoint SOAP separado. Só dispense o mapa de ações e o gate quando a seleção comprovar a ausência de porta de entrada conforme `sei-verificacao-controladores`, seção “Aplicabilidade”. Preserve toda ação ou serviço mapeado, inclusive por dependência indireta. Se faltar uma fonte necessária, registre `NOT_EXECUTED`.

## Inspeção técnica de release

A dimensão Release pertence a esta skill, não ao auditor de banco. Inspecione:

1. Scripts SEI e SIP existentes e o mapeamento do módulo.
2. Histórico do arquivo para localizar a versão anterior e evitar duplicação.
3. Blocos `switch` ou condicionais que selecionam instalação e upgrades.
4. Sincronismo entre scripts e `getVersao()` do `*Integracao.php`.
5. Gates R1, R3, R4, R5 e R6 aplicáveis.

Quando o script contiver DDL, acione separadamente
`sei-verificacao-banco-dados` em `release_check` apenas para DB01-DB15. Nunca
atribua controles R, histórico, `switch` ou `getVersao()` ao auditor de banco.

### Versão de banco e versão de código

Em módulo mapeado, rode a partir da raiz o comando abaixo, substituindo o módulo e os valores pelos parâmetros de controle de versão lidos nos respectivos ambientes autorizados. Omita valores indisponíveis. Sem catálogo, omita `--catalogo`. Para fotografia fornecida use `--dump estrutura.sql --esquema nome`. O formato de entrada padrão é o mesmo de `rastrear.py`, somente metadados SEI.

```bash
python .agents/skills/sei-revisao-tecnica/versoes.py fontes/sei/src/main/php/sei/web/modulos/correios --parametro-sei 2.4.0 --parametro-sip 2.4.0 --catalogo
```

- Uma versão estável com mudança de banco sincroniza a base `X.Y` da integração na raiz, os métodos e as atualizações do parâmetro nos dois scripts. SEI contém as alterações estruturais. SIP faz somente DML, inclusive quando a única atualização é a do parâmetro. Verifique os dois lados independentemente.
- Em entrega apenas de código, muda somente o terceiro componente de `getVersao()`. Nunca exija método, script ou gravação de parâmetro para cada correção. Por exemplo, `2.7.5` na integração corresponde à base de banco `2.7`, expressa como `2.7`, `2.7.0` ou chave de roteiro `2.7.*`. Confirme o conteúdo do delta antes de concluir que só houve código.
- Confira `sincronismo` e as `etapas` dos dois lados na ordem de execução. Para cada ausência, `lado` indica onde falta a etapa e `fonte` identifica o roteiro que a comprova. Confira as vizinhas, as repetições e as inversões. Finais iguais não garantem percursos iguais. Não preencha saltos por aritmética. Delimite o intervalo demonstrado quando houver lacunas.
- Confronte `roteiro`, `declarada` e `gravacoes` com a integração. No padrão `instalarvNNN`, siga a inserção inicial e o valor alcançável na chamada. Em `setArrVersoes`, confira a gravação final do `InfraScriptVersao`, sem exigir gravação em cada método. Valide o parâmetro de destino e os caminhos dinâmicos. Uma declaração auxiliar ausente não é divergência por si só. Separe `patch_no_banco` da compatibilidade da base e da versão efetivamente instalada.
- Quando conhecer o produto, passe `--banco` como em `rastrear.py`. Antes de usar `posteriores`, confira as origens alternativas, exclusões e renomeações na seção “Relações de DTO e versões” de `../sei-verificacao-banco-dados/references/rastreabilidade.md`.
- Separe a comparação do código da situação do ambiente. Em `posteriores`, identifique por fonte, etapa e linha objetos observados cuja criação está prevista depois do parâmetro SEI. Registre diferenças de instalação sem atribuir automaticamente uma versão à base. Nem coincidência de nomes nem ausência de marcadores prova execução integral. No SIP, confira o parâmetro e a trilha de DML. Não infira a aplicação das etapas pela estrutura. Trate entradas ausentes e lacunas como limites de evidência.

## Cobertura positiva e estados

Para cada gate aplicável, registre artefatos inspecionados, controles executados,
evidência e estado. Zero artefatos analisados nunca equivale a `PASS`.

| Estado | Uso |
|---|---|
| `PASS` | Ao menos um artefato compatível foi efetivamente inspecionado, todos os controles aplicáveis foram executados e não houve desvio |
| `WARN` | Há risco não bloqueante, passivo preexistente sem agravamento, ressalva DB03 comprovada ou heurística inconclusiva que não impede o parecer |
| `BLOCK` | Gate formal ou controle local bloqueante foi violado e confirmado na segunda passada, por achado introduzido ou ampliado quando há delta, ou por achado de qualquer origem quando não há delta |
| `NOT_APPLICABLE` | Não há artefato compatível ou a dimensão está explicitamente fora do escopo solicitado |
| `NOT_EXECUTED` | O gate é aplicável, mas ferramenta, acesso ou evidência insuficiente impediu sua execução completa |

No relatório, os cinco estados entram nas três células que o template oferece:

| Estado do gate | Como aparece no template |
|---|---|
| `PASS` | linha do gate com `✅ PASS` |
| `WARN` | linha do gate com `⚠️ WARN` |
| `BLOCK` | linha do gate com `❌ BLOCK` |
| `NOT_APPLICABLE` | não vira linha; declare a ausência de artefato em uma frase antes da tabela |
| `NOT_EXECUTED` | linha do gate com `❌ BLOCK`, porque gate aplicável que não pode ser executado falha fechado |

Um `PASS` deve citar o conjunto de arquivos e os IDs de controles verificados.
Para controles de ausência, aceite como evidência uma busca concluida sobre o
conjunto nomeado de arquivos. Saída automatizada com zero artefatos, check
interrompido ou amostra não declarada resulta em `NOT_EXECUTED` ou `WARN`, nunca
em `PASS`.

Controle local com severidade `BLOQUEANTE`, mesmo sem gate G ou R formal, produz
`BLOCK` quando o achado permanecer confirmado após a segunda passada. Havendo
delta, o achado `preexistente` sem agravamento vira `WARN` e candidato a tarefa,
sem bloquear o parecer atual.

## Dimensões técnicas

Avalie e reporte estas dimensões separadamente:

| Dimensão | Foco técnico |
|---|---|
| Escopo | caminhos permitidos, core protegido e proposta documentada |
| Arquitetura | camadas SEI, DTO entre camadas, singletons e reaproveitamento técnico |
| Permissões | link assinado, autorização por ação, recurso SIP e auditoria RN |
| Transação | `*Controlado`, `*Interno`, persistência e efeitos após commit |
| Controladores | dispatch Ajax/WS, whitelist e autorização específica |
| Entrada/saída | normalização HTTP, sanitização, encoding e sinks |
| Segurança | V01-V10, C1-C10, segredos, PII e fluxo explorável |
| Banco | DTO/BD/DDL, SQL, chaves, nomes e multi-SGBD |
| Release | scripts existentes, versões, recursos, parâmetros e tarefas |
| Integrações | API oficial, eventos, operações, contratos e efeitos externos |
| Qualidade | clareza, coesão, acoplamento, complexidade, duplicação, desempenho e contraste visual quando aplicável |
| Testes | lint, checks locais e cobertura técnica do caminho alterado |

Qualidade limita-se a propriedades técnicas observáveis. Não julgue se o
comportamento implementado é o comportamento desejado.

## Classificação temporal

| Classe | Critério |
|---|---|
| `introduzido` | O desvio nasce no delta ou em arquivo novo |
| `ampliado` | O desvio já existia, mas o delta aumenta alcance, exposição, impacto ou dependência |
| `preexistente` | O desvio está comprovadamente na base e o delta não o agrava |
| `incerto` | A base, o histórico ou a relação causal não permitem classificação segura |

Havendo delta, passivo `preexistente` sem agravamento não produz `BLOCK` e não
bloqueia o parecer da mudança atual. Registre-o como `WARN` e candidato a tarefa.
Achado `ampliado` pertence à mudança atual e pode produzir `BLOCK`. Achado
`incerto` não deve ser promovido a bloqueio sem evidência; use `analise humana`
quando a incerteza impedir conclusão técnica.

Não havendo delta, como em revisão de módulo completo ou de arquivos sem base de
comparação, o estado do achado reflete o controle violado, e a coluna `Origem`
continua registrando `preexistente`. A única exceção aqui é a ressalva DB03 de coluna legada comprovada na segunda passada. Em ambos os tipos de revisão, essa ressalva dispensa tarefa.

Considere somente `TODO:` como marcador explícito de passivo. Ele não bloqueia
por si só e não dispensa os gates.

## Segunda passada obrigatória

Em Banco, antes de `conciliar`, aplique a seção DB02 de `sei-verificacao-banco-dados/references/padroes-manual-md.md` com o mesmo contexto no DTO e no DDL. Verifique apenas a semântica do nome. Preserve o inventário bruto. Registre cada alerta superado pela prova como `refutado` com motivo e sem ID de achado. Para `W009` sem solução, registre `pendente`, `prova_faltante` e `impede_parecer` justificado. Exija análise humana se decisivo e sem outro bloqueio. Para `E002` comprovado, mantenha a origem temporal e a procedência por arquivo. Não filtre a apresentação.

Antes do parecer:

1. Reabra cada alerta automático, `BLOCK`, `WARN` e classificação `incerto` no contexto completo. Registre exatamente uma decisão justificada por alerta, inclusive quando não gerar achado.
2. Confira proteções anteriores, chamadores, fluxo alcançável, base técnica e
   regra de origem.
3. Tente derrubar o achado com evidência contrária e remova falso positivo.
4. Confirme se o problema foi introduzido, ampliado ou apenas preexistia. Para DB03, faça a conferência por coluna descrita em “Colunas legadas de 27 a 30 bytes” antes de definir o estado do gate.
5. Revise o inventário para detectar gate ou dimensão aplicável omitida.
6. Verifique se todo `PASS` possui cobertura positiva demonstrada.
7. Registre a segunda passada na coluna `Evidencia` do gate afetado, ou na
   coluna `Achado` da linha reclassificada. Se não houve mudança de
   classificação, declare isso na linha do gate correspondente.
8. Antes de determinar o parecer, confira a triagem com `validar_relatorio.validar_alertas(registro)` conforme `references/procedencia.md`. Corrija omissões e divergências antes de emitir. Avalie cada pendência independentemente dos demais bloqueios. A comparação em homologação preserva o parecer local.

Achados de severidade `BLOQUEANTE` ou `ALTA` exigem `arquivo:linha`, regra de
origem e fluxo técnico que sustente o risco. Evidência inconclusiva permanece
`incerto`.

Antes de emitir qualquer saída, mascare segredos, credenciais, login de pessoa física, CPF, e-mail pessoal e nome do servidor de banco. Preserve arquivo e linha. Na segunda passada, separe a falta de comprovação do controle da confirmação de vulnerabilidade. Um bloqueio local mantido impede aprovação mesmo sem vulnerabilidade confirmada. Numere somente depois de conciliar as fontes, uma linha por causa e arquivo.

### Rastreabilidade do banco

Na segunda passada de Banco, siga `../sei-verificacao-banco-dados/references/rastreabilidade.md` e use `rastrear.py` além dos auditores. Verifique as versões de instalação e atualização em SEI e SIP, inclusive auxiliares e desvios. Confronte o código, as operações e a estrutura observada por fonte autorizada, quando disponível. Registre o alcance e a versão de cada fonte, o que ficou sem prova e o efeito no parecer. Sem prova física, limite a conclusão ao percurso demonstrado. Se a confirmação física foi exigida, declare a cobertura incompleta.

- DB03 inclui nomes físicos efetivos acima de 30 bytes em qualquer coluna, inclusive FK de entrada ou índice automático. Registre tipo, nome, bytes, proprietário, fonte e versão. Vincule a divergência ao ambiente ou percurso comprovado. Restrinja a perda da ressalva ao par afetado. Em fotografia sem delta, mantenha o bloqueio formal pelo excesso comprovado. Com delta, siga “Classificação temporal”. A violação de portabilidade por si só não prova falha operacional.
- DB07 compara a PK declarada a `pk_<tabela>` na linha da PK, independentemente de DB01. DB09 preserva o aviso para cobertura incerta. Refute com a operação ou o índice que a comprova. Separe associação lógica de FK, nome de cobertura e lacuna de ausência confirmada. Não proponha índice por suposição.
- Para ressalvas, forneça `inventario_db03` na raiz da entrada da consolidação conforme `references/formatacao-pdf.md`. O inventário deve vir da busca por vínculos nas fontes, antes de montar os achados. Uma lacuna decisiva impede a ressalva e exige análise humana se não houver outro bloqueio. A reemissão de relatório existente não repete a busca.

### Colunas legadas de 27 a 30 bytes

Preserve o resultado bruto da `sei-verificacao-banco-dados`, inclusive `E003` nos scripts históricos auditados com `release_check`. O limite de 26 caracteres continua obrigatório no desenvolvimento, na geração e na validação de release. Esta ressalva vale exclusivamente na revisão técnica, após verificar cada ocorrência.

1. Confirme o par físico tabela e coluna no DTO e no DDL aplicável. Prove a existência anterior por versão já distribuída, histórico de release verificável ou catálogo identificado. A classificação `preexistente` de uma fotografia sem delta, o modo `audit` e a ausência de erro no MySQL não bastam.
2. Siga a instalação e a atualização, inclusive os auxiliares. Confira PK, FKs de entrada e saída, índices, chaves alternativas, sequências e nomes gerados. No `InfraMetaBD`, confira o argumento de nome, a criação de índice com o nome da FK e a sequência baseada na tabela. Registre a ausência de vínculos com o escopo da busca. O catálogo complementa o DDL quando necessário. Não presuma truncamento.
3. Restrinja a ressalva a colunas ASCII de 27 a 30 bytes com nomes físicos de até 30 bytes, sem colisão, falha demonstrada ou agravamento. Para outros caracteres, confira os bytes na codificação do alvo e mantenha o tratamento normal. Exclua criação, renomeação para nome longo, dependência agravada e qualquer outro objeto ou regra, inclusive DB04, DB05 e DB09. Um identificador efetivo acima de 30 exige avaliação própria pelo controle e pela origem temporal.
4. Separe objeto removido do esquema vigente. Verifique se algum percurso suportado ainda o cria. Registre separadamente o resultado histórico e a prova de remoção, sem contar a coluna como vigente. Refute inferência de nome de classe somente com contraprova física. Evidência insuficiente não autoriza a ressalva. Preserve a violação formal comprovada e, se faltar prova decisiva, aplique a regra de pendência e análise humana.
5. Para cada caso elegível, confirme o desvio da convenção como `WARN`, `BAIXA`, `preexistente`, `acionavel=false`. Use `colunas_legadas` conforme `references/formatacao-pdf.md`. Mantenha uma decisão por alerta, um ID por causa e arquivo e as linhas agrupadas. Separe bloqueios no mesmo arquivo. Não abra issue nem recomende migração só pelo comprimento. Aplique a regra do parecer aos estados finais e preserve os demais bloqueios.

## Formato padrão do relatório

Em toda revisão nova, grave em `specs/relatorios/` um Markdown executivo completo e um JSON versionado com o mesmo ID. Use `relatorio.py nova` conforme `references/formatacao-pdf.md`. A capa e os sete capítulos de `apresentacao.py` reúnem resumo, cobertura, pontos fortes e fracos, indicadores, achados, plano de correção e issues literais. No chat informe parecer, síntese, limites e caminhos. Não publique nem abra issues.

## Núcleo técnico interno

Leia o template de cinco seções em toda revisão nova e siga as regras abaixo na preparação dos campos. `consolidar.nucleo` projeta esses campos para validação interna. As regras de forma do núcleo não se aplicam aos sete capítulos nem à reemissão. O formato antigo continua aceito para transcrição.

Coloque o conteúdo desta skill assim:

| Conteúdo produzido pela skill | Onde entra no template |
|---|---|
| gate acionado, com artefatos, controles e evidência | uma linha em `Gates acionados`, uma por gate |
| gate aplicável sem artefato no escopo | não vira linha; declare a ausência em uma frase antes da tabela só quando o leitor puder achar que o gate foi esquecido |
| achado, com estado, severidade, origem temporal e local | uma linha em `Achados` |
| menor ajuste e candidato a tarefa | coluna `Menor ajuste` da linha do achado; não abra seção de candidatos |
| resultado da segunda passada e reclassificação | coluna `Evidencia` do gate afetado, ou coluna `Achado` da linha reclassificada |
| passivo preexistente | linha em `Achados` com origem `preexistente`; não abra seção de passivo |
| rastro de achado `BLOCK` ou de severidade `ALTA` | `Passo a passo do achado`, em linha de setas ou em tópicos, com `arquivo:linha` em cada salto |
| parecer técnico | `Resultado` |

Achado sem rastro do dado demonstrado não entra como confirmado: reporte como
hipótese na coluna `Achado`, com a severidade que a evidência sustenta.

Para indicar ausência de artefato, use uma única frase imediatamente antes da tabela, no padrão `G8 NOT_APPLICABLE por ausência de controladores no escopo.` Substitua o gate e o nome do artefato conforme o caso.

Se não houver achado, mantenha a tabela `Achados` vazia e escreva logo abaixo do
titulo `Achados` a frase:
`Nao encontrei desvios tecnicos relevantes no escopo efetivamente executado.`

### Limite de cada célula

Célula longa deixa a linha da tabela ilegível no bloco de código e no GitLab.
Os limites abaixo mantêm cada linha curta.

| Célula | Conteúdo aceito | Limite |
|---|---|---|
| `Escopo` | caminho do escopo e contagem por tipo de arquivo, como `.../abc/exemplo (8 PHP, 3 PNG, 2 SVG)`; a base técnica entra só quando há delta | uma linha |
| `Revisao gerada por` | `sei-revisao-tecnica` ou `leitura manual` | uma linha |
| frase de gate sem artefato | os gates `NOT_APPLICABLE` e o motivo da ausência de artefato | uma frase, antes da tabela de gates |
| coluna `Gate` | ID do gate com rótulo curto, como `G1 encoding`, ou nome da skill de gate | até 6 palavras |
| coluna `Artefatos` | grupo nomeado, como `8 arquivos PHP` ou `5 paginas *_lista.php`; lista de nomes só com até 3 arquivos | até 6 palavras |
| coluna `Estado` do gate | só `✅ PASS`, `⚠️ WARN` ou `❌ BLOCK` | um valor |
| coluna `Evidencia` | IDs de controle, contagem e veredito, em fragmentos separados por ponto e vírgula, sem frase narrativa | até 30 palavras |
| coluna `Estado` do achado | só `✅ PASS`, `⚠️ WARN` ou `❌ BLOCK` | um valor |
| coluna `Severidade` | só `BLOQUEANTE`, `ALTA`, `MEDIA` ou `BAIXA` | um valor |
| coluna `Origem` | só `introduzido`, `ampliado`, `preexistente` ou `incerto` | um valor |
| coluna `Local` | `arquivo:linha`, aceitando até um segmento de diretório, como `rn/MdAbcTesteRN.php:16` | um par |
| coluna `Achado` | rótulos de procedência, desvio, vetor, gate e CWE aplicáveis | até 2 frases e 30 palavras incluindo rótulos |
| coluna `Menor ajuste` | a ação de correção, no imperativo | uma frase, até 15 palavras |
| seção `Passo a passo do achado` | saltos do dado, aceitando o atalho `:linha` depois de o arquivo já ter sido nomeado na mesma linha | uma linha de setas por achado |
| seção `Resultado` | só `✅ PASS` ou `❌ BLOCKED`, sem o nome do parecer anexado | uma linha |

Os gates universais `G1`, `G2` e `G6` entram como linha própria na tabela quando
executados, além das linhas das skills de gate.

Quando o mesmo controle for violado em vários
arquivos, abra uma linha por arquivo, com `Local` no primeiro ponto daquele
arquivo e a contagem das demais ocorrências na coluna `Achado`.

### Lugar único de cada fato

Cada fato entra em uma célula só.

| Fato | Célula única |
|---|---|
| comando executado, saída e IDs de controle | coluna `Evidencia` do gate |
| resultado da segunda passada e falso positivo derrubado | coluna `Evidencia` do gate, ou coluna `Achado` da linha reclassificada |
| rastro do dado, da entrada até o ponto de uso | seção `Passo a passo do achado` |
| base técnica e refs comparadas | campo `Escopo` |
| ressalva sobre alcance do parecer | coluna `Achado` da linha que a sustenta |

Não repita evidência nem rastro dentro da coluna `Achado`. Não escreva nenhuma
ressalva, nota ou parágrafo fora das células acima.

## Formato alternativo a pedido

Somente se o pedido incluir HTML executivo local, acione `web-artifacts-builder` uma vez antes da emissão ou reemissão. Limite a chamada à seção “Design & Style Guidelines”. Aplique o procedimento “HTML executivo local” desta skill. A entrega offline não aciona gates de interface do SEI.

Para PDF, HTML ou ambos em revisão nova, inclua os formatos na mesma chamada de emissão. Use `references/formatacao-pdf.md`. O pedido de apresentação não muda a seleção dos controles.

Para reemitir, use exclusivamente o resultado indicado ou o caminho inequívoco já entregue na conversa. Se faltar, solicite o documento. Se nenhum formato tiver sido solicitado, pergunte qual gerar. Execute `relatorio.py reemitir` sem selecionar controles técnicos e siga para `Validação da apresentação`. Não consulte o alvo, a rede, Git, QA, modelos de análise, F14, F15 ou auditores técnicos. Não reconstrua campos, séries ou decisões. Com Markdown isolado ou dados antigos, informe as limitações da reprodução parcial. Rejeite divergências do par e versões desconhecidas. Não abra tarefas nem publique o HTML.

### HTML executivo local

Use `--html` na mesma chamada de `relatorio.py nova` ou `relatorio.py reemitir`. Inclua `--pdf` somente a pedido. O gerador `formatar_html.py` recebe a apresentação validada e incorpora o modelo de `templates/html/`, com CSS, JavaScript, SVG, fontes e licenças, em um único arquivo. Na reemissão, use o JSON ou Markdown indicado. Nunca use outro HTML como fonte.

Preserve o modelo interativo aprovado. Use o cabeçalho com título, subtítulo, parecer, dados da execução e indicadores com ícones de ação. Não redesenhe a página, incorpore exemplos, gere HTML intermediário, inicialize projetos, execute scripts de empacotamento, instale pacotes ou acesse a rede para emitir o HTML.

### Validação da apresentação

Após a emissão ou reemissão, confira somente os formatos solicitados. Para ambos, execute as duas conferências. Para o par Markdown e JSON sozinho, não carregue skills de apresentação. Confira a fidelidade do conteúdo conforme “Gabarito e conferência” de `references/formatacao-pdf.md`.

- **PDF** (`--pdf`) → acione `pdf`. Compare o texto extraído com o resultado salvo e inspecione todas as páginas renderizadas com PyMuPDF, inclusive tabelas, gráficos e quebras de página.
- **HTML** (`--html`) → confira o arquivo offline conforme os passos abaixo. A única skill complementar para HTML é `web-artifacts-builder`, já acionada na preparação.
  1. Compare identidade, parecer, capítulos, parágrafos, tabelas, gráficos, IDs e Markdown literal das issues com a apresentação salva. Na reprodução parcial, confira apenas o conteúdo disponível e o aviso.
  2. Confira capa, indicadores, sumário e links. Compare o subtítulo com a modalidade solicitada na revisão original e confira a ausência de ilustração contextual. Teste busca por texto e identificador, filtros por dimensão e severidade, marcadores, progresso, ajuste do texto, navegação por teclado, foco, cópia e seleção manual. Sem achados, confira o estado vazio.
  3. Verifique hierarquia, contraste e legibilidade nos temas claro e escuro, em 360, 768 e 1440 pixels e com zoom de 200%. Confira a impressão e a leitura integral sem JavaScript.

Em caso de falha, preserve o par e reemita somente o formato afetado. Mantenha `formatar_pdf.py` e `formatar_html.py` como únicos geradores. Preserve o conteúdo consolidado, as issues literais e o parecer original. Informe no chat as verificações realizadas e as pendências por formato, sem incluir resultados visuais nos controles técnicos. Se faltar uma skill ou evidência, indique a validação incompleta e prossiga com o outro formato solicitado.

## Conferência de forma obrigatória

Confira o núcleo técnico interno antes de fechar a revisão. O validador verifica a projeção em memória.

1. O template de cinco seções foi lido e os dados correspondem às células previstas.
2. A seção `Resultado` segue o título.
3. A projeção restringe a prosa às células e frases previstas.
4. `Escopo` e `Revisao gerada por` ocupam uma linha cada.
5. A frase de gate sem artefato tem uma frase, fica antes da tabela de gates e
   não traz base técnica, achado nem evidência.
6. Cada célula respeita a tabela `Limite de cada célula`.
7. A coluna `Local` traz `arquivo:linha` sem caminho de diretório, salvo quando
   dois arquivos do escopo tiverem o mesmo nome.
8. Nenhum fato aparece em duas células, conforme `Lugar único de cada fato`.
9. A seção `Resultado` fica logo abaixo do título e tem uma linha, com o valor
   do template e nada mais. O nome do parecer não entra.
10. Nenhuma célula passa do limite de palavras.
11. A consolidação validou o núcleo sem erros nem avisos.
12. O Markdown executivo e o JSON passaram na verificação de integridade do par.

## Validador de forma

```bash
python3 .agents/skills/sei-revisao-tecnica/validar_relatorio.py revisao.json
# Apenas para validar o núcleo isolado com o registro pela entrada padrão
python3 .agents/skills/sei-revisao-tecnica/validar_relatorio.py nucleo.md -
```

| Code | Significado |
|---|---|
| 0 | PASS, forma conforme o template |
| 1 | WARN, prosa fora de célula |
| 2 | BLOCK, inclusive arquivo inexistente, vazio, sem seções, com procedência inválida (F14) ou triagem inconsistente (F15) |

O validador cobre seções e ordem, cabeçalho e número de colunas, valores fechados
de estado, severidade e origem, formato de `Local`, limite de palavras por coluna,
âncora `arquivo:linha` nos saltos e prosa fora de célula. Ele aceita o relatório
com ou sem o bloco de código `markdown` externo. Os demais itens da conferência
de forma continuam manuais. Em revisões novas, use `validar_revisao` ou a linha de comando com o registro descrito em `references/procedencia.md`. A função `validar` isolada só verifica a forma. Na reemissão de documento antigo preserve o texto sem inventar fontes.

### Testes

```bash
cd .agents/skills/sei-revisao-tecnica && python3 -m unittest discover
```

O teste `test_exemplo_aprovado_passa` fixa o padrão acordado. Regra nova que
reprove esse exemplo quebra o teste.

## Regra do parecer

Determine o parecer técnico pela condição, e escreva na seção `Resultado` só o
valor que o template oferece. O nome do parecer orienta a escolha e não entra no
núcleo técnico. A decisão por extenso integra o resumo executivo.

| Parecer técnico | Condição | Linha em `Resultado` |
|---|---|---|
| `bloquear tecnicamente` | existe `BLOCK` após a segunda passada, introduzido ou ampliado quando há delta, de qualquer origem quando não há delta | `❌ BLOCKED` |
| `analise humana` | existe `NOT_EXECUTED` aplicável ou incerteza relevante que impede conclusão técnica | `❌ BLOCKED` |
| `apto com ajustes` | não há `BLOCK`, mas existe `WARN`, inclusive passivo preexistente sem agravamento | `✅ PASS` |
| `apto tecnicamente` | todos os gates e dimensões no escopo estão em `PASS` ou `NOT_APPLICABLE`, com cobertura positiva para cada `PASS` | `✅ PASS` |

Aplique a primeira condição satisfeita. Um bloqueio técnico exige achado local confirmado e prevalece mesmo quando há lacunas. Sem esse bloqueio, uma pendência decisiva ou controle aplicável incompleto exige análise humana. Informe a cobertura obtida junto do parecer e mantenha as lacunas visíveis. Se a consolidação recusar a decisão, confira as provas e a classificação antes de emitir.

Exemplo de síntese para uma revisão nova com cobertura parcial, seguido dos caminhos dos arquivos gerados.

> **Bloquear tecnicamente.** O controle local confirmou um desvio bloqueante. Das 12 dimensões solicitadas, duas passaram, três tiveram bloqueios e sete ficaram com execução insuficiente. A comparação da Cloudflare foi parcial e permanece inconclusiva.

## Limites

- A análise é somente leitura. Não altere código, documentação, refs, backlog ou
  configuração durante a revisão.
- Não abra tarefa, issue ou PR. Grave apenas o par executivo e os formatos adicionais solicitados.
- Não invente controles; cite a fonte e a seção ou ID aplicável.
- Não dependa de serviço externo para concluir. Se evidência externa for
  indispensável e indisponível, use `NOT_EXECUTED`.

## Dependências de registros do core

Confira a matriz das dependências afetadas, sua política funcional, eficácia do evento e evidências; não confunda presença de hook com cobertura. Aplicar, com `sei-guardrails-modulo`, a [matriz de proteção](../sei-mod-api-eventos/references/protecao-dependencias-core.md) também a protocolos e dependências funcionais sem FK.

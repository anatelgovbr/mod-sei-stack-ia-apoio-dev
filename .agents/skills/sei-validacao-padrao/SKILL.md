---
name: sei-validacao-padrao
description: Validação padrão do SEI após implementação PHP ou alteração visual de interface, inclusive HTML, CSS, JS e componentes por hook. Abrange `php -l` quando houver PHP, auditores por artefato, análise estática aplicável, smoke e verificação dos esquemas de cores.
---

# Skill: Validação padrão do SEI

## Mínimo obrigatório quando há PHP alterado

Quando houver PHP alterado, rodar `php -l` em todos esses arquivos. Bloqueante se houver erro de sintaxe. Todo PHP novo ou alterado abre com `<?php`; arquivo legado que abre com `<?` recebe a troca da abertura antes do lint, porque com `short_open_tag=Off` o `php -l` trata o arquivo como texto e passa sem analisar. Sem PHP alterado, registre o lint PHP como não aplicável.

```bash
# Exemplo: validar todos os PHP de um módulo
find fontes/sei/src/main/php/sei/web/modulos/<modulo>/ -name "*.php" -exec php -l {} \; 2>&1 | grep -v "No syntax errors"

# Exemplo: validar apenas os arquivos alterados no commit
git diff --name-only HEAD~1 -- '*.php' | xargs -I{} php -l {}
```

Exit code: `0` = PASS, qualquer outro = BLOCK.

Confira também o capítulo 6 pelo quadro “Convencoes de nomenclatura, quadro completo” de `.agents/references/padrao-codificacao-php.md`. Compare nome e caixa de cada arquivo com a única classe ou interface declarada, quando houver. Revise a indentação e os identificadores alterados, preservando assinaturas herdadas. O lint e os auditores por artefato não comprovam essas convenções.

## Checks automatizados do módulo (quando aplicáveis)

Executar na seguinte ordem quando os artefatos existirem:

| Artefato alterado | Comando de validação | Exit codes (`--exit-code`) |
|---|---|---|
| Páginas PHP | `python3 .agents/skills/sei-verificacao-pagina/audit.py --input <path> --exit-code` | 0=PASS, 1=WARN, 2=BLOCK |
| Classes RN | `python3 .agents/skills/sei-verificacao-rn/audit.py --input <path> --exit-code` | 0=PASS, 1=WARN, 2=BLOCK |
| DTO/BD/DDL | `python3 .agents/skills/sei-verificacao-banco-dados/audit.py --input <path> --exit-code` | 0=PASS, 1=WARN, 2=BLOCK |
| Cadastro de tarefa (`TarefaDTO` passado a `cadastrar` ou `INSERT INTO tarefa`) ou definição `*_tarefa.php` | `python3 .agents/skills/sei-verificacao-tarefa/audit.py --input <arquivo> --exit-code` | 0=PASS, 1=WARN, 2=BLOCK |
| Controladores | `python3 .agents/skills/sei-verificacao-controladores/audit.py --input <path> --exit-code` | 0=PASS ou NOT_APPLICABLE, 1=WARN, 2=BLOCK |
| PHP de módulo SEI novo ou alterado (reuso do core) | `python3 .agents/skills/sei-direcionador-integracao/audit.py --exit-code` | 0=PASS, 1=WARN, 2=BLOCK |

Acione cada auditor somente quando o artefato correspondente existir no
escopo. Todos falham de forma fechada: entrada inexistente, tipo incompatível,
diretório sem artefato elegível ou parser sem extração retornam `BLOCK` e exit
code 2. `PASS` exige ao menos um artefato analisado; não existe opção para
aceitar cobertura vazia.

No lançamento isolado de andamento, confira manualmente os atributos conforme `sei-verificacao-tarefa`. Para a integração mínima do capítulo 2, registre `NOT_APPLICABLE` somente se o auditor comprovar ausência de porta de entrada. O código de saída zero, sozinho, não distingue esse caso de `PASS`.

Quando a entrega alterar uma fonte de DDL ou um dicionário, aplique o [Gate R7](../../references/gates-de-implementacao.md#gate-r7). No verificador de dicionários, `1` indica divergência e bloqueia o alvo no gate.

## Recomendações (quando disponíveis no projeto ou no módulo)

```bash
composer install   # se existir composer.json
composer test      # phpunit
composer lint      # phpcs
composer stan      # phpstan
```

## Análise estática com PHPStan (quando houver configuração no projeto ou no módulo)

A configuração existente é a de `trf4/julgamento/.ci/phpstan.neon`. Ela exige o pacote privado `trf4/phpstan-infraphp`, que o CI do TRF4 clona com `CI_JOB_TOKEN` (`.gitlab-ci.yml` do módulo), e os fontes do core nos caminhos de `scanDirectories` do `phpstan.neon`.

```bash
cd fontes/sei/src/main/php/sei/web/modulos/trf4/julgamento/.ci
composer install --no-interaction --prefer-dist   # falha sem o pacote privado em ./phpstan-infraphp
vendor/bin/phpstan analyse -c phpstan.neon
```

Sem o pacote ou sem os fontes do core, registrar a análise estática como verificação pendente, nunca como executada.

Para upload, confira os limites e a validação no servidor em `.agents/references/padrao-ambiente-modulo.md`, seção “Upload de arquivo”.

## Interface visual

Para interface criada ou alterada, inclusive HTML, CSS, JS e componentes por hook sem PHP alterado, aplique `.agents/references/padrao-acessibilidade-cores-sei.md`. Registre a cobertura dos esquemas e das superfícies afetadas separadamente do resultado dos auditores estáticos; sem evidência suficiente, informe a verificação pendente.

Quando a mudança tocar `.js` ou `.css` próprios sob `modulos/**`, confirme que permanecem em ISO-8859-1, sem BOM, sem `U+FFFD` e **sem bytes não-ASCII em UTF-8 válido** (conforme `AGENTS.md`, seção "Qualidade Mínima", e `.agents/references/padrao-codificacao-php.md`, seção "Diagnostico de acento quebrado"), preservando bibliotecas de terceiros já versionadas em UTF-8 (ex.: `*/ws/swagger-ui/*`). Validar apenas "convertibilidade para `iso-8859-1`" não basta: um arquivo salvo em UTF-8 com acentos (`não`) decodifica e converte sem erro, mas renderiza mojibake (`nÃ£o`) sob `charset="iso-8859-1"`.

Use o bloco na raiz do repositório. Por padrão, confira separadamente alterações em disco, arquivos novos e índice. Para revisar um commit, substitua a chamada por `python3 - HEAD~1 HEAD <<'PY'`. O segundo argumento identifica a árvore de destino. Inclua outros arquivos textuais próprios entregues pelo módulo em `extras`. Para dependências UTF-8 externas a `ws/swagger-ui/`, registre em `terceiros` o caminho exato, a prova de procedência e o carregamento em UTF-8. Em caso de dúvida, solicite essa prova antes de decidir.

```bash
python3 - <<'PY'
import pathlib, subprocess, sys

extras = []
terceiros = {}
pats = [f"fontes/sei/src/main/php/{app}/web/modulos/**/*.{ext}"
        for app in ("sei", "sip") for ext in ("js", "css")] + extras

def git(*args):
    return subprocess.check_output(["git", *args])

def caminhos(*args):
    return {p.decode("utf-8") for p in git(*args, "-z", "--", *pats).split(b"\0") if p}

if len(sys.argv) == 3:
    base, destino = sys.argv[1:]
    origens = [(destino, caminhos("diff", "--name-only", base, destino),
                {p.decode("utf-8") for p in git("ls-tree", "-rz", "--name-only", destino).split(b"\0") if p})]
elif len(sys.argv) == 1:
    disco = caminhos("diff", "--name-only") | caminhos("ls-files", "--others", "--exclude-standard")
    origens = [("disco", disco, None),
               ("índice", caminhos("diff", "--cached", "--name-only"), caminhos("ls-files"))]
else:
    raise SystemExit("Informe base e destino ou nenhum argumento")

erros = 0
for origem, arquivos, presentes in origens:
    print(origem, len(arquivos), "caminhos")
    for nome in sorted(arquivos):
        arquivo = pathlib.Path(nome)
        if presentes is not None and nome not in presentes or origem == "disco" and not arquivo.exists():
            print(origem, nome, "removido")
            continue
        if origem == "disco":
            raw = arquivo.read_bytes()
        else:
            prefixo = "" if origem == "índice" else origem
            raw = git("show", f"{prefixo}:{nome}")
        if "/ws/swagger-ui/" in nome or terceiros.get(nome):
            print(origem, nome, "terceiro", terceiros.get(nome, "ws/swagger-ui"))
            continue
        motivo = ""
        if raw.startswith(b"\xef\xbb\xbf"):
            motivo = "BOM"
        elif b"\xef\xbf\xbd" in raw:
            motivo = "U+FFFD"
        elif not raw.isascii():
            try:
                raw.decode("utf-8")
            except UnicodeDecodeError:
                pass
            else:
                motivo = "UTF-8 válido com bytes não ASCII, conferir texto e carregamento"
        print(origem, nome, motivo or "ASCII ou Latin-1")
        erros += bool(motivo)
raise SystemExit(1 if erros else 0)
PY
```

## Diagnóstico no navegador com Playwright

Quando o desenvolvedor pedir diagnóstico no navegador e definir o cenário, acione `webapp-testing` como apoio. Se ele já pediu a skill pelo nome, aplique este procedimento diretamente, sem nova chamada. Aproveite da seção “Reconnaissance-Then-Action” a inspeção da página renderizada e a identificação de seletores. No SEI, siga o fluxo abaixo em vez de executar os exemplos genéricos ou `scripts/with_server.py`.

1. **Delimite o cenário.** Identifique tela, perfil de teste, ação e resultado esperado. Consulte o requisito ancorado, o menor caso em `tests/e2e/sei/`, os auxiliares em `tests/e2e/helpers/` e a preparação dos dados em `tests/e2e/seeds/`. Examine as evidências disponíveis antes de repetir o teste. Se faltar um caso, registre a lacuna. Só altere a suíte se o pedido incluir esse trabalho.
2. **Confirme o isolamento.** Siga “Testes e2e” de `ops/README.md`. Confira rede e volume de banco do projeto `sei-e2e` separados do desenvolvimento, ausência de rodada concorrente de integração ou E2E e disponibilidade para recriar o banco descartável. O serviço `pw` compartilha a rede do `httpd` de teste. No host, `localhost:8000` pode abrir o desenvolvimento. Não use sessão compartilhada. O E2E padrão não inclui Solr nem JODConverter. Se houver dúvida, limite-se às evidências existentes.
3. **Respeite os limites de escrita.** Se o teste exigir gravação de negócio ou mudança de preferência, apresente a divergência entre a ADR-SEI-005, “Consequências”, e o README da raiz, “Testes e2e”, item 4. Aguarde decisão do desenvolvedor conforme “Ambiente e dados” de `.agents/references/padrao-acessibilidade-cores-sei.md`.
4. **Execute o caso selecionado.** Preserve evidências anteriores e use os comandos do README da raiz, “Como rodar”, com o caminho do teste relativo a `tests/e2e/`. Para registrar também o sucesso, acrescente `--tracing on`. A repetição direta com `run --rm --no-deps pw` exige ambiente preparado e não restaura o banco. Para `test_documento_visualizacao.py`, siga o cabeçalho do arquivo e as condições de `ops/README.md`. Nunca ative `SEI_E2E_ISOLADO` globalmente.
5. **Investigue a navegação.** Use a fixture `page` do pytest e `entrar_no_sei(page)` ou `entrar_no_acesso_externo(page)` de `helpers.login`. Siga os menus e links assinados. Na janela, modal ou quadro correto, prefira papel e nome acessível ou ID estável. Compare a última ação bem-sucedida com o primeiro estado inesperado. Aguarde o efeito observável com `expect`. Rede ociosa (`networkidle`) e pausas fixas não comprovam que a tela está pronta.
6. **Proteja as evidências.** Examine localmente a captura e o `trace.zip` em `tests/e2e/test-results/`. Se necessário, observe `console` e `pageerror` antes da ação. Mantenha os artefatos privados. Omita credenciais, cookies, links assinados, dados pessoais, HTML integral e logs brutos.
7. **Delimite a cobertura.** Separe os dados preparados pelo seed, o estado observado no navegador e o que as asserções exigem. Para cada condição do requisito, indique se um erro faria o teste falhar. Registre cobertura parcial quando os dados não distinguirem os comportamentos. Chromium sozinho não comprova atalhos em Chrome, Edge e Firefox nem contraste em todos os esquemas.
8. **Informe o resultado.** Registre comando, ambiente, caso, esperado, observado, evidências e pendências. Diferencie falhas de infraestrutura, seed, teste, aplicação e restauração. Sem prova da causa, registre a hipótese. Confira o código de saída e a confirmação de restauração do executor. O trace não comprova a restauração. Se ela falhar, a rodada falhou mesmo com o pytest aprovado.

## Smoke manual (sempre que mexer em UI/ação)

Cenários mínimos a testar. Para página ou ação PHP criada ou alterada, mantenha os cenários abaixo conforme os gates do artefato. Quando não houver página nem ação PHP criada ou alterada e a mudança for apenas visual, identifique os caminhos de ação, permissão, link, entrada e sessão afetados; quando um cenário não tiver relação com a mudança, registre-o como não aplicável com o motivo.

Aproveite as evidências de `webapp-testing` apenas nos cenários efetivamente exercitados. Registre à parte os itens que exigem confirmação manual.

1. **Cenário principal**: fluxo happy path funciona
2. **Sem permissão**: usuário sem recurso recebe erro de autorização
3. **Link inválido**: em sessão de teste isolada, confirme que o hash adulterado é recusado com mensagem de link ou hash inválido, conforme a versão do SEI; se não houver isolamento, registre o cenário como pendente
4. **Parâmetros inválidos**: tipo/tamanho errado não causa crash
5. **Sessão expirada**: em sessão de teste isolada, confirme o redirecionamento para login; se não houver isolamento, registre o cenário como pendente
6. **Foco, Enter, atalhos e ordenação**: em tela com filtro, formulário, barra de comandos ou grid criado ou alterado, execute a seção "Verificação" de `.agents/references/padrao-interacao-telas-sei.md` no navegador

## PHP 8 e InfraErroPHP (diagnóstico)

Em `SEI.php`, o SEI ignora por padrão `W_UNDEFINED_ARRAY_KEY`, `W_UNDEFINED_VARIABLE`, `W_UNDEFINED_PROPERTY` e `W_TRYING_TO_ACCESS_ARRAY_OFFSET`. Consulte o capítulo 3, seção InfraErroPHP, para as constantes. Em `Infra.php`, o padrão para outros warnings é lançar `Exception`. A configuração efetiva pode sobrescrever a ação. Confira o nível e o tratamento antes de interpretar a ausência de log.

`T_IGNORAR` descarta a ocorrência. `T_LANCAR_EXCECAO` interrompe o fluxo. `T_REGISTRAR` registra uma ocorrência por tipo, arquivo e linha. `T_CONTABILIZAR` incrementa a contagem. Compare repetições na mesma linha e em outra em Infra > Erros do PHP, tabela `infra_erro_php`. Consulte a configuração autorizada e solicite diagnóstico ao responsável pelo ambiente. Para alterações de configuração, aplique o guardrail de Core de `AGENTS.md`.

## Debug desligado

Debug ligado para depurar não chega à entrega, porque compromete desempenho e segurança. Confira as chamadas nos arquivos PHP alterados, inclusive em arquivos novos e no índice. Revise cada ocorrência para separar código ativo, comentários e exemplos.

```bash
python3 - <<'PY'
import pathlib, re, subprocess

def caminhos(*args):
    raw = subprocess.check_output(["git", *args, "-z", "--", "*.php"])
    return {p.decode("utf-8") for p in raw.split(b"\0") if p}

novos = caminhos("ls-files", "--others", "--exclude-standard")
for origem, arquivos in (("disco", caminhos("diff", "--name-only") | novos),
                         ("índice", caminhos("diff", "--cached", "--name-only", "--diff-filter=ACMR"))):
    for nome in sorted(arquivos):
        if origem == "disco" and not pathlib.Path(nome).is_file():
            continue
        raw = (pathlib.Path(nome).read_bytes() if origem == "disco"
               else subprocess.check_output(["git", "show", ":" + nome]))
        for m in re.finditer(rb"(?:setBol(?:Ligado|DebugInfra|Echo)\s*\(\s*true|montarAreaDebug\s*\()\s*\)", raw, re.I):
            print(origem, nome, raw.count(b"\n", 0, m.start()) + 1, m[0].decode("ascii"))
PY
```

Desligue o debug ou comente a chamada ativa antes da entrega. Preserve as opções anteriores da sessão, inclusive na saída excepcional. A exceção é o agendamento que liga o debug para gravar o resultado com `LogSEI`, com `setBolDebugInfra(false)` e `setBolEcho(false)`, no padrão dos agendamentos do módulo.

## Critérios de resultado

| Resultado | Significado | Ação |
|---|---|---|
| PASS (exit 0) | Todos os checks verdes | Prosseguir |
| NOT_APPLICABLE (exit 0 no auditor de controladores) | Ausência comprovada de porta de entrada | Registrar a justificativa sem contar como PASS |
| WARN (exit 1) | Avisos sem bloqueio | Registrar e decidir |
| BLOCK (exit 2) | Erros bloqueantes | Corrigir antes de entregar |

## Saída esperada

Registro do que foi validado (comandos executados + evidência de smoke) no PR ou no README do módulo.

## Dependências de registros do core

Exija evidência do caminho real do core com FK física quando aplicável; invocar o hook isoladamente não comprova alcance nem rollback. Aplicar, com `sei-guardrails-modulo`, a [matriz de proteção](../sei-mod-api-eventos/references/protecao-dependencias-core.md) também a protocolos e dependências funcionais sem FK.

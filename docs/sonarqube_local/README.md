# Análise de código no SonarQube local

O SonarQube local mostra em `http://localhost:9000`, antes do merge, o que o Sonar da Anatel vai apontar. Tudo roda na máquina: o PHPStan e o Psalm geram os relatórios, e o Sonar local junta esses relatórios com as regras dele.

| Peça | O que faz |
|---|---|
| SonarQube 26.5 | A mesma versão do servidor da Anatel, com o gate SEI e os perfis `*-SEI` copiados de lá |
| Banco Postgres | Guarda os dados do Sonar local |
| Container `qa` | Roda o PHPStan e o Psalm com as configurações do pipeline `sei-php-ds-pl-qa` e os testes unitários dos módulos |
| Scanner | Envia os arquivos alterados e os relatórios ao Sonar e espera o resultado do gate |

Essas peças ficam no `ops/docker-qa/docker-compose.yml`, separado do `docker-compose.yml` do ambiente, que fica em `ops/docker-sei-localhost`.

## No dia a dia

1. Rode o `iniciar_ambiente_qa.bat`, na pasta `ops/docker-qa`. Ele sobe o Sonar local e o `qa`, sem depender do ambiente do SEI no ar, e mostra o log do Sonar até ele responder, o que leva alguns minutos. O Sonar fica no ar até o `parar_ambiente_qa.bat`.
2. Rode `executar_analise_codigo_alterado.bat`, sem argumento.
3. Veja o resultado do gate no terminal. A lista de issues abre no navegador.

Pelo terminal, a partir da pasta `ops/docker-qa`, rode `./executar_analise_codigo_alterado.bat` no Git Bash ou `.\executar_analise_codigo_alterado.bat` no PowerShell. No fim, aperte `Enter` para fechar o `pause`. No Linux e no WSL, rode `make iniciar_ambiente_qa` e `make executar_analise_codigo_alterado`, na raiz do repositório.

A análise compara a sua branch com a `origin/desenvolvimento` e pega tudo o que mudou, em qualquer módulo: arquivos alterados, commitados ou não, e arquivos novos. O PHPStan e o Psalm rodam nesses arquivos, dentro de `modulos` e `scripts`, e mostram só as linhas alteradas. As regras próprias do Sonar valem para os arquivos alterados inteiros. Para comparar com outra base, informe-a: `executar_analise_codigo_alterado.bat origin/master` ou `make executar_analise_codigo_alterado BASE=origin/master`.

Se a `origin/desenvolvimento` não existir no seu clone, o `.bat` avisa. Atualize com `git fetch origin desenvolvimento:refs/remotes/origin/desenvolvimento`.

Cada análise leva de 4 a 7 minutos, contando cerca de 1 minuto para o Sonar voltar a subir depois do Psalm. Com 17 arquivos alterados em dois módulos, foram 3 minutos e 45 segundos. O Sonar local mostra uma análise por vez: cada envio substitui o anterior.

O `parar_ambiente_qa.bat` para o Sonar local e o `qa`. Os dados do Sonar ficam guardados para a próxima vez. O `destruir_ambiente_qa.bat` pede confirmação e também apaga os dados do Sonar e o token do scanner.

## Na primeira vez

| Etapa | Tempo |
|---|---|
| `iniciar_ambiente_qa.bat`: baixa o Sonar e o Postgres, constrói o `qa`, instala as ferramentas e configura o Sonar igual ao da Anatel | Uns 5 minutos, mais o download das imagens |
| `executar_analise_codigo_alterado.bat`: copia todo o código para o disco Linux do `qa` antes da primeira análise | De 3 a 6 minutos a mais, só na primeira vez |
| `executar_analise_codigo_alterado.bat`: envia uma análise vazia, a linha de base, antes da primeira análise do projeto | Cerca de 1 minuto a mais, só na primeira vez e depois de cada limpeza |

No primeiro acesso a `http://localhost:9000`, entre com o usuário `admin` e a senha `admin`. O Sonar pede para trocar a senha. A análise usa um token próprio, gravado em `ops/docker-qa/sonar/token.local`, que o git ignora.

**Depois de `git pull` ou de trocar de branch**, apague a cópia do código para a próxima análise refazer tudo:

```bash
docker exec qa sh -c "find /src -mindepth 1 -delete"
```

## Limpar o Sonar local

Para começar do zero, apagando todas as análises e issues, troque `SUA_SENHA` pela senha do `admin` do Sonar local e rode:

```bash
docker exec -e SONAR_ADMIN="admin:SUA_SENHA" qa sh -c 'curl -s -u "$SONAR_ADMIN" -X POST http://sonarqube:9000/api/projects/delete -d project=sei-local; sh /sonar/configurar.sh'
```

O comando apaga o projeto `sei-local` e o recria com o gate SEI, os perfis `*-SEI` e o código novo de 30 dias. O token do scanner continua valendo. Na análise seguinte, o `executar_analise_codigo_alterado.bat` envia a linha de base antes. Se o `curl` responder `Authentication required` ou `Insufficient privileges`, a senha está errada e nada foi apagado.

## Bom saber

- **Por que uma cópia do código.** Lendo direto do disco do Windows, o Psalm quebra por causa das classes declaradas em `sei` e em `sip` e da ordem em que o disco devolve os arquivos. O Jenkins roda em Linux e não tem esse problema.
- **Memória.** O Sonar local usa cerca de 1,7 GB, mesmo parado, e o Psalm chega a 2,6 GB. Os dois juntos passam da memória do Docker, que recebe metade da RAM da máquina: 3,8 GB em uma VM de 8 GB, da qual o ambiente SEI também usa uma parte. Por isso, o `executar_analise_codigo_alterado.bat` para o Sonar enquanto o PHPStan e o Psalm rodam e o religa em seguida, mesmo quando não há nada para analisar ou a análise falha. Durante esses minutos, a tela `http://localhost:9000` fica fora do ar.
- **Gate e código novo.** As 3 condições do gate SEI olham só o código novo: qualquer BLOCKER novo, confiabilidade D ou pior (BUG CRITICAL ou BLOCKER) e segurança pior que A (qualquer vulnerabilidade). Por isso, no Sonar local, é novo tudo o que apareceu nos últimos 30 dias, e um bug continua reprovando o gate enquanto existir, mesmo depois de um commit.
- **Linha de base.** A primeira análise de um projeto nunca tem código novo, e o gate passaria com qualquer bug. Quando o projeto ainda não tem análise, o `ops/docker-qa/sonar/enviar.sh` manda antes uma análise vazia, com a versão `linha-de-base`.
- **Versão da análise.** Cada envio leva o SHA curto do commit em `sonar.projectVersion`, para identificar na tela de atividade de qual commit veio cada análise.
- **Diferenças para o pipeline:** o gate local reprova com confiabilidade D, e o da Anatel só com E: aqui BUG CRITICAL também reprova. O nível do PHPStan é estimado (8), o Psalm roda sem o baseline do Jenkins, o padrão de ignorar "Call to an undefined method" foi corrigido só aqui, as pastas `vendor` ficam fora do PHPStan, porque uma biblioteca antiga do `correios` o fazia esconder o resto do módulo, e a análise lê a `ConfiguracaoSEI.php` dos testes, que o pipeline não tem, o que muda o texto de 6 mensagens do PHPStan sobre `$debug` nos módulos `ia` e `peticionamento`.

## Testes

O `qa` também roda os testes unitários dos módulos, pelo `executar_testes_unitarios.bat`, da pasta `ops`, ou por `make executar_testes_unitarios`, na raiz do repositório. Se o `qa` estiver desligado, os dois sobem só o `qa`, sem o Sonar local. As opções do PHPUnit vão no fim do comando do Windows ou em `OPCOES="..."` no `make`. No `qa`, a `ConfiguracaoSEI.php` dos testes fica no lugar da sua, no `/opt` que a análise também copia. Por isso o `qa` só sobe depois que o ambiente do SEI criou a `ConfiguracaoSEI.php` da máquina, na primeira vez que subiu. Como rodar, com as opções: [seção "Testes" do README da raiz](../../README.md#testes).

Os testes e2e (de ponta a ponta), feitos no navegador com Playwright, ficam fora do QA, na pasta `ops/docker-e2e`, com um SEI e um banco próprios. Como rodar e escrever: [seção "Testes" do README da raiz](../../README.md#testes).

## O que foi acrescentado

| Arquivo | O que é |
|---|---|
| `ops/docker-qa/docker-compose.yml` | Sonar, Postgres, `qa` e scanner |
| `ops/docker-qa/Dockerfile` | Imagem do `qa`, derivada da mesma base do `httpd` |
| `ops/docker-qa/executar_analise_codigo_alterado.bat` | Analisa o que mudou em relação à `desenvolvimento` e envia ao Sonar local |
| `ops/executar_testes_unitarios.bat` | Roda no Windows os testes unitários de `tests/unit`, no `qa`, e sobe só o `qa` quando ele está desligado |
| `ops/docker-qa/sonar/` | `sonar-project.properties`, `configurar.sh` (primeira vez e limpeza), `enviar.sh` (scanner e linha de base) e os perfis `*-SEI` exportados da Anatel |
| `ops/docker-qa/` | `composer.json`, `phpstan.neon` e `psalm.xml` do pipeline, `analisar.sh`, `codigo-novo.php` (filtro das linhas alteradas) e `testar.sh` (testes unitários) |
| `ops/docker-qa/iniciar_ambiente_qa.bat`, `parar_ambiente_qa.bat` e `destruir_ambiente_qa.bat` | Sobem, param e apagam o Sonar local e o `qa`, sem depender do ambiente do SEI. O `iniciar_ambiente_qa.bat` constrói a imagem do `httpd` quando ela ainda não existe |
| `ops/Makefile` | Os mesmos comandos para Linux e WSL, na raiz do repositório, cujo `Makefile` inclui este, ou na pasta `ops`: `make iniciar_ambiente_qa`, `make executar_analise_codigo_alterado`, `make executar_testes_unitarios`, `make parar_ambiente_qa` e `make destruir_ambiente_qa` |

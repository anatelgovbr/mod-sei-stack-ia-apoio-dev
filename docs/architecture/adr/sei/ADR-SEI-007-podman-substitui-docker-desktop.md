# ADR-SEI-007: Trocar o Docker Desktop pelo Podman nos ambientes locais

- Status: aceita
- Data: 2026-10-27
- Proprietário: Equipe SEI
- Participantes afetados: desenvolvedores que rodam os ambientes locais de `ops/` e quem mantém essa pasta
- Escopo: motor de contêineres dos ambientes locais de `ops/`, no Windows e no Linux; nenhum ID de `docs/requisitos-ancorados/` afetado
- Substitui: nenhuma
- Substituída por: nenhuma

## Contexto

Os ambientes locais de `ops/` rodam em contêineres Linux e dependem de um motor de contêineres na máquina de cada desenvolvedor. A maioria da equipe usa Windows, onde esse motor era o Docker Desktop.

O Docker Desktop é pago para a Anatel: os termos da Docker exigem assinatura para entidades governamentais, e a equipe não tem licença. O motor precisa mudar sem exigir outra compra e sem reescrever os ambientes, que usam os comandos `docker` e `docker compose` nos scripts `.bat`, nos alvos do `make` e nos arquivos compose.

## Critérios da decisão

- O motor não tem custo de licença para a Anatel.
- O motor é de código aberto.
- Os arquivos compose, os scripts `.bat` e os alvos do `make` continuam usando `docker` e `docker compose`.
- Quem não usa terminal Linux continua trabalhando no Windows, com dois cliques nos scripts e com interface gráfica para ver os contêineres.
- O SEI continua em `http://localhost:8000/sei`.

## Alternativas consideradas e tradeoffs

### Alternativa A: manter o Docker Desktop com assinatura

Mantém o ambiente como estava, sem esforço de migração. Rejeitada porque exige licença paga para cada desenvolvedor.

### Alternativa B: Podman, com o código no disco `C:`

O Podman roda os contêineres em uma máquina virtual Linux no WSL 2, é gratuito e tem licença Apache 2.0. Atende aos comandos `docker` e `docker compose` pela API de compatibilidade, e o Podman Desktop oferece interface gráfica. A leitura do código pelos contêineres é mais lenta, porque ele fica no `C:`. Adotada como primeira opção, porque preserva o jeito de trabalhar de quem usa Windows.

### Alternativa C: Docker Engine no Ubuntu do WSL 2, com o código no disco Linux

O Docker Engine é gratuito e de código aberto e fica mais rápido com o código no disco Linux. Não tem interface gráfica, e tudo passa pelo terminal do Ubuntu e pelo `make`. Adotada como segunda opção, para quem já usa terminal Linux. Sozinha, deixaria de fora quem trabalha só no Windows.

### Alternativa D: motor direto no Windows ou máquina virtual manual

O Docker Engine direto no Windows só roda contêineres Windows, e os contêineres do projeto são Linux. Uma máquina virtual manual no Hyper-V funciona, mas repete à mão o que o WSL 2 já faz. Rejeitada.

## Decisão e justificativa

Os ambientes locais de `ops/` deixam de usar o Docker Desktop e passam a rodar no Podman, gratuito e de código aberto. No Windows, a primeira opção é o Podman, com o código no `C:` e os scripts `.bat`. A segunda opção é o Docker Engine no Ubuntu do WSL 2, com o código no disco Linux e o `make`. Os comandos `docker` e `docker compose` continuam sendo a interface dos scripts e dos arquivos compose, com o motor escolhido em cada máquina.

A decisão atende aos critérios:

- Nenhuma das duas opções tem custo de licença, e as duas são de código aberto.
- Os arquivos compose, os scripts e os alvos do `make` continuam com os mesmos comandos.
- Quem usa Windows continua com dois cliques nos scripts, e o Podman Desktop mostra os contêineres, as imagens, os volumes e os logs.
- As duas opções sobem o mesmo SEI, no mesmo endereço.

## Consequências

### Favoráveis

- A equipe deixa de depender de uma licença que não tem.
- Quem já usa terminal Linux tem um ambiente mais rápido, com o Docker Engine e o código no disco Linux.

### Desfavoráveis

- Os volumes do Docker Desktop não passam para o novo motor: o banco do SEI de desenvolvimento e os dados do Sonar recomeçam do zero.
- O Podman não tem o BuildKit: os scripts usam o builder clássico, com `DOCKER_BUILDKIT=0`.
- Os arquivos compose ficam limitados ao que a API de compatibilidade do Podman aceita, como nome de host sem `links:` e argumento de healthcheck sem espaço.
- Os comandos `docker` e `docker compose` ficam fixados nas versões testadas com o Podman e precisam de novo teste ao mudar de versão.
- O healthcheck do Podman depende do systemd da máquina.
- Com o código no `C:`, a leitura pelos contêineres é mais lenta.
- A equipe mantém o passo a passo de duas opções de instalação.

## Verificação

Em uma máquina Windows sem o Docker Desktop, e em cada uma das duas opções, subir o ambiente do SEI, entrar em `http://localhost:8000/sei`, rodar os testes unitários e os testes e2e e rodar a análise no SonarQube local. A decisão é aceita quando todos os passos terminam sem erro. O resultado fica na descrição da MR.

## Gatilhos de revisão

- Mudança na licença do Docker Desktop, do Podman, do Podman Desktop ou do Docker Engine.
- Uma nova versão do Podman ou do `docker compose` deixa de atender aos arquivos compose de `ops/`.
- Um ambiente passa a exigir recurso que só existe no BuildKit.
- Os ambientes passam a rodar em pipeline, com outro motor.

## Referências

- Docker, [Docker Desktop license agreement](https://docs.docker.com/subscription/desktop-license/): exige assinatura paga para "Government entities".
- Podman, [licença Apache 2.0](https://github.com/containers/podman/blob/main/LICENSE).
- [`ops/README.md`](../../../../ops/README.md), seção "Primeira vez em uma máquina Windows": passo a passo das duas opções.

# Auditoria complementar da stack

A ADR-SEI-012 foi aceita em 12 de dezembro de 2026. A integração está em **homologação**. Na revisão técnica com Segurança no escopo, a etapa 7 compara evidências da Cloudflare com as do OWASP e dos controles do SEI. O revisor mantém o parecer vigente. O objetivo é medir a contribuição antes de decidir a adoção. A referência local é `f6a4a3eecc43bdec79682ec55e1434672718392f`. A ADR-SEI-011 permanece em proposta.

## Uso

Use os prompts habituais de `docs/stack_ai/prompts-exemplo.md`. Uma revisão completa inclui Segurança. Uma revisão delimitada a Permissões e Transação mantém essas dimensões. A revisão salva o par Markdown e JSON e inclui as issues acionáveis no capítulo final. Pedir PDF ou HTML altera apenas a apresentação. Para orientação direta, peça à skill `cloudflare-security-audit` que explique as premissas necessárias à comparação. A chamada direta ao OWASP continua independente.

A equipe deve confirmar o modelo de ameaças específico do módulo antes de atribuir cobertura a uma garantia. A leitura guiada é local. O revisor fornece as relações de autorização verificadas, inclusive as indiretas. O seletor usa essas relações para incluir as integrações afetadas nos dois lados. A seleção estática não descobre sozinha todas as chamadas PHP. Uma dependência relevante sem mapa ou conteúdo impede declarar cobertura.

## Evidências de homologação

| Caso do plano v2 | Evidência obtida | Limite |
|---|---|---|
| T01 e T06 | Repositório temporário com alteração de nome, caminho com espaço, CRLF, Latin-1, cópia de trabalho divergente, tag, PR, intervalo, branch e base comum. Conferência dos hashes e das refs | A visão histórica dos seletores fica em memória. Auditores que exigem árvore física precisam da visão isolada do lado correspondente |
| T02 e T03 | Testes do mapa de scripts do Peticionamento e do recorte por dimensões | A confirmação da versão e do inventário completo continua com o revisor |
| T04 | Aliases preservados, OWASP direto, chamada complementar única, reemissão sem chamada e validação do marketplace local | A descoberta em sessão de cada cliente ainda exige homologação |
| T05 e T14 | Testes de conciliação por causa e arquivo com evidência contrária, fontes repetidas, pendência sem severidade e refutação | Origem temporal, confirmação e parecer exigem segunda passada local |
| T07 e T08 | Falhas controladas de identidade, hash, autorização, cobertura e consolidação. Sonda com dados fictícios em Podman | A sonda mede o contêiner. Não certifica agentes independentes, custos ou execução nativa |
| T09 e T15 | Markdown ABC preservado, seis IDs, parecer bloqueado, `assunto_listar`, CI10 em `MdAbcExemploIntegracao.php:407`. PDF e reemissão com o mesmo texto extraído, inclusive no caso `módulos/**` | Conferência visual no Windows. A entrega de issues é textual e não abre tarefas externas |
| T10 | 2.080 testes unitários e 2.748 asserções. Integração com 76 de 77 testes aprovados | A expectativa em `tests/integracao/sei/web/modulos/peticionamento/rn/MdPetVinculoUsuExtRNTest.php:83-85` diverge da mensagem de RF-PET-040. Nenhuma alteração em PHP. Sem entrada PHP para o Sonar nesta entrega |
| T10, E2E | Na suíte geral, 94 aprovações, 13 falhas, três casos ignorados e 82 erros de preparação em 192 casos | Uma falha em Resposta a Intimação e 12 em Relacionamento Institucional. Os 82 erros pertencem ao contrato de anexos. Na repetição isolada com o banco de teste confirmado, o preparo não completou a identificação do protocolo e a limpeza expirou em `test_documento_visualizacao.py:335` |
| T11 | Substituição em cópia temporária, rejeição de adulteração do manifesto e do pacote e comparação com a contribuição desligada | A reversão de uma distribuição real depende de piloto |
| T12 e T13 | 18 testes de controladores e cenários sintéticos de dependência em RN, INT, SOAP e WSDL com integração intacta, inclusive contexto de core e outro módulo | Não substituem os testes negativos de cada módulo ou de cada operação real |
| T16 | Comparação com o primeiro pai `1c60c512ac94e48a106fb57ef6549a088fd26182` e seis casos unitários de remoção de arquivo e consulta por CPF no estado atual. O E2E da consulta por CPF também passou no Chromium | A verificação unitária cobre os casos existentes. Não houve instalação da versão anterior |

Em 13 de dezembro de 2026, o ensaio de revisão do Correios abrangeu 409 arquivos. O seletor em memória e a linha de comando coincidiram nos cinco procedimentos OWASP aplicáveis. As seis verificações unitárias do módulo passaram com oito asserções. A leitura guiada comparou as garantias de dois eventos, sem independência nativa. O parecer local permaneceu bloqueado. O PDF de oito páginas preservou os 29 IDs e todos os campos das duas tabelas. O ensaio não substitui o piloto de custo e cobertura.

Depois das correções de ambiente em `ops/`, a execução dirigida de integração do agendamento automático passou em três casos com 19 asserções. O teste de consulta por CPF falhou uma vez isoladamente ao procurar o link na página. Ao repetir o cenário depois dos testes de complemento, os quatro casos passaram. A cada rodada, a identificação do contêiner do banco mudou e o servidor e o banco voltaram ao estado saudável. Os resultados dirigidos não invalidam as pendências da suíte completa.

## Como reproduzir

Use a raiz do repositório. No Windows, execute Python 3 em modo UTF-8, com Git Bash. Para testar o PDF, prepare um ambiente virtual com ReportLab, Matplotlib e PyMuPDF. Versões usadas no Windows em Python 3.12.13 com ReportLab 5.1.3, Matplotlib 3.11.2 e PyMuPDF 2.2. Para reproduzir a preparação, escolha um diretório de ambiente virtual fora do projeto, ative-o e instale as bibliotecas antes de iniciar a revisão. O comando a seguir usa o Python do ambiente ativo.

```text
python -m pip install reportlab==5.1.3 matplotlib==3.11.2 pymupdf==2.2
python -B -m unittest discover -s .agents/skills/sei-revisao-tecnica
python -B -m unittest discover -s .agents/skills/sei-verificacao-controladores
python -B -m unittest discover -s ops/cloudflare-security-audit
python -B ops/cloudflare-security-audit/verificar.py
python -B ops/cloudflare-security-audit/isolamento.py --imagem sei-qa:local
```

No Windows, passaram 29 testes da revisão, 18 de controladores e 4 do coordenador. No WSL com Python 3.14.8, passaram 27 da revisão, 18 de controladores e 4 do coordenador. O ambiente Linux sem as bibliotecas do PDF ignorou dois testes desse formato.

Em manutenção, confira antes a origem com `verificar.py --git <clone-local>`. Dentro de `.agents/security/cloudflare/upstream/skills/security-audit/`, em ambiente de teste sem credenciais, a suíte da origem passou com Node.js 24.24.0 no WSL. O comando `node --test --test-concurrency=2 *.test.cjs */*.test.cjs` executou 400 testes e `python3 -B delegate/omp-source.test.py` executou dois. No Windows com Node.js 24.24.0 e 26.13.1, os dois arquivos de teste dos validadores tiveram 82 aprovações e seis dispensas por falta de suporte a arquivos FIFO. Esses resultados avaliam os componentes importados.

O comando `claude plugin validate .claude-plugin/marketplace.json` passou, assim como a validação local de `.agents`. A submissão ao catálogo externo tem avisos próprios, inclusive falta de licença no nível do plugin. A licença MIT da cópia da Cloudflare está presente. O `quick_validate.py` de `skill-creator` rejeita a chave de projeto `disable-model-invocation`. A verificação YAML confirmou o valor booleano `false`, como em `owasp-playbook`. A contagem estática encontrou apenas uma entrada pública nas raízes configuradas. O OpenCode não foi localizado no PATH.

## Critérios para promoção e reversão

Antes do piloto, o responsável define projeto de teste autorizado, modelo, políticas de tratamento, responsáveis, retenção, teto de custo e prazo. Mantenha fixos escopo, base, controles, formato e modelo. Registre tempo, custo, arquivos cobertos, novos achados confirmados, refutações e duplicações. Exija zero perda de cobertura, duplicação, escrita inesperada, mudança de prompt-base ou divergência de IDs. Toda diferença de parecer precisa de justificativa verificável. Sem ganho demonstrado e uma rodada completa homologada, mantenha a contribuição em comparação.

Consulte `ops/cloudflare-security-audit/README.md` antes de qualquer rodada avançada. A homologação de alteração nativa, unidades e seis fases, inclusive delegação e validação independente, permanece pendente. O pedido de uma modalidade indisponível exige relatar a lacuna. Para reverter, siga `docs/stack_ai/manutencao-da-stack.md`. Preserve os controles locais e o OWASP. Uma rodada pendente continua pendente.

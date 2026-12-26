# Relatório executivo local

A ADR-SEI-013 estabelece uma única consolidação por revisão nova. A autoridade do parecer é do SEI. A Cloudflare continua em homologação conforme a ADR-SEI-012.

## Revisão nova

Leia o template técnico e `references/procedencia.md`. Saneie o conteúdo em memória antes de qualquer gravação ou chamada de ferramenta. Remova dados pessoais, nomes de servidores, credenciais, URLs assinadas, segredos, transcrições internas e saídas nativas brutas. O filtro de padrões em `apresentacao.sanear` complementa essa revisão e não detecta todo dado sensível. Preserve caminhos relativos e linhas. Restrinja o acesso aos arquivos locais.

Use Python 3.12 com UTF-8 na raiz. Passe o objeto de entrada por um fluxo UTF-8 em memória. A função `exemplo()` de `test_relatorio.py` mostra todos os blocos da entrada com dados fictícios. Também é possível importar `relatorio.emitir(dados, pasta, formatos)` a partir do diretório da skill. Omita os formatos opcionais quando não solicitados.

```text
python -B -X utf8 .agents/skills/sei-revisao-tecnica/relatorio.py nova
python -B -X utf8 .agents/skills/sei-revisao-tecnica/relatorio.py nova --pdf --html
python -B -X utf8 .agents/skills/sei-revisao-tecnica/validar_relatorio.py <revisao.json>
```

Escolha uma das duas primeiras chamadas. Use a última para verificar o par salvo. A emissão grava `revisao-<alvo>-<carimbo>.json` e `revisao-<alvo>-<carimbo>.md`, inclusive com parecer bloqueado. O destino padrão é `specs/relatorios/`. As opções `--pdf` e `--html` são independentes. Cada uma inclui um arquivo `relatorio-<alvo>-<carimbo>` na extensão correspondente. Use `--pasta` quando houver outro destino local indicado. Em colisão, o novo conjunto recebe o mesmo sufixo. Informe os caminhos e qualquer falha. Em falha de apresentação, preserve o par. Se só o JSON for salvo, verifique a integridade com `relatorio.carregar(caminho)`, recupere os bytes com `apresentacao.markdown`, confira `sha256_markdown` e grave em modo exclusivo no caminho correspondente. Nunca reinicie a análise por causa de uma falha de gravação.

## Campos de entrada

Use textos finais não vazios. Registre limites de informação no próprio campo. Não complete valores indisponíveis por aproximação. Use listas vazias para achados, pontos ou ações ausentes.

| Campo | Conteúdo |
|---|---|
| `identidade` | `data` ISO 8601 com fuso, `tipo`, `alvo`, `versao`, `commit`, `base` e `alteracoes_locais`. Use o nome público do alvo. Informe `com_delta` como booleano nas revisões novas. Somente `false` explícito permite bloqueio por desvio preexistente ou de origem incerta. |
| `parecer` | `resultado` do núcleo, `decisao` conforme a regra do parecer, `motivo`, `resumo`, `riscos`, `acoes`, `ressalvas`. |
| `escopo` | `incluidos`, `excluidos`, `metodologia`, `limitacoes`, `glossario`, `cobertura` por dimensão solicitada e `controles` por gate. Cada item tem `estado` e `evidencia`. Informe `dimensao` na cobertura e `gate` e `artefatos` nos controles. Use os cinco estados técnicos sem ícones. |
| `fortes` e `fracos` | `titulo` e `texto`. Acrescente `prova` positiva à força e `ids` de achados ou `lacuna` à fragilidade. |
| `achados` | `id` inteiro, `titulo`, `dimensao` principal, `estado` WARN ou BLOCK, `severidade`, `origem`, `confirmacao` (confirmado, hipótese ou lacuna), `controle`, `causa`, `arquivo` relativo, `linhas` numéricas, `rastro`, `evidencia`, `impacto`, `ajuste` e booleano `acionavel`. Use `categoria` e `subtipo` somente quando aplicáveis à dimensão Segurança. No rastro confirmado cite cada salto na forma do template. Distinguir lacuna de cobertura de vulnerabilidade é obrigatório. |
| `plano` | Grupos na ordem de execução. Cada grupo tem `numero` de issue, `titulo`, `etiquetas`, `ids`, `prioridade`, `justificativa`, `dependencias` com números de issues anteriores, `acao` e lista de `criterios` de aceite. Agrupe IDs com mesma causa e correção. Cubra cada achado acionável uma vez. Somente confirmações admitem correção. Descreva verificações pendentes nas limitações. |
| `rastreabilidade` | `execucoes`, `vinculos` e `decisoes` conforme `references/procedencia.md`. Identifique a modalidade de cada execução e a cobertura na evidência mesmo sem detecção. |

Defina a prioridade pelo impacto, alcance, prova e dependências. Use P1 para impedimento imediato ou ação antes da liberação, P2 para a próxima entrega, P3 para melhoria planejada e P4 para ajuste de baixo impacto. Justifique as exceções. A severidade por si só não define a prioridade.

Reserve `escopo.controles` aos controles locais. A comparação guiada da Cloudflare fica nas execuções de rastreabilidade. Se a entrada ainda trouxer o gate exato `cloudflare-security-audit`, a consolidação preserva seus artefatos, estado e evidência nas limitações. Uma comparação ausente ou incompleta deve ser identificada separadamente.

Redija o resumo e as limitações sem repetir os totais automáticos. A consolidação acrescenta a cobertura por estado ao resumo e os grupos de pendências às limitações. F14 traz o estado das execuções por fonte e os IDs atribuídos. F15 mostra o estado junto à chave da execução. Zero alertas em procedimento apenas selecionado não mede contribuição. Os rótulos ficam prontos no JSON. Na reemissão de pares V2 anteriores, mantenha os nomes originais quando não houver rótulos salvos.

A consolidação confere a projeção de cinco seções com F14 e F15. O JSON de versão 2 contém `apresentacao`, `rastreabilidade`, `sha256_markdown` dos bytes finais e `sha256` da serialização sem esse último campo. Os resumos detectam divergências, sem autenticar autoria. A apresentação incorpora identidade única, data local com fuso, rótulos, totais, séries, atribuição por fonte, triagem e Markdown literal de cada issue. Revise o capítulo final e o texto de cada bloco antes da entrega. Não crie arquivo avulso de issues.

### Entrada de ressalva DB03

Na entrada de `consolidar.py`, inclua uma única chave de raiz `inventario_db03` quando houver ressalvas. Use os pares elegíveis de `colunas_longas` de `rastrear.py` após conferir lacunas, colisões, versões, operação de origem e condições. Para cada par, preserve todas as fontes examinadas e os vínculos como trios de tipo, tabela proprietária e nome. A lista `ausente_em` indica coluna sem correspondência na fonte e impede a ressalva desse par. Em `alcance`, documente o percurso, as fontes, as versões, a cobertura das categorias de objeto e qualquer limitação. Exemplo reduzido de entrada documental para um par.

```json
{
  "inventario_db03": {
    "alcance": "Instalação até 3.0.3. DTO, DDL e geração de PK, FKs nos dois sentidos, índices, chaves alternativas e sequências conferidos. Instalação física não verificada.",
    "colunas": [
      {"tabela": "distribuicao", "coluna": "id_motivo_canc_distribuicao", "ausente_em": [], "vinculos": {"ddl": [["fk", "distribuicao", "fk_distrib_mot_canc_distrib"]]}}
    ]
  }
}
```

Use `ddl` e, conforme o caso, `catalogo` e `dump`. O conjunto de nomes em `objetos` abaixo deve coincidir com a união dos terceiros elementos dos trios de todas as fontes do par. Registre a distinção entre tipos homônimos em `evidencia`. A consolidação incorpora a síntese de alcance ao parecer e descarta a chave de entrada, preservando o contrato V2.

Somente depois da segunda passada de “Colunas legadas de 27 a 30 bytes” em `SKILL.md`, use no achado `controle="DB03"`, `dimensao="Banco"`, `estado="WARN"`, `severidade="BAIXA"`, `origem="preexistente"`, `confirmacao="confirmado"` e `acionavel=false`. Substitua apenas o campo `causa` pelo objeto de entrada `colunas_legadas`. Exemplo de fragmento para `linhas=[412]`:

```json
{
  "colunas_legadas": {
    "anterioridade": "O script da versão distribuída 3.0.3 já declara a coluna na linha 148.",
    "campos": [
      {"linha": 412, "tabela": "distribuicao", "coluna": "id_motivo_canc_distribuicao", "objetos": ["fk_distrib_mot_canc_distrib"]}
    ]
  }
}
```

Informe uma entrada por linha do achado. Em `objetos`, liste nomes físicos distintos associados à coluna, inclusive os derivados relevantes. Use lista vazia só com ausência verificada. Em `evidencia`, explique sucintamente os vínculos ou a busca que comprovou a ausência. Preserve fontes e linhas em `rastro`. Em `ajuste`, indique a manutenção do nome vigente. A conferência humana estabelece a anterioridade, a completude e o efeito da mudança. A consolidação valida a forma, os tamanhos e a correspondência das linhas.

A consolidação incorpora a prova em `evidencia`, atribui a causa comum e conta pares de tabela e coluna no resumo uma vez. Não repita essa síntese. Os IDs e totais oficiais permanecem por causa, arquivo e ocorrência. A tabela compacta reúne os detalhes no capítulo 5. A reemissão usa os campos finais do par V2.

## Reemissão

Use o caminho exato do JSON ou do Markdown com seu par. Nunca escolha o arquivo mais recente. Exemplo com os dois formatos, que também podem ser solicitados separadamente.

```text
python -B -X utf8 .agents/skills/sei-revisao-tecnica/relatorio.py reemitir <revisao.json> --pdf --html
```

Leia somente a origem, o par quando existir e os recursos visuais locais. O carregador verifica a versão e a integridade e entrega somente a apresentação. Em divergência, informe o problema e solicite a cópia correspondente. Sem o JSON, informe antes da entrega que a transcrição do Markdown disponível, inclusive do modelo antigo de cinco seções, é parcial. Um JSON antigo com `issues` pode fornecer blocos literais de texto ou objetos com `markdown`. Um registro de procedência isolado é insuficiente. Nunca infira dados, recalcule indicadores, consulte o alvo ou repita análise, F14 ou F15.

## Gabarito e conferência

No PDF, use fundo claro, texto azul profundo, verde institucional para informação positiva, âmbar para atenção e vermelho para bloqueios. Preserve os estados em texto. O documento local é independente dos esquemas de cores de uma sessão SEI.

- Markdown, PDF e HTML usam os capítulos de `apresentacao.py`. Confira identidade, parecer, conteúdo, valores e IDs de suporte. Compare o Markdown literal das issues entre os delimitadores, inclusive no botão de cópia. Em PDF confira o texto extraído, descontando quebras de linha, cabeçalhos e rodapés.
- O PDF A4 usa margens de 2 cm, texto de 10,5 pontos, cabeçalhos repetidos e gráficos vetoriais. Prepare as bibliotecas fora do repositório conforme `docs/stack_ai/auditoria-complementar.md`. Verifique Arial e Segoe UI Symbol no Windows ou DejaVu Sans e Noto Sans Symbols 2 no Linux. Renderize todas as páginas com PyMuPDF. Inspecione o sumário, as margens, os títulos, a continuação de issues, os caracteres e a legibilidade.
- O HTML recebe apenas a apresentação validada, na mesma ordem de capítulos, com textos, tabelas, séries, vínculos e Markdown das issues integrais. Siga as seções “HTML executivo local” e “Validação da apresentação” de `sei-revisao-tecnica`.

Corrija somente o modelo visual se uma dessas representações falhar. Preserve a identidade, os dados e o parecer original.

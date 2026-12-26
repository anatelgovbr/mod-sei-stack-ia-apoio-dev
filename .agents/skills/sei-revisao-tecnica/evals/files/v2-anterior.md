# Módulo de demonstração

Revisão técnica por dimensão

**✅ PASS**

- **Versão**  1.0
- **Execução**  13/12/2026 às 10:00:00 (UTC-03:00)
- **Commit**  aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa
- **Base**  Fotografia atual
- **Cópia local**  Sem alterações locais.
- **ID**  00000000-0000-4000-8000-000000000001

| Alertas | Achado | Ocorrências | Issue |
|---|---|---|---|
| 4 | 1 | 2 | 1 |

## 1. Resumo executivo

### Apto com ajustes

O código repete uma condição de ordenação.

**Motivo**  Sem bloqueio local.

**Riscos**  Manutenção de duas expressões.

**Ações prioritárias**  Concentrar a ordenação.

**Ressalvas**  Comparação complementar parcial.

## 2. Escopo, metodologia e cobertura

**Incluídos**  1 arquivo PHP

**Excluídos**  Demais módulos.

**Método**  Leitura e segunda passada.

**Limitações**  Somente o exemplo.

**Glossário**  Q1 identifica o controle de qualidade fictício.

### Cobertura das dimensões

| Dimensão | Estado | Evidência |
|---|---|---|
| Qualidade | WARN | Uma repetição. |

### Controles

| Controle | Artefatos | Estado | Evidência |
|---|---|---|---|
| Q1 | 1 arquivo PHP | WARN | Q1 confirmado na segunda passada. |

### Contribuição por fonte (F14)

IDs compartilhados contam uma vez no total. Atribuição limitada aos vínculos comprovados.

| Fonte | Exclusivos | Compartilhados | Confirmou | Reutilizou |
|---|---|---|---|---|
| SEI | #1 | N/D | N/D | N/D |
| revisor | N/D | N/D | #1 | N/D |
| Cloudflare/guiada | N/D | N/D | N/D | N/D |

### Triagem por execução (F15)

| Execução | Alertas | Confirmados | Refutados | Agrupados | Pendentes |
|---|---|---|---|---|---|
| s | 3 | 1 | 1 | 1 | 0 |
| r | 0 | 0 | 0 | 0 | 0 |
| c | 1 | 0 | 0 | 0 | 1 |

**s / SEI**  automática · concluída · Conferência da sequência.

**r / revisor**  manual · concluída · Leitura do contrato.

**c / Cloudflare/guiada**  guiada em homologação · parcial · Cobertura limitada ao recorte.

## 3. Pontos fortes e pontos fracos

### Pontos fortes

**Ordem explícita**  A lista fixa um critério. Exemplo.php:15

### Pontos fracos

**Repetição**  A condição aparece duas vezes. #1

## 4. Visão consolidada

### Severidade

| Grupo | Achados | IDs |
|---|---|---|
| MEDIA | 1 | #1 |
| Total | 1 |  |

### Dimensão principal

| Grupo | Achados | IDs |
|---|---|---|
| Qualidade | 1 | #1 |
| Total | 1 |  |

**Categoria de segurança**  Sem classificação disponível.

## 5. Achados técnicos

### Qualidade

| ID | Estado | Severidade | Origem | Procedência |
|---|---|---|---|---|
| #1 | WARN | MEDIA | preexistente | \[Detectou SEI\] \[Confirmou revisor\] |

#### #1 Condição repetida (issue 1)

Q1 · confirmado

**Local**  src/Exemplo.php | linhas 17, 19

**Causa**  Comparação duplicada

**Rastro**  \`Exemplo.php:17\` leitura -&gt; \`:19\` repetição

**Evidência**  A mesma expressão aparece duas vezes.

**Impacto**  Manutenção em dois locais.

**Menor ajuste**  Extraia a condição.

## 6. Ordem recomendada de correção

### 1. P3 · Concentrar o critério de ordenação

Issue 1 | #1

**Ação**  Extraia a condição comum.

**Justificativa**  O comportamento permanece estável.

**Dependências**  Nenhuma.

## 7. Issues prontas para copiar

```markdown
--- ISSUE 1 ---
# Concentrar o critério de ordenação

**P3** | qualidade | #1

## Justificativa
O comportamento permanece estável.

## Dependências
Nenhuma.

## Problema #1 | Condição repetida
[Detectou SEI] [Confirmou revisor]
WARN | MEDIA | Q1 | preexistente
src/Exemplo.php | linhas 17, 19
Comparação duplicada

### Evidência
A mesma expressão aparece duas vezes.
`Exemplo.php:17` leitura -> `:19` repetição

### Impacto
Manutenção em dois locais.

### Menor ajuste
Extraia a condição.

## Correção
Extraia a condição comum.

## Critérios de aceite
- [ ] Compare a ordem antes e depois do ajuste.
--- FIM ISSUE 1 ---
```

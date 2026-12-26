# Procedência de achados

## Durante a execução

Mantenha o registro em memória sob controle do revisor, separado do texto do relatório e dos arquivos do alvo. Fixe base, escopo, dimensões, mapa de dependências e testes antes de comparar cenários. Registre tempo por etapa e custo quando disponível. Distinga seleção, execução parcial, conclusão e ausência de execução. Para cada procedimento OWASP e para a Cloudflare indique a modalidade, a cobertura e as lacunas, mesmo sem achado. A comparação guiada não altera o parecer em homologação.

Registre uma chave por execução e uma referência por prova original. Preserve o mesmo identificador de prova ao reaproveitá-la. Uma execução pode sustentar vários locais. A fonte é quem observou o problema. A regra é o fundamento. Use nomes curtos, sem espaços ou sinal de soma, e explique abreviações em `Evidencia` do gate. Exemplos de fonte incluem `LLM` para raciocínio direto, `revisor`, `sei-verificacao-rn`, `G2`, `checklist-T6`, `matriz-SEI`, `OWASP/sca-audit`, `Cloudflare/guiada` e `CI/phpstan`. Uma norma consultada não recebe autoria automática. Só atribua CI a uma execução comprovada com identificação do trabalho. Identifique a execução local do PHPStan como local.

## Inventário antes da triagem

Use somente os estados abaixo em `execucoes`. Registre a modalidade, a evidência e o limite de cobertura mesmo sem achados.

| Estado | Alertas e autoria |
|---|---|
| `selecionada` | A seleção ocorreu sem verificação. Exige zero alertas e nenhum vínculo positivo. |
| `não executada` | A execução não ocorreu. Documente o motivo. Exige zero alertas e nenhum vínculo positivo. |
| `parcial` | Conserve os alertas já emitidos. Para atribuir autoria, registre a parte concluída em execução própria com sua prova, sem duplicar o inventário. |
| `concluída` | A execução cobriu o recorte declarado. Atribua vínculos somente com regra, prova, evidência e local compatíveis. |

Conserve cada tentativa com sua chave. Quando a repetição trouxer o mesmo alerta, vincule a ocorrência adicional à confirmação pela decisão `agrupado`. Preserve a identificação da prova no reuso. O total bruto pode superar o número de achados.

Para cada execução, preencha `modalidade` e `evidencia`. Capture `total_alertas` a partir da saída original e preserve em `alertas` cada sinal com ID único na revisão, regra e local. Use o ID da execução e a posição original para distinguir ocorrências idênticas. Inclua os sinais de auditores, CI e integrações, mesmo quando a execução for parcial. Preserve o total antes de descartar ruído ou consolidar duplicatas. Use zero para leitura manual ou execução sem alertas. Registre à parte a cobertura ausente. Zero alertas não comprova execução.

## Segunda passada

Para cada observação mantida em `conciliar`, informe `execucao` e `papel`. Preserve `fonte="SEI"` para a decisão local. O campo `fonte` do registro de execução identifica o detector concreto. Use `detectou` para fontes que perceberam diretamente o problema, `confirmou` para outra prova e `reutilizou` para o reaproveitamento da mesma prova. Sem ordem comprovada, agrupe detectores e não atribua prioridade. Não atribua confirmação a uma mera repetição. Registre refutações, motivo e contraprova em `Evidencia` do gate e no registro de execução, fora dos vínculos positivos. A simples seleção de um procedimento não autoriza um rótulo. Em procedimento parcial, identifique separadamente cada verificação concluída e seu limite.

Em `decisoes`, registre uma única entrada com `alerta`, `decisao` e `motivo` por ID original. Preserve a decisão separada do inventário. Vincule os IDs finais após conciliar.

| Decisão | Evidência exigida |
|---|---|
| `confirmado` | Indique a prova no motivo e o ID de `achado` com o mesmo local e a execução vinculada. |
| `refutado` | Cite a contraprova no motivo. Omita `achado`. |
| `agrupado` | Explique a causa comum e aponte `achado` já confirmado no mesmo arquivo. Preserve a linha da ocorrência adicional. |
| `pendente` | Informe `prova_faltante` e justifique em `motivo` o booleano `impede_parecer` com base na regra e no escopo. Omita `achado`. Use `true` para lacuna aplicável que impede conclusão local. Uma pendência exclusivamente comparativa da Cloudflare usa `false` enquanto durar a homologação. |

Se os demais bloqueios fossem resolvidos, a lacuna ainda impediria concluir a revisão? Responda para cada pendência. A existência de outro bloqueio não justifica `false`. Use a mesma descrição da prova e a mesma justificativa quando ambas valerem para o grupo inteiro. A consolidação conta decisões com a mesma prova, efeito e motivo e mantém cada ID no JSON. Por exemplo, a falta do catálogo de índices e a falta da regra de nomenclatura exigem grupos distintos.

Passe as linhas conciliadas, as execuções e as decisões a `selecao_revisao.procedencia(linhas, execucoes, decisoes)`. Para nomes repetidos, informe `local` na linha consolidada com o diretório curto do relatório. Use `validar_relatorio.rotulos(registro)` para obter por ID o par local e prefixo. Exemplo mínimo do registro resultante:

```json
{
  "execucoes": {
    "e1": {"fonte":"G2","modalidade":"automática","estado":"concluída","regra":"G2","prova":"lint-1","evidencia":"php -l, erro de sintaxe na linha 20","locais":["Exemplo.php:20"],"total_alertas":1,"alertas":[{"id":"e1-1","regra":"G2","local":"Exemplo.php:20"}]},
    "e2": {"fonte":"LLM","modalidade":"manual","estado":"concluída","regra":"G2","prova":"leitura-2","evidencia":"leitura da expressão e conferência na versão alvo","locais":["Exemplo.php:20"],"total_alertas":0}
  },
  "decisoes": [{"alerta":"e1-1","decisao":"confirmado","motivo":"Sintaxe incompatível com o PHP alvo na linha 20","achado":1}],
  "vinculos": [
    {"id":1,"local":"Exemplo.php:20","detectou":["e1"],"confirmou":["e2"]}
  ]
}
```

## Emissão

Antes do parecer, chame `validar_relatorio.validar_alertas(registro)`. Uma exceção interrompe a emissão até corrigir o registro. Retorno verdadeiro exige `❌ BLOCKED`. Retorno falso mantém as demais regras de parecer. F15 repete a conferência na validação final. Mesmo sem achados, decida os alertas existentes. Sem alertas use `decisoes: []`.

Resuma os totais por decisão na evidência do gate. Para medir contribuição por fonte, conte IDs de achado distintos, separe detecções exclusivas das compartilhadas e não some agrupamentos ou reuso como novas descobertas. Confira o inventário contra a saída original. O validador não recupera sinais omitidos antes do registro.

Comece a célula `Achado` com `[Detectou G2] [Confirmou LLM]` no exemplo acima. Outras formas possíveis são `[Detectou G1+LLM]` ou `[Detectou G2] [Reutilizou revisor]`. Inclua apenas os papéis comprovados. Preserve `Origem` temporal e mantenha o limite de palavras. Não repita o identificador do gate no texto se já estiver no rótulo. Numere uma vez por causa e arquivo. Sem achados use `vinculos: []`.

Passe o registro saneado em `rastreabilidade` para a consolidação. A verificação F14 compara vínculos, IDs, locais, fontes e provas declaradas. Ela não autentica a origem de um log. Confira os resultados originais na segunda passada. Um alerta confirmado exige um achado confirmado. Registre a hipótese sem comprovação com a observação manual e deixe pendente o alerta inconclusivo. Não atribua decisão local à comparação isolada da Cloudflare.

A ADR-SEI-013 prevê salvar esse registro apenas dentro do JSON executivo. O núcleo de cinco seções permanece interno. Na reemissão, entregue aos formatadores somente `apresentacao`. Não repita F14 nem F15.

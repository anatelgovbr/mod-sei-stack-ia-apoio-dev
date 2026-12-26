# ADR-SEI-013: Persistência e reemissão da revisão

- Status: aceita
- Data: 2026-12-13
- Proprietário: Equipe SEI
- Participantes afetados: revisores, desenvolvimento de módulos e mantenedores da stack de IA
- Escopo: resultado da revisão técnica e apresentação local, sem alteração nos requisitos ancorados dos módulos
- Substitui: nenhuma
- Substituída por: nenhuma

## Contexto

A equipe precisa consultar a mesma revisão em outra sessão, inclusive quando o código, os auditores e a rede estiverem indisponíveis. A persistência das provas exige cuidado com dados pessoais e segredos. Os formatos precisam manter o parecer único e os limites da homologação previstos na ADR-SEI-012.

## Critérios da decisão

- Conservar parecer, evidências saneadas, contagens e ordem de correção com identidade verificável.
- Permitir leitura direta e reemissão local, sem executar novamente os controles.
- Manter opcionais as dependências de apresentação gráfica.

## Alternativas consideradas e tradeoffs

### Salvar somente Markdown

Simplifica a leitura, mas a reconstrução de séries e agrupamentos depende de interpretar texto livre e tabelas.

### Salvar o Markdown e o resultado estruturado

Exige manter um contrato versionado e conferir a integridade do par. Permite conservar a análise completa e reproduzir cada formato de maneira independente.

### Emitir todos os formatos sempre

Antecipa a entrega visual, mas exige fontes e bibliotecas gráficas até em revisões pequenas e multiplica cópias locais de evidências.

## Decisão e justificativa

A equipe adota o par local Markdown e JSON saneado em toda revisão nova, inclusive bloqueada. A revisão consolida os dados e o texto das issues uma vez. A apresentação recebe somente os dados finais e produz PDF ou HTML a pedido, com o mesmo parecer e sem acessar o alvo.

## Consequências

### Favoráveis

- O leitor pode consultar o documento diretamente e obter novas cópias sem depender do ambiente da revisão.
- A separação entre análise e apresentação permite testar paridade e isolamento.

### Desfavoráveis

- A equipe precisa proteger os arquivos locais, manter o leitor de versões e tratar relatórios antigos com dados insuficientes como reproduções parciais.

## Verificação

Os testes da skill registram integridade do par, paridade, saneamento, isolamento, colisões e compatibilidade com dados sintéticos. A equipe verifica a legibilidade nas saídas renderizadas.

## Gatilhos de revisão

- Mudança no destino das evidências, na exposição de dados, na autoridade do parecer ou na independência entre revisão e reemissão.

## Referências

- Plano de implementação do relatório executivo da revisão técnica SEI, versão 2.0 de 13 de dezembro de 2026.
- ADR-SEI-012, Auditoria complementar da stack.

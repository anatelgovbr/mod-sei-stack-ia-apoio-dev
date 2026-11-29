# ADR-SEI-008: Visualização de Markdown e vídeo

- Status: descontinuada
- Data: 2026-11-09
- Proprietário: Equipe SEI
- Participantes afetados: mantenedores do core, equipe de desenvolvimento e responsáveis pela homologação
- Escopo: apresentação interna de documentos externos Markdown e vídeo no SEI 5.0.5; nenhum ID de requisitos ancorados afetado
- Substitui: nenhuma
- Substituída por: ADR-SEI-009

## Contexto

O SEI apresenta formatos como PDF, HTML e TXT na árvore interna, mas oferece apenas download para os documentos Markdown e vídeo do conjunto de aceite. O desenvolvedor solicitou visualização no quadro e em nova janela, preservando o download original, e pretende encaminhar a evolução ao TRF4 para avaliação de incorporação futura.

A decisão afeta a interação entre montagem da árvore, interpretação de conteúdo externo e entrega autenticada de mídia. Incorpora uma dependência externa ao core e amplia o contrato de entrega para intervalos de bytes. Por isso, envolve dependência externa, segurança e desempenho, com alcance transversal.

O desenvolvedor aceitou a decisão descrita no plano anexado e autorizou o patch pontual no core em 2026-11-09. Este registro formaliza essa decisão, sem representar aceite pelo TRF4 nem aprovação da implementação.

## Critérios da decisão

- Consultar Markdown e vídeo compatível no quadro e em nova janela, sem download integral prévio obrigatório.
- Manter download original explícito junto ao vídeo, inclusive em caso de incompatibilidade.
- Preservar acesso por documento em cada requisição, links assinados, auditoria, integridade e privacidade.
- Preservar formatos e fluxos existentes, sem mudança de dados ou dependência de configuração específica de servidor para entregar o anexo.
- Isolar estilos e conteúdo externo da interface confiável.
- Entregar pacote reproduzível, com licenças e reversão pelo artefato anterior.

## Alternativas consideradas e tradeoffs

### Manter somente download

Preserva o comportamento atual e evita dependência, mas não atende aos dois novos casos de consulta solicitados. Rejeitada pelo objetivo funcional.

### Implementar módulo paralelo

Permite acrescentar botões e ícones por eventos existentes, mas não resolve sozinho a integração do visualizador com entrega parcial, integridade e acesso. Exigiria uma nova implementação paralela da fronteira de conteúdo e não corresponde à evolução do core destinada ao TRF4. Rejeitada para este escopo.

### Renderizador próprio ou no cliente

Evita empacotar um parser PHP pronto, mas aumenta manutenção, risco de interpretação inconsistente e necessidade de tratar conteúdo externo. Rejeitada em favor de parser mantido e versão fixa.

### Estender a entrega existente no core

Reutiliza a ação e a infraestrutura de acesso, auditoria e repositório. Exige patch autorizado e testes de regressão, mas concentra a evolução na fronteira existente e mantém compatibilidade das chamadas atuais. Adotada.

## Decisão e justificativa

Estender a apresentação interna e a ação autenticada existente para Markdown e vídeo, mantendo o comportamento anterior como padrão. Converter Markdown no servidor com CommonMark/GFM empacotado em diretório privado, sob política de conteúdo compatível com HTML externo e barreira local contra conteúdo ativo. Isolar o conteúdo da interface confiável. Reproduzir vídeo no navegador usando o original e entregar intervalos simples em PHP após validações e auditoria.

O download original permanece uma ação explícita e independente nos dois contextos. Não criar módulo, nova ação SIP, transcodificação, migração ou configuração obrigatória de entrega direta no servidor. Detalhes de parâmetros, limites e testes ficam nos artefatos de desenho, fora desta ADR.

## Consequências

### Favoráveis

- Consulta dos dois formatos no contexto do processo, com controle de acesso existente.
- Evolução localizada e passível de encaminhamento ao mantenedor do SEI.
- Contrato de mídia verificável por bytes e apresentação verificável como usuário final.

### Desfavoráveis

- O core passa a distribuir e manter uma dependência externa e suas transitivas.
- A interpretação de HTML misto exige validação e isolamento adicionais.
- Reprodução depende de navegador e codec; o download é necessário como alternativa.
- Verificação de integridade e entrega de intervalos exigem testes reais pelo servidor e intermediários.

## Verificação

Exigir testes unitários com red/green, integração HTTP autenticada, e2e, navegação funcional e visual no navegador interno integrado, análise estática e gates por artefato. Demonstrar os dois documentos de aceite nos dois contextos, download íntegro, acesso negado e ausência de regressão. Registrar evidências em nota técnica própria; esta ADR não afirma execução desses testes.

## Gatilhos de revisão

- Mudança de dependência ou de política de HTML que altere a decisão aceita.
- Exposição para usuários externos ou alteração da fronteira de autorização.
- Necessidade de transcodificação, entrega por serviço externo ou configuração de servidor obrigatória.
- Resultados de homologação que exijam mudar o contrato ou a arquitetura.

## Referências

- Especificação e esclarecimentos: `specs/001-visualizar-markdown-video/spec.md`.
- Plano de implementação: `specs/001-visualizar-markdown-video/plan.md`.
- Pesquisa e alternativas técnicas: `specs/001-visualizar-markdown-video/research.md`.
- Contrato de apresentação e mídia: `specs/001-visualizar-markdown-video/contracts/visualizacao.md`.
- Roteiro de validação: `specs/001-visualizar-markdown-video/quickstart.md`.
- Plano anexado pelo desenvolvedor: `Plano_SEI_Evolucao_Documento_Visualizacao_Video_e_MD.md`, seções 1 a 5.

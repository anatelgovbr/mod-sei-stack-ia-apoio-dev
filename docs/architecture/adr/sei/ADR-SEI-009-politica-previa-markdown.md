# ADR-SEI-009: Política da prévia Markdown

- Status: aceita
- Data: 2026-11-11
- Proprietário: Equipe SEI
- Participantes afetados: mantenedores do core, desenvolvimento e homologação
- Escopo: apresentação interna de documentos externos Markdown e vídeo; nenhum ID de requisitos ancorados afetado
- Substitui: ADR-SEI-008
- Substituída por: nenhuma

## Contexto

A prévia Markdown aplicava uma filtragem de HTML adicional à verificação configurável do SEI. Em um documento extenso, essa filtragem retornou conteúdo vazio após atingir o limite de retrocesso de expressão regular. O HTML externo usa a verificação nativa, sem essa filtragem adicional. O desenvolvedor autorizou a adoção da mesma política configurável para Markdown, preservando o isolamento no navegador.

## Critérios da decisão

- Respeitar a configuração nativa de verificação XSS e preservar a apresentação de documentos extensos sem alteração de configuração do PHP.
- Isolar a prévia da interface confiável, manter controle de acesso, auditoria e download original e preservar o comportamento dos outros formatos.

## Alternativas consideradas e tradeoffs

### Filtragem adicional independente

Mantém uma sanitização independente da configuração, mas diverge da política nativa e apresentou falha em documento extenso. Rejeitada para esta prévia.

### Verificação nativa e isolamento

Aplica a política configurada para HTML externo e conserva a restrição de execução do navegador. Adotada para evitar dupla filtragem e manter uma única política configurável.

## Decisão e justificativa

Estender a apresentação interna e a ação autenticada existente para Markdown e vídeo, mantendo o comportamento anterior como padrão. Converter Markdown no servidor com CommonMark/GFM empacotado em diretório privado e submeter o HTML produzido à verificação XSS nativa configurável do SEI, sem filtragem independente. Manter o isolamento da prévia no navegador. Reproduzir vídeo no navegador usando o original e entregar intervalos simples em PHP após validações e auditoria.

O download original permanece uma ação explícita e independente nos dois contextos. Não criar módulo, nova ação SIP, transcodificação, migração ou configuração obrigatória de entrega direta no servidor.

## Consequências

### Favoráveis

- A prévia segue a mesma política configurável de verificação do HTML externo e evita a filtragem adicional que esvaziou o documento de teste.
- A consulta permanece no contexto do processo, com controle de acesso existente e isolamento da interface.

### Desfavoráveis

- A presença de conteúdo ativo no HTML entregue depende do nível XSS configurado. O isolamento do navegador não substitui sanitização nem impede necessariamente carregamento de recursos externos.
- O core mantém a dependência de conversão Markdown, os custos de validação de HTML e as limitações de reprodução de vídeo.

## Verificação

Validar conversão de documentos pequenos e extensos, níveis de verificação XSS, isolamento no navegador, acesso e download, além dos testes e gates aplicáveis. Registrar os resultados nos artefatos de teste e na entrega.

## Gatilhos de revisão

- Mudança da política de conteúdo, da fronteira de autorização ou do isolamento da prévia.
- Alteração de dependência, de entrega de mídia ou de premissas de segurança.

## Referências

- [ADR-SEI-008](ADR-SEI-008-visualizacao-markdown-video.md).
- Especificação: `specs/001-visualizar-markdown-video/spec.md`.

# Conferência local da auditoria complementar

A revisão estática funciona em leitura guiada. A equipe ainda precisa homologar cada combinação de cliente, sistema e modalidade autônoma. O coordenador confere evidências de rodadas previamente autorizadas. Ele não inicia agentes nem habilita execução do alvo. Uma verificação de ambiente bem-sucedida comprova apenas os itens medidos.

## Ambiente de relatório

Na raiz, prepare um ambiente virtual de manutenção com Python 3.12 fora do repositório e ative-o. Execute `python -m pip install -r ops/cloudflare-security-audit/requirements-pdf.txt` e `python -B ops/cloudflare-security-audit/verificar.py --pdf`. O segundo comando testa as fontes, o parecer e o rótulo com um PDF fictício em memória. No Windows use Arial e Segoe UI Symbol. No Linux use DejaVu Sans e Noto Sans Symbols 2. Sem PDF, a conferência padrão continua independente dessas bibliotecas. A prova não habilita a modalidade autônoma.

## Antes de uma rodada

1. Execute `python -B ops/cloudflare-security-audit/verificar.py`. Confira o pacote, as versões de Git, Python e Node e a disponibilidade das ferramentas. No Windows, use também `verificar.bat`. A presença de um executável não prova delegação, isolamento ou autorização.
2. Registre escopo e exclusões, identidade dos dois lados, modelo aprovado, política de tratamento de código, orçamento e reserva, responsáveis, estimativa de agentes, paralelismo, duração e custo, diretório, permissões e retenção. Obtenha consentimento específico. A aprovação da ADR não autoriza processamento externo. Nenhum dado deve sair do ambiente sem autorização específica.
3. Use `conferir_plano` com provas do coordenador. Qualquer pendência impede o início. Separe as áreas temporárias por agente em pasta privada fora do repositório. Somente o coordenador escreve nos arquivos comuns. Não exponha rede externa, contas, segredos, sockets, serviços compartilhados, bancos ou volumes de desenvolvimento. Defina lista explícita de variáveis, limites de CPU, processos, tempo, disco e memória. Disponibilize apenas ferramentas confiáveis e fontes em leitura. Limpe temporários e mantenha apenas o material acordado.
4. Ensaie `python -B ops/cloudflare-security-audit/isolamento.py --imagem <imagem-local-com-python>` em ambiente de manutenção. A sonda usa arquivos fictícios, sem montar o projeto. A imagem da sonda não é ambiente de produção. A prova de delegação exige teste adicional no cliente escolhido com revisores separados, sem escrita, terminal ou rede.

## Conferência de evidências

Use `conferir_rodada(pasta, modo, identidade, recibo)` com o recibo sob controle do coordenador, separado dos arquivos avaliados. Registre os campos de `IDENTIDADE`, os hashes SHA-256 dos resultados, o modo, as provas do plano, o estado, as pendências e a indicação de subconjunto. Não aceite declarações do próprio alvo como prova. Rejeite acesso incompleto, erro de validador ou divergência como `NOT_EXECUTED`. Nenhuma conferência automática substitui a segunda passada.

- **Alteração**. Confira o resultado contra o esquema de revisão, inclusive omissões e cortes. Não aceite entrada vazia. A passagem guiada não comprova independência.
- **Unidades**. Registre unidades planejadas e respostas válidas, revisão independente, conciliação entre unidades e consolidação final. Confira cada indicação `next:` e justifique dispensas. O retorno 10 no incremental com todas as unidades atuais exige histórico compatível e consolidação. Ausência de arquivos elegíveis ou leitura incompleta impede declarar cobertura.
- **Seis fases**. Confira contexto e modelo, cobertura e crítica por rodada, verificação independente dos candidatos, esquemas e validadores, rechecagem final em contexto novo e três relatórios. Revalide depois de qualquer correção. Reserve orçamento para a crítica e para a verificação antes de iniciar. Registre `run_status: incomplete` e as lacunas de uma interrupção. O perfil `quick` e o recorte de módulo têm cobertura parcial. Não atribua severidade nativa a `needs_validation`.

Importe apenas evidências revisadas e saneadas conforme `.agents/security/mapa-cloudflare-sei.md`. Não publique os arquivos nativos, relatórios de diagnóstico ou SARIF. QA, integração e E2E são rotinas separadas.

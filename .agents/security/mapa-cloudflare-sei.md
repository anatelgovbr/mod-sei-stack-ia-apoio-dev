# Evidências complementares da etapa 7

Use em conjunto com `.agents/security/mapa-seguranca-cwe-sei.md`, `.agents/security/matriz-vulnerabilidades-sei.md` e a ADR-SEI-012. A revisão técnica mantém as doze dimensões, os procedimentos OWASP e os controles específicos de PHP e InfraPHP. A referência da Cloudflare não integra o catálogo de plays.

## Seleção em cada lado

Use as funções de `.agents/skills/sei-revisao-tecnica/selecao_revisao.py` da base confiável. Passe a `chamadas` o identificador da skill e as dimensões normalizadas, sem o complemento de saída. Use `None` na revisão completa e `reemissao=True` para reproduzir uma entrega. Em reversão, suspenda a chamada complementar com `comparacao=False`.

1. Fixe refs locais com `comparar`. Para base comum, indique a referência de comparação. Para commits avulsos, repita por commit e preserve os pares. Um diff fornecido sem objetos locais exige os bytes verificáveis dos lados declarados. Em caso de remoção ou renomeação, preserve o par de caminhos do diff original e confira ambos os inventários. Não faça checkout ou fetch.
2. Use `ler_blob` para o conteúdo histórico. Confira os atributos e a codificação de cada lado. Guarde a associação entre caminho, hash dos bytes, linha e texto. Não preencha arquivos ausentes com a cópia de trabalho. Se um validador exigir caminhos físicos, use apenas a visão correspondente em leitura. Na falta dessa visão, marque o controle aplicável como `NOT_EXECUTED`. Na fotografia atual, confira arquivos locais, alterações e scripts SEI/SIP de `scripts_modulo`, conforme `.agents/references/mapa-modulos-scripts.md`.
3. Para cada lado, construa o mapa de provas com a chave `(caminho da integração, nome da ação ou serviço)` e a lista de caminhos usados na prova. Confira chamadas de RN, INT, core, outros módulos, SOAP e WSDL mesmo com integração intacta. Use `selecionar(alvo, provas, disponiveis)` para separar o alvo do contexto. Confira manualmente os itens sem mapa, inclusive serviços de nome não convencional. Registre o motivo de uma exclusão. Uma cadeia incompleta impede declarar cobertura. Compare a união das ações afetadas nos dois lados.
4. Em cada lado, chame `controles(alvo, provas, conteudos)` com os textos verificados por caminho. A função entrega ao seletor os arquivos do alvo e as integrações afetadas, sem consultar a cópia de trabalho. Forneça também as integrações ao auditor local. Compare arquivos lidos e esperados. Limite a conclusão às ações afetadas. Para ação nova ou alterada, exija evidência de teste negativo de autorização ou registre a pendência. Na incremental, invalide provas se mudar qualquer dependência, configuração, escopo, versão de auditor, modelo ou premissa.

A interface `python -B .agents/skills/sei-revisao-tecnica/selecao_revisao.py` lê um JSON em UTF-8 pela entrada padrão. Passe `entrada`, `dimensoes` quando houver recorte, `delta` e `lados`. Cada lado informa `ref`, `alvo` como lista de caminhos, `conteudos` como mapa de textos em memória e `provas` como lista de registros com `integracao`, `acao` e `dependencias`. O plano contém as chamadas e o inventário separado por lado. Não serialize o código em logs. O seletor não executa os procedimentos. Registre cada execução e seu resultado à parte. Para pedidos sem Segurança, aplique os gates próprios das dimensões solicitadas.

## Controles e segunda passada

| Porta ou controle | Prova local | Estado inicial sem prova |
|---|---|---|
| CI4 AJAX interno, V03/G8, CWE-862 | Recurso validado antes da ação ou autorização comprovada para cada chamada de negócio. Confira também o registro solicitado | BLOCK |
| CI4 externo, V03/G8, CWE-862 | Filtro pela sessão externa ou apenas dados públicos | WARN |
| CI4 WebService, V03/G8, CWE-862 | Apenas caminho WSDL ou credencial de sistema antes do serviço | BLOCK |
| CI8 SOAP, V03/G8, CWE-862 | Operações passam pelo controle de sistema, serviço e endereço em `__call` | BLOCK no desvio do controle. Preserve os avisos sobre WSDL |
| CI9 sem login | Justificativa de publicidade por ação | WARN |
| CI10 entrada, V06/G5, CWE-20 | Tipo normalizado ao longo da cadeia | Erro de entrada |
| CI10 saída, V04/G7, CWE-79 | Codificação para o contexto de destino | WARN. Confira também CI5 para dado sensível |

Exija tipo declarado ou instanciação comprovada em objeto injetado. Nome e PHPDoc isolados são insuficientes. Uma permissão SIP interna não demonstra acesso ao registro nem autorização externa. Preserve os controles C1 a C10 e V01 a V10. A falta de autorização comprovada em controle executado pode manter um bloqueio sem confirmar vulnerabilidade. Para confirmar, exija entrada, cada salto com arquivo e linha, ponto de uso e consequência. Reexamine a evidência contrária e descarte somente o que ela refutar.

## Consolidação

A identificação inclui alvo, dimensões, refs, mudanças locais, hashes de arquivos e dependências, escopo excluído, versões do adaptador, auditor, origem e modelo. Rejeite importação divergente. Registre separadamente execução, origem temporal, confiança, severidade e controle. Em homologação, compare a contribuição em separado, preservando o parecer vigente.

- Reconcilie `introduced`, `reopened` e `exposed` contra a base. Classifique como introduzido, ampliado ou incerto conforme a prova. Passivo sem agravamento em delta gera WARN. Na fotografia, preexistente pode bloquear. Incerteza decisiva exige análise humana.
- Use `conciliar` após a segunda passada. Só uma evidência local classificada sustenta uma linha. Preserve as fontes e o primeiro ponto por causa e arquivo. Conte ocorrências adicionais distintas. Saltos de um mesmo rastro ficam no passo a passo. Preserve os IDs mesmo com `grupo_issue` comum.
- Uma pendência nativa `needs_validation` não recebe severidade nativa. Só abra hipótese SEI se os campos locais, inclusive severidade, tiverem suporte. Não promova `unclear` ou `not checked`. Uma rodada interrompida registra pendências de cobertura.
- Aplique as severidades SEI. CWE sem correspondência continua WARN. Só atribua PASS com cobertura positiva. Omita NOT_APPLICABLE da tabela. NOT_EXECUTED aplicável exige ❌ BLOCK na tabela e ❌ BLOCKED no parecer, com motivo. Uma rodada avançada não solicitada não é controle faltante. Preserve os demais resultados válidos.

# Checklist de Segurança para Módulos SEI

**Fontes de verdade deste checklist**:
- `.agents/references/gates-de-implementacao.md`: gates de bloqueio transversais
- `.agents/security/matriz-vulnerabilidades-sei.md`: vetores V01-V10
- skills de gate por artefato (`sei-verificacao-pagina`, `sei-verificacao-rn`, `sei-verificacao-banco-dados`, `sei-verificacao-controladores`)

Use este checklist em revisões de segurança de PR, hardening de módulos e auditorias pontuais.
Para revisão técnica ou de segurança de PR, usar a skill `sei-revisao-tecnica`.
Este checklist também cobre os itens AppSec PHP `C1-C10`.
Para o padrão vulnerável e o padrão seguro em PHP, ver `.agents/security/matriz-vulnerabilidades-sei.md`.

## Estado do gate e severidade do risco

Severidade e estado seguem `.agents/references/gates-de-implementacao.md`, regras 5 e 6 e tabela de estados. `PASS` exige cobertura positiva do artefato.

## 0. Checklists Modulares

Este arquivo permanece como checklist umbrella. Para revisão por tema, usar também:

| Tema | Checklist modular | Fontes principais |
|---|---|---|
| Permissões | `.agents/checklists/checklist-permissoes-sei.md` | `G3`, `G4`, `G8`, `G9`, `V01-V03` |
| RN e transações | `.agents/checklists/checklist-rn-transacoes-sei.md` | `T1-T6`, `V07` |
| Modelagem de dados | `.agents/checklists/checklist-modelagem-dados-sei.md` | `DB01-DB15`, `padrao-modelagem-dados.md` |
| DTO InfraPHP | `.agents/checklists/checklist-dto-infraphp-sei.md` | `B5`, `DB01-DB15` |
| BD, DDL e release | `.agents/checklists/checklist-bd-ddl-sei.md` | `B1-B6`, `DB01-DB15`, `R1/R3-R6`, `V05` |

---

## 1. Checklist por Tipo de Demanda

### 1.1 Página / Formulário PHP (`*_lista.php`, `*_cadastro.php`)

| # | Item | Gate | Estado quando confirmado | Severidade do risco |
|---|------|------|--------------------------|---------------------|
| P1 | `validarLink()` chamado no início da ação | G3 | `BLOCK` | BLOQUEANTE |
| P2 | `validarPermissao()` chamado após `validarLink()` | G3 | `BLOCK` | BLOQUEANTE |
| P3 | Arquivos PHP compatíveis com conversão Latin-1 e sem BOM | G1 | `BLOCK` | BLOQUEANTE |
| P4 | Links de ação gerados com `assinarLink()` | G4 | `BLOCK` | BLOQUEANTE |
| P5 | Uso confirmado de `$_REQUEST` em página | G5 | `BLOCK` | ALTA |
| P6 | Uso direto de `$_GET`/`$_POST` sem normalização explícita | G5 | `BLOCK` | ALTA |
| P7 | Renderização condicional de UI usa `verificarPermissao()` quando aplicável | Contextual | `WARN` | ALTA |
| P8 | Saída HTML dinâmica sem `PaginaSEI::tratarHTML()` ou tratamento documentado | G7 | `BLOCK` | ALTA |
| P9 | Fonte dinâmica alcança `innerHTML`/`document.write` ou sink equivalente sem tratamento | G7 | `BLOCK` | ALTA |
| P10 | Mutação de estado confirmada via GET | G9 | `BLOCK` | ALTA |

P7 permanece contextual e retorna `WARN` quando isolado. Se a mesma evidência
confirmar execução não autorizada, aplica-se o gate de autorização correspondente
e o resultado passa a `BLOCK`.

> **Nota P2, qual variante de permissão usar**: ações que alteram dados sensíveis, consultam
> CPF/CNPJ ou impactam processo/documento devem usar `validarAuditarPermissao($recurso, __METHOD__, $valores)`
> para gerar trilha em `infra_auditoria`. Leitura simples: `validarPermissao` é suficiente.
> Para verificar sem lançar exceção: `verificarPermissao` (retorna bool).

> **Lint PHP**: `php -l` em todo PHP alterado continua obrigatório via `sei-validacao-padrao`
> e gate G2. Ele não entra na numeração P1-P10.

### 1.2 Ação AJAX / WebService em `*Integracao.php`

| # | Item | Controle em `sei-verificacao-controladores` | Severidade do risco |
|---|------|---|-----------------------|
| A1 | `processarControladorAjax*()` com dispatch explícito por ação | CI3 | BLOQUEANTE |
| A2 | Cada ação AJAX interna chega só à RN que valida a permissão ou valida o recurso antes de executar; cada ação AJAX externa filtra pelo usuário da sessão ou devolve só dado público | CI4 | BLOQUEANTE |
| A3 | `tratarLinkSemAssinatura()` com `preg_match` restritivo | CI1 | BLOQUEANTE |
| A4 | `processarControladorWebServices()` com dispatch explícito por serviço | CI2 | BLOQUEANTE |
| A5 | Cada serviço WS que executa algo valida a credencial do sistema antes, porque sem sessão nem a RN nem `validarPermissao` autorizam; o endpoint SOAP do módulo passa toda operação pelo `__call` | CI4, CI8 | BLOQUEANTE |
| A6 | Payload de retorno sem dados sensíveis quando aplicável | CI5 | ALTA |
| A7 | URL arbitrária do usuário (redirect, fetch, iframe, link sem assinatura) validada por whitelist (scheme/host/path) e regex estrita; negar por padrão (SSRF/Open Redirect) | sem equivalente; ver `C8` | BLOQUEANTE |

### 1.3 Evento / Hook (`*Integracao extends SeiIntegracao`)

| # | Item | Severidade do risco |
|---|------|-----------------------|
| E1 | Sem efeito colateral irreversível sem log de auditoria | ALTA |
| E2 | Efeitos colaterais (email, Solr, sistemas externos) no wrapper público somente após o retorno de `*Controlado`; `*Controlado` contém apenas persistência | ALTA |
| E3 | Se houver acoplamento a internals do core, confirmar compatibilidade com as versões suportadas do módulo; só reportar quando houver risco atual não tratado ou alternativa pública claramente mais adequada no mesmo contexto | MEDIA |
| E4 | Críticas esperadas do evento propagadas ao tratamento transacional para veto e rollback; falhas inesperadas preservam diagnóstico e não são suprimidas ou convertidas genericamente em recusa de negócio | ALTA |
| E5 | Condição de disparo documentada, sem efeito silencioso em toda ação do sistema | MEDIA |

### 1.4 API / WebService (`Entrada*API`, `Saida*API`, `SeiRN`)

| # | Item | Severidade do risco |
|---|------|-----------------------|
| W1 | Usar `Entrada*API` / `Saida*API`; evitar objetos internos sem justificativa | MEDIA |
| W2 | Autenticação e autorização do chamador verificadas antes de qualquer operação | BLOQUEANTE |
| W3 | Payload de entrada validado antes de chamar `SeiRN` | ALTA |
| W4 | Erros de negócio retornados com código semântico, sem exposição de exceção interna | ALTA |
| W5 | Dados pessoais ou sensíveis não incluídos na resposta além do estritamente necessário | ALTA |

### 1.5 Banco de Dados (DDL, DTO, BD)

| # | Item | Severidade do risco |
|---|------|-----------------------|
| B1 | DDL usa tipos portáveis; evitar `AUTO_INCREMENT`, `IDENTITY` e `SERIAL` direto em tabela funcional, preservando a estratégia multi-SGBD de sequence prevista pelo manual quando aplicável | BLOQUEANTE |
| B2 | Sequences criadas com `criarSequencialNativa` | ALTA |
| B3 | Nomes de tabelas e colunas com até 26 caracteres (limite Oracle) | BLOQUEANTE |
| B4 | Nomes de índices, FKs e sequences com até 30 caracteres | BLOQUEANTE |
| B5 | `configurarFK()` explícito para toda `adicionarAtributoTabelaRelacionada()` | MEDIA |
| B6 | SQL dinâmico sem concatenação de entrada do usuário | BLOQUEANTE |

### 1.6 Logs e Auditoria

| # | Item | Severidade do risco |
|---|------|-----------------------|
| L1 | Logs sem PII (dados pessoais, CPF, email, telefone) | ALTA |
| L2 | Logs sem segredos (tokens, senhas, chaves) | BLOQUEANTE |
| L3 | Operações críticas registradas com trilha de auditoria via `validarAuditarPermissao` | ALTA |
| L4 | `InfraDebug` desligado em produção | ALTA |

### 1.7 PHP / AppSec Transversal

| # | Item | Severidade do risco |
|---|------|-----------------------|
| C1 | Segredo real hardcoded em código, config ou script (`token`, senha, chave privada, connection string com credencial) | BLOQUEANTE |
| C2 | Segredo ou credencial sensível exposto em log, stacktrace, URL, resposta HTTP ou comentário operacional | BLOQUEANTE |
| C3 | Execução de comando (`exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `popen`) com entrada controlável ou sem allowlist clara | BLOQUEANTE |
| C4 | `unserialize()` ou desserializacao equivalente sobre dado externo, persistido sem integridade ou de origem não confiável | BLOQUEANTE |
| C5 | Leitura, escrita, `include`, `require` ou construção de caminho com dado controlável sem normalização e allowlist | ALTA |
| C6 | Upload sem validação suficiente de tipo/extensao/tamanho/nome, sem rename seguro ou salvo em local publicamente executável | ALTA |
| C7 | Parser XML/HTML configurado de forma a aceitar entidades externas ou recursos remotos quando houver dado não confiável | ALTA |
| C8 | URL controlável usada para redirect, fetch, webhook, iframe, download ou chamada externa sem allowlist/validação forte | ALTA |
| C9 | Token, nonce, segredo temporário ou identificador sensível gerado com aleatoriedade fraca (`rand`, `mt_rand`, timestamp previsível) | ALTA |
| C10 | Dependência com vulnerabilidade conhecida e relevante ao contexto, quando houver manifesto ou relatório confiável disponível | ALTA |

> **Notas C1-C10, anti-falso-positivo**:
> - Só reportar C1/C2 quando houver evidência concreta de segredo real ou exposição sensível. Placeholder, fixture ou exemplo obviamente inválido não conta.
> - C3 exige caminho de execução plausível e entrada realmente controlável ou sem restrição suficiente.
> - C4 exige avaliar a origem do dado serializado. Serializacao interna e controlada, sem entrada externa, não é achado por si só.
> - C5 e C8 exigem influência real de dado externo ou configuração não confiável.
> - C10 depende de evidência existente no repositório ou em relatório disponível ao revisor. A ausência de ferramenta externa não é achado.

---

## 2. Critérios de Severidade

| Nível | Definição | Ação requerida |
|-------|-----------|----------------|
| **BLOQUEANTE** | Viola autenticação, autorização, expõe dados sensíveis ou quebra integridade. | Corrigir antes do merge. |
| **ALTA** | Risco real de exploração ou violação de padrão crítico. | Corrigir antes da entrega ou registrar issue com prazo definido. |
| **MEDIA** | Viola padrão do projeto mas sem risco direto de exploração no contexto atual. | Registrar issue e corrigir na próxima sprint. |
| **BAIXA** | Melhoria de qualidade ou boa prática não aplicada. Sem risco imediato. | Registrar como débito técnico. Corrigir quando conveniente. |

---

Severidade não substitui o estado do gate. Uma violação confirmada de G5, G7 ou
G9, por exemplo, retorna `BLOCK` mesmo com severidade `ALTA`.

## 3. Gatilhos para usar este checklist

| Situação | Seções aplicáveis |
|----------|-------------------|
| PR com nova página PHP ou ação | 1.1, 1.6, 1.7 + skill `sei-verificacao-pagina` |
| PR com nova ação AJAX no módulo | 1.2, 1.6, 1.7 + skill `sei-verificacao-controladores` |
| PR com novo evento em `*Integracao` | 1.3, 1.6, 1.7 + skill `sei-mod-api-eventos` |
| PR com nova operação API/WS | 1.4, 1.6, 1.7 + skill `sei-mod-api-operacoes` |
| PR com mudança em BD (DDL, DTO, BD) | 1.5, 1.7 + skill `sei-verificacao-banco-dados` |
| Hardening geral de módulo | Todas as seções + skill `sei-guardrails-modulo` |
| Revisão de módulo completo | Todas as seções + skill `sei-revisao-tecnica` (escopo de módulo) |

---

## 4. Instruções de Uso para IA

Execute `sei-revisao-tecnica`. Este checklist é a referência de critérios,
severidades e itens `C1-C10` utilizados pela skill. Não é um protocolo de execução
independente.

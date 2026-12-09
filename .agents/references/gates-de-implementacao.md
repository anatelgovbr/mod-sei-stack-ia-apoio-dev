# Gates de Implementação do SEI

Fonte autoritativa para condições de bloqueio da stack. Verificar antes de qualquer entrega.

## Regras de Aplicação

1. Gates C aplicam-se quando o desenvolvedor optar por `sei-gerador-crud`.
2. Gates G e R aplicam-se em qualquer trabalho no repositório.
3. Gates D aplicam-se no Fluxo Direto quando a demanda envolver tipo reconhecido pela matriz de roteamento.
4. `TODO:` é contexto de review. Não é gate de bloqueio isolado e não dispensa nenhum gate abaixo.
5. Severidade do risco e estado do gate são dimensões independentes. A severidade qualifica o impacto; `PASS`, `WARN` e `BLOCK` registram o resultado da verificação.
6. Violação confirmada de gate bloqueante retorna `BLOCK`, independentemente da severidade atribuída ao risco.
7. Condição de bloqueio confirmada exige parar e resolver antes de continuar.

## Estados dos Gates

| Estado | Uso |
| --- | --- |
| `PASS` | Gate executado sobre ao menos um artefato compatível, sem desvio |
| `WARN` | Risco não bloqueante ou heurística inconclusiva |
| `BLOCK` | Violação confirmada de gate bloqueante |

Zero artefatos analisados não equivale a `PASS`.

## Tabela de Gates

| ID | Categoria | Condição de Bloqueio | Condição de Desbloqueio | Skill associada |
| --- | --- | --- | --- | --- |
| C1 | CRUD gerador | Gerador escolhido para novo CRUD sem contrato JSON confirmado | Obter confirmação do contrato JSON com o desenvolvedor | `sei-gerador-crud` |
| C2 | CRUD gerador | Contrato JSON com campos obrigatórios ausentes (`entidade` com `tabela`, `singular`, `plural`, `artigo`, `campoPrincipal` e `comentario`; `colunas` com `obrigatorio` e `comentario`; `regrasGeracao.campoSinAtivo` no CRUD simples; `relacionamentosNn` na N:N) | Completar todos os campos obrigatórios com confirmação do desenvolvedor | `sei-gerador-crud` |
| C3 | CRUD gerador | Escrita manual de `DTO`, `RN`, `BD`, `*_lista.php` ou `*_cadastro.php` antes do contrato confirmado | Aguardar confirmação do contrato; usar gerador | `sei-gerador-crud` |
| C4 | CRUD gerador | `php -l` com erro nos arquivos gerados | Corrigir erro de sintaxe antes de continuar | `sei-gerador-crud` |
| G1 | Segurança | Arquivo PHP com BOM ou caractere fora da conversão Latin-1 | Corrigir para blob final compatível com `.gitattributes` | `sei-verificacao-pagina` (P3) |
| G2 | Segurança | `php -l` com erro de sintaxe em qualquer arquivo PHP | Corrigir erro antes de qualquer entrega | `sei-validacao-padrao` |
| G3 | Segurança | Ação PHP sem `validarLink()` e/ou `validarPermissao()` | Adicionar as chamadas no início da ação | `sei-verificacao-pagina` |
| G4 | Segurança | Link de ação sem `assinarLink()` | Corrigir link para usar `assinarLink()` | `sei-verificacao-pagina` |
| G5 | Segurança | Uso de `$_REQUEST` ou input não validado | Substituir por `PaginaSEI::POST/GET` com validação de tipo | `sei-verificacao-pagina` |
| G6 | Escopo | Mudança direta em core proibido por `AGENTS.md`, seção `Escopo e Limites de Escrita`, sem autorização e proposta documentada | Obter autorização e documentar a proposta antes de implementar | Não aplicável |
| G7 | Segurança | XSS: output sem `PaginaSEI::tratarHTML()` | Usar `tratarHTML()` ou equivalente documentado | `sei-verificacao-pagina` |
| G8 | Segurança | Controlador AJAX/WS sem dispatch seguro, com ação/serviço cuja autorização não se comprova pela porta de entrada, ou endpoint SOAP fora do gateway `__call` | Implementar whitelist explícita, regex restritiva para link sem assinatura e prova de autorização: RN que valida ou recurso validado no `case` (AJAX interno), credencial do sistema (WS), filtro pelo usuário da sessão (AJAX externo) | `sei-verificacao-controladores` (CI1-CI4, CI8) |
| G9 | Segurança | Operação de escrita via GET | Usar POST com link assinado | `sei-verificacao-pagina` |
| R1 | Release | Novo DTO, nova tabela, nova entidade CRUD base ou adição de colunas a DTO existente sem atualização do script de instalação ou upgrade aplicável | Atualizar o script SEI e, quando houver impacto SIP real, o script SIP correspondente | `sei-gerador-scripts-release`, `sip-gerador-scripts-release` |
| R3 | Release | `getVersao()` em `*Integracao.php` diverge dos scripts SEI/SIP | Sincronizar versão antes do merge | `sei-gerador-scripts-release`, `sip-gerador-scripts-release` |
| R4 | Release | Mudança com impacto real em recurso, perfil, menu, parâmetro ou versionamento SIP sem atualização do script correspondente | Atualizar o script SIP conforme o impacto confirmado | `sip-gerador-scripts-release` |
| R5 | Release | Nome de tabela/coluna com mais de 26 chars ou índice/FK/sequence com mais de 30 chars | Reduzir: tabelas/colunas <= 26; índices/FK/sequences <= 30 | `sei-verificacao-banco-dados` (DB03) |
| R6 | Release | Script novo criado para lado SEI ou SIP que já tem script mapeado em `mapa-modulos-scripts.md` | Atualizar o script existente; nunca criar duplicata | `sei-gerador-scripts-release`, `sip-gerador-scripts-release` |
| D1 | Contrato | Novo menu/página sem recurso SIP e permissão definidos | Definir recurso `md_<inst/mod>_<acao>` antes de implementar | `sei-menu-pagina` |
| D2 | Contrato | Evento/hook com efeito colateral ambíguo | Documentar efeito esperado e condições de disparo | `sei-mod-api-eventos` |
| D3 | Contrato | Operação API usando classe interna sem justificativa | Substituir por `Entrada*API`/`Saida*API`/`SeiRN` ou documentar exceção | `sei-mod-api-operacoes` |
| D4 | Contrato | Alteração de indexação ou pesquisa com estratégia indefinida, inclusive mudança em coluna `idx_`, nos campos de origem ou na consulta correspondente | Definir antes de implementar a origem dos dados, a consulta e, conforme o impacto, o momento e o reprocessamento. Para `idx_`, a atualização ocorre na mesma transação dos dados de origem e o preenchimento necessário precede o uso da coluna na busca. Para indexação externa, o disparo ocorre após o commit. | `sei-guardrails-modulo` |
| D6 | Dependências | Dependência módulo → core nova ou ampliada sem política e eficácia demonstradas na matriz de proteção | Aplicar `sei-mod-api-eventos/references/protecao-dependencias-core.md`, comprovar caminho real e resolver a lacuna antes de declarar proteção concluída | `sei-guardrails-modulo`, `sei-mod-api-eventos` |
| D5 | Contrato | Critério de aceite ausente antes de uma implementação | Definir ao menos um cenário de sucesso testável antes de implementar | Não aplicável |

## Escopo de G6

Conforme `AGENTS.md`, seção `Escopo e Limites de Escrita`, G6 não bloqueia
alterações nos seguintes caminhos autorizados:

- `fontes/sei/src/main/php/sei/web/modulos/**`
- `fontes/sei/src/main/php/sei/scripts/**`
- `fontes/sei/src/main/php/sip/scripts/**`
- `docs/dicionario_dados/**`
- `specs/**`
- `.agents/**`

G6 aplica-se a mudança direta nos seguintes caminhos de core proibido sem
autorização:

- `fontes/sei/src/main/php/sei/web/**` fora de `modulos/`
- `fontes/sei/src/main/php/sip/web/**`
- `infra/**`

Mudança nesse core exige autorização e proposta documentada antes de qualquer
patch. Scripts SEI/SIP autorizados, `.agents/**` e `specs/**` não são core
proibido para efeito de G6.

## Aplicação de D5

D5 é gate de implementação no Fluxo Direto. Ele não se aplica a code review ou
revisão técnica pós-implementação quando não houver spec. A ausência de spec
nesse contexto não produz `BLOCK`.

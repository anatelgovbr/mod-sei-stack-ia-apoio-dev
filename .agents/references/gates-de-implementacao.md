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
| C2 | CRUD gerador | Contrato JSON com campos obrigatórios ausentes (`entidade` com `tabela`, `singular`, `plural`, `artigo`, `campoPrincipal` e `comentario`; `colunas` com `obrigatorio` e `comentario`, mais `precisao` e `escala` para `numeric`; `regrasGeracao.campoSinAtivo` no CRUD simples; `relacionamentosNn` na N:N) | Completar todos os campos obrigatórios com confirmação do desenvolvedor | `sei-gerador-crud` |
| C3 | CRUD gerador | Escrita manual de `DTO`, `RN`, `BD`, `*_lista.php` ou `*_cadastro.php` antes do contrato confirmado | Aguardar confirmação do contrato; usar gerador | `sei-gerador-crud` |
| C4 | CRUD gerador | `php -l` com erro nos arquivos gerados | Corrigir erro de sintaxe antes de continuar | `sei-gerador-crud` |
| G1 | Segurança | Arquivo PHP com BOM ou caractere fora da conversão Latin-1 | Corrigir para blob final compatível com `.gitattributes` | `sei-verificacao-pagina` (P3) |
| G2 | Segurança | `php -l` com erro de sintaxe em qualquer arquivo PHP | Corrigir erro antes de qualquer entrega | `sei-validacao-padrao` |
| G3 | Segurança | Ação PHP sem `validarLink()` e/ou `validarPermissao()`. Em página de usuário externo, sem `validarLink()` ou sem filtro pelo usuário externo em dado não público | Adicionar as chamadas no início da ação ou o filtro | `sei-verificacao-pagina` |
| G4 | Segurança | Link de ação sem `assinarLink()` | Corrigir link para usar `assinarLink()` | `sei-verificacao-pagina` |
| G5 | Segurança | Uso de `$_REQUEST` ou input não validado | Substituir por `PaginaSEI::POST/GET` com validação de tipo | `sei-verificacao-pagina` |
| G6 | Escopo | Mudança direta em core proibido por `AGENTS.md`, seção `Escopo e Limites de Escrita`, sem autorização e proposta documentada | Obter autorização e documentar a proposta antes de implementar | Não aplicável |
| G7 | Segurança | XSS: output sem `PaginaSEI::tratarHTML()` | Usar `tratarHTML()` ou equivalente documentado | `sei-verificacao-pagina` |
| G8 | Segurança | Controlador AJAX/WS sem dispatch seguro, com ação/serviço cuja autorização não se comprova pela porta de entrada, ou endpoint SOAP fora do gateway `__call` | Implementar whitelist explícita, regex restritiva para link sem assinatura e prova de autorização: RN que valida ou recurso validado no `case` (AJAX interno), credencial do sistema (WS), filtro pelo usuário da sessão (AJAX externo) | `sei-verificacao-controladores` (CI1-CI4, CI8) |
| G9 | Segurança | Operação de escrita via GET | Usar POST com link assinado | `sei-verificacao-pagina` |
| R1 | Release | Novo DTO cuja tabela ainda não existe, nova tabela, nova entidade CRUD base ou coluna física nova em DTO existente sem atualização do script de instalação ou upgrade aplicável | Atualizar o script SEI e, quando houver impacto SIP real, o script SIP correspondente | `sei-gerador-scripts-release`, `sip-gerador-scripts-release` |
| R3 | Release | Base `X.Y` de `getVersao()` em `*Integracao.php` diverge da versão dos scripts SEI/SIP. O terceiro número pode ser maior em entrega só de código | Sincronizar versão antes do merge | `sei-gerador-scripts-release`, `sip-gerador-scripts-release` |
| R4 | Release | Mudança com impacto real em recurso, perfil, menu, parâmetro ou versionamento SIP sem atualização do script correspondente | Atualizar o script SIP conforme o impacto confirmado | `sip-gerador-scripts-release` |
| R5 | Release | Nome de tabela/coluna com mais de 26 chars ou índice/FK/sequence com mais de 30 chars | Reduzir: tabelas/colunas <= 26; índices/FK/sequences <= 30 | `sei-verificacao-banco-dados` (DB03) |
| R6 | Release | Script novo criado para lado SEI ou SIP que já tem script mapeado em `mapa-modulos-scripts.md` | Atualizar o script existente; nunca criar duplicata | `sei-gerador-scripts-release`, `sip-gerador-scripts-release` |
| R7 | Documentação estrutural | DDL sem histórico e dicionários conciliados na mesma entrega; par de dicionários afetado ausente, inválido ou com descrição de tabela divergente | Fechar o delta por versão e validar o par no [Gate R7](#gate-r7) | `dicionario-dados-db-scan-codebase-docs` |
| D1 | Contrato | Novo menu/página sem recurso SIP e permissão definidos | Definir recurso `md_<sigla>_<recurso>` antes de implementar | `sei-menu-pagina` |
| D2 | Contrato | Evento/hook com efeito colateral ambíguo | Documentar efeito esperado e condições de disparo | `sei-mod-api-eventos` |
| D3 | Contrato | Operação API usando classe interna sem justificativa | Substituir por `Entrada*API`/`Saida*API`/`SeiRN` ou documentar exceção | `sei-mod-api-operacoes` |
| D4 | Contrato | Alteração de indexação ou pesquisa com estratégia indefinida, inclusive mudança em coluna `idx_`, nos campos de origem ou na consulta correspondente | Definir antes de implementar a origem dos dados, a consulta e, conforme o impacto, o momento e o reprocessamento. Para `idx_`, a atualização ocorre na mesma transação dos dados de origem e o preenchimento necessário precede o uso da coluna na busca. Para indexação externa, o disparo ocorre após o commit. | `sei-guardrails-modulo` |
| D6 | Dependências | Dependência módulo → core nova ou ampliada sem política e eficácia demonstradas na matriz de proteção | Aplicar `sei-mod-api-eventos/references/protecao-dependencias-core.md`, comprovar caminho real e resolver a lacuna antes de declarar proteção concluída | `sei-guardrails-modulo`, `sei-mod-api-eventos` |
| D5 | Contrato | Critério de aceite ausente antes de uma implementação | Definir ao menos um cenário de sucesso testável antes de implementar | Não aplicável |

## Gate R7

1. **Planeje junto.** Inclua a documentação estrutural no plano de todo DDL previsto, mesmo sem alteração de DTO. Vale para CRUD manual ou gerado e release direto SEI/SIP. Se o DDL aparecer durante a execução, inclua a tarefa antes de fechar a entrega.
2. **Classifique o delta.** Compare a base e o destino reais da entrega. Inclua arquivos novos, alterados, renomeados ou removidos, inclusive no índice e fora dele. Siga SQL e auxiliares chamados até o efeito físico: tabelas, colunas, chaves, índices, restrições e sequenciais. Comprove que o DDL é alcançável pelo caminho de atualização desde a versão de origem. DDL previsto sem caminho executável, ou efeito ainda indeterminado, bloqueia. Seed, DML, menu, perfil, permissão e mudanças apenas de código não geram histórico estrutural sem efeito físico.
3. **Concilie por versão.** Acione `dicionario-dados-db-scan-codebase-docs` para cada alvo com delta físico. Compare a entrada e a saída de cada etapa, inclusive quando há várias versões na entrega. Registre cada efeito líquido no `CHANGELOG.md`; operações transitórias que se anulam na mesma etapa não criam entrada. Se a versão ainda em preparação já tiver seção, atualize-a. Revise os dois dicionários e atualize os objetos e os títulos conforme o adaptador. Preserve verbetes sem efeito documentável, com motivo no resultado. Registre sequenciais no histórico, sem incluí-los nos dicionários quando o adaptador os excluir.
4. **Valide o destino exato.** Em DDL com efeito líquido, rode `changelog` no alvo. Para o par esperado no release ou para edição de qualquer dicionário, rode `tabelas-colunas --tabelas <destino>/dicionario_tabelas.md --colunas <destino>/dicionario_colunas.md` conforme a skill. Validação de outro módulo ou varredura global não substitui o par esperado. Código `1` ou `2` nesses comandos bloqueia o alvo. Sem adaptador, versão, destino, artefatos autorizados ou evidência estrutural suficiente, resolva a lacuna antes de concluir; não trate ausência de par como dispensa.
5. **Registre evidência.** Informe alvo, versões, efeitos físicos e trechos correspondentes nos três artefatos, ou justifique ausência de mudança física e preservação do texto. Os comandos leem Markdown; o cruzamento com o DDL é exigido separadamente. Arquivo alterado ou lint aprovado não prova cobertura.

## Escopo de G6

Conforme `AGENTS.md`, seção `Escopo e Limites de Escrita`, G6 não bloqueia
alterações nos seguintes caminhos autorizados:

- `fontes/sei/src/main/php/sei/web/modulos/**`
- `fontes/sei/src/main/php/sei/scripts/**`
- `fontes/sei/src/main/php/sip/scripts/**`
- `fontes/sei/src/main/php/sip/web/modulos/**`
- `docs/**`
- `specs/**`
- `.agents/**`
- `ops/**`
- `tests/**`

G6 aplica-se a mudança direta nos seguintes caminhos de core proibido sem
autorização:

- `fontes/sei/src/main/php/sei/web/**` fora de `modulos/`
- `fontes/sei/src/main/php/sip/web/**` fora de `modulos/`
- `infra/**`

Mudança nesse core exige autorização e proposta documentada antes de qualquer
patch. Scripts SEI/SIP autorizados, `.agents/**` e `specs/**` não são core
proibido para efeito de G6.

## Aplicação de D5

D5 é gate de implementação no Fluxo Direto. Ele não se aplica a code review ou
revisão técnica pós-implementação quando não houver spec. A ausência de spec
nesse contexto não produz `BLOCK`.
